<?php

/**
 * Daten und Berechnungen des BITV-Tests: Prinzipien, Prüfschritte, Bewertungen, Prozentwerte.
 *
 * Ein Prüfschritt gilt als „geprüft“, sobald eine Bewertung gespeichert ist (Zeile in bitv_test_results).
 * Der Erfüllungsgrad ist eine interne Fortschrittsanzeige: Punkte (erfüllt 100, eher erfüllt 75, teilweise 50, eher nicht 25,
 * nicht erfüllt 0) geteilt durch alle anwendbaren Schritte; offene zählen 0, „nicht anwendbar“ zählt nicht.
 * Eine Konformitätsaussage nach BIK-Logik liefern die Zähler met / notMet / open: Ein Schritt ist erfüllt, wenn er „erfüllt“ oder
 * „eher erfüllt“ ist; alle anwendbaren Schritte müssen erfüllt sein.
 */
namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Config;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Log\Logger;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Throwable;

use function array_key_first;
use function count;
use function in_array;

final class BitvService
{
    public const CSRF_ID = 'bitv_test_save';

    /** Bewertungsskala (BIK, sechsstufig) mit Punkten. */
    public const RATINGS = [
        'passed' => ['Erfüllt', 100],
        'mostly_passed' => ['Eher erfüllt', 75],
        'partially_passed' => ['Teilweise erfüllt', 50],
        'mostly_failed' => ['Eher nicht erfüllt', 25],
        'failed' => ['Nicht erfüllt', 0],
        'not_applicable' => ['Nicht anwendbar', null],
    ];

    /** @return array<string,string> Prinzip => Beschriftung */
    public static function principles(): array
    {
        $all = [
            '1_perceivable' => 'Wahrnehmbar',
            '2_operable' => 'Bedienbar',
            '3_understandable' => 'Verständlich',
            '4_robust' => 'Robust',
            '5_general' => 'Weitere Anforderungen',
            '6_duties' => 'Weitere Pflichtangaben',
        ];
        // Bereiche ohne Prüfschritte im gewählten Profil ausblenden (WCAG: nur 1–4, EN 301 549: ohne Pflichtangaben)
        $scope = BitvSettings::PROFILES[(string) BitvSettings::get('profile')][2] ?? 'wcag';
        if ('wcag' === $scope) {
            unset($all['5_general'], $all['6_duties']);
        } elseif ('en' === $scope) {
            unset($all['6_duties']);
        }
        return $all;
    }

    /** Seitenschlüssel der Tabs: p1 … p4. */
    public static function pageKey(string $principle): string
    {
        return 'p' . (int) $principle;
    }

    public static function principleByPageKey(string $key): ?string
    {
        foreach (array_keys(self::principles()) as $p) {
            if (self::pageKey($p) === $key) {
                return $p;
            }
        }
        return null;
    }

    /** Ergänzt fehlende Katalogzeilen (Quelle: BitvCatalog); bestehende Zeilen bleiben unverändert. */
    public static function ensureCatalog(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        // Der Abgleich läuft nur, wenn sich Addon-Version oder Katalogdatei geändert haben (nicht bei jedem Backend-Aufruf)
        $stamp = BitvTestAddon::instance()->getVersion() . '|' . (string) @md5_file(__DIR__ . '/BitvCatalog.php');
        if ((string) Config::get(BitvSettings::NS, 'catalog_stamp', '') === $stamp) {
            return;
        }
        $have = [];
        $fields = ['wcag_reference', 'wcag_level', 'principle', 'title', 'goal', 'instructions', 'test_type', 'declaration_text'];
        foreach (Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_catalog') as $r) {
            $have[$r['bitv_number']] = $r;
        }
        foreach (BitvCatalog::getCatalog() as $step) {
            if (isset($have[$step['bitv_number']])) {
                // Korrekturen an Titel, Stufe, Ziel, Anleitung und Art übernehmen; Bewertungen bleiben (sie hängen an der ID)
                $diff = [];
                foreach ($fields as $f) {
                    if ((string) ($have[$step['bitv_number']][$f] ?? '') !== (string) ($step[$f] ?? '')) {
                        $diff[$f] = $step[$f] ?? null;
                    }
                }
                if ($diff) {
                    $upd = Sql::factory();
                    $upd->setTable(Core::TABLE_PREFIX . 'bitv_test_catalog');
                    $upd->setWhere(['bitv_number' => $step['bitv_number']]);
                    foreach ($diff as $f => $v) {
                        $upd->setValue($f, $v);
                    }
                    $upd->update();
                }
                continue;
            }
            $ins = Sql::factory();
            $ins->setTable(Core::TABLE_PREFIX . 'bitv_test_catalog');
            foreach (['bitv_number', 'wcag_reference', 'wcag_level', 'principle', 'title', 'goal', 'instructions', 'test_type', 'declaration_text'] as $f) {
                $ins->setValue($f, $step[$f] ?? '');
            }
            $ins->insert();
        }
        Config::set(BitvSettings::NS, 'catalog_stamp', $stamp);
    }

