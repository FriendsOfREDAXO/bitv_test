<?php

/** Automatik: die Cronjobs des AddOns und ihr Zeitplan aus den Einstellungen. */
namespace FriendsOfRedaxo\BitvTest;

use DateTimeImmutable;
use Redaxo\Core\Config;
use Redaxo\Core\Core;
use Redaxo\Core\Cronjob\AsCronjob;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Exception\RuntimeException;
use Redaxo\Core\Language\Language;
use Throwable;

/**
 * REDAXO 6 legt Cronjobs im Code fest, nicht in der Datenbank. Die Methoden laufen deshalb täglich
 * und entscheiden anhand der Einstellungen selbst, ob heute etwas zu tun ist.
 */
final class BitvCron
{
    /** Ist die automatische Prüfung in den Einstellungen eingeschaltet? */
    public static function active(): bool
    {
        return (bool) BitvSettings::get('cron_active');
    }

    public static function activate(): void
    {
        if (!self::active()) {
            BitvSettings::set('cron_active', 1);
            BitvSettings::set('cron_since', time());
        }
    }

    public static function deactivate(): void
    {
        BitvSettings::set('cron_active', 0);
    }

    /**
     * Sprachen, die der Cronjob nacheinander prüft: Einstellung „cron_clangs“ (|1|2|); leer oder fehlend = alle Sprachen.
     * Einsprachige Websites: nur die Hauptsprache.
     *
     * @return list<int>
     */
    public static function cronClangs(): array
    {
        return BitvSettings::cronClangs();
    }

    /**
     * Ein Bericht per E-Mail für mehrere Sprachen: eine Mail an jeden Empfänger, ein Abschnitt je Sprache.
     *
     * @param list<string> $emails
     * @param list<int> $clangs
     */
    public static function sendReport(array $emails, string $subject, array $clangs): bool
    {
        BitvReport::$lastError = '';
        if (!$emails) {
            BitvReport::$lastError = 'Kein Empfänger.';
            return false;
        }
        return BitvReport::sendAllLanguages($emails, $subject, null, $clangs);
    }

    /** Ist heute laut Einstellung ein Prüftag? Ein ausgefallener Termin wird am nächsten Tag nachgeholt. */
    public static function isDue(?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable();
        $interval = (string) BitvSettings::get('cron_interval');
        if ('daily' === $interval) {
            return true;
        }
        $day = 'monthly' === $interval ? $now->modify('first day of this month') : $now->modify('monday this week');
        $day = $day->setTime(0, 0);
        if ($day->format('Y-m-d') === $now->format('Y-m-d')) {
            return true;
        }
        if ((int) BitvSettings::get('cron_since') >= $day->getTimestamp()) {
            return false; // erst nach dem letzten Termin eingeschaltet: nichts nachholen
        }
        $last = Sql::factory()->getArray('SELECT MAX(started_at) t FROM ' . Core::TABLE_PREFIX . "bitv_test_scans WHERE trigger_by = 'cron'")[0]['t'] ?? null;
        return null === $last || strtotime((string) $last) < $day->getTimestamp();
    }

    /** Warnung, wenn die Automatik eingeschaltet ist, aber kein Lauf startet (ohne Systemcron merkt das sonst niemand). */
    public static function overdue(): ?string
    {
        if (!self::active()) {
            return null;
        }
        $days = match ((string) BitvSettings::get('cron_interval')) {
            'daily' => 1,
            'monthly' => 31,
            default => 7,
        };
        $multi = BitvService::isMultilingual();
        foreach (self::cronClangs() as $c) {
            $last = Sql::factory()->getArray(
                'SELECT MAX(started_at) t FROM ' . Core::TABLE_PREFIX . "bitv_test_scans WHERE trigger_by = 'cron'" . ($multi ? ' AND COALESCE(clang_id, :m) = :c' : ''),
                $multi ? ['c' => $c, 'm' => BitvService::mainClang()] : [],
            )[0]['t'] ?? null;
            $ref = $last ? (int) strtotime((string) $last) : (int) BitvSettings::get('cron_since');
            if (0 === $ref || time() - $ref <= ($days + 1) * 86400) {
                continue;
            }
            $since = $last ? 'seit ' . date('d.m.Y', $ref) : 'seit der Einrichtung (' . date('d.m.Y', $ref) . ')';
            $lang = $multi ? ' für die Sprache „' . self::languageName($c) . '“' : '';
            return 'Die automatische Prüfung ist eingeschaltet, hat aber ' . $since . $lang . ' keinen Lauf gestartet. Sie läuft nur über einen Systemcron mit „php bin/console cronjob:run“. Bitte beim Hoster oder Server einrichten.';
        }
        return null;
    }

