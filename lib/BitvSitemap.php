<?php

/** Sitemap: kompletter Seitenbaum der Struktur mit Prüfstand je Seite (Fehler, Hinweise, nicht geprüft, ausgeschlossen, offline). */
namespace FriendsOfRedaxo\BitvTest;

use rex;
use rex_article;
use rex_category;
use rex_config;
use rex_csrf_token;
use rex_sql;
use rex_url;
use rex_yform_manager_table;

final class BitvSitemap
{
    /**
     * @return list<array<string,mixed>> Zeilen in Baumreihenfolge; depth = Einrückung, state = bad|warn|ok|none|excluded|offline
     */
    public static function rows(?int $clang = null): array
    {
        $clang ??= BitvService::clang();
        $multi = BitvService::isMultilingual();
        $main = BitvService::mainClang();
        $included = [];
        $includedUrls = [];
        foreach (BitvScanner::collectUrls() as $u) {
            if ($multi && isset($u['clang']) && (int) $u['clang'] !== $clang) {
                continue; // Adresse einer anderen Sprache (Artikel-IDs gelten in allen Sprachen)
            }
            $includedUrls[$u['url']] = true;
            if ($u['article_id']) {
                $included[(int) $u['article_id']] = $u['url'];
            }
        }

        // Dynamische Seiten (URL-AddOn, z. B. YForm-Datensätze): je Artikel, auf dem das URL-Profil liegt
        $dynamic = [];
        if (class_exists('Url\\Url')) {
            foreach (rex_sql::factory()->getArray('SELECT article_id, profile_id, data_id, url, seo FROM ' . rex::getTable('url_generator_url') . ' WHERE is_user_path = 0 AND is_structure = 0 AND clang_id = :c ORDER BY article_id, id', ['c' => $clang]) as $r) {
                $url = str_starts_with((string) $r['url'], '//') ? 'https:' . $r['url'] : (string) $r['url'];
                $seo = json_decode((string) $r['seo'], true);
                $title = is_array($seo) && '' !== trim((string) ($seo['title'] ?? '')) ? trim((string) $seo['title']) : trim((string) parse_url($url, PHP_URL_PATH), '/');
                $edit = '';
                $profile = \Url\Profile::get((int) $r['profile_id']);
                if ($profile && '' !== (string) $profile->getTableName()) {
                    $table = class_exists('rex_yform_manager_table') ? rex_yform_manager_table::get($profile->getTableName()) : null;
                    // YForm verlangt für „Datensatz bearbeiten“ ein CSRF-Token in der Adresse (Schlüssel je Tabelle)
                    $token = $table ? rex_csrf_token::factory($table->getCSRFKey())->getUrlParams() : [];
                    $edit = rex_url::backendPage('yform/manager/data_edit', ['table_name' => $profile->getTableName(), 'data_id' => (int) $r['data_id'], 'func' => 'edit'] + $token, false);
                }
                $dynamic[(int) $r['article_id']][] = ['url' => $url, 'name' => $title, 'edit' => $edit];
            }
        }
        // Neuester Stand je Adresse (Gesamtlauf oder Einzelprüfung)
        $findingsByUrl = [];
        foreach (rex_sql::factory()->getArray('SELECT f.url, f.severity, f.rule, f.step_number, f.selector, f.message FROM ' . rex::getTable('bitv_test_findings') . ' f JOIN (SELECT url, MAX(id) mid FROM ' . rex::getTable('bitv_test_pages') . ' GROUP BY url) m ON 1 JOIN ' . rex::getTable('bitv_test_pages') . " p ON p.id = m.mid AND p.url = f.url AND p.scan_id = f.scan_id WHERE f.severity IN ('error','warning')" . ($multi ? ' AND (f.clang_id = :c OR (f.clang_id IS NULL AND :c = :m))' : '') . " ORDER BY (f.severity = 'error') DESC, f.id", $multi ? ['c' => $clang, 'm' => $main] : []) as $f) {
            if (count($findingsByUrl[$f['url']] ?? []) < 30) {
                $findingsByUrl[$f['url']][] = ['severity' => $f['severity'], 'title' => BitvScanner::RULES[$f['rule']][0] ?? $f['rule'], 'fix' => BitvScanner::RULES[$f['rule']][1] ?? '', 'step' => $f['step_number'], 'selector' => $f['selector'], 'message' => $f['message']];
            }
        }
        $byUrl = [];
        foreach (rex_sql::factory()->getArray('SELECT p.url, p.ok, p.errors, p.warnings, p.checked_at checked_raw FROM ' . rex::getTable('bitv_test_pages') . ' p JOIN (SELECT url, MAX(id) mid FROM ' . rex::getTable('bitv_test_pages') . ' GROUP BY url) m ON m.mid = p.id') as $r) {
            $byUrl[$r['url']] = ['ok' => (bool) $r['ok'], 'errors' => (int) $r['errors'], 'warnings' => (int) $r['warnings'], 'ts' => (int) strtotime((string) $r['checked_raw'])];
        }
        $lastId = BitvService::lastScanId($clang);
        $last = $lastId ? (rex_sql::factory()->getArray('SELECT id, started_at FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $lastId])[0] ?? null) : null;
        $scanTs = $last ? (int) strtotime((string) $last['started_at']) : 0;

        // Stand aus dem letzten Gesamtlauf: Seitenzeilen, ersatzweise Befunde
        $fromScan = [];
        if ($last) {
            foreach (rex_sql::factory()->getArray('SELECT article_id, ok, errors, warnings, checked_at checked_raw FROM ' . rex::getTable('bitv_test_pages') . ' WHERE scan_id = :s AND article_id IS NOT NULL' . ($multi ? ' AND clang_id = :c' : ''), ['s' => $last['id']] + ($multi ? ['c' => $clang] : [])) as $r) {
                $fromScan[(int) $r['article_id']] = ['ok' => (bool) $r['ok'], 'errors' => (int) $r['errors'], 'warnings' => (int) $r['warnings'], 'ts' => (int) strtotime((string) $r['checked_raw'])];
            }
            foreach (rex_sql::factory()->getArray('SELECT article_id, severity, COUNT(*) n FROM ' . rex::getTable('bitv_test_findings') . ' WHERE scan_id = :s AND article_id IS NOT NULL' . ($multi ? ' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m))' : '') . ' GROUP BY article_id, severity', ['s' => $last['id']] + ($multi ? ['c' => $clang, 'm' => $main] : [])) as $r) {
                $a = (int) $r['article_id'];
                $fromScan[$a] ??= ['ok' => true, 'errors' => 0, 'warnings' => 0, 'ts' => $scanTs];
                if ('error' === $r['severity']) {
                    $fromScan[$a]['errors'] = max($fromScan[$a]['errors'], (int) $r['n']);
                } elseif ('warning' === $r['severity']) {
                    $fromScan[$a]['warnings'] = max($fromScan[$a]['warnings'], (int) $r['n']);
                }
            }
        }

        // Stand der letzten Einzelprüfungen (aus der Tabelle bitv_test_rescan), je Artikel
        $rescan = [];
        foreach (rex_sql::factory()->getArray('SELECT article_id, errors, warnings, checked_at checked_raw FROM ' . rex::getTable('bitv_test_rescan') . ' WHERE clang_id = :c', ['c' => $clang]) as $r) {
            $rescan[(int) $r['article_id']] = ['errors' => (int) $r['errors'], 'warnings' => (int) $r['warnings'], 'ts' => (int) strtotime((string) $r['checked_raw'])];
        }
        $rows = [];
        $add = static function (rex_article $a, int $depth, bool $isCat, array $ids) use (&$rows, $included, $fromScan, $clang, $dynamic, $byUrl, $includedUrls, $findingsByUrl, $rescan): void {
            $id = $a->getId();
            $info = $fromScan[$id] ?? null;
            $re = $rescan[$id] ?? null;
            if (is_array($re) && (int) ($re['ts'] ?? 0) >= (int) ($info['ts'] ?? 0)) {
                $info = ['ok' => true, 'errors' => (int) $re['errors'], 'warnings' => (int) $re['warnings'], 'ts' => (int) ($re['ts'] ?? 0)];
            }
            $state = match (true) {
                !$a->isOnline() && !isset($included[$id]) => 'offline',
                !isset($included[$id]) => 'excluded',
                null === $info => 'none',
                !$info['ok'] => 'none',
                $info['errors'] > 0 => 'bad',
                $info['warnings'] > 0 => 'warn',
                default => 'ok',
            };
            $rows[] = [
                'id' => $id, 'isOffline' => !$a->isOnline(), 'name' => trim($a->getName()), 'depth' => $depth, 'cat' => $isCat, 'state' => $state,
                'errors' => (int) ($info['errors'] ?? 0), 'warnings' => (int) ($info['warnings'] ?? 0), 'ts' => (int) ($info['ts'] ?? 0),
                'url' => $included[$id] ?? '', 'ids' => $ids, 'dynamic' => false, 'findings' => $findingsByUrl[$included[$id] ?? ''] ?? [],
                'dynUrls' => array_slice(array_column($dynamic[$id] ?? [], 'url'), 0, 50),
            ];
            // Dynamische Seiten direkt unter dem Artikel mit dem URL-Profil
            foreach ($dynamic[$id] ?? [] as $d) {
                $i = $byUrl[$d['url']] ?? null;
                $st = match (true) {
                    !isset($includedUrls[$d['url']]) => 'excluded',
                    null === $i || !$i['ok'] => 'none',
                    $i['errors'] > 0 => 'bad',
                    $i['warnings'] > 0 => 'warn',
                    default => 'ok',
                };
                $rows[] = [
                    'id' => 0, 'name' => $d['name'], 'depth' => $depth + 1, 'cat' => false, 'state' => $st,
                    'errors' => (int) ($i['errors'] ?? 0), 'warnings' => (int) ($i['warnings'] ?? 0), 'ts' => (int) ($i['ts'] ?? 0),
                    'url' => $d['url'], 'ids' => [], 'dynamic' => true, 'dynUrls' => [], 'edit' => $d['edit'], 'findings' => $findingsByUrl[$d['url']] ?? [],
                ];
            }
        };

        $walk = static function (array $cats, int $depth) use (&$walk, $add, $clang): void {
            foreach ($cats as $c) {
                /** @var rex_category $c */
                $ids = self::articleIds($c);
                $start = rex_article::get($c->getId(), $clang);
                if ($start) {
                    $add($start, $depth, true, $ids);
                }
                foreach ($c->getArticles(false) as $a) {
                    if (!$a->isStartArticle()) {
                        $add($a, $depth + 1, false, []);
                    }
                }
                $walk($c->getChildren(false), $depth + 1);
            }
        };
        foreach (rex_article::getRootArticles(false, $clang) as $a) {
            $add($a, 0, false, []);
        }
        $walk(rex_category::getRootCategories(false, $clang), 0);

        // Ergebnisse der Browser-Prüfung (Sa11y) zu den Seiten hinzufügen
        $browser = BitvBrowser::all();
        foreach ($rows as &$row) {
            $b = '' !== $row['url'] ? ($browser[$row['url']] ?? null) : null;
            if (null === $b || in_array($row['state'], ['offline', 'excluded'], true)) {
                continue;
            }
            if (empty($row['dynamic']) && BitvBrowser::isStale((int) $b['ts'], (int) $row['id'], $clang)) {
                $row['browserStale'] = true; // die Seite wurde nach der Genauen Prüfung geändert: altes Ergebnis nicht mitzählen
                continue;
            }
            $e = count(array_filter($b['findings'], static fn (array $f): bool => 'error' === $f['severity']));
            $w = count($b['findings']) - $e;
            $row['errors'] += $e;
            $row['warnings'] += $w;
            $row['ts'] = max($row['ts'], $b['ts']);
            $row['findings'] = array_merge($row['findings'], $b['findings']);
            $row['state'] = $row['errors'] > 0 ? 'bad' : ($row['warnings'] > 0 ? 'warn' : 'ok');
        }
        unset($row);
        // Seite nach der letzten Prüfung geändert: Stand nicht mehr sicher (Fragezeichen)
        foreach ($rows as &$row) {
            $row['changed'] = empty($row['dynamic']) && (int) $row['id'] > 0 && (int) $row['ts'] > 0 && BitvService::articleChanged((int) $row['id'], $clang) > (int) $row['ts'];
        }
        unset($row);
        return $rows;
    }

    /** IDs aller online-Artikel einer Kategorie samt Unterkategorien (für „Kategorie prüfen“). @return list<int> */
    public static function articleIds(rex_category $c): array
    {
        $ids = [];
        foreach ($c->getArticles(true) as $a) {
            $ids[] = $a->getId();
        }
        foreach ($c->getChildren(true) as $child) {
            $ids = array_merge($ids, self::articleIds($child));
        }
        return $ids;
    }
}