    // ---- Sprachkontext: Jede Sprache ist ein eigener Prüfstand (eigene Run-Zeile, eigene Scans, Befunde, Verlauf) ----

    /** @var int|null explizit gesetzte Sprache (Scanner, Cron, API) */
    private static ?int $clang = null;

    /** @var array<int,int> clang_id => Run-ID */
    private static array $runIds = [];

    /** Hauptsprache der Website (Startsprache). Einsprachige Websites kennen nur diese. */
    public static function mainClang(): int
    {
        return (int) Language::getStartId();
    }

    /**
     * Sprache des aktuellen Prüfstands. Reihenfolge: explizit gesetzt (setClang/withClang), im Backend die aktuelle Sprache
     * (sofern vorhanden und berechtigt), sonst die Hauptsprache. In Konsole, Cronjob und Frontend zählt nur der explizit gesetzte Wert.
     * ACHTUNG: Scanner, Cronjob, API und Berichte MÜSSEN die Sprache ausdrücklich mit withClang()/setClang() festlegen, sonst
     * landen Bewertungen, Scans und Verlauf in der Hauptsprache (stille Falschzuordnung).
     */
    public static function clang(): int
    {
        if (null !== self::$clang) {
            return self::$clang;
        }
        if ('cli' !== PHP_SAPI && Core::isBackend() && ($user = Core::getUser())) {
            // eigener Parameter clang der Seiten des AddOns, sonst die Sprache des Backends (Parameter language)
            $c = Core::hasRequest() ? Request::request('clang', 'int', 0) : 0;
            $c = $c > 0 ? $c : (int) Language::getCurrentId();
            if (Language::exists($c) && self::hasClangPerm($user, $c)) {
                return $c;
            }
            // Ohne Recht für die angeforderte Sprache (oder die Hauptsprache): die erste erlaubte, nie eine fremde Sprache
            $allowed = self::allowedClangs();
            if ($allowed && !in_array(self::mainClang(), $allowed, true)) {
                return $allowed[0];
            }
        }
        return self::mainClang();
    }

    /** Legt die Sprache fest (null = zurück zur Vorgabe). Leert die Merker nicht nötig: sie sind je Sprache geschlüsselt. */
    public static function setClang(?int $clang): void
    {
        self::$clang = $clang;
    }

    /** Führt $fn mit der Sprache $clang aus und stellt danach die vorherige Einstellung wieder her. */
    public static function withClang(int $clang, callable $fn): mixed
    {
        $prev = self::$clang;
        self::$clang = $clang;
        try {
            return $fn();
        } finally {
            self::$clang = $prev;
        }
    }

    public static function isMultilingual(): bool
    {
        return Language::count() > 1;
    }

