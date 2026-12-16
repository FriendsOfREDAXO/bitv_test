<?php

/** Cronjob-Typ „BITV-Test“: Seiten prüfen und den Bericht per E-Mail senden (Einstellungen: Tab „Einstellungen“). Bleibt im globalen Namespace, REDAXO sucht den Typ unter diesem Klassennamen. */
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;

if (class_exists('rex_cronjob')) {
    class rex_cronjob_bitv_test extends rex_cronjob
    {
        public function execute()
        {
            // Je Sprache ein eigener Lauf, nacheinander (Einstellung „cron_clangs“, leer = alle); einsprachig: nur die Hauptsprache wie bisher
            $clangs = BitvCron::cronClangs();
            $multi = BitvService::isMultilingual();
            $parts = [];
            $reported = [];
            $newTotal = 0;
            $failed = false;
            foreach ($clangs as $c) {
                if (isset($reported[$c])) {
                    continue; // schon durch einen mitgeführten Lauf dieser Sprache abgedeckt
                }
                // Es läuft immer nur ein Lauf: Gehört der zurückgegebene Lauf zu einer anderen Sprache (dort war einer aktiv oder wurde wiederaufgenommen),
                // wird er mitgezählt und für diese Sprache anschließend ein eigener Lauf gestartet (höchstens zwei Durchgänge)
                for ($try = 0; $try < 2; ++$try) {
                    try {
                        $scanId = BitvService::withClang($c, static fn (): int => BitvScanner::run('cron', null, $c));
                    } catch (Throwable $e) {
                        $parts[] = ($multi ? (string) (rex_clang::get($c)?->getName() ?? '#' . $c) . ': ' : '') . 'Prüfung fehlgeschlagen: ' . $e->getMessage();
                        $failed = true;
                        break;
                    }
                    $scan = rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $scanId])[0] ?? [];
                    $scanClang = null !== ($scan['clang_id'] ?? null) ? (int) $scan['clang_id'] : BitvService::mainClang();
                    $label = $multi ? (string) (rex_clang::get($scanClang)?->getName() ?? '#' . $scanClang) . ': ' : '';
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
                $this->setMessage($msg);
                return false;
            }

            $emails = BitvSettings::emails();
            if ($reported && $emails && (!BitvSettings::get('cron_only_new') || $newTotal > 0)) {
                $subject = 'BITV-Test: Bericht ' . (rex::getServerName() ?: '') . ' (' . date('d.m.Y') . ')';
                $ids = array_map('intval', array_keys($reported));
                if ($multi && count($ids) > 1) {
                    $ok = BitvCron::sendReport($emails, $subject, $ids); // eine Mail, ein Abschnitt je Sprache
                } else {
                    $only = $ids[0];
                    $ok = BitvService::withClang($only, static fn (): bool => BitvReport::send($emails, $subject . ($multi ? ' – ' . (string) (rex_clang::get($only)?->getName() ?? '') : '')));
                }
                $msg .= $ok ? ' Bericht an ' . implode(', ', $emails) . ' gesendet.' : ' Bericht konnte nicht gesendet werden: ' . (BitvReport::$lastError ?: 'phpmailer prüfen.');
                $this->setMessage($msg);
                return $ok && !$failed;
            }
            $this->setMessage($msg . ($reported ? ($emails ? ' Kein Versand: keine neuen Befunde.' : ' Kein Empfänger eingetragen.') : ''));
            return !$failed;
        }

        public function getTypeName()
        {
            return 'BITV-Test: Seiten prüfen und Bericht senden';
        }

        public function getParamFields()
        {
            return [];
        }
    }
}
