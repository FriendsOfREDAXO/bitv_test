<?php

/** Beim Update über den Installer läuft nur update.php: Tabellen, Spalten und Daten wie bei der Installation ergänzen. */
require __DIR__ . '/install.php';

// Der Cronjob läuft nur noch im Script (bin/console, Server-Cron), nicht am Ende eines Besucheraufrufs
if (rex_sql_table::get(rex::getTable('cronjob'))->exists()) {
    rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('cronjob') . ' SET environment = :e WHERE type = :t', ['e' => '|script|', 't' => 'rex_cronjob_bitv_test']);
}
