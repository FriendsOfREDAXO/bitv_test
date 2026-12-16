<?php

/** Cronjob-Typ „BITV-Test: Chronik aufräumen“: löscht Chronik-Einträge, die älter sind als die eingestellte Zahl Monate. Nur aktiv, wenn in den Einstellungen eingeschaltet. */
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvSettings;

if (class_exists('rex_cronjob')) {
    class rex_cronjob_bitv_test_cleanup extends rex_cronjob
    {
        public function execute()
        {
            $months = max(1, (int) BitvSettings::get('events_purge_months'));
            if (!BitvSettings::get('events_purge_cron')) {
                $this->setMessage('Automatisches Aufräumen ist in den Einstellungen ausgeschaltet.');
                return true;
            }
            $n = BitvEvents::purgeOlderThan($months);
            $this->setMessage($n . ' Chronik-Einträge gelöscht (älter als ' . $months . ' Monate).');
            return true;
        }

        public function getTypeName()
        {
            return 'BITV-Test: Chronik aufräumen';
        }

        public function getParamFields()
        {
            return [];
        }
    }
}
