<?php

/** Legt den Cronjob an oder aktualisiert ihn (Zeitplan aus den Einstellungen). */
namespace FriendsOfRedaxo\BitvTest;

use rex;
use rex_addon;
use rex_clang;
use rex_cronjob_manager_sql;
use rex_sql;

final class BitvCron
{
    public static function available(): bool
    {
        return rex_addon::exists('cronjob') && rex_addon::get('cronjob')->isAvailable() && class_exists('rex_cronjob_manager_sql');
    }

    /** @return array<string,mixed> */
    private static function interval(): array
    {
        $base = ['minutes' => [0], 'hours' => [3], 'days' => 'all', 'weekdays' => 'all', 'months' => 'all'];
        return match ((string) BitvSettings::get('cron_interval')) {
            'daily' => $base,
            'monthly' => ['days' => [1]] + $base,
            default => ['weekdays' => [1]] + $base,
        };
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
     * Jeder Abschnitt wird im Kontext seiner Sprache erzeugt (BitvService::withClang).
     *
     * @param list<string> $emails
     * @param list<int> $clangs
     */
    public static function sendReport(array $emails, string $subject, array $clangs): bool
    {
        BitvReport::$lastError = '';
        if (!$emails || !rex_addon::get('phpmailer')->isAvailable()) {
            BitvReport::$lastError = $emails ? 'Das AddOn phpmailer ist nicht verfügbar.' : 'Kein Empfänger.';
            return false;
        }
        // Eine Mail, ein Abschnitt je Sprache (Titel und Sprachname kommen aus dem Bericht selbst)
        return BitvReport::sendAllLanguages($emails, $subject, null, $clangs);
    }

    /**
     * Warnung, wenn der Cronjob eingerichtet ist, aber nicht läuft. Der Cronjob läuft nur im Script (php redaxo/bin/console cronjob:run),
     * also nur mit einem Systemcron; ohne ihn startet nie ein automatischer Lauf und niemand merkt es.
     *
     * @return string|null Hinweistext oder null, wenn alles in Ordnung ist
     */
    public static function overdue(): ?string
    {
        $row = self::row();
        if (null === $row || !(int) $row['status']) {
            return null;
        }
        $days = match ((string) BitvSettings::get('cron_interval')) {
            'daily' => 1,
            'monthly' => 31,
            default => 7,
        };
        // Je Sprache bewerten (nur Sprachen, die der Cronjob prüft); einsprachig wie bisher
        $multi = BitvService::isMultilingual();
        foreach (self::cronClangs() as $c) {
            $last = $multi
                ? (rex_sql::factory()->getArray('SELECT MAX(started_at) t FROM ' . rex::getTable('bitv_test_scans') . " WHERE trigger_by = 'cron' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m))", ['c' => $c, 'm' => BitvService::mainClang()])[0]['t'] ?? null)
                : (rex_sql::factory()->getArray('SELECT MAX(started_at) t FROM ' . rex::getTable('bitv_test_scans') . " WHERE trigger_by = 'cron'")[0]['t'] ?? null);
            $ref = strtotime((string) ($last ?: ($row['createdate'] ?? ''))) ?: 0;
            if (0 === $ref || time() - $ref <= ($days + 1) * 86400) {
                continue;
            }
            $lang = $multi ? ' für die Sprache „' . (string) rex_clang::get($c)?->getName() . '“' : '';
            return self::overdueText($last ? 'seit ' . date('d.m.Y', $ref) : 'seit der Einrichtung (' . date('d.m.Y', $ref) . ')', $lang);
        }
        return null;
    }

    private static function overdueText(string $since, string $lang): string
    {
        return 'Der Cronjob ist eingerichtet, hat aber ' . $since . $lang . ' keinen Lauf gestartet. Er läuft nur über einen Systemcron mit „php redaxo/bin/console cronjob:run“. Bitte beim Hoster oder Server einrichten.';
    }

    /** @return array<string,mixed>|null */
    public static function row(): ?array
    {
        return rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('cronjob') . ' WHERE type = :t LIMIT 1', ['t' => 'rex_cronjob_bitv_test'])[0] ?? null;
    }

