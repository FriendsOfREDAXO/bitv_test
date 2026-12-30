<?php

namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Core;
use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Table;

/**
 * Tabellen des AddOns. `ensure()` läuft bei jedem `console migrate` und ist beliebig oft wiederholbar.
 *
 * @internal
 */
final class Schema
{
    public const array TABLES = [
        Core::TABLE_PREFIX . 'bitv_test_catalog',
        Core::TABLE_PREFIX . 'bitv_test_results',
        Core::TABLE_PREFIX . 'bitv_test_runs',
        Core::TABLE_PREFIX . 'bitv_test_scans',
        Core::TABLE_PREFIX . 'bitv_test_findings',
        Core::TABLE_PREFIX . 'bitv_test_pages',
        Core::TABLE_PREFIX . 'bitv_test_media',
        Core::TABLE_PREFIX . 'bitv_test_browser',
        Core::TABLE_PREFIX . 'bitv_test_history',
        Core::TABLE_PREFIX . 'bitv_test_snapshots',
        Core::TABLE_PREFIX . 'bitv_test_rescan',
        Core::TABLE_PREFIX . 'bitv_test_events',
    ];

    public static function ensure(): void
    {
        Table::get(Core::TABLE_PREFIX . 'bitv_test_catalog')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('bitv_number', 'varchar(50)', false))
            ->ensureColumn(new Column('wcag_reference', 'varchar(50)', true))
            ->ensureColumn(new Column('wcag_level', "enum('A','AA','AAA')", false, 'A'))
            ->ensureColumn(new Column('principle', "enum('1_perceivable','2_operable','3_understandable','4_robust','5_general','6_duties')", false))
            ->ensureColumn(new Column('title', 'varchar(255)', false))
            ->ensureColumn(new Column('goal', 'longtext', true))
            ->ensureColumn(new Column('instructions', 'longtext', true))
            ->ensureColumn(new Column('test_type', "enum('manual','semi_automatic','sa11y_related')", false, 'manual'))
            ->ensureColumn(new Column('declaration_text', 'text', true))
            ->ensureColumn(new Column('created_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
            ->ensureColumn(new Column('updated_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
            ->ensureIndex(new Index('idx_principle', ['principle']))
            ->ensureIndex(new Index('idx_wcag_level', ['wcag_level']))
            ->ensureIndex(new Index('idx_bitv_number', ['bitv_number'], Index::UNIQUE))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_results')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('test_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('catalog_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('rating', "enum('passed','mostly_passed','partially_passed','mostly_failed','failed','not_applicable')", false, 'not_applicable'))
            ->ensureColumn(new Column('status', "enum('open','in_progress','completed')", false, 'open'))
            ->ensureColumn(new Column('findings', 'longtext', true))
            ->ensureColumn(new Column('notes', 'longtext', true))
            ->ensureColumn(new Column('source', 'varchar(10)', false, 'manual'))
            ->ensureColumn(new Column('reviewer_id', 'int(11) unsigned', true))
            ->ensureColumn(new Column('review_date', 'datetime', true))
            ->ensureColumn(new Column('created_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
            ->ensureColumn(new Column('updated_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
            ->ensureIndex(new Index('idx_test_id', ['test_id']))
            ->ensureIndex(new Index('idx_catalog_id', ['catalog_id']))
            ->ensureIndex(new Index('idx_status', ['status']))
            ->ensureIndex(new Index('idx_rating', ['rating']))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_runs')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('name', 'varchar(255)', false))
            ->ensureColumn(new Column('description', 'longtext', true))
            ->ensureColumn(new Column('status', "enum('draft','in_progress','completed','archived')", false, 'draft'))
            ->ensureColumn(new Column('wcag_level', "enum('A','AA','AAA')", false, 'AA'))
            ->ensureColumn(new Column('include_wcag22', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('scope', 'longtext', true))
            ->ensureColumn(new Column('tester_id', 'int(11) unsigned', true))
            ->ensureColumn(new Column('started_at', 'datetime', true))
            ->ensureColumn(new Column('completed_at', 'datetime', true))
            ->ensureColumn(new Column('created_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
            ->ensureColumn(new Column('updated_at', 'timestamp', false, 'CURRENT_TIMESTAMP'))
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', true))
            ->ensureIndex(new Index('idx_status', ['status']))
            ->ensureIndex(new Index('idx_created_at', ['created_at']))
            ->ensureIndex(new Index('uniq_clang', ['clang_id'], Index::UNIQUE))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_scans')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('started_at', 'datetime', false))
            ->ensureColumn(new Column('finished_at', 'datetime', true))
            ->ensureColumn(new Column('status', "enum('running','done','partial','failed')", false, 'running'))
            ->ensureColumn(new Column('trigger_by', 'varchar(20)', false, 'manual'))
            ->ensureColumn(new Column('urls_total', 'int(11)', false, '0'))
            ->ensureColumn(new Column('urls_done', 'int(11)', false, '0'))
            ->ensureColumn(new Column('findings_total', 'int(11)', false, '0'))
            ->ensureColumn(new Column('findings_new', 'int(11)', false, '0'))
            ->ensureColumn(new Column('note', 'text', true))
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', true))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_findings')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('scan_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('url', 'varchar(500)', false))
            ->ensureColumn(new Column('article_id', 'int(11) unsigned', true))
            ->ensureColumn(new Column('rule', 'varchar(60)', false))
            ->ensureColumn(new Column('step_number', 'varchar(50)', true))
            ->ensureColumn(new Column('severity', "enum('error','warning','info')", false, 'error'))
            ->ensureColumn(new Column('selector', 'varchar(500)', true))
            ->ensureColumn(new Column('snippet', 'text', true))
            ->ensureColumn(new Column('message', 'varchar(500)', false))
            ->ensureColumn(new Column('fingerprint', 'char(40)', false))
            ->ensureColumn(new Column('is_new', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('recurring_of', 'int(11) unsigned', true)) // verweist auf den aufgeführten Befund, wenn dieser hier nur wiederkehrt
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', true))
            ->ensureIndex(new Index('idx_recurring_of', ['recurring_of']))
            ->ensureIndex(new Index('idx_scan_id', ['scan_id']))
            ->ensureIndex(new Index('idx_scan_url', ['scan_id', 'url']))
            ->ensureIndex(new Index('idx_fingerprint', ['fingerprint']))
            ->ensureIndex(new Index('idx_clang', ['clang_id']))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_pages')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('scan_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('url', 'varchar(500)', false))
            ->ensureColumn(new Column('article_id', 'int(11) unsigned', true))
            ->ensureColumn(new Column('ok', 'tinyint(1)', false, '1'))
            ->ensureColumn(new Column('errors', 'int(11)', false, '0'))
            ->ensureColumn(new Column('warnings', 'int(11)', false, '0'))
            ->ensureColumn(new Column('infos', 'int(11)', false, '0'))
            ->ensureColumn(new Column('checked_at', 'datetime', false))
            ->ensureColumn(new Column('title', 'varchar(255)', true)) // Seitentitel: doppelte Titel auch bei wechselnder Seitenauswahl erkennen
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', false, '1')) // Sprache: das Fragezeichen gilt je Sprache
            ->ensureColumn(new Column('evaluated', 'text', true)) // Prüfschritte, die diese Seite geprüft hat (JSON-Liste); NULL = unbekannt (Stand vor 0.61.1)
            ->ensureIndex(new Index('idx_scan_id', ['scan_id']))
            ->ensureIndex(new Index('idx_url_id', ['url', 'id']))
            ->ensureIndex(new Index('idx_article_id', ['article_id']))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_media')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('filename', 'varchar(255)', false))
            ->ensureColumn(new Column('status', "enum('ok','partial','no')", true))
            ->ensureColumn(new Column('note', 'text', true))
            ->ensureColumn(new Column('checked_at', 'datetime', true))
            ->ensureColumn(new Column('checked_by', 'varchar(255)', true))
            ->ensureIndex(new Index('uniq_filename', ['filename'], Index::UNIQUE))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_browser')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('url', 'varchar(500)', false))
            ->ensureColumn(new Column('test', 'varchar(80)', false))
            ->ensureColumn(new Column('severity', "enum('error','warning','info')", false, 'warning'))
            ->ensureColumn(new Column('message', 'text', true))
            ->ensureColumn(new Column('selector', 'varchar(500)', true))
            ->ensureColumn(new Column('snippet', 'varchar(600)', true))
            ->ensureColumn(new Column('checked_at', 'datetime', true))
            ->ensureColumn(new Column('checked_by', 'varchar(255)', true))
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', true))
            ->ensureIndex(new Index('idx_url', ['url']))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_history')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('test_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('catalog_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('rating_old', 'varchar(30)', true))
            ->ensureColumn(new Column('rating_new', 'varchar(30)', true))
            ->ensureColumn(new Column('note_changed', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('source', 'varchar(10)', false, 'manual'))
            ->ensureColumn(new Column('user_login', 'varchar(255)', true))
            ->ensureColumn(new Column('changed_at', 'datetime', true))
            ->ensureIndex(new Index('idx_catalog', ['catalog_id']))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_snapshots')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('taken_on', 'date', false))
            ->ensureColumn(new Column('quota', 'int(11)', true))
            ->ensureColumn(new Column('rated', 'int(11)', false, '0'))
            ->ensureColumn(new Column('applicable', 'int(11)', false, '0'))
            ->ensureColumn(new Column('errors', 'int(11)', false, '0'))
            ->ensureColumn(new Column('warnings', 'int(11)', false, '0'))
            ->ensureColumn(new Column('urls', 'int(11)', false, '0'))
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', false, '0')) // Sprache; 0 = Stand vor der Mehrsprachigkeit (Version 1.x hat dort die Hauptsprache eingetragen)
            ->ensureIndex(new Index('uniq_taken_clang', ['taken_on', 'clang_id'], Index::UNIQUE))
            ->ensure();

        Table::get(Core::TABLE_PREFIX . 'bitv_test_rescan')
            ->ensureColumn(new Column('article_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', false))
            ->ensureColumn(new Column('errors', 'int(11)', false, '0'))
            ->ensureColumn(new Column('warnings', 'int(11)', false, '0'))
            ->ensureColumn(new Column('checked_at', 'datetime', false))
            ->setPrimaryKey(['article_id', 'clang_id'])
            ->ensure();

        BitvEvents::createTable();
    }
}
