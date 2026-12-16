<?php

/**
 * BITV-Test: Sicherung und Übernahme der Bewertungen als JSON (Prüfung auf DEV, Übernahme auf LIVE; Sicherung vor Neuinstallation).
 *
 * Enthalten: Bewertungen der Prüfschritte (mit Bearbeiter, Datum, Quelle, Notiz), Verlauf, Medienbewertungen, Erklärung und Einstellungen.
 * Prüfschritte werden über ihre Nummer (bitv_number) zugeordnet, nicht über Datenbank-IDs. Befunde und Läufe gehören nicht dazu (sie lassen sich neu erzeugen).
 */
namespace FriendsOfRedaxo\BitvTest;

use InvalidArgumentException;
use rex;
use rex_addon;
use rex_clang;
use rex_config;
use rex_sql;

final class BitvExport
{
    public const FORMAT = 'bitv_test_export';
    public const VERSION = 2; // 2: mit Sprache (clang, clang_code, languages); Dateien der Version 1 gelten für die Hauptsprache
    public const MAX_BYTES = 5242880; // 5 MB

    /**
     * Sicherung einer Sprache (ohne Angabe: BitvService::clang()). Medien, Einstellungen und Erklärung gelten für die ganze Website.
     *
     * @return array<string,mixed>
     */
    public static function export(?int $clang = null): array
    {
        $clang ??= BitvService::clang();
        if (!rex_clang::exists($clang)) {
            $clang = BitvService::mainClang();
        }
        $sql = rex_sql::factory();
        $users = [];
        foreach ($sql->getArray('SELECT id, login FROM ' . rex::getTable('user')) as $u) {
            $users[(int) $u['id']] = (string) $u['login'];
        }
        $catalog = [];
        foreach ($sql->getArray('SELECT id, bitv_number FROM ' . rex::getTable('bitv_test_catalog')) as $c) {
            $catalog[(int) $c['id']] = (string) $c['bitv_number'];
        }
        $runId = BitvService::runId($clang);

        $results = [];
        foreach ($sql->getArray('SELECT * FROM ' . rex::getTable('bitv_test_results') . ' WHERE test_id = :t', ['t' => $runId]) as $r) {
            if (!isset($catalog[(int) $r['catalog_id']])) {
                continue;
            }
            $results[] = [
                'step' => $catalog[(int) $r['catalog_id']], 'rating' => $r['rating'], 'status' => $r['status'], 'notes' => $r['notes'],
                'source' => $r['source'], 'reviewer' => $users[(int) $r['reviewer_id']] ?? null, 'review_date' => $r['review_date'],
            ];
        }
        $history = [];
        foreach ($sql->getArray('SELECT * FROM ' . rex::getTable('bitv_test_history') . ' WHERE test_id = :t ORDER BY id', ['t' => $runId]) as $h) {
            if (!isset($catalog[(int) $h['catalog_id']])) {
                continue;
            }
            $history[] = [
                'step' => $catalog[(int) $h['catalog_id']], 'old' => $h['rating_old'], 'new' => $h['rating_new'], 'note_changed' => (int) $h['note_changed'],
                'source' => $h['source'], 'user' => $h['user_login'], 'changed_at' => $h['changed_at'],
            ];
        }
        $media = [];
        foreach ($sql->getArray('SELECT filename, status, note, checked_at, checked_by FROM ' . rex::getTable('bitv_test_media')) as $m) {
            $media[] = $m;
        }
        $config = [];
        foreach ($sql->getArray('SELECT `key`, `value` FROM ' . rex::getTable('config') . ' WHERE namespace = :n', ['n' => BitvSettings::NS]) as $c) {
            $key = (string) $c['key'];
            if (str_starts_with($key, 'decl_') || array_key_exists($key, BitvSettings::defaults())) {
                $config[$key] = json_decode((string) $c['value'], true);
            }
        }
        unset($config['cron_id']); // gehört zur Datenbank dieser Website

        $languages = [];
        foreach (rex_clang::getAll() as $cl) {
            $languages[] = ['id' => (int) $cl->getId(), 'code' => (string) $cl->getCode(), 'name' => (string) $cl->getName()];
        }
        // Einsprachig bleibt die Datei im Format der Version 1 (ohne Sprachangaben): sie lässt sich auch in ältere Stände des AddOns einspielen
        $multi = BitvService::isMultilingual();
        return [
            'format' => self::FORMAT, 'version' => $multi ? self::VERSION : 1, 'addon_version' => (string) rex_addon::get('bitv_test')->getVersion(),
            'exported_at' => date('c'), 'site' => rex::getServerName(),
        ] + ($multi ? ['clang' => $clang, 'clang_code' => (string) rex_clang::get($clang)?->getCode(), 'languages' => $languages] : []) + [
            'results' => $results, 'history' => $history, 'media' => $media, 'config' => $config,
        ];
    }