    #[AsCronjob('bitv_test_scan', '0 3 * * *')]
    public static function runScan(): string
    {
        if (!self::active()) {
            return 'Die automatische Prüfung ist in den Einstellungen ausgeschaltet.';
        }
        if (!self::isDue()) {
            return 'Heute ist kein Prüftag.';
        }

        // Je Sprache ein eigener Lauf, nacheinander (Einstellung „cron_clangs“, leer = alle)
        $multi = BitvService::isMultilingual();
        $parts = [];
        $reported = [];
        $newTotal = 0;
        $failed = false;
        foreach (self::cronClangs() as $c) {
            if (isset($reported[$c])) {
                continue; // schon durch einen mitgeführten Lauf dieser Sprache abgedeckt
            }
            // Es läuft immer nur ein Lauf: Gehört der zurückgegebene Lauf zu einer anderen Sprache (dort war einer aktiv oder wurde wiederaufgenommen),
            // wird er mitgezählt und für diese Sprache anschließend ein eigener Lauf gestartet (höchstens zwei Durchgänge)
            for ($try = 0; $try < 2; ++$try) {
                try {
                    $scanId = BitvService::withClang($c, static fn (): int => BitvScanner::run('cron', null, $c));
                } catch (Throwable $e) {
                    $parts[] = ($multi ? self::languageName($c) . ': ' : '') . 'Prüfung fehlgeschlagen: ' . $e->getMessage();
                    $failed = true;
                    break;
                }
                $scan = Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans WHERE id = :i', ['i' => $scanId])[0] ?? [];
                $scanClang = null !== ($scan['clang_id'] ?? null) ? (int) $scan['clang_id'] : BitvService::mainClang();
                $label = $multi ? self::languageName($scanClang) . ': ' : '';
                if ('running' === ($scan['status'] ?? '')) {
                    // Derselbe Lauf wird gerade von einem anderen Prozess weitergeführt (Sperre): nichts doppelt prüfen, kein Bericht
                    $parts[] = $label . 'Ein Prüflauf ist noch aktiv (' . (int) ($scan['urls_done'] ?? 0) . ' Seiten). Der Bericht folgt nach dem vollständigen Lauf.';
                    break;
                }
                $parts[] = $label . (int) ($scan['urls_done'] ?? 0) . ' Seiten geprüft, ' . (int) ($scan['findings_total'] ?? 0) . ' Befunde (' . (int) ($scan['findings_new'] ?? 0) . ' neu).';
                $reported[$scanClang] = true;
                $newTotal += (int) ($scan['findings_new'] ?? 0);
                if ($scanClang === $c || isset($reported[$c])) {
                    break;
                }
            }
        }
        $msg = implode(' ', $parts);
        if ($failed && !$reported) {
            throw new RuntimeException($msg);
        }

        $emails = BitvSettings::emails();
        if ($reported && $emails && (!BitvSettings::get('cron_only_new') || $newTotal > 0)) {
            $subject = 'BITV-Test: Bericht ' . BitvTools::siteName() . ' (' . date('d.m.Y') . ')';
            $ids = array_keys($reported);
            if ($multi && count($ids) > 1) {
                $ok = self::sendReport($emails, $subject, $ids); // eine Mail, ein Abschnitt je Sprache
            } else {
                $only = $ids[0];
                $ok = BitvService::withClang($only, static fn (): bool => BitvReport::send($emails, $subject . ($multi ? ' – ' . self::languageName($only) : '')));
            }
            $msg .= $ok ? ' Bericht an ' . implode(', ', $emails) . ' gesendet.' : ' Bericht konnte nicht gesendet werden: ' . (BitvReport::$lastError ?: 'Mailversand prüfen.');
            if (!$ok) {
                throw new RuntimeException($msg);
            }
        } elseif ($reported) {
            $msg .= $emails ? ' Kein Versand: keine neuen Befunde.' : ' Kein Empfänger eingetragen.';
        }
        if ($failed) {
            throw new RuntimeException($msg);
        }
        return $msg;
    }