    /** @return list<int> Sprachen, für die der Benutzer Rechte hat (ohne Benutzer, etwa in der Konsole: alle) */
    public static function allowedClangs(): array
    {
        $out = [];
        $user = Core::getUser();
        foreach (Language::getAllIds() as $id) {
            if (self::hasClangPerm($user, (int) $id)) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    /**
     * Sprachrecht wie im REDAXO-Kern: Admins und Websites mit nur einer Sprache haben es immer (dort wählen Rollen oft keine Sprache aus);
     * nur bei mehreren Sprachen zählt die Auswahl der Rolle. Ohne Benutzer (Konsole, Cronjob): immer.
     */
    private static function hasClangPerm(?User $user, int $clang): bool
    {
        if (!$user || $user->admin || Language::count() <= 1) {
            return true;
        }
        return (bool) $user->getComplexPerm('language')?->hasPerm($clang);
    }

    /** Backend-URL der aktuellen Seite; bei mehreren Sprachen mit clang-Parameter. @param array<string,mixed> $params */
    public static function pageUrl(array $params = []): string
    {
        if (self::isMultilingual()) {
            $params += ['clang' => self::clang()];
        }
        return Url::currentBackendPage($params);
    }

    /**
     * Prüflauf (Run-Zeile) der Sprache; ohne Angabe der aktuellen Sprache (clang()). Je Sprache eine Zeile, Ergebnis je Anfrage gemerkt.
     * Hauptsprache: die bisherige Zeile (kleinste id, bei clang_id NULL wird sie der Hauptsprache zugeordnet); weitere Sprachen legt der Aufruf bei Bedarf an.
     */
    public static function runId(?int $clang = null): int
    {
        $c = $clang ?? self::clang();
        if (!Language::exists($c)) {
            $c = self::mainClang();
        }
        if (isset(self::$runIds[$c])) {
            return self::$runIds[$c];
        }
        $t = Core::TABLE_PREFIX . 'bitv_test_runs';
        $find = static fn (): ?int => ($r = Sql::factory()->getArray('SELECT id FROM ' . $t . ' WHERE clang_id = :c ORDER BY id LIMIT 1', ['c' => $c])[0] ?? null) ? (int) $r['id'] : null;
        if (null !== ($id = $find())) {
            return self::$runIds[$c] = $id;
        }
        $main = self::mainClang();
        if ($c === $main) {
            // Bisherige Zeile (Stand vor der Mehrsprachigkeit) der Hauptsprache zuordnen
            $old = Sql::factory()->getArray('SELECT id FROM ' . $t . ' WHERE clang_id IS NULL ORDER BY id LIMIT 1')[0] ?? null;
            if ($old) {
                Sql::factory()->setQuery('UPDATE ' . $t . ' SET clang_id = :c WHERE id = :i AND clang_id IS NULL', ['c' => $c, 'i' => (int) $old['id']]);
                if (null !== ($id = $find())) {
                    return self::$runIds[$c] = $id;
                }
            }
        }
        $name = 'Standardprüfung';
        if ($c !== $main) {
            $name .= ' (' . strtoupper((string) Language::get($c)?->code) . ')';
        }
        try {
            $ins = Sql::factory();
            $ins->setTable($t);
            $ins->setValue('name', $name);
            $ins->setValue('description', '');
            $ins->setValue('scope', '');
            $ins->setValue('status', 'in_progress');
            $ins->setValue('wcag_level', 'AA');
            $ins->setValue('started_at', Sql::datetime());
            $ins->setValue('clang_id', $c);
            $ins->insert();
            return self::$runIds[$c] = (int) $ins->getLastId();
        } catch (Throwable $e) {
            // gleichzeitiger Aufruf war schneller (eindeutiger Index uniq_clang): dessen Zeile nehmen
            if (null !== ($id = $find())) {
                return self::$runIds[$c] = $id;
            }
            throw $e;
        }
    }

    /** Letzter abgeschlossener Gesamtlauf der Sprache (ohne Einzelprüfungen); Läufe ohne Sprache (Altbestand) gelten für die Hauptsprache. */
    public static function lastScanId(?int $clang = null): ?int
    {
        $c = $clang ?? self::clang();
        $row = Sql::factory()->getArray(
            'SELECT id FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . " WHERE status = 'done' AND trigger_by <> 'einzeln' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m)) ORDER BY id DESC LIMIT 1",
            ['c' => $c, 'm' => self::mainClang()],
        )[0] ?? null;
        return $row ? (int) $row['id'] : null;
    }

    /** @return list<array<string,mixed>> */
    public static function steps(?string $principle = null, bool $all = false): array
    {
        self::ensureCatalog();
        // Katalog je Anfrage nur einmal lesen und sortieren (die Abzeichen rufen steps() mehrfach auf); flushCache() leert den Merker
        if (null === self::$stepsCache) {
            $rows = Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_catalog');
            usort($rows, static fn (array $a, array $b): int => strnatcmp((string) $a['bitv_number'], (string) $b['bitv_number']));
            self::$stepsCache = $rows;
        }
        $rows = self::$stepsCache;
        if ($principle) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['principle'] === $principle));
        }
        if (!$all) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => BitvSettings::stepActive($r)));
        }
        return $rows;
    }

    /** @var list<array<string,mixed>>|null */
    private static ?array $stepsCache = null;

    /** Schreibt eine Änderung an einem Prüfschritt in den Verlauf (wer, wann, von wo nach wo). */
    public static function logChange(int $catalogId, string $old, string $new, string $source, ?string $login, bool $noteChanged = false): void
    {
        self::flushCache();
        $ins = Sql::factory();
        $ins->setTable(Core::TABLE_PREFIX . 'bitv_test_history');
        $ins->setValue('test_id', self::runId());
        $ins->setValue('catalog_id', $catalogId);
        $ins->setValue('rating_old', '' !== $old ? $old : null);
        $ins->setValue('rating_new', '' !== $new ? $new : null);
        $ins->setValue('note_changed', $noteChanged ? 1 : 0);
        $ins->setValue('source', $source);
        $ins->setValue('user_login', $login);
        $ins->setValue('changed_at', Sql::datetime());
        $ins->insert();
        $c = self::catalogRow($catalogId);
        BitvEvents::record('rating', ['number' => $c['bitv_number'] ?? '', 'title' => $c['title'] ?? '', 'old' => $old, 'new' => $new, 'note' => $noteChanged, 'source' => $source] + (self::isMultilingual() ? ['clang' => self::clang()] : []), null, null, null, $login); // einsprachig: Angaben wie bisher
        self::snapshot();
    }

    /**
     * Hält den heutigen Stand fest (Verlauf für den Prüfbericht): Erfüllungsgrad und Befunde des letzten Prüflaufs.
     * Je Tag gibt es einen Eintrag, der letzte Stand des Tages gilt. Darf nie etwas stören.
     */
    public static function snapshot(): void
    {
        try {
            $c = self::clang();
            $main = self::mainClang();
            $pr = self::progress();
            $lastId = self::lastScanId($c);
            $last = $lastId ? (Sql::factory()->getArray('SELECT id, urls_done, clang_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . ' WHERE id = :i', ['i' => $lastId])[0] ?? null) : null;
            $cnt = ['error' => 0, 'warning' => 0];
            $urls = (int) ($last['urls_done'] ?? 0);
            if ($last) {
                // Einsprachig: wie bisher alle Befunde des Laufs. Mehrsprachig: nur die der Sprache (NULL = Altbestand der Hauptsprache).
                $multi = self::isMultilingual();
                $where = $multi ? ' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m))' : '';
                $par = ['s' => $lastId] + ($multi ? ['c' => $c, 'm' => $main] : []);
                foreach (Sql::factory()->getArray('SELECT severity, COUNT(*) n FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . ' WHERE scan_id = :s AND recurring_of IS NULL' . $where . ' GROUP BY severity', $par) as $r) {
                    $cnt[$r['severity']] = (int) $r['n'];
                }
                if ($multi && null === $last['clang_id']) {
                    // Lauf über alle Sprachen: Seiten der Sprache zählen
                    $urls = (int) (Sql::factory()->getArray('SELECT COUNT(*) n FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s AND ok = 1 AND clang_id = :c', ['s' => $lastId, 'c' => $c])[0]['n'] ?? 0);
                }
            }
            $sql = Sql::factory();
            $sql->setQuery(
                'INSERT INTO ' . Core::TABLE_PREFIX . 'bitv_test_snapshots' . ' (taken_on, clang_id, quota, rated, applicable, errors, warnings, urls) VALUES (:d, :c, :q, :r, :a, :e, :w, :u)'
                . ' ON DUPLICATE KEY UPDATE quota = VALUES(quota), rated = VALUES(rated), applicable = VALUES(applicable), errors = VALUES(errors), warnings = VALUES(warnings), urls = VALUES(urls)',
                ['d' => date('Y-m-d'), 'c' => $c, 'q' => $pr['quota'], 'r' => $pr['rated'], 'a' => $pr['applicable'], 'e' => $cnt['error'], 'w' => $cnt['warning'], 'u' => $urls],
            );
        } catch (Throwable $e) {
            // Der Verlauf ist nur Zusatz und darf nie etwas stören, der Fehler steht aber im REDAXO-Systemlog (nicht still verschlucken)
            Logger::logException($e);
        }
    }

    /**
     * Setzt Prüfungen zurück (Bewertungen, Läufe, Befunde, Seitenstände). Katalog, Einstellungen, Erklärung und Cronjob bleiben.
     * Mit $clang nur diese Sprache (die Medienbewertung ist sprachübergreifend und bleibt), ohne Angabe alles.
     */
    public static function resetAll(?int $clang = null): int
    {
        self::flushCache();
        $n = 0;
        if (null === $clang) {
            $queries = [];
            foreach (['bitv_test_results', 'bitv_test_findings', 'bitv_test_pages', 'bitv_test_scans', 'bitv_test_media', 'bitv_test_browser', 'bitv_test_history', 'bitv_test_rescan', 'bitv_test_events', 'bitv_test_snapshots'] as $t) {
                $queries[] = ['DELETE FROM ' . Core::TABLE_PREFIX . $t, []];
            }
        } else {
            $m = self::mainClang();
            $p = ['c' => $clang, 'm' => $m];
            $nullOrC = ' WHERE clang_id = :c OR (clang_id IS NULL AND :c = :m)';
            $run = self::runId($clang);
            $queries = [
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_results' . ' WHERE test_id = :r', ['r' => $run]],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_history' . ' WHERE test_id = :r', ['r' => $run]],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . $nullOrC, $p],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE clang_id = :c', ['c' => $clang]],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . $nullOrC, $p],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . $nullOrC, $p],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_rescan' . ' WHERE clang_id = :c', ['c' => $clang]],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . $nullOrC, $p],
                ['DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_snapshots' . ' WHERE clang_id = :c', ['c' => $clang]],
            ];
        }
        foreach ($queries as [$q, $par]) {
            try {
                $sql = Sql::factory();
                $sql->setQuery($q, $par);
                $n += $sql->getRows();
            } catch (Throwable) {
                // Tabelle noch nicht angelegt (zum Beispiel die Chronik nach einem Update): nichts zu löschen
            }
        }
        return $n;
    }

    /**
     * Reine Website: Schritte aus EN-Kapitel 5–7, 11 und 12 (Hardware, Software, Dokumente, Support) ohne Bewertung auf „nicht anwendbar“ setzen.
     * Vorhandene Bewertungen bleiben; die Begründung steht in der Notiz und im Verlauf.
     */
    public static function markWebsiteOnly(): int
    {
        $user = Core::requireUser();
        $results = self::results();
        $n = 0;
        foreach (self::steps(null, true) as $s) {
            $chapter = (int) strtok((string) $s['bitv_number'], '.');
            if (!in_array($chapter, [5, 6, 7, 11, 12], true) || isset($results[(int) $s['id']])) {
                continue;
            }
            $ins = Sql::factory();
            $ins->setTable(Core::TABLE_PREFIX . 'bitv_test_results');
            $ins->setValue('test_id', self::runId());
            $ins->setValue('catalog_id', (int) $s['id']);
            $ins->setValue('rating', 'not_applicable');
            $ins->setValue('status', 'completed');
            $ins->setValue('findings', '');
            $ins->setValue('source', 'manual');
            $ins->setValue('notes', 'Reine Website: EN-Kapitel 5–7, 11 und 12 betreffen Hardware, Software, Dokumente und Support und gelten hier nicht.');
            $ins->setValue('reviewer_id', (int) $user->id);
            $ins->setValue('review_date', Sql::datetime());
            $ins->insert();
            self::logChange((int) $s['id'], '', 'not_applicable', 'manual', $user->login, true);
            ++$n;
        }
        return $n;
    }

    /** @return array<int,array<string,mixed>> catalog_id => Ergebniszeile */
    public static function results(): array
    {
        // Je Anfrage nur einmal lesen (die Abzeichen rufen progress() mehrfach auf); logChange(), Import und Zurücksetzen leeren den Merker
        $c = self::clang();
        if (isset(self::$resultsCache[$c])) {
            return self::$resultsCache[$c];
        }
        $out = [];
        foreach (Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_results' . ' WHERE test_id = :t', ['t' => self::runId($c)]) as $r) {
            $out[(int) $r['catalog_id']] = $r;
        }
        return self::$resultsCache[$c] = $out;
    }

    /** @var array<int,array<int,array<string,mixed>>> clang_id => Ergebnisse */
    private static array $resultsCache = [];

    /**
     * Stand je Sprache: Seiten im Prüfumfang, im Lauf geprüfte Seiten, davon ohne Fehler, Fehler und Hinweise.
     * Leer, solange es nur eine Sprache gibt. Seiten ohne Sprache (zum Beispiel aus dem URL-AddOn) zählen zur ersten Sprache.
     *
     * @return list<array{id:int,code:string,name:string,urls:int,checked:int,clean:int,errors:int,warnings:int}>
     */
    public static function languageBreakdown(?int $scanId): array
    {
        $langs = Language::getAll();
        if (count($langs) < 2) {
            return [];
        }
        $first = (int) array_key_first($langs);
        $urls = [];
        foreach (BitvScanner::collectUrls() as $u) {
            $c = (int) ($u['clang'] ?? $first);
            $urls[$c] = ($urls[$c] ?? 0) + 1;
        }
        $pages = [];
        if ($scanId) {
            foreach (Sql::factory()->getArray('SELECT clang_id, COUNT(*) n, SUM(ok = 1 AND errors = 0) clean, SUM(errors) e, SUM(warnings) w FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s AND ok = 1 GROUP BY clang_id', ['s' => $scanId]) as $r) {
                $pages[(int) $r['clang_id']] = $r;
            }
        }
        $out = [];
        foreach ($langs as $id => $l) {
            $p = $pages[(int) $id] ?? [];
            $out[] = [
                'id' => (int) $id, 'code' => (string) $l->code, 'name' => I18n::translate((string) $l->name),
                'urls' => (int) ($urls[(int) $id] ?? 0), 'checked' => (int) ($p['n'] ?? 0), 'clean' => (int) ($p['clean'] ?? 0),
                'errors' => (int) ($p['e'] ?? 0), 'warnings' => (int) ($p['w'] ?? 0),
            ];
        }
        return $out;
    }

    /** Merker der Bewertungen verwerfen (nach jeder Änderung). */
    public static function flushCache(): void
    {
        self::$resultsCache = [];
        self::$stepsCache = null;
        self::$progressCache = [];
    }

    /**
     * @return array{total:int,checked:int,rated:int,quota:?int} total = alle Schritte, checked = geprüft,
     *         rated = geprüft und anwendbar, applicable = alle anwendbaren Schritte (ohne „nicht anwendbar“), quota = Erfüllungsgrad in % aus Punkten / anwendbaren Schritten, offene zählen 0 (null, solange nichts bewertet ist)
     */
    public static function progress(?string $principle = null): array
    {
        $ck = self::clang() . '|' . (string) $principle; // je Sprache
        if (isset(self::$progressCache[$ck])) {
            return self::$progressCache[$ck];
        }
        return self::$progressCache[$ck] = self::computeProgress($principle);
    }

    /** @var array<string,array<string,mixed>> */
    private static array $progressCache = [];

    /** @return array<string,mixed> */
    private static function computeProgress(?string $principle): array
    {
        $results = self::results();
        $total = $checked = $rated = $notApplicable = $met = $notMet = 0;
        $points = 0;
        foreach (self::steps($principle) as $s) {
            ++$total;
            $r = $results[(int) $s['id']] ?? null;
            if (!$r) {
                continue;
            }
            ++$checked;
            $score = self::RATINGS[$r['rating']][1] ?? null;
            if (null === $score) {
                ++$notApplicable;
            } else {
                ++$rated;
                $points += $score;
                if ($score >= 75) {
                    ++$met;
                } else {
                    ++$notMet;
                }
            }
        }
        // Erfüllungsgrad = erreichte Punkte / alle anwendbaren Prüfschritte. Noch nicht geprüfte Schritte zählen mit 0 Punkten,
        // „nicht anwendbar“ gar nicht. Solange nichts bewertet ist, gibt es keinen Wert.
        $applicable = $total - $notApplicable;
        return [
            'total' => $total, 'checked' => $checked, 'rated' => $rated, 'applicable' => $applicable,
            'met' => $met, 'notMet' => $notMet, 'open' => max(0, $applicable - $rated),
            'quota' => $checked && $applicable > 0 ? (int) round($points / $applicable) : null,
        ];
    }

    /** Merkt sich den Stand der letzten Einzelprüfung eines Artikels (Tabelle bitv_test_rescan). */
    public static function setRescan(int $articleId, int $clang, int $errors, int $warnings, ?int $ts = null): void
    {
        self::$checkedMap = null; // Zwischenspeicher der Anfrage verwerfen
        Sql::factory()->setQuery(
            'INSERT INTO ' . Core::TABLE_PREFIX . 'bitv_test_rescan' . ' (article_id, clang_id, errors, warnings, checked_at) VALUES (:a, :c, :e, :w, :t) ON DUPLICATE KEY UPDATE errors = VALUES(errors), warnings = VALUES(warnings), checked_at = VALUES(checked_at)',
            ['a' => $articleId, 'c' => $clang, 'e' => $errors, 'w' => $warnings, 't' => Sql::datetime($ts ?? time())],
        );
    }

    /** @return array{errors:int,warnings:int,ts:int,date:string,time:string}|null */
    public static function getRescan(int $articleId, int $clang): ?array
    {
        $r = $articleId ? (Sql::factory()->getArray('SELECT errors, warnings, checked_at FROM ' . Core::TABLE_PREFIX . 'bitv_test_rescan' . ' WHERE article_id = :a AND clang_id = :c', ['a' => $articleId, 'c' => $clang])[0] ?? null) : null;
        if (!$r) {
            return null;
        }
        $ts = (int) strtotime((string) $r['checked_at']);
        return ['errors' => (int) $r['errors'], 'warnings' => (int) $r['warnings'], 'ts' => $ts, 'date' => date('d.m.Y', $ts), 'time' => date('H:i', $ts)];
    }

    /**
     * Stand der automatischen Prüfung eines Artikels (für den Reiter „BITV“ im Artikel-Editor).
     *
     * @return array{state:string,errors:int,warnings:int,time:string}  state: bad (Fehler), warn (Hinweise), ok, none (noch nicht geprüft)
     */
    public static function articleStatus(int $articleId, int $clang): array
    {
        static $cache = [];
        static $lastByLang = []; // letzter Gesamtlauf je Sprache (nicht der letzte Lauf überhaupt: sonst hätte jede andere Sprache „nie geprüft“)
        $key = $articleId . '-' . $clang;
        $d = self::getRescan($articleId, $clang);
        if (is_array($d)) {
            $err = (int) $d['errors'];
            $warn = (int) $d['warnings'];
            return ['state' => $err ? 'bad' : ($warn ? 'warn' : 'ok'), 'errors' => $err, 'warnings' => $warn, 'time' => $d['date'] . ' ' . $d['time']];
        }
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $last = $lastByLang[$clang] ??= (int) (self::lastScanId($clang) ?? 0);
        $out = ['state' => 'none', 'errors' => 0, 'warnings' => 0, 'time' => ''];
        if ($last && $articleId) {
            // Seiten, die im Lauf nicht vorkommen (nie geprüft), haben keinen Stand: „keine Befunde“ wäre falsch
            $checked = (int) (Sql::factory()->getArray('SELECT COUNT(*) c FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s AND article_id = :a AND clang_id = :c AND ok = 1', ['s' => $last, 'a' => $articleId, 'c' => $clang])[0]['c'] ?? 0);
            if ($checked > 0) {
                $cnt = ['error' => 0, 'warning' => 0];
                foreach (Sql::factory()->getArray('SELECT severity, COUNT(*) n FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . ' WHERE scan_id = :s AND article_id = :a AND url IN (SELECT url FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s2 AND article_id = :a2 AND clang_id = :c) GROUP BY severity', ['s' => $last, 'a' => $articleId, 's2' => $last, 'a2' => $articleId, 'c' => $clang]) as $r) {
                    $cnt[$r['severity']] = (int) $r['n'];
                }
                $out = ['state' => $cnt['error'] ? 'bad' : ($cnt['warning'] ? 'warn' : 'ok'), 'errors' => $cnt['error'], 'warnings' => $cnt['warning'], 'time' => ''];
            }
        }
        return $cache[$key] = $out;
    }

    /**
     * Gesamtstand einer Seite für das Ampel-Symbol im Artikel-Tab: bad | warn | ok | none.
     * Zählt neben dem Prüflauf auch die Befunde der Browser-Prüfung (Sa11y) mit.
     */
    public static function articleLevel(int $articleId, int $clang): string
    {
        $st = self::articleStatus($articleId, $clang);
        $url = (string) BitvTools::articleUrl($articleId, $clang);
        $browser = '' !== $url ? (BitvBrowser::all($url, true)[$url] ?? null) : null;
        if ($browser && BitvBrowser::isStale((int) $browser['ts'], $articleId)) {
            $browser = null;
        }
        if ($browser) {
            foreach ($browser['findings'] as $f) {
                'error' === $f['severity'] ? $st['errors']++ : $st['warnings']++;
            }
            if ('none' === $st['state'] && !$browser['findings']) {
                return 'ok';
            }
        }
        // Wurde die Seite nach der letzten Prüfung geändert (Inhalt, Block online oder offline), stimmt der Stand nicht mehr: „stale“ (Fragezeichen)
        $checked = max((int) ($browser['ts'] ?? 0), self::lastCheckTs($articleId, $clang));
        if ($checked > 0 && self::articleChanged($articleId, $clang) > $checked) {
            return 'stale';
        }
        return $st['errors'] ? 'bad' : ($st['warnings'] ? 'warn' : $st['state']);
    }

    /** @var array<string,int>|null Änderungszeit je Artikel und Sprache, einmal je Anfrage geladen (die Strukturspalte fragt jede Zeile ab) */
    private static ?array $changedMap = null;

    /** @var array<string,int>|null letzte erfolgreiche Prüfung je Artikel und Sprache (aus den geprüften Seiten der Läufe) */
    private static ?array $checkedMap = null;

    /** Zeitpunkt der letzten Änderung eines Artikels (Unix-Zeit), je Sprache oder (ohne Angabe) über alle Sprachen; 0, wenn unbekannt. */
    public static function articleChanged(int $articleId, ?int $clang = null): int
    {
        if (null === self::$changedMap) {
            self::$changedMap = [];
            // Geändert ist eine Seite, wenn sich der Artikel, ein Block oder (laut Chronik) der Inhalt geändert hat: Gelöschte oder
            // offline geschaltete Blöcke hinterlassen kein Änderungsdatum, deshalb zählen auch die Ereignisse „Seite geändert“.
            $queries = [
                'SELECT id a, NULL c, updatedate t FROM ' . Core::TABLE_PREFIX . 'article',
                'SELECT article_id a, language_id c, MAX(updatedate) t FROM ' . Core::TABLE_PREFIX . 'article_slice WHERE revision = 0 GROUP BY article_id, language_id',
            ];
            if (BitvEvents::ensure()) {
                $queries[] = 'SELECT article_id a, clang_id c, MAX(occurred_at) t FROM ' . Core::TABLE_PREFIX . "bitv_test_events WHERE type = 'changed' AND article_id IS NOT NULL GROUP BY article_id, clang_id";
            }
            $languages = Language::getAllIds();
            // Beide Zeiten (Änderung, Prüfung) werden in PHP umgerechnet: UNIX_TIMESTAMP() nutzt die Zeitzone der DB-Sitzung und verschob das Fragezeichen um Stunden
            foreach ($queries as $query) {
                foreach (Sql::factory()->getArray($query) as $r) {
                    $t = null !== $r['t'] ? (int) strtotime((string) $r['t']) : 0;
                    // ohne Sprache (Artikel selbst, Altbestand der Chronik): gilt für alle Sprachen
                    foreach (null === $r['c'] ? $languages : [(int) $r['c']] as $c) {
                        self::$changedMap[$r['a'] . '-' . $c] = max(self::$changedMap[$r['a'] . '-' . $c] ?? 0, $t);
                    }
                    self::$changedMap[$r['a'] . '-*'] = max(self::$changedMap[$r['a'] . '-*'] ?? 0, $t);
                }
            }
        }
        return self::$changedMap[$articleId . '-' . (null === $clang ? '*' : $clang)] ?? 0;
    }

    /** Zeitpunkt der letzten Prüfung eines Artikels in dieser Sprache (Einzelprüfung oder Lauf, der neuere Wert); 0, wenn nie erfolgreich geprüft. */
    public static function lastCheckTs(int $articleId, int $clang): int
    {
        if (null === self::$checkedMap) {
            self::$checkedMap = [];
            // nur Seiten, die wirklich abrufbar waren (ok = 1): ein 500 oder eine Zeitüberschreitung ist keine Prüfung
            foreach (Sql::factory()->getArray('SELECT p.article_id a, p.clang_id c, MAX(p.checked_at) t FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' p WHERE p.article_id IS NOT NULL AND p.ok = 1 GROUP BY p.article_id, p.clang_id') as $r) {
                self::$checkedMap[$r['a'] . '-' . $r['c']] = (int) strtotime((string) $r['t']);
            }
        }
        $d = self::getRescan($articleId, $clang);
        return max(is_array($d) ? (int) $d['ts'] : 0, self::$checkedMap[$articleId . '-' . $clang] ?? 0);
    }

    public static function canEdit(): bool
    {
        $user = Core::getUser();
        return $user && ($user->admin || $user->hasPerm('bitv_test[test]'));
    }

    /** Speichert die Bewertungen eines Tabs. @return string|null Fehlermeldung, '' = gespeichert, null = nichts zu tun */
    public static function handleSave(string $principle): ?string
    {
        if ('save' !== Request::post('bitv_action', 'string')) {
            return null;
        }
        if (!self::canEdit()) {
            return 'Dafür fehlt Ihnen das Recht.';
        }
        if (!CsrfToken::factory(self::CSRF_ID)->isValid()) {
            return I18n::msg('csrf_token_invalid');
        }
        $ratings = Request::post('rating', 'array', []);
        $notes = Request::post('notes', 'array', []);
        $user = Core::requireUser();
        $userId = (int) $user->id;
        $current = self::results();
        foreach (self::steps($principle) as $s) {
            $id = (int) $s['id'];
            $rating = (string) ($ratings[$id] ?? '');
            $rating = isset(self::RATINGS[$rating]) ? $rating : '';
            $note = trim((string) ($notes[$id] ?? ''));
            $cur = $current[$id] ?? null;
            $oldRating = $cur ? (string) $cur['rating'] : '';
            $noteChanged = $cur ? $note !== trim((string) $cur['notes']) : '' !== $note;
            if ($rating === $oldRating && !$noteChanged) {
                continue; // unverändert: Bearbeiter und Zeitpunkt der letzten Änderung bleiben erhalten
            }
            if ($cur && 'auto' === ($cur['source'] ?? 'manual') && $rating === $oldRating && !$noteChanged) {
                continue;
            }
            $del = Sql::factory();
            $del->setQuery('DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_results' . ' WHERE test_id = :t AND catalog_id = :c', ['t' => self::runId(), 'c' => $id]);
            if ('' !== $rating) {
                $ins = Sql::factory();
                $ins->setTable(Core::TABLE_PREFIX . 'bitv_test_results');
                $ins->setValue('test_id', self::runId());
                $ins->setValue('catalog_id', $id);
                $ins->setValue('rating', $rating);
                $ins->setValue('status', 'completed');
                $ins->setValue('findings', '');
                $ins->setValue('source', 'manual');
                $ins->setValue('notes', $note);
                $ins->setValue('reviewer_id', $userId);
                $ins->setValue('review_date', Sql::datetime());
                $ins->insert();
            }
            self::logChange($id, $oldRating, $rating, 'manual', $user->login, $noteChanged);
        }
        return '';
    }

    /** Anzahl online geschalteter Artikel, die nach dem letzten Gesamtlauf geändert wurden (ihr Prüfstand stimmt nicht mehr, „?“). */
    public static function changedSinceLastScan(?int $clang = null): int
    {
        // je Seite: nach der letzten Prüfung dieser Seite geändert (Lauf oder Einzelprüfung); nie geprüfte Seiten zählen nicht als „geändert“
        // Mehrsprachig zählen nur die Seiten der Sprache (Standard: aktuelle Sprache), einsprachig alle wie bisher
        $n = 0;
        $only = self::isMultilingual() ? ' AND language_id = ' . (int) ($clang ?? self::clang()) : '';
        foreach (Sql::factory()->getArray('SELECT article_id AS id, language_id AS clang_id FROM ' . Core::TABLE_PREFIX . 'article_translation WHERE status = 1' . $only) as $a) {
            $checked = self::lastCheckTs((int) $a['id'], (int) $a['clang_id']);
            if ($checked > 0 && self::articleChanged((int) $a['id'], (int) $a['clang_id']) > $checked) {
                ++$n;
            }
        }
        return $n;
    }

    /** Katalogzeile eines Prüfschritts (Nummer, Titel) für die Chronik. @return array<string,mixed> */
    private static function catalogRow(int $id): array
    {
        return Sql::factory()->getArray('SELECT bitv_number, title FROM ' . Core::TABLE_PREFIX . 'bitv_test_catalog' . ' WHERE id = :i', ['i' => $id])[0] ?? [];
    }
}