    /** Zielsprache einer Sicherung: Sprachkürzel, sonst Nummer; bei Dateien ohne Sprache die Hauptsprache. @param array<string,mixed> $data */
    public static function targetClang(array $data): int
    {
        $target = BitvService::mainClang();
        $code = strtolower((string) ($data['clang_code'] ?? ''));
        foreach (rex_clang::getAll() as $cl) {
            if ('' !== $code && strtolower((string) $cl->getCode()) === $code) {
                return (int) $cl->getId();
            }
        }
        if ('' === $code && isset($data['clang']) && rex_clang::exists((int) $data['clang'])) {
            $target = (int) $data['clang'];
        }
        return $target;
    }

    /**
     * Übernimmt eine Sicherung. Bewertungen und Verlauf der Sicherung ersetzen die der Zielsprache (andere Sprachen bleiben unberührt);
     * Medienbewertungen nur beim Import in die Hauptsprache (sie gelten sprachübergreifend); Einstellungen und Erklärung nur, wenn $withConfig.
     * Zielsprache: $clang; ohne Angabe die Sprache der Sicherung (Sprachkürzel, sonst Nummer), bei Dateien ohne Sprache die Hauptsprache.
     *
     * @param array<string,mixed> $data
     * @return array<string,int> Anzahl je Bereich
     * @throws InvalidArgumentException bei ungültigem Format
     */
    public static function import(array $data, bool $withConfig = true, ?int $clang = null): array
    {
        if (self::FORMAT !== ($data['format'] ?? null) || (int) ($data['version'] ?? 0) > self::VERSION) {
            throw new InvalidArgumentException('Das ist keine gültige Sicherung des BITV-Tests (Format oder Version unbekannt).');
        }
        $target = $clang ?? self::targetClang($data);
        if (!rex_clang::exists($target)) {
            throw new InvalidArgumentException('Die Zielsprache gibt es auf dieser Website nicht.');
        }
        if (!in_array($target, BitvService::allowedClangs(), true)) {
            throw new InvalidArgumentException('Für die Zielsprache fehlt die Berechtigung.');
        }
        BitvService::ensureCatalog();
        $sql = rex_sql::factory();
        $catalog = [];
        foreach ($sql->getArray('SELECT id, bitv_number FROM ' . rex::getTable('bitv_test_catalog')) as $c) {
            $catalog[(string) $c['bitv_number']] = (int) $c['id'];
        }
        $users = [];
        foreach ($sql->getArray('SELECT id, login FROM ' . rex::getTable('user')) as $u) {
            $users[(string) $u['login']] = (int) $u['id'];
        }
        $fallbackUser = rex::getUser() ? (int) rex::getUser()->getId() : 0;
        $runId = BitvService::runId($target);
        $n = ['results' => 0, 'history' => 0, 'media' => 0, 'config' => 0, 'skipped' => 0];
        $dt = static fn ($v): ?string => is_string($v) && preg_match('~^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}~', $v) ? str_replace('T', ' ', substr($v, 0, 19)) : null;

        // 1. Alles prüfen und sammeln, noch nichts verändern
        $resRows = [];
        foreach ((array) ($data['results'] ?? []) as $r) {
            $step = (string) ($r['step'] ?? '');
            $rating = (string) ($r['rating'] ?? '');
            if (!isset($catalog[$step]) || !isset(BitvService::RATINGS[$rating])) {
                ++$n['skipped'];
                continue;
            }
            $resRows[] = [
                'test_id' => $runId, 'catalog_id' => $catalog[$step], 'rating' => $rating, 'status' => 'completed', 'findings' => '',
                'notes' => (string) ($r['notes'] ?? ''), 'source' => 'auto' === ($r['source'] ?? '') ? 'auto' : 'manual',
                'reviewer_id' => $users[(string) ($r['reviewer'] ?? '')] ?? $fallbackUser,
                'review_date' => $dt($r['review_date'] ?? null) ?? rex_sql::datetime(),
            ];
        }
        $histRows = [];
        foreach ((array) ($data['history'] ?? []) as $h) {
            $step = (string) ($h['step'] ?? '');
            if (!isset($catalog[$step])) {
                continue;
            }
            $histRows[] = [
                'test_id' => $runId, 'catalog_id' => $catalog[$step],
                'rating_old' => isset(BitvService::RATINGS[(string) ($h['old'] ?? '')]) ? (string) $h['old'] : null,
                'rating_new' => isset(BitvService::RATINGS[(string) ($h['new'] ?? '')]) ? (string) $h['new'] : null,
                'note_changed' => (int) !empty($h['note_changed']), 'source' => 'auto' === ($h['source'] ?? '') ? 'auto' : 'manual',
                'user_login' => isset($h['user']) ? (string) $h['user'] : null, 'changed_at' => $dt($h['changed_at'] ?? null) ?? rex_sql::datetime(),
            ];
        }
        $mediaRows = null;
        if (array_key_exists('media', $data) && $target === BitvService::mainClang()) {
            $mediaRows = [];
            foreach ((array) $data['media'] as $m) {
                $file = trim((string) ($m['filename'] ?? ''));
                if ('' === $file || !isset(BitvMedia::STATUS[(string) ($m['status'] ?? '')])) {
                    continue;
                }
                $mediaRows[] = [
                    'filename' => $file, 'status' => (string) $m['status'], 'note' => (string) ($m['note'] ?? ''),
                    'checked_at' => $dt($m['checked_at'] ?? null) ?? rex_sql::datetime(), 'checked_by' => isset($m['checked_by']) ? (string) $m['checked_by'] : null,
                ];
            }
        }
        $cfgRows = [];
        if ($withConfig) {
            $allowed = BitvSettings::defaults();
            foreach ((array) ($data['config'] ?? []) as $key => $value) {
                $key = (string) $key;
                if (preg_match('~_(\d+)$~', $key, $km) && (str_starts_with($key, 'decl_') || str_starts_with($key, 'media_alt_field_')) && !in_array((int) $km[1], BitvService::allowedClangs(), true)) {
                    continue; // Einstellungen einer Sprache ohne Berechtigung nicht überschreiben
                }
                if (is_string($value) && strlen($value) > 20000) {
                    continue;
                }
                if ('cron_id' === $key || !(str_starts_with($key, 'decl_') || array_key_exists($key, $allowed)) || !(is_scalar($value) || null === $value)) {
                    continue;
                }
                // gleiche Grenzen wie im Einstellungsformular
                if ('max_urls' === $key) {
                    $value = max(1, min(2000, (int) $value));
                } elseif ('timeout' === $key) {
                    $value = max(3, min(60, (int) $value));
                } elseif ('profile' === $key && !isset(BitvSettings::PROFILES[(string) $value])) {
                    continue;
                }
                $cfgRows[$key] = $value;
            }
        }
        if ([] === $resRows) {
            throw new InvalidArgumentException('Die Sicherung enthält keine gültigen Bewertungen. Es wurde nichts verändert.');
        }

        // 2. In einer Transaktion ersetzen: bei einem Fehler bleibt der alte Stand vollständig erhalten
        $sql->transactional(static function () use ($runId, $resRows, $histRows, $mediaRows): void {
            $del = rex_sql::factory();
            $del->setQuery('DELETE FROM ' . rex::getTable('bitv_test_results') . ' WHERE test_id = :t', ['t' => $runId]);
            $del->setQuery('DELETE FROM ' . rex::getTable('bitv_test_history') . ' WHERE test_id = :t', ['t' => $runId]);
            if (null !== $mediaRows) {
                $del->setQuery('DELETE FROM ' . rex::getTable('bitv_test_media'));
            }
            foreach ([['bitv_test_results', $resRows], ['bitv_test_history', $histRows], ['bitv_test_media', $mediaRows ?? []]] as [$table, $rows]) {
                foreach ($rows as $row) {
                    $ins = rex_sql::factory();
                    $ins->setTable(rex::getTable($table));
                    foreach ($row as $col => $val) {
                        $ins->setValue($col, $val);
                    }
                    $ins->insert();
                }
            }
        });
        $n['results'] = count($resRows);
        $n['history'] = count($histRows);
        $n['media'] = count($mediaRows ?? []);
        foreach ($cfgRows as $key => $value) {
            rex_config::set(BitvSettings::NS, $key, $value);
            ++$n['config'];
        }
        BitvService::flushCache();
        BitvService::withClang($target, static fn () => BitvService::snapshot());
        return $n;
    }
}
