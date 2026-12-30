<?php

/**
 * BITV-Test: Sicherung und Übernahme der Bewertungen als JSON (Prüfung auf DEV, Übernahme auf LIVE; Sicherung vor Neuinstallation).
 *
 * Enthalten: Bewertungen der Prüfschritte (mit Bearbeiter, Datum, Quelle, Notiz), Verlauf, Medienbewertungen, Erklärung und Einstellungen.
 * Prüfschritte werden über ihre Nummer (bitv_number) zugeordnet, nicht über Datenbank-IDs. Befunde und Läufe gehören nicht dazu (sie lassen sich neu erzeugen).
 */
namespace FriendsOfRedaxo\BitvTest;

use InvalidArgumentException;
use Redaxo\Core\Config;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Language\Language;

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
        if (!Language::exists($clang)) {
            $clang = BitvService::mainClang();
        }
        $sql = Sql::factory();
        $users = [];
        foreach ($sql->getArray('SELECT id, login FROM ' . Core::TABLE_PREFIX . 'user') as $u) {
            $users[(int) $u['id']] = (string) $u['login'];
        }
        $catalog = [];
        foreach ($sql->getArray('SELECT id, bitv_number FROM ' . Core::TABLE_PREFIX . 'bitv_test_catalog') as $c) {
            $catalog[(int) $c['id']] = (string) $c['bitv_number'];
        }
        $runId = BitvService::runId($clang);

        $results = [];
        foreach ($sql->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_results' . ' WHERE test_id = :t', ['t' => $runId]) as $r) {
            if (!isset($catalog[(int) $r['catalog_id']])) {
                continue;
            }
            $results[] = [
                'step' => $catalog[(int) $r['catalog_id']], 'rating' => $r['rating'], 'status' => $r['status'], 'notes' => $r['notes'],
                'source' => $r['source'], 'reviewer' => $users[(int) $r['reviewer_id']] ?? null, 'review_date' => $r['review_date'],
            ];
        }
        $history = [];
        foreach ($sql->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_history' . ' WHERE test_id = :t ORDER BY id', ['t' => $runId]) as $h) {
            if (!isset($catalog[(int) $h['catalog_id']])) {
                continue;
            }
            $history[] = [
                'step' => $catalog[(int) $h['catalog_id']], 'old' => $h['rating_old'], 'new' => $h['rating_new'], 'note_changed' => (int) $h['note_changed'],
                'source' => $h['source'], 'user' => $h['user_login'], 'changed_at' => $h['changed_at'],
            ];
        }
        $media = [];
        foreach ($sql->getArray('SELECT filename, status, note, checked_at, checked_by FROM ' . Core::TABLE_PREFIX . 'bitv_test_media') as $m) {
            $media[] = $m;
        }
        $config = [];
        foreach ($sql->getArray('SELECT `key`, `value` FROM ' . Core::TABLE_PREFIX . 'config' . ' WHERE namespace = :n', ['n' => BitvSettings::NS]) as $c) {
            $key = (string) $c['key'];
            if (str_starts_with($key, 'decl_') || array_key_exists($key, BitvSettings::defaults())) {
                $config[$key] = json_decode((string) $c['value'], true);
            }
        }
        unset($config['cron_active'], $config['cron_since']); // die Automatik wird je Website eingeschaltet

        $languages = [];
        foreach (Language::getAll() as $cl) {
            $languages[] = ['id' => (int) $cl->id, 'code' => (string) $cl->code, 'name' => (string) $cl->name];
        }
        // Einsprachig bleibt die Datei im Format der Version 1 (ohne Sprachangaben): sie lässt sich auch in ältere Stände des AddOns einspielen
        $multi = BitvService::isMultilingual();
        return [
            'format' => self::FORMAT, 'version' => $multi ? self::VERSION : 1, 'addon_version' => BitvTestAddon::instance()->getVersion(),
            'exported_at' => date('c'), 'site' => BitvTools::siteName(),
        ] + ($multi ? ['clang' => $clang, 'clang_code' => (string) Language::get($clang)?->code, 'languages' => $languages] : []) + [
            'results' => $results, 'history' => $history, 'media' => $media, 'config' => $config,
        ];
    }

    /** Zielsprache einer Sicherung: Sprachkürzel, sonst Nummer; bei Dateien ohne Sprache die Hauptsprache. @param array<string,mixed> $data */
    public static function targetClang(array $data): int
    {
        $target = BitvService::mainClang();
        $code = strtolower((string) ($data['clang_code'] ?? ''));
        foreach (Language::getAll() as $cl) {
            if ('' !== $code && strtolower((string) $cl->code) === $code) {
                return (int) $cl->id;
            }
        }
        if ('' === $code && isset($data['clang']) && Language::exists((int) $data['clang'])) {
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
        if (!Language::exists($target)) {
            throw new InvalidArgumentException('Die Zielsprache gibt es auf dieser Website nicht.');
        }
        if (!in_array($target, BitvService::allowedClangs(), true)) {
            throw new InvalidArgumentException('Für die Zielsprache fehlt die Berechtigung.');
        }
        BitvService::ensureCatalog();
        $sql = Sql::factory();
        $catalog = [];
        foreach ($sql->getArray('SELECT id, bitv_number FROM ' . Core::TABLE_PREFIX . 'bitv_test_catalog') as $c) {
            $catalog[(string) $c['bitv_number']] = (int) $c['id'];
        }
        $users = [];
        foreach ($sql->getArray('SELECT id, login FROM ' . Core::TABLE_PREFIX . 'user') as $u) {
            $users[(string) $u['login']] = (int) $u['id'];
        }
        $fallbackUser = Core::getUser() ? (int) Core::getUser()->id : 0;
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
                'review_date' => $dt($r['review_date'] ?? null) ?? Sql::datetime(),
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
                'user_login' => isset($h['user']) ? (string) $h['user'] : null, 'changed_at' => $dt($h['changed_at'] ?? null) ?? Sql::datetime(),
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
                    'checked_at' => $dt($m['checked_at'] ?? null) ?? Sql::datetime(), 'checked_by' => isset($m['checked_by']) ? (string) $m['checked_by'] : null,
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
                if ('cron_active' === $key || 'cron_since' === $key || !(str_starts_with($key, 'decl_') || array_key_exists($key, $allowed)) || !(is_scalar($value) || null === $value)) {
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
            $del = Sql::factory();
            $del->setQuery('DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_results' . ' WHERE test_id = :t', ['t' => $runId]);
            $del->setQuery('DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_history' . ' WHERE test_id = :t', ['t' => $runId]);
            if (null !== $mediaRows) {
                $del->setQuery('DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_media');
            }
            foreach ([['bitv_test_results', $resRows], ['bitv_test_history', $histRows], ['bitv_test_media', $mediaRows ?? []]] as [$table, $rows]) {
                foreach ($rows as $row) {
                    $ins = Sql::factory();
                    $ins->setTable(Core::TABLE_PREFIX . $table);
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
            Config::set(BitvSettings::NS, $key, $value);
            ++$n['config'];
        }
        BitvService::flushCache();
        BitvService::withClang($target, static fn () => BitvService::snapshot());
        return $n;
    }
}