    /** Löscht Chronik-Einträge, die älter sind als die eingestellte Zahl Monate. */
    #[AsCronjob('bitv_test_cleanup', '0 4 * * *')]
    public static function runCleanup(): string
    {
        if (!BitvSettings::get('events_purge_cron')) {
            return 'Automatisches Aufräumen ist in den Einstellungen ausgeschaltet.';
        }
        $months = max(1, (int) BitvSettings::get('events_purge_months'));
        return BitvEvents::purgeOlderThan($months) . ' Chronik-Einträge gelöscht (älter als ' . $months . ' Monate).';
    }

    /** Sendet montags den Wochenbericht und am 1. des Monats den Monatsbericht (je nach Einstellung). */
    #[AsCronjob('bitv_test_periodreport', '0 6 * * *')]
    public static function runPeriodReport(): string
    {
        $emails = BitvSettings::periodEmails();
        if (!$emails) {
            return 'Kein Empfänger eingetragen.';
        }
        $mode = 'internal' === (string) BitvSettings::get('period_mail_mode') ? 'internal' : 'customer';
        $done = [];
        $errors = [];
        // Je Woche und Monat nur einmal senden und nachholen, wenn der Montag oder der 1. ausgefallen ist (Merker je Berichtsart in der Konfiguration)
        $jobs = [
            ['Wochenbericht', 'week', 'period_mail_weekly', 'period_sent_week', date('o-W'), 1 === (int) date('N')],
            ['Monatsbericht', 'month', 'period_mail_monthly', 'period_sent_month', date('Y-m'), 1 === (int) date('j')],
        ];
        foreach ($jobs as [$name, $kind, $flag, $key, $period, $isDay]) {
            $last = Config::get('bitv_test', $key);
            if (!BitvSettings::get($flag) || $last === $period) {
                continue;
            }
            if (null === $last && !$isDay) { // erstes Einschalten mitten im Zeitraum: nichts nachholen, ab jetzt gilt der Rhythmus
                Config::set('bitv_test', $key, $period);
                continue;
            }
            $sent = BitvPeriodReport::sendAllLanguages($emails, $kind, 'last', $mode);
            $done[] = $name;
            if ($sent) {
                Config::set('bitv_test', $key, $period); // erledigt, auch wenn einzelne Empfänger fehlgeschlagen sind (Meldung unten)
            }
            if (!$sent || '' !== BitvPeriodReport::$lastError) {
                $errors[] = BitvPeriodReport::$lastError ?: 'unbekannter Fehler';
            }
        }
        if (!$done) {
            return 'Heute ist kein Berichtstag.';
        }
        if ($errors) {
            throw new RuntimeException(implode(' und ', $done) . ' nicht vollständig gesendet: ' . implode(' ', $errors));
        }
        return implode(' und ', $done) . ' gesendet an ' . implode(', ', $emails) . '.';
    }

    private static function languageName(int $id): string
    {
        return Language::get($id)->name ?? '#' . $id;
    }
}
