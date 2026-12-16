<?php

/** BITV-Test deinstallieren: Tabellen mit allen Bewertungen entfernen. */
foreach (['bitv_test_events', 'bitv_test_rescan', 'bitv_test_snapshots', 'bitv_test_history', 'bitv_test_browser', 'bitv_test_media', 'bitv_test_pages', 'bitv_test_findings', 'bitv_test_scans', 'bitv_test_results', 'bitv_test_runs', 'bitv_test_catalog'] as $table) {
    rex_sql_table::get(rex::getTable($table))->drop();
}

// Lauf-Dateien (run_*.json, *.lock) und Zwischenstände entfernen; der Core löscht den Datenordner nicht
rex_dir::delete(rex_path::addonData('bitv_test'));

// Cronjob entfernen, sonst läuft bei jedem bin/console cronjob:run der Fehler „Class rex_cronjob_bitv_test not found“
if (rex_sql_table::get(rex::getTable('cronjob'))->exists()) {
    rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('cronjob') . ' WHERE type IN (:t, :c, :p)', ['t' => 'rex_cronjob_bitv_test', 'c' => 'rex_cronjob_bitv_test_cleanup', 'p' => 'rex_cronjob_bitv_test_periodreport']);
    if (rex_addon::get('cronjob')->isAvailable()) {
        rex_cronjob_manager_sql::factory()->saveNextTime();
    }
}
