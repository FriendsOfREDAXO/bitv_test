<?php

/** Cronjob-Typ „BITV-Test: Wochen- und Monatsbericht senden“: läuft täglich und sendet montags den Wochenbericht und am 1. des Monats den Monatsbericht (je nach Einstellung). */
use FriendsOfRedaxo\BitvTest\BitvPeriodReport;
use FriendsOfRedaxo\BitvTest\BitvSettings;

if (class_exists('rex_cronjob')) {
    class rex_cronjob_bitv_test_periodreport extends rex_cronjob
    {
        public function execute()
        {
            $mode = 'internal' === (string) BitvSettings::get('period_mail_mode') ? 'internal' : 'customer';
            $emails = BitvSettings::periodEmails();
            $done = [];
            if (!$emails) {
                $this->setMessage('Kein Empfänger eingetragen.');
                return true;
            }
            $ok = true;
            // Je Woche und Monat nur einmal senden und nachholen, wenn der Montag oder der 1. ausgefallen ist (Merker je Berichtsart in der Konfiguration)
            $jobs = [
                ['Wochenbericht', 'week', 'period_mail_weekly', 'period_sent_week', date('o-W'), 1 === (int) date('N')],
                ['Monatsbericht', 'month', 'period_mail_monthly', 'period_sent_month', date('Y-m'), 1 === (int) date('j')],
            ];
            foreach ($jobs as [$name, $kind, $flag, $key, $period, $isDay]) {
                $last = \rex_config::get('bitv_test', $key);
                if (!BitvSettings::get($flag) || $last === $period) {
                    continue;
                }
                if (null === $last && !$isDay) { // erstes Einschalten mitten im Zeitraum: nichts nachholen, ab jetzt gilt der Rhythmus
                    \rex_config::set('bitv_test', $key, $period);
                    continue;
                }
                // Eine Mail mit einem Abschnitt je Sprache (Einstellung cron_clangs, leer = alle); einsprachig wie bisher. Die Merker bleiben global.
                $sent = BitvPeriodReport::sendAllLanguages($emails, $kind, 'last', $mode);
                $done[] = $name;
                if ($sent) {
                    \rex_config::set('bitv_test', $key, $period); // erledigt, auch wenn einzelne Empfänger fehlgeschlagen sind (Meldung unten)
                }
                $ok = $ok && $sent && '' === BitvPeriodReport::$lastError;
            }
            $this->setMessage($done ? implode(' und ', $done) . ($ok ? ' gesendet an ' . implode(', ', $emails) . '.' : ' nicht vollständig gesendet: ' . BitvPeriodReport::$lastError) : 'Heute ist kein Berichtstag.');
            return $ok;
        }

        public function getTypeName()
        {
            return 'BITV-Test: Wochen- und Monatsbericht senden';
        }

        public function getParamFields()
        {
            return [];
        }
    }
}