    public static function install(): bool
    {
        if (!self::available()) {
            return false;
        }
        $interval = self::interval();
        $next = rex_cronjob_manager_sql::calculateNextTime($interval);
        $row = self::row();
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('cronjob'));
        $sql->setValue('name', 'BITV-Test: automatische Prüfung');
        $sql->setValue('description', 'Prüft die Seiten und sendet den Bericht per E-Mail (Einstellungen im AddOn BITV-Test).');
        $sql->setValue('type', 'rex_cronjob_bitv_test');
        $sql->setValue('parameters', '[]');
        $sql->setValue('interval', json_encode($interval));
        $sql->setValue('nexttime', $next ? rex_sql::datetime($next) : null);
        $sql->setValue('environment', '|script|');
        $sql->setValue('execution_moment', 1);
        $sql->setValue('status', 1);
        if ($row) {
            $sql->setWhere(['id' => $row['id']]);
            $sql->addGlobalUpdateFields();
            $sql->update();
        } else {
            $sql->addGlobalCreateFields();
            $sql->insert();
            BitvSettings::set('cron_id', (int) $sql->getLastId());
        }
        rex_cronjob_manager_sql::factory()->saveNextTime();
        return true;
    }

    public static function remove(): void
    {
        if ($row = self::row()) {
            rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('cronjob') . ' WHERE id = :i', ['i' => $row['id']]);
            if (self::available()) {
                rex_cronjob_manager_sql::factory()->saveNextTime();
            }
        }
    }

    /** @return array<string,mixed>|null */
    public static function cleanupRow(): ?array
    {
        return rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('cronjob') . ' WHERE type = :t LIMIT 1', ['t' => 'rex_cronjob_bitv_test_cleanup'])[0] ?? null;
    }

    /** Legt den Cronjob „Chronik aufräumen“ an (täglich um 4 Uhr). */
    public static function installCleanup(): bool
    {
        if (!self::available()) {
            return false;
        }
        $interval = ['minutes' => [0], 'hours' => [4], 'days' => 'all', 'weekdays' => 'all', 'months' => 'all'];
        $next = rex_cronjob_manager_sql::calculateNextTime($interval);
        $row = self::cleanupRow();
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('cronjob'));
        $sql->setValue('name', 'BITV-Test: Chronik aufräumen');
        $sql->setValue('description', 'Löscht Chronik-Einträge, die älter sind als die in den Einstellungen gewählte Zahl Monate.');
        $sql->setValue('type', 'rex_cronjob_bitv_test_cleanup');
        $sql->setValue('parameters', '[]');
        $sql->setValue('interval', json_encode($interval));
        $sql->setValue('nexttime', $next ? rex_sql::datetime($next) : null);
        $sql->setValue('environment', '|script|');
        $sql->setValue('execution_moment', 1);
        $sql->setValue('status', 1);
        if ($row) {
            $sql->setWhere(['id' => $row['id']]);
            $sql->addGlobalUpdateFields();
            $sql->update();
        } else {
            $sql->addGlobalCreateFields();
            $sql->insert();
        }
        rex_cronjob_manager_sql::factory()->saveNextTime();
        return true;
    }

    public static function removeCleanup(): void
    {
        if ($row = self::cleanupRow()) {
            rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('cronjob') . ' WHERE id = :i', ['i' => $row['id']]);
            if (self::available()) {
                rex_cronjob_manager_sql::factory()->saveNextTime();
            }
        }
    }

    /** @return array<string,mixed>|null */
    public static function periodRow(): ?array
    {
        return rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('cronjob') . ' WHERE type = :t LIMIT 1', ['t' => 'rex_cronjob_bitv_test_periodreport'])[0] ?? null;
    }

    /** Legt den Cronjob für Wochen- und Monatsberichte an (täglich 6 Uhr; der Job entscheidet selbst, ob heute ein Berichtstag ist). */
    public static function installPeriod(): bool
    {
        if (!self::available()) {
            return false;
        }
        $interval = ['minutes' => [0], 'hours' => [6], 'days' => 'all', 'weekdays' => 'all', 'months' => 'all'];
        $next = rex_cronjob_manager_sql::calculateNextTime($interval);
        $row = self::periodRow();
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('cronjob'));
        $sql->setValue('name', 'BITV-Test: Wochen- und Monatsbericht');
        $sql->setValue('description', 'Sendet montags den Wochenbericht und am 1. des Monats den Monatsbericht (Einstellungen im AddOn BITV-Test).');
        $sql->setValue('type', 'rex_cronjob_bitv_test_periodreport');
        $sql->setValue('parameters', '[]');
        $sql->setValue('interval', json_encode($interval));
        $sql->setValue('nexttime', $next ? rex_sql::datetime($next) : null);
        $sql->setValue('environment', '|script|');
        $sql->setValue('execution_moment', 1);
        $sql->setValue('status', 1);
        if ($row) {
            $sql->setWhere(['id' => $row['id']]);
            $sql->addGlobalUpdateFields();
            $sql->update();
        } else {
            $sql->addGlobalCreateFields();
            $sql->insert();
        }
        rex_cronjob_manager_sql::factory()->saveNextTime();
        return true;
    }

    public static function removePeriod(): void
    {
        if ($row = self::periodRow()) {
            rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('cronjob') . ' WHERE id = :i', ['i' => $row['id']]);
            if (self::available()) {
                rex_cronjob_manager_sql::factory()->saveNextTime();
            }
        }
    }
}
