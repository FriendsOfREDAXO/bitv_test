<?php

/**
 * BITV-Test Installation: Tabellen und Dateninitialisierung
 */


// Tabelle 1: bitv_test_catalog (Prüfschritte/Katalog)
$table = rex_sql_table::get(rex::getTable('bitv_test_catalog'));
$table
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('bitv_number', 'varchar(50)', false))
    ->ensureColumn(new rex_sql_column('wcag_reference', 'varchar(50)', true))
    ->ensureColumn(new rex_sql_column('wcag_level', "enum('A','AA','AAA')", false, 'A'))
    ->ensureColumn(new rex_sql_column('principle', "enum('1_perceivable','2_operable','3_understandable','4_robust','5_general','6_duties')", false))
    ->ensureColumn(new rex_sql_column('title', 'varchar(255)', false))
    ->ensureColumn(new rex_sql_column('goal', 'longtext', true))
    ->ensureColumn(new rex_sql_column('instructions', 'longtext', true))
    ->ensureColumn(new rex_sql_column('test_type', "enum('manual','semi_automatic','sa11y_related')", false, 'manual'))
    ->ensureColumn(new rex_sql_column('declaration_text', 'text', true))
    ->ensureColumn(new rex_sql_column('created_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
    ->ensureColumn(new rex_sql_column('updated_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
    ->ensureIndex(new rex_sql_index('idx_principle', ['principle']))
    ->ensureIndex(new rex_sql_index('idx_wcag_level', ['wcag_level']))
    ->ensureIndex(new rex_sql_index('idx_bitv_number', ['bitv_number'], rex_sql_index::UNIQUE))
    ->ensure();

// Tabelle 2: bitv_test_results (Prüfergebnisse pro Test/Prüfschritt)
$table = rex_sql_table::get(rex::getTable('bitv_test_results'));
$table
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('test_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('catalog_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('rating', "enum('passed','mostly_passed','partially_passed','mostly_failed','failed','not_applicable')", false, 'not_applicable'))
    ->ensureColumn(new rex_sql_column('status', "enum('open','in_progress','completed')", false, 'open'))
    ->ensureColumn(new rex_sql_column('findings', 'longtext', true))
    ->ensureColumn(new rex_sql_column('notes', 'longtext', true))
    ->ensureColumn(new rex_sql_column('source', 'varchar(10)', false, 'manual'))
    ->ensureColumn(new rex_sql_column('reviewer_id', 'int(11) unsigned', true))
    ->ensureColumn(new rex_sql_column('review_date', 'datetime', true))
    ->ensureColumn(new rex_sql_column('created_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
    ->ensureColumn(new rex_sql_column('updated_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
    ->ensureIndex(new rex_sql_index('idx_test_id', ['test_id']))
    ->ensureIndex(new rex_sql_index('idx_catalog_id', ['catalog_id']))
    ->ensureIndex(new rex_sql_index('idx_status', ['status']))
    ->ensureIndex(new rex_sql_index('idx_rating', ['rating']))
    ->ensure();

// Tabelle 3: bitv_test_runs (Prüf-Kampagnen/Test-Sessions)
$table = rex_sql_table::get(rex::getTable('bitv_test_runs'));
$table
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('name', 'varchar(255)', false))
    ->ensureColumn(new rex_sql_column('description', 'longtext', true))
    ->ensureColumn(new rex_sql_column('status', "enum('draft','in_progress','completed','archived')", false, 'draft'))
    ->ensureColumn(new rex_sql_column('wcag_level', "enum('A','AA','AAA')", false, 'AA'))
    ->ensureColumn(new rex_sql_column('include_wcag22', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('scope', 'longtext', true))
    ->ensureColumn(new rex_sql_column('tester_id', 'int(11) unsigned', true))
    ->ensureColumn(new rex_sql_column('started_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('completed_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('created_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
    ->ensureColumn(new rex_sql_column('updated_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', true)) // Sprache: je Sprache ein eigener Prüfstand; NULL = Altbestand (gehört zur Hauptsprache)
    ->ensureIndex(new rex_sql_index('idx_status', ['status']))
    ->ensureIndex(new rex_sql_index('idx_created_at', ['created_at']))
    ->ensureIndex(new rex_sql_index('uniq_clang', ['clang_id'], rex_sql_index::UNIQUE))
    ->ensure();

// Tabelle 4: bitv_test_scans (automatische Prüfläufe)
$table = rex_sql_table::get(rex::getTable('bitv_test_scans'));
$table
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('started_at', 'datetime', false))
    ->ensureColumn(new rex_sql_column('finished_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('status', "enum('running','done','partial','failed')", false, 'running'))
    ->ensureColumn(new rex_sql_column('trigger_by', 'varchar(20)', false, 'manual'))
    ->ensureColumn(new rex_sql_column('urls_total', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('urls_done', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('findings_total', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('findings_new', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('note', 'text', true))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', true)) // Sprache: je Sprache ein eigener Prüfstand; NULL = Altbestand (gehört zur Hauptsprache)
    ->ensure();

// Tabelle 5: bitv_test_findings (Befunde der automatischen Prüfung)
$table = rex_sql_table::get(rex::getTable('bitv_test_findings'));
$table
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('scan_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('url', 'varchar(500)', false))
    ->ensureColumn(new rex_sql_column('article_id', 'int(11) unsigned', true))
    ->ensureColumn(new rex_sql_column('rule', 'varchar(60)', false))
    ->ensureColumn(new rex_sql_column('step_number', 'varchar(50)', true))
    ->ensureColumn(new rex_sql_column('severity', "enum('error','warning','info')", false, 'error'))
    ->ensureColumn(new rex_sql_column('selector', 'varchar(500)', true))
    ->ensureColumn(new rex_sql_column('snippet', 'text', true))
    ->ensureColumn(new rex_sql_column('message', 'varchar(500)', false))
    ->ensureColumn(new rex_sql_column('fingerprint', 'char(40)', false))
    ->ensureColumn(new rex_sql_column('is_new', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('recurring_of', 'int(11) unsigned', true)) // verweist auf den aufgeführten Befund, wenn dieser hier nur wiederkehrt
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', true)) // Sprache: je Sprache ein eigener Prüfstand; NULL = Altbestand (gehört zur Hauptsprache)
    ->ensureIndex(new rex_sql_index('idx_recurring_of', ['recurring_of']))
    ->ensureIndex(new rex_sql_index('idx_scan_id', ['scan_id']))
    ->ensureIndex(new rex_sql_index('idx_scan_url', ['scan_id', 'url']))
    ->ensureIndex(new rex_sql_index('idx_fingerprint', ['fingerprint']))
    ->ensureIndex(new rex_sql_index('idx_clang', ['clang_id']))
    ->ensure();

// Tabelle 6: bitv_test_pages (jede geprüfte Seite eines Laufs: Grundlage für die Sitemap)
$table = rex_sql_table::get(rex::getTable('bitv_test_pages'));
$table
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('scan_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('url', 'varchar(500)', false))
    ->ensureColumn(new rex_sql_column('article_id', 'int(11) unsigned', true))
    ->ensureColumn(new rex_sql_column('ok', 'tinyint(1)', false, '1'))
    ->ensureColumn(new rex_sql_column('errors', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('warnings', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('infos', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('checked_at', 'datetime', false))
    ->ensureColumn(new rex_sql_column('title', 'varchar(255)', true)) // Seitentitel: doppelte Titel auch bei wechselnder Seitenauswahl erkennen
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', false, '1')) // Sprache: das Fragezeichen gilt je Sprache
    ->ensureColumn(new rex_sql_column('evaluated', 'text', true)) // Prüfschritte, die diese Seite geprüft hat (JSON-Liste); NULL = unbekannt (Stand vor 0.61.1)
    ->ensureIndex(new rex_sql_index('idx_scan_id', ['scan_id']))
    ->ensureIndex(new rex_sql_index('idx_url_id', ['url', 'id']))
    ->ensureIndex(new rex_sql_index('idx_article_id', ['article_id']))
    ->ensure();

// Tabelle: manuelle Bewertung von Medien (PDF, Video, Audio, Dokumente)
rex_sql_table::get(rex::getTable('bitv_test_media'))
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('filename', 'varchar(255)', false))
    ->ensureColumn(new rex_sql_column('status', "enum('ok','partial','no')", true))
    ->ensureColumn(new rex_sql_column('note', 'text', true))
    ->ensureColumn(new rex_sql_column('checked_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('checked_by', 'varchar(255)', true))
    ->ensureIndex(new rex_sql_index('uniq_filename', ['filename'], rex_sql_index::UNIQUE))
    ->ensure();

// Tabelle: Ergebnisse der Browser-Prüfung (Sa11y), eine Zeile je Befund; „_checked“ markiert eine geprüfte Seite
rex_sql_table::get(rex::getTable('bitv_test_browser'))
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('url', 'varchar(500)', false))
    ->ensureColumn(new rex_sql_column('test', 'varchar(80)', false))
    ->ensureColumn(new rex_sql_column('severity', "enum('error','warning','info')", false, 'warning'))
    ->ensureColumn(new rex_sql_column('message', 'text', true))
    ->ensureColumn(new rex_sql_column('selector', 'varchar(500)', true))
    ->ensureColumn(new rex_sql_column('snippet', 'varchar(600)', true))
    ->ensureColumn(new rex_sql_column('checked_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('checked_by', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', true)) // Sprache: je Sprache ein eigener Prüfstand; NULL = Altbestand (gehört zur Hauptsprache)
    ->ensureIndex(new rex_sql_index('idx_url', ['url']))
    ->ensure();

// Tabelle: Verlauf der Bewertungen (wer hat wann welchen Prüfschritt wie geändert)
rex_sql_table::get(rex::getTable('bitv_test_history'))
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('test_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('catalog_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('rating_old', 'varchar(30)', true))
    ->ensureColumn(new rex_sql_column('rating_new', 'varchar(30)', true))
    ->ensureColumn(new rex_sql_column('note_changed', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('source', 'varchar(10)', false, 'manual'))
    ->ensureColumn(new rex_sql_column('user_login', 'varchar(255)', true))
    ->ensureColumn(new rex_sql_column('changed_at', 'datetime', true))
    ->ensureIndex(new rex_sql_index('idx_catalog', ['catalog_id']))
    ->ensure();

// Medienpool: Checkbox „dekorativ“ (Bild braucht keinen Alt-Text); wird vom Medien-Reiter ausgewertet
if (rex_addon::get('metainfo')->isAvailable()) {
    require_once rex_path::addon('metainfo', 'functions/function_metainfo.php');
    if (!rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('metainfo_field') . " WHERE name = 'med_decorative'")) {
        rex_metainfo_add_field('Dekoratives Bild (kein Alt-Text nötig)', 'med_decorative', 5, '', 5, '', '1:Ja, dekorativ');
    }
}

// Katalog, Standard-Prüflauf und Nachtrag der Chronik legt die neue Version beim ersten Aufruf selbst an (boot.php, Migration):
// Dieses Skript läuft beim Update im Kontext des alten AddOns und darf deshalb keine Klassen des AddOns laden (sonst „Cannot redeclare class“).

// Tabelle: bitv_test_snapshots (Verlauf: je Tag der letzte Stand von Erfüllungsgrad und Befunden, für den Prüfbericht)
rex_sql_table::get(rex::getTable('bitv_test_snapshots'))
    ->ensureColumn(new rex_sql_column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
    ->setPrimaryKey('id')
    ->ensureColumn(new rex_sql_column('taken_on', 'date', false))
    ->ensureColumn(new rex_sql_column('quota', 'int(11)', true))
    ->ensureColumn(new rex_sql_column('rated', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('applicable', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('errors', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('warnings', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('urls', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', false, '0')) // Sprache; 0 = Stand vor der Mehrsprachigkeit (die Migration in boot.php setzt die Hauptsprache)
    ->ensure();

// Eindeutig je Tag und Sprache: den alten Index (nur taken_on) ersetzen. rex_sql_table liest Indexe nicht zuverlässig um, daher direkt per SQL und nur bei Bedarf.
(static function (): void {
    $t = rex::getTable('bitv_test_snapshots');
    $names = array_column(rex_sql::factory()->getArray('SHOW INDEX FROM ' . $t), 'Key_name');
    if (!in_array('uniq_taken_clang', $names, true)) {
        rex_sql::factory()->setQuery('ALTER TABLE ' . $t . ' ADD UNIQUE INDEX uniq_taken_clang (taken_on, clang_id)');
    }
    if (in_array('uniq_taken_on', $names, true)) {
        rex_sql::factory()->setQuery('ALTER TABLE ' . $t . ' DROP INDEX uniq_taken_on');
    }
})();

// Chronik (wird sonst erst von BitvEvents angelegt): Sprache nachrüsten, sofern die Tabelle schon existiert
if (rex_sql_table::get(rex::getTable('bitv_test_events'))->exists()) {
    rex_sql_table::get(rex::getTable('bitv_test_events'))
        ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', true))
        ->ensure();
}

// Tabelle: letzter Stand der Einzelprüfung je Artikel (vorher je Artikel ein Eintrag in rex_config, der bei jeder Anfrage geladen wurde)
rex_sql_table::get(rex::getTable('bitv_test_rescan'))
    ->ensureColumn(new rex_sql_column('article_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(11) unsigned', false))
    ->ensureColumn(new rex_sql_column('errors', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('warnings', 'int(11)', false, '0'))
    ->ensureColumn(new rex_sql_column('checked_at', 'datetime', false))
    ->setPrimaryKey(['article_id', 'clang_id'])
    ->ensure();

// Bestehende Zwischenstände aus rex_config übernehmen und dort entfernen
foreach (rex_sql::factory()->getArray('SELECT `key`, `value` FROM ' . rex::getTable('config') . " WHERE namespace = 'bitv_test' AND `key` LIKE 'rescan\\_%'") as $row) {
    if (preg_match('~^rescan_(\d+)_(\d+)$~', (string) $row['key'], $m)) {
        $d = json_decode((string) json_decode((string) $row['value'], true), true);
        if (is_array($d)) {
            rex_sql::factory()->setQuery(
                'INSERT INTO ' . rex::getTable('bitv_test_rescan') . ' (article_id, clang_id, errors, warnings, checked_at) VALUES (:a, :c, :e, :w, :t) ON DUPLICATE KEY UPDATE errors = VALUES(errors), warnings = VALUES(warnings), checked_at = VALUES(checked_at)',
                ['a' => (int) $m[1], 'c' => (int) $m[2], 'e' => (int) ($d['errors'] ?? 0), 'w' => (int) ($d['warnings'] ?? 0), 't' => date('Y-m-d H:i:s', (int) ($d['ts'] ?? time()))],
            );
        }
    }
    rex_config::remove('bitv_test', (string) $row['key']);
}
