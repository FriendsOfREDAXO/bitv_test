<?php

/**
 * Automatische Prüfung: Seiten per HTTP abrufen, mit DOM-Regeln prüfen, Befunde speichern
 * und die Ergebnisse den Prüfschritten zuordnen.
 *
 * Grenzen: Geprüft wird nur, was sich aus dem ausgelieferten HTML ableiten lässt (kein JavaScript-Rendering,
 * keine Kontraste, keine Tastaturbedienung). Fehlende Befunde bedeuten daher nie „vollständig erfüllt“,
 * Ausnahme: rein formale Prüfungen (Sprachangabe). Manuelle Bewertungen haben immer Vorrang.
 */
namespace FriendsOfRedaxo\BitvTest;

use rex;
use rex_article;
use rex_config;
use rex_dir;
use rex_path;
use rex_sql;
use rex_sql_table;
use rex_yrewrite;

final class BitvScanner
{
    /** Schritt => Abdeckung der automatischen Prüfung: full = formal vollständig, partial = nur Teilaspekte (siehe BitvRules). */
    public const COVERAGE = BitvRules::COVERAGE;

    /** Regel => [Titel, Lösungshinweis] (siehe BitvRules). */
    public const RULES = BitvRules::RULES;

    /** @var array<string,int> */
    private static array $titles = [];

    // ------------------------------------------------------------------ URLs

    /**
     * @param int|null $clang null = alle Sprachen; sonst nur URLs dieser Sprache (URL-AddOn-URLs ohne Sprache zählen zur Hauptsprache)
     * @return list<array{url:string,article_id:?int,clang:int,type:string}>
     */
    public static function collectUrls(?int $clang = null): array
    {
        $content = BitvSettings::list('content');
        $excludeCats = array_map('intval', BitvSettings::list('exclude_cats'));
        $excludeArticles = array_map('intval', BitvSettings::lines('exclude_articles'));
        $patterns = BitvSettings::lines('exclude_urls');
        $out = [];

        if (in_array('html', $content, true)) {
            // Fehlerseiten (404) der Domains überspringen; nicht die Systemeinstellung des Cores, die auf die Startseite zeigen kann
            $notFound = [];
            if (class_exists('rex_yrewrite')) {
                // Die interne Domain „default“ zählt nicht, sobald es echte Domains gibt (ihre 404-Seite ist die Kern-Einstellung und zeigt im Standard auf die Startseite)
                $domains = rex_yrewrite::getDomains();
                $hasReal = [] !== array_filter(array_keys($domains), static fn ($n): bool => 'default' !== (string) $n);
                $starts = [];
                foreach ($domains as $name => $d) {
                    $starts[] = (int) $d->getStartId();
                    if ($hasReal && 'default' === (string) $name) {
                        continue;
                    }
                    $notFound[] = (int) $d->getNotfoundId();
                }
                // Nie die Startseite einer Domain ausschließen
                $notFound = array_values(array_diff($notFound, $starts));
            }
            // Ohne YRewrite fehlen die Spalten yrewrite_url_type / yrewrite_index: dann ohne sie abfragen (sonst „Column not found“)
            $artTable = rex_sql_table::get(rex::getTable('article'));
            $yrCols = $artTable->hasColumn('yrewrite_url_type') && $artTable->hasColumn('yrewrite_index');
            $rows = rex_sql::factory()->getArray('SELECT id, clang_id, path' . ($yrCols ? ', yrewrite_url_type, yrewrite_index' : ", '' AS yrewrite_url_type, 0 AS yrewrite_index") . ' FROM ' . rex::getTable('article') . (BitvSettings::get('scan_offline') ? '' : ' WHERE status = 1'));
            foreach ($rows as $a) {
                $id = (int) $a['id'];
                if (null !== $clang && (int) $a['clang_id'] !== $clang) {
                    continue;
                }
                if (in_array($id, $notFound, true) || in_array($id, $excludeArticles, true) || in_array((string) $a['yrewrite_url_type'], ['REDIRECTION_INTERNAL', 'REDIRECTION_EXTERNAL'], true) || -1 === (int) $a['yrewrite_index']) {
                    continue;
                }
                foreach ($excludeCats as $c) {
                    if ($id === $c || str_contains((string) $a['path'], '|' . $c . '|')) {
                        continue 2;
                    }
                }
                $url = self::articleUrl($id, (int) $a['clang_id']);
                if ('' === (string) $url) {
                    continue;
                }
                $out[$url] = ['url' => $url, 'article_id' => $id, 'clang' => (int) $a['clang_id'], 'type' => 'html'];
            }
        }
        if (in_array('yform', $content, true) && class_exists('Url\\Url')) {
            $main = BitvService::mainClang();
            try {
                $yRows = rex_sql::factory()->getArray('SELECT url, clang_id FROM ' . rex::getTable('url_generator_url'));
            } catch (\Throwable) {
                $yRows = rex_sql::factory()->getArray('SELECT url FROM ' . rex::getTable('url_generator_url')); // ältere URL-AddOn-Version ohne Sprachspalte
            }
            foreach ($yRows as $r) {
                $uc = (int) ($r['clang_id'] ?? 0);
                $uc = $uc > 0 ? $uc : $main;
                if (null !== $clang && $uc !== $clang) {
                    continue;
                }
                $url = str_starts_with((string) $r['url'], '//') ? 'https:' . $r['url'] : (string) $r['url'];
                if (!isset($out[$url])) {
                    $out[$url] = ['url' => $url, 'article_id' => null, 'clang' => $uc, 'type' => 'yform'];
                }
            }
        }
        // URL-Muster (Platzhalter *) ausschließen
        $out = array_filter($out, static function (array $u) use ($patterns): bool {
            $path = (string) parse_url($u['url'], PHP_URL_PATH);
            foreach ($patterns as $p) {
                if (fnmatch($p, $path) || fnmatch($p, $u['url'])) {
                    return false;
                }
            }
            return true;
        });
        // Startseiten und flache Pfade zuerst, damit ein Limit die wichtigsten Seiten behält
        usort($out, static fn (array $a, array $b): int => [substr_count((string) parse_url($a['url'], PHP_URL_PATH), '/'), $a['url']] <=> [substr_count((string) parse_url($b['url'], PHP_URL_PATH), '/'), $b['url']]);
        return array_values($out);
    }

    // ------------------------------------------------------------------ Lauf

    /**
     * Ganzer Lauf in einem Zug (Cronjob, API). Für das Backend gibt es den schrittweisen Weg (beginRun/stepRun),
     * damit keine einzelne Anfrage länger als das Zeitlimit des Servers läuft.
     *
     * @param int|null $timeBudget Sekunden, nach denen der Lauf sauber endet (null = unbegrenzt, z. B. Cronjob)
     * @param int|null $clang Sprache des Laufs (null = Hauptsprache; je Sprache ein eigener Lauf)
     * @return int Scan-ID
     */
    public static function run(string $trigger = 'manual', ?int $timeBudget = null, ?int $clang = null): int
    {
        @set_time_limit(0);
        $scanId = self::beginRun($trigger, $clang);
        $start = time();
        while (true) {
            $r = self::stepRun($scanId, 10);
            if ($r['finished'] || !empty($r['busy'])) {
                return $scanId; // busy: der Lauf wird gerade von einem anderen Prozess weitergeführt
            }
            if (null !== $timeBudget && time() - $start > $timeBudget) {
                self::finishRun($scanId, 'Zeitlimit erreicht nach ' . $r['done'] . ' von ' . $r['total'] . ' Seiten. Der Lauf wird nicht fortgesetzt; für größere Websites den Prüflauf im Backend (schrittweise) oder den Cronjob verwenden.');
                return $scanId;
            }
        }
    }

    /** Läuft gerade ein Prüflauf? Nur wenn seine Lauf-Datei in den letzten 2 Minuten weitergeschrieben wurde (hängengebliebene Läufe zählen nicht). */
    public static function isRunning(): bool
    {
        foreach (rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('bitv_test_scans') . " WHERE status = 'running'") as $r) {
            $f = self::runFile((int) $r['id']);
            if (is_file($f) && (int) filemtime($f) > time() - 120) {
                return true;
            }
        }
        return false;
    }

    private static function runFile(int $scanId): string
    {
        return rex_path::addonData('bitv_test', 'run_' . $scanId . '.json');
    }

    /** Legt einen Lauf an (Seitenliste und Zwischenstand liegen in einer Datei, nicht in der Datenbank). @return int Scan-ID */
    public static function beginRun(string $trigger = 'manual', ?int $clang = null): int
    {
        $clang = self::normalizeClang($clang);
        // Gesamtläufe nie doppelt starten (Cronjob, Backend, API): Unter einer kurzen Sperre wird ein laufender Gesamtlauf weitergeführt statt ein zweiter angelegt
        rex_dir::create(rex_path::addonData('bitv_test'));
        $gate = @fopen(rex_path::addonData('bitv_test', 'begin.lock'), 'c');
        if ($gate) {
            flock($gate, LOCK_EX);
        }
        try {
            return self::beginRunLocked($trigger, $clang);
        } finally {
            if ($gate) {
                flock($gate, LOCK_UN);
                fclose($gate);
            }
        }
    }

    /**
     * Wählt die Seiten für einen Lauf: zuerst nie geprüfte, dann die am längsten nicht geprüften.
     * So prüft jeder Lauf bei mehr Seiten als „Seiten pro Lauf“ die nächsten und nicht immer dieselben.
     *
     * @param list<array<string,mixed>> $all
     * @return list<array<string,mixed>>
     */
    private static function pickBatch(array $all, int $max, int $clang): array
    {
        if (count($all) <= $max) {
            return $all;
        }
        $seen = [];
        // Rotation nur nach Läufen derselben Sprache (Läufe ohne Sprache = Altbestand der Hauptsprache)
        foreach (rex_sql::factory()->getArray(
            'SELECT p.url, MAX(p.checked_at) c FROM ' . rex::getTable('bitv_test_pages') . ' p JOIN ' . rex::getTable('bitv_test_scans') . ' s ON s.id = p.scan_id WHERE ' . self::scanLangSql('s', ':c', ':m') . ' GROUP BY p.url',
            ['c' => $clang, 'm' => BitvService::mainClang()],
        ) as $r) {
            $seen[(string) $r['url']] = (string) $r['c'];
        }
        $order = [];
        foreach ($all as $i => $u) {
            $order[$i] = [$seen[(string) ($u['url'] ?? '')] ?? '', $i];
        }
        uasort($order, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $pick = array_slice(array_keys($order), 0, $max);
        sort($pick); // Reihenfolge der Seitenliste beibehalten
        return array_map(static fn (int $i): array => $all[$i], $pick);
    }

    /** SQL-Bedingung: Lauf (Alias $a) gehört zur Sprache; Läufe ohne Sprache (Altbestand) zählen zur Hauptsprache. */
    private static function scanLangSql(string $a, string $c, string $m): string
    {
        return '(' . $a . '.clang_id = ' . $c . ' OR (' . $a . '.clang_id IS NULL AND ' . $c . ' = ' . $m . '))';
    }

    /** Ungültige oder fehlende Sprache wird zur Hauptsprache. */
    private static function normalizeClang(?int $clang): int
    {
        return null !== $clang && \rex_clang::exists($clang) ? $clang : BitvService::mainClang();
    }

    /** Sprache eines Laufs: aus der Lauf-Datei, sonst aus der Scan-Zeile (NULL = Hauptsprache). */
    private static function runClang(int $scanId, ?array $st = null): int
    {
        if (null !== $st && isset($st['clang'])) {
            return (int) $st['clang'];
        }
        $row = rex_sql::factory()->getArray('SELECT clang_id FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :s', ['s' => $scanId])[0] ?? null;
        return self::normalizeClang(null !== ($row['clang_id'] ?? null) ? (int) $row['clang_id'] : null);
    }

    private static function beginRunLocked(string $trigger, int $clang): int
    {
        // Ein Lauf gleichzeitig, sprachübergreifend (gemeinsame Last, gemeinsame Lauf-Dateien)
        $active = self::activeRun();
        if ($active) {
            return $active;
        }
        // Ein unterbrochener Cronjob-Lauf (Prozess beendet, Zeitlimit, Neustart) wird weitergeführt statt neu begonnen (je Sprache)
        if ('cron' === $trigger && ($resume = self::resumableCronRun($clang))) {
            return $resume;
        }
        // Liegengebliebene Läufe als abgebrochen markieren: Backend-/API-Läufe nach einer Stunde, Cronjob-Läufe erst nach dem Wiederaufnahme-Fenster
        // (gerechnet ab der letzten Bewegung der Lauf-Datei, wie bei der Wiederaufnahme)
        $window = self::resumeWindow();
        $stale = [];
        foreach (rex_sql::factory()->getArray('SELECT id, trigger_by, started_at FROM ' . rex::getTable('bitv_test_scans') . " WHERE status = 'running'") as $r) {
            $file = self::runFile((int) $r['id']);
            if ('cron' === $r['trigger_by']) {
                $last = is_file($file) ? (int) filemtime($file) : (int) strtotime((string) $r['started_at']);
                $dead = $last < time() - $window;
            } else {
                $dead = (int) strtotime((string) $r['started_at']) < time() - 3600;
            }
            if ($dead) {
                $stale[] = (int) $r['id'];
                @unlink($file); // als failed markierte Läufe lassen keine Lauf-Datei zurück
                @unlink($file . '.cancel');
            }
        }
        if ($stale) {
            rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('bitv_test_scans') . " SET status = 'failed', finished_at = :now WHERE id IN (" . implode(',', $stale) . ')', ['now' => rex_sql::datetime()]);
        }
        self::cleanupFiles();
        $all = self::collectUrls($clang);
        $found = count($all);
        $urls = self::pickBatch($all, max(1, (int) BitvSettings::get('max_urls')), $clang);
        $prev = (int) BitvService::lastScanId($clang);
        $scan = rex_sql::factory();
        $scan->setTable(rex::getTable('bitv_test_scans'));
        $scan->setValue('clang_id', $clang);
        $scan->setValue('started_at', rex_sql::datetime());
        $scan->setValue('status', 'running');
        $scan->setValue('trigger_by', $trigger);
        $scan->setValue('urls_total', $found); // alle prüfbaren Seiten; geprüft werden höchstens max_urls (steht in der Notiz und in urls_done)
        $scan->insert();
        $scanId = (int) $scan->getLastId();
        rex_dir::create(dirname(self::runFile($scanId)));
        file_put_contents(self::runFile($scanId), json_encode(['urls' => $urls, 'i' => 0, 'total' => 0, 'new' => 0, 'pagesOk' => 0, 'evaluated' => [], 'stats' => [], 'titles' => [], 'prev' => $prev, 'found' => $found, 'blocked' => 0, 'clang' => $clang]));
        return $scanId;
    }

    /**
     * Prüft Seiten, bis das Zeitbudget aufgebraucht ist, und merkt sich den Stand.
     *
     * @return array{done:int,total:int,findings:int,finished:bool}
     */
    public static function stepRun(int $scanId, float $budget = 12): array
    {
        if (!is_file(self::runFile($scanId))) {
            return ['done' => 0, 'total' => 0, 'findings' => 0, 'finished' => true]; // unbekannter oder beendeter Lauf: nichts anlegen
        }
        // Sperre je Lauf: Cronjob, API, Backend und zwei Browser-Tabs führen denselben Lauf nie gleichzeitig weiter
        $lock = @fopen(self::runFile($scanId) . '.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return ['done' => 0, 'total' => 0, 'findings' => 0, 'finished' => false, 'busy' => true];
        }
        try {
            // Sprache des Laufs ausdrücklich setzen: Bewertungen, Verlauf und Chronik gehören sonst still zur Hauptsprache
            $clang = self::runClang($scanId);
            return BitvService::withClang($clang, static fn (): array => self::stepRunLocked($scanId, $budget));
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /** Ein Gesamtlauf, der gerade läuft (Lauf-Datei in den letzten 10 Minuten bewegt), sonst 0. */
    private static function activeRun(): int
    {
        $rows = rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('bitv_test_scans') . " WHERE status = 'running' AND trigger_by <> 'einzeln' ORDER BY id DESC LIMIT 5");
        foreach ($rows as $r) {
            $file = self::runFile((int) $r['id']);
            if (is_file($file) && filemtime($file) > time() - 600) {
                return (int) $r['id'];
            }
        }
        return 0;
    }

    /**
     * Wie lange ein unterbrochener Cronjob-Lauf wiederaufnehmbar bleibt: ein Prüfintervall (mindestens 36 Stunden),
     * damit die Wiederaufnahme auch bei wöchentlichem oder monatlichem Cronjob greift.
     */
    private static function resumeWindow(): int
    {
        $days = match ((string) BitvSettings::get('cron_interval')) {
            'daily' => 1,
            'monthly' => 31,
            default => 7,
        };
        return max(36 * 3600, $days * 86400);
    }

    /** Der offene Cronjob-Lauf, falls er noch Seiten übrig hat und innerhalb des Wiederaufnahme-Fensters liegt. */
    private static function resumableCronRun(int $clang): int
    {
        $row = rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('bitv_test_scans') . " s WHERE status = 'running' AND trigger_by = 'cron' AND " . self::scanLangSql('s', ':c', ':m') . ' ORDER BY id DESC LIMIT 1', ['c' => $clang, 'm' => BitvService::mainClang()])[0] ?? null;
        if (!$row) {
            return 0;
        }
        $file = self::runFile((int) $row['id']);
        $st = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($st) || (int) $st['i'] >= count($st['urls']) || filemtime($file) < time() - self::resumeWindow()) {
            return 0;
        }
        return (int) $row['id'];
    }

    private static function stepRunLocked(int $scanId, float $budget): array
    {
        @set_time_limit(60);
        $file = self::runFile($scanId);
        $st = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($st)) {
            return ['done' => 0, 'total' => 0, 'findings' => 0, 'finished' => true];
        }
        $prevFp = [];
        $prevPages = [];
        if ($st['prev']) {
            foreach (rex_sql::factory()->getArray('SELECT DISTINCT url FROM ' . rex::getTable('bitv_test_pages') . ' WHERE scan_id = :s', ['s' => $st['prev']]) as $r) {
                $prevPages[(string) $r['url']] = true;
            }
            foreach (rex_sql::factory()->getArray('SELECT DISTINCT fingerprint FROM ' . rex::getTable('bitv_test_findings') . ' WHERE scan_id = :s', ['s' => $st['prev']]) as $r) {
                $prevFp[$r['fingerprint']] = true;
            }
        }
        self::$titles = $st['titles'];
        $count = count($st['urls']);
        $started = microtime(true);
        while ($st['i'] < $count && microtime(true) - $started < $budget) {
            if (is_file($file . '.cancel')) {
                break;
            }
            $u = $st['urls'][$st['i']];
            $res = self::scanUrl($u);
            ++$st['i'];
            // Zugangsschutz, Wartungsmodus oder IP-Sperre: Antwortet die Website auf die ersten Seiten nur mit 401/403/503, wird nur die Sperrseite geprüft
            if (!$res['ok'] && isset($res['findings'][0]['message']) && preg_match('~HTTP (401|403|503)\)~', (string) $res['findings'][0]['message'])) {
                ++$st['blocked'];
            } elseif ($res['ok']) {
                $st['blocked'] = -1000; // mindestens eine Seite war abrufbar: kein Zugangsschutz
            }
            self::storePage($scanId, $u, $res['ok'], $res['findings'], (string) ($res['title'] ?? ''), $res['evaluated'] ?? []);
            if ($res['ok']) {
                ++$st['pagesOk'];
                foreach ($res['evaluated'] as $step) {
                    $st['evaluated'][$step] = true;
                }
            }
            foreach ($res['findings'] as $f) {
                // Ziffernfolgen in IDs (z. B. div#masonry796415417) wechseln bei jedem Aufruf: im Fingerabdruck durch einen Platzhalter ersetzen
                $f['fingerprint'] = self::fingerprint((string) $u['url'], (string) $f['rule'], $f['selector'] ?? null);
                // „neu“ nur für Seiten, die im Lauf davor schon geprüft wurden (bei wechselnder Seitenauswahl sind erstmals geprüfte Seiten nicht „neu“)
                $f['is_new'] = $st['prev'] && isset($prevPages[(string) $u['url']]) && !isset($prevFp[$f['fingerprint']]) ? 1 : 0;
                self::storeFinding($scanId, $u, $f);
                ++$st['total'];
                $st['new'] += $f['is_new'];
                if ($f['step'] && 'info' !== $f['severity']) {
                    $st['stats'][$f['step']][$f['severity']][$u['url']] = true;
                }
            }
            self::progress($scanId, $st['i'], $st['total'], $st['new']);
            if (0 === (int) $st['pagesOk'] && (int) ($st['blocked'] ?? 0) >= 3) {
                break; // sofort abbrechen, nicht erst am Ende des Zeitabschnitts (schnelle Sperrseiten wären sonst alle schon abgerufen)
            }
        }
        $st['titles'] = self::$titles;
        file_put_contents($file, json_encode($st));
        $finished = $st['i'] >= $count;
        if (is_file($file . '.cancel')) {
            self::finishRun($scanId, 'Abgebrochen nach ' . $st['i'] . ' von ' . $count . ' Seiten.');
            return ['done' => $st['i'], 'total' => $count, 'findings' => $st['total'], 'finished' => true];
        }
        if (0 === (int) $st['pagesOk'] && (int) ($st['blocked'] ?? 0) >= 3) {
            // Lauf abbrechen, bevor dutzende Befunde der Sperrseite entstehen
            self::finishRun($scanId, 'Abgebrochen: Die Website antwortet mit 401, 403 oder 503 (Zugangsschutz, Wartungsmodus oder IP-Sperre). Der Scanner kommt nicht an die Seiten. Bitte den Schutz für den Server selbst freigeben und erneut prüfen.');
            return ['done' => $st['i'], 'total' => $count, 'findings' => $st['total'], 'finished' => true];
        }
        if ($finished) {
            self::finishRun($scanId);
        }
        return ['done' => $st['i'], 'total' => $count, 'findings' => $st['total'], 'finished' => $finished];
    }

    /** Gehört der Lauf zu einer Sprache, auf die der angemeldete Benutzer Zugriff hat? (Lauf ohne Sprache = Hauptsprache) */
    public static function runAllowed(int $scanId): bool
    {
        $c = rex_sql::factory()->getArray('SELECT clang_id FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $scanId])[0]['clang_id'] ?? null;
        return in_array(null === $c ? BitvService::mainClang() : (int) $c, BitvService::allowedClangs(), true);
    }

    /** Bricht einen laufenden Lauf ab; die bis dahin geprüften Seiten bleiben als Ergebnis erhalten. */
    public static function cancelRun(int $scanId): void
    {
        $file = self::runFile($scanId);
        if (!is_file($file)) {
            return;
        }
        $lock = @fopen($file . '.lock', 'c');
        if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
            // Niemand führt den Lauf gerade weiter: unter der Sperre selbst beenden
            try {
                $st = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
                if (is_array($st)) {
                    self::finishRun($scanId, 'Abgebrochen nach ' . $st['i'] . ' von ' . count($st['urls']) . ' Seiten.');
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            return;
        }
        if ($lock) {
            fclose($lock);
        }
        // Ein anderer Prozess (z. B. der Cronjob) führt den Lauf gerade weiter: nur einen Merker setzen, der Prozess beendet den Lauf selbst
        @file_put_contents($file . '.cancel', '1');
    }

    /**
     * Fingerabdruck eines Befunds (Pfad, Regel, Selektor), einzige Stelle für alle Läufe, damit „neu“ überall gleich entscheidet.
     * Ziffernfolgen (div#masonry796415417) und Hex-IDs (#a3f9c01b2e) wechseln bei jedem Aufruf und werden durch einen Platzhalter ersetzt.
     */
    public static function fingerprint(string $url, string $rule, ?string $selector): string
    {
        $sel = preg_replace(['~(?=[0-9a-f]*\d)[0-9a-f]{8,}~i', '~\d{4,}~'], '#', (string) $selector);
        return sha1((string) parse_url($url, PHP_URL_PATH) . '|' . $rule . '|' . $sel);
    }

    /** Löscht liegengebliebene Dateien im Datenordner: Sperren ohne Lauf-Datei (älter als ein Tag) und Lauf-Dateien beendeter Läufe. */
    private static function cleanupFiles(): void
    {
        $dir = rex_path::addonData('bitv_test');
        if (!is_dir($dir)) {
            return;
        }
        $running = [];
        foreach (rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('bitv_test_scans') . " WHERE status = 'running'") as $r) {
            $running[(int) $r['id']] = true;
        }
        foreach (glob($dir . 'run_*.json*') ?: [] as $f) {
            if (!preg_match('~run_(\d+)\.json(\.lock|\.cancel)?$~', $f, $m)) {
                continue;
            }
            $id = (int) $m[1];
            if ('' === ($m[2] ?? '')) {
                if (!isset($running[$id])) {
                    @unlink($f); // Lauf nicht mehr „running“: Zwischenstand wird nicht gebraucht
                }
            } elseif (!is_file($dir . 'run_' . $id . '.json') && filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }

    /** Ab so vielen Seiten mit demselben Befund an derselben Stelle gilt er als wiederkehrend (Vorlage, Cookie-Banner) und wird einmal aufgeführt. */
    private const RECURRING_MIN_PAGES = 5;

    /**
     * Fasst Befunde zusammen, die auf mindestens $minPages Seiten dieselbe Regel, denselben Selektor und denselben Ausschnitt haben
     * (typisch: Kopf, Fuß, Cookie-Banner). Der erste bleibt aufgeführt, die übrigen werden nur markiert (recurring_of) und stehen weiter in den Seitenansichten.
     * Die Bewertung der Prüfschritte rechnet mit den Zahlen des Laufs vor dem Zusammenfassen.
     *
     * @return int Anzahl markierter Doppelter
     */
    private static function collapseRecurring(int $scanId, int $minPages): int
    {
        $removed = 0;
        $t = rex::getTable('bitv_test_findings');
        $groups = rex_sql::factory()->getArray(
            "SELECT rule, selector, MD5(COALESCE(snippet, '')) h, COUNT(DISTINCT url) n, MIN(id) keep_id FROM $t WHERE scan_id = :s AND selector IS NOT NULL AND selector <> '' AND url <> '' GROUP BY rule, selector, h HAVING n >= :m",
            ['s' => $scanId, 'm' => $minPages],
        );
        foreach ($groups as $g) {
            $where = 'scan_id = :s AND rule = :r AND selector = :sel AND MD5(COALESCE(snippet, \'\')) = :h';
            $params = ['s' => $scanId, 'r' => $g['rule'], 'sel' => $g['selector'], 'h' => $g['h']];
            // Nichts löschen: die übrigen Befunde der Gruppe verweisen auf den aufgeführten (Listen und Bericht zeigen nur diesen, Seitenansichten zählen alle)
            $mark = rex_sql::factory();
            $mark->setQuery("UPDATE $t SET recurring_of = :k WHERE $where AND id <> :k2", $params + ['k' => $g['keep_id'], 'k2' => $g['keep_id']]);
            $removed += $mark->getRows();
            // Kopf/Fuß/Navigation nur nennen, wenn der Selektor wirklich dort liegt (sonst steht fälschlich „Cookie-Banner“ bei Inhaltsfehlern)
            $inFrame = 1 === preg_match('#(^|[\s>+~])(header|footer|nav)\b|\[role=["\']?(banner|contentinfo|navigation)#i', (string) $g['selector']);
            $add = ' – wiederkehrend auf ' . (int) $g['n'] . ' Seiten' . ($inFrame ? ' (Kopf, Fuß oder Navigation)' : '') . ', in Listen und Bericht nur einmal aufgeführt.';
            rex_sql::factory()->setQuery("UPDATE $t SET message = CONCAT(message, :add) WHERE $where", $params + ['add' => $add]);
        }
        return $removed;
    }

    /**
     * Löscht Läufe, Befunde und Seitenstände über die eingestellte Aufbewahrung hinaus (Einstellung „Aufbewahrung der Läufe“, 0 = nie).
     * Die Aufbewahrung gilt je Sprache: Ein Lauf einer Sprache verdrängt nie den letzten Lauf einer anderen (Läufe ohne Sprache = Hauptsprache).
     */
    private static function prune(): void
    {
        $keep = (int) BitvSettings::get('keep_scans');
        if ($keep < 1) {
            return;
        }
        $main = BitvService::mainClang();
        $st = rex::getTable('bitv_test_scans');
        $langs = [];
        foreach (rex_sql::factory()->getArray("SELECT DISTINCT COALESCE(clang_id, $main) c FROM $st") as $r) {
            $langs[] = (int) $r['c'];
        }
        foreach ($langs as $c) {
            $lang = self::scanLangSql('s', ':c', ':m');
            $par = ['c' => $c, 'm' => $main];
            $ids = array_column(rex_sql::factory()->getArray("SELECT id FROM $st s WHERE status = 'done' AND trigger_by <> 'einzeln' AND $lang ORDER BY id DESC LIMIT " . $keep, $par), 'id'); // nur abgeschlossene Läufe zählen: Abbrüche dürfen den letzten vollständigen Lauf nicht verdrängen
            if (count($ids) < $keep) {
                continue;
            }
            $limit = (int) min($ids);
            // Läufe, die noch laufen (z. B. ein wiederaufnehmbarer Cronjob-Lauf), bleiben samt Seiten und Befunden erhalten
            $old = array_map('intval', array_column(rex_sql::factory()->getArray("SELECT id FROM $st s WHERE id < :l AND $lang AND status <> 'running'", $par + ['l' => $limit]), 'id'));
            foreach (array_chunk($old, 500) as $chunk) {
                $in = implode(',', $chunk);
                foreach (['bitv_test_findings', 'bitv_test_pages'] as $t) {
                    rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable($t) . ' WHERE scan_id IN (' . $in . ')');
                }
                rex_sql::factory()->setQuery("DELETE FROM $st WHERE id IN ($in)");
            }
        }
    }

    /** Schließt einen Lauf ab: doppelte Titel, Zähler, automatische Bewertung. */
    /**
     * Übernimmt für Seiten, die in diesem Lauf nicht geprüft wurden, Seitenzeile und Befunde aus dem Lauf davor
     * (Prüfzeit bleibt die ursprüngliche; „neu“ wird nicht gesetzt; Zusammenfassungen werden danach neu gebildet).
     *
     * @return bool true, wenn danach jede Seite der Seitenliste mindestens einmal geprüft ist
     */
    private static function carryForward(int $scanId, int $prev, int $clang): bool
    {
        $current = [];
        foreach (self::collectUrls($clang) as $u) {
            $current[$u['url']] = true;
        }
        $have = [];
        foreach (rex_sql::factory()->getArray('SELECT DISTINCT url FROM ' . rex::getTable('bitv_test_pages') . ' WHERE scan_id = :s', ['s' => $scanId]) as $r) {
            $have[(string) $r['url']] = true;
        }
        if ($prev > 0) {
            $take = [];
            foreach (rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_pages') . ' WHERE scan_id = :p', ['p' => $prev]) as $r) {
                $url = (string) $r['url'];
                if (isset($have[$url]) || !isset($current[$url])) {
                    continue; // in diesem Lauf geprüft oder nicht mehr in der Seitenliste
                }
                $i = rex_sql::factory();
                $i->setTable(rex::getTable('bitv_test_pages'));
                $i->setValue('scan_id', $scanId);
                foreach (['url', 'article_id', 'ok', 'errors', 'warnings', 'infos', 'checked_at', 'title', 'clang_id', 'evaluated'] as $col) {
                    $i->setValue($col, $r[$col] ?? null);
                }
                $i->insert();
                $take[$url] = true;
                $have[$url] = true;
            }
            foreach (array_chunk(array_keys($take), 100) as $chunk) {
                $params = ['p' => $prev];
                $in = [];
                foreach ($chunk as $n => $url) {
                    $params['u' . $n] = $url;
                    $in[] = ':u' . $n;
                }
                foreach (rex_sql::factory()->getArray('SELECT url, article_id, rule, step_number, severity, selector, snippet, message, fingerprint FROM ' . rex::getTable('bitv_test_findings') . ' WHERE scan_id = :p AND url IN (' . implode(',', $in) . ')', $params) as $f) {
                    $ins = rex_sql::factory();
                    $ins->setTable(rex::getTable('bitv_test_findings'));
                    $ins->setValue('scan_id', $scanId);
                    $ins->setValue('clang_id', $clang);
                    foreach (['url', 'article_id', 'rule', 'step_number', 'severity', 'selector', 'snippet', 'fingerprint'] as $col) {
                        $ins->setValue($col, $f[$col]);
                    }
                    // der Zusatz „wiederkehrend auf N Seiten“ wird beim Zusammenfassen neu angefügt
                    $ins->setValue('message', (string) preg_replace('~ – wiederkehrend auf \d+ Seiten.*$~us', '', (string) $f['message']));
                    $ins->setValue('is_new', 0);
                    $ins->insert();
                }
            }
        }
        return [] === array_diff_key($current, $have);
    }

    public static function finishRun(int $scanId, string $note = ''): void
    {
        $file = self::runFile($scanId);
        $st = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($st)) {
            return;
        }
        // Alles Weitere im Kontext der Lauf-Sprache: carryForward, Zusammenfassen, Verlauf, Chronik und Auto-Bewertung gehören zu ihrer Run-Zeile
        $clang = self::runClang($scanId, $st);
        BitvService::withClang($clang, static function () use ($scanId, $note, $file, $st, $clang): void {
            self::finishRunIn($scanId, $note, $file, $st, $clang);
        });
    }

    /** @param array<string,mixed> $st */
    private static function finishRunIn(int $scanId, string $note, string $file, array $st, int $clang): void
    {
        $total = (int) $st['total'];
        $stats = $st['stats'];
        // „partial“: abgebrochen oder zeitbegrenzt, hat nur einen Teil der Seiten gesehen und zählt nicht als letzter Gesamtlauf
        $complete = (int) $st['i'] >= count($st['urls']);
        $status = $st['i'] > 0 && (int) $st['pagesOk'] > 0 ? ($complete ? 'done' : 'partial') : 'failed';
        $limited = (int) ($st['found'] ?? 0) > count($st['urls']);
        if ($limited) {
            $note = trim($note . ' Seitenlimit: ' . count($st['urls']) . ' von ' . (int) $st['found'] . ' prüfbaren Seiten in diesem Lauf geprüft (Einstellung „Umfang“ → Höchstzahl der Seiten); die übrigen Seiten behalten ihren Stand aus dem Lauf davor.');
        }
        // Wechselnde Seitenauswahl: Seiten, die in diesem Lauf nicht dran waren, behalten Befunde und Prüfzeit aus dem Lauf davor.
        // So enthält jeder abgeschlossene Lauf die ganze Website, und Befunde, Dashboard, API und Strukturspalte arbeiten wie bei einem Gesamtlauf.
        $covered = !$limited && $complete;
        if ('done' === $status && $limited) {
            $covered = self::carryForward($scanId, (int) ($st['prev'] ?? 0), $clang);
        }
        $pageTable = rex::getTable('bitv_test_pages');
        if ('failed' !== $status) {
            // doppelte Seitentitel über alle Seiten des Laufs (auch die übernommenen)
            foreach (rex_sql::factory()->getArray("SELECT title, COUNT(*) n FROM $pageTable WHERE scan_id = :s AND ok = 1 AND title IS NOT NULL AND title <> '' GROUP BY title HAVING COUNT(*) > 1", ['s' => $scanId]) as $d) {
                self::storeFinding($scanId, ['url' => '', 'article_id' => null, 'clang' => $clang], [
                    'rule' => 'title-duplicate', 'step' => '9.2.4.2', 'severity' => 'warning', 'selector' => 'head > title',
                    'snippet' => '<title>' . $d['title'] . '</title>', 'message' => 'Der Seitentitel „' . $d['title'] . '“ wird auf ' . $d['n'] . ' Seiten verwendet.',
                    'fingerprint' => sha1('title-duplicate|' . $d['title']), 'is_new' => 0,
                ]);
            }
        }
        if (BitvSettings::get('collapse_recurring')) {
            $removed = self::collapseRecurring($scanId, self::RECURRING_MIN_PAGES);
            if ($removed > 0) {
                $note = trim($note . ' Wiederkehrende Befunde (Kopf, Fuß, Cookie-Banner) sind nur einmal aufgeführt (' . $removed . ' Doppelte zusammengefasst, die Seiten bleiben einsehbar).');
            }
        }
        $ft = rex::getTable('bitv_test_findings');
        $total = (int) (rex_sql::factory()->getArray("SELECT COUNT(*) c FROM $ft WHERE scan_id = :s AND recurring_of IS NULL", ['s' => $scanId])[0]['c'] ?? 0);
        $st['new'] = (int) (rex_sql::factory()->getArray("SELECT COUNT(*) c FROM $ft WHERE scan_id = :s AND is_new = 1 AND recurring_of IS NULL", ['s' => $scanId])[0]['c'] ?? 0);
        $pagesOkAll = (int) (rex_sql::factory()->getArray("SELECT COUNT(*) c FROM $pageTable WHERE scan_id = :s AND ok = 1", ['s' => $scanId])[0]['c'] ?? 0);
        if ('done' === $status) {
            // Stand je Schritt aus allen Befunden des Laufs (auch den übernommenen)
            $stats = [];
            foreach (rex_sql::factory()->getArray("SELECT step_number, severity, url FROM $ft WHERE scan_id = :s AND step_number IS NOT NULL AND step_number <> '' AND url <> '' AND severity <> 'info'", ['s' => $scanId]) as $f) {
                $stats[$f['step_number']][$f['severity']][$f['url']] = true;
            }
            foreach (rex_sql::factory()->getArray("SELECT title FROM $pageTable WHERE scan_id = :s AND ok = 1 AND title <> '' GROUP BY title HAVING COUNT(*) > 1", ['s' => $scanId]) as $d) {
                $stats['9.2.4.2']['warning']['dup:' . $d['title']] = true;
            }
        }
        $fin = rex_sql::factory();
        $fin->setTable(rex::getTable('bitv_test_scans'));
        $fin->setWhere(['id' => $scanId]);
        $fin->setValue('finished_at', rex_sql::datetime());
        $fin->setValue('status', $status);
        $fin->setValue('urls_done', $st['i']);
        $fin->setValue('findings_total', $total);
        $fin->setValue('findings_new', $st['new']);
        $fin->setValue('note', $note);
        $fin->update();
        // Der Tagesstand und die automatische Bewertung brauchen einen Stand für die ganze Website (alle Seiten mindestens einmal geprüft)
        if ('done' === $status && $covered) {
            BitvService::snapshot();
        }
        if ('failed' !== $status) {
            $d = 'done' === $status ? BitvEvents::diffToPrevious($scanId) : null; // Teillauf: kein Vergleich
            $trigger = (string) (rex_sql::factory()->getArray('SELECT trigger_by FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :s', ['s' => $scanId])[0]['trigger_by'] ?? '');
            BitvEvents::record('scan', ['trigger' => $trigger, 'urls' => (int) $st['i'], 'findings' => $total, 'new' => $d['new'] ?? null, 'fixed' => $d['fixed'] ?? null], null, null, $scanId);
        }
        self::prune();
        if ('done' === $status && $covered && $pagesOkAll > 0) {
            // Geprüfte Schritte aus den Seiten dieses Laufs (auch den übernommenen), nicht aus einer Liste, die nur wächst:
            // Ist die Seite gelöscht oder ausgeschlossen, die einen Schritt ausgelöst hat, zählt er nicht mehr.
            self::applyRatings($scanId, self::evaluatedSteps($scanId, $clang), $stats, $pagesOkAll);
        }
        @unlink($file);
        @unlink($file . '.cancel');
        // Die Lock-Datei bleibt liegen: Wer die Sperre hält, darf sie nie löschen (ein zweiter Prozess bekäme sonst eine eigene Sperre auf einer neuen Datei)
    }

    /**
     * Einzelne Seite prüfen (Adresse oder Pfad der eigenen Website). Läuft getrennt vom Gesamtlauf:
     * keine Auto-Bewertung, kein Einfluss auf Prozentwerte und Bericht.
     *
     * @return int|string Scan-ID oder Fehlermeldung
     */
    public static function runSingle(string $input, int $clang = 1): int|string
    {
        $clang = self::normalizeClang($clang);
        return BitvService::withClang($clang, fn (): int|string => self::runSingleIn($input, $clang));
    }

    private static function runSingleIn(string $input, int $clang): int|string
    {
        $input = trim($input);
        if ('' === $input) {
            return 'Bitte eine Adresse oder einen Pfad eingeben.';
        }
        $hosts = self::siteHosts();
        $base = '';
        if (class_exists('rex_yrewrite')) {
            $default = rex_yrewrite::getDefaultDomain();
            $base = $default ? rtrim($default->getUrl(), '/') : '';
        }
        if ('' === $base) {
            $base = rtrim((string) rex::getServer(), '/');
        }
        $url = str_starts_with($input, '/') ? $base . $input : (preg_match('~^https?://~i', $input) ? $input : 'https://' . $input);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!BitvTools::urlSyntaxOk($url) || '' === $host || !isset($hosts[$host])) {
            return 'Es können nur Seiten dieser Website geprüft werden (' . implode(', ', array_keys($hosts)) . ').';
        }
        $articleId = null;
        foreach (self::collectUrls() as $u) { // alle Sprachen: die Adresse bestimmt die Sprache
            if ($u['url'] === $url || rtrim($u['url'], '/') === rtrim($url, '/')) {
                $articleId = $u['article_id'];
                $url = $u['url'];
                if ((int) $u['clang'] !== $clang) {
                    return BitvService::withClang((int) $u['clang'], fn (): int|string => self::runSingleIn($url, (int) $u['clang']));
                }
                break;
            }
        }
        $scan = rex_sql::factory();
        $scan->setTable(rex::getTable('bitv_test_scans'));
        $scan->setValue('clang_id', $clang);
        $scan->setValue('started_at', rex_sql::datetime());
        $scan->setValue('status', 'running');
        $scan->setValue('trigger_by', 'einzeln');
        $scan->setValue('urls_total', 1);
        $scan->insert();
        $scanId = (int) $scan->getLastId();
        self::$titles = [];
        $res = self::scanUrl(['url' => $url, 'article_id' => $articleId, 'type' => 'html']);
        self::storePage($scanId, ['url' => $url, 'article_id' => $articleId, 'clang' => $clang], $res['ok'], $res['findings'], (string) ($res['title'] ?? ''), $res['evaluated'] ?? []);
        $n = 0;
        foreach ($res['findings'] as $f) {
            $f['fingerprint'] = self::fingerprint((string) $url, (string) $f['rule'], $f['selector'] ?? null);
            $f['is_new'] = 0;
            self::storeFinding($scanId, ['url' => $url, 'article_id' => $articleId, 'clang' => $clang], $f);
            ++$n;
        }
        $fin = rex_sql::factory();
        $fin->setTable(rex::getTable('bitv_test_scans'));
        $fin->setWhere(['id' => $scanId]);
        $fin->setValue('finished_at', rex_sql::datetime());
        $fin->setValue('status', 'done');
        $fin->setValue('urls_done', 1);
        $fin->setValue('findings_total', $n);
        $fin->update();
        $err = count(array_filter($res['findings'], static fn (array $f): bool => 'error' === $f['severity']));
        $warn = count(array_filter($res['findings'], static fn (array $f): bool => 'warning' === $f['severity']));
        if ($articleId) {
            BitvService::setRescan((int) $articleId, (int) $clang, $err, $warn);
        }
        BitvEvents::record('check', ['errors' => $err, 'warnings' => $warn, 'findings' => $n], $articleId ? (int) $articleId : null, (string) $url, $scanId);
        return $scanId;
    }

    /**
     * Ausgewählte Artikel prüfen (Auswahl über die REDAXO-Linkmap). Läuft getrennt vom Gesamtlauf wie runSingle().
     *
     * @param list<int> $articleIds
     * @return int|string Scan-ID oder Fehlermeldung
     */
    public static function runSelected(array $articleIds, int $clang = 1): int|string
    {
        $clang = self::normalizeClang($clang);
        $articleIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $articleIds)))), 0, 50);
        if (!$articleIds) {
            return 'Bitte mindestens eine Seite über die Linkmap auswählen.';
        }
        $targets = [];
        $skipped = [];
        foreach ($articleIds as $id) {
            $a = rex_article::get($id, $clang);
            $url = $a && ($a->isOnline() || BitvSettings::get('scan_offline')) ? self::articleUrl($id, $clang) : '';
            if ('' === $url) {
                $skipped[] = $a ? $a->getName() : '#' . $id;
                continue;
            }
            $targets[] = ['url' => $url, 'article_id' => $id, 'clang' => $clang];
        }
        if (!$targets) {
            return 'Die gewählten Seiten sind offline oder haben keine öffentliche Adresse: ' . implode(', ', $skipped) . '.';
        }
        return self::runTargets($targets, $skipped, $clang);
    }

    /**
     * Seiten über ihre Adresse prüfen (auch dynamische Seiten des URL-AddOns). Nur Adressen der eigenen Domains.
     *
     * @param list<string> $urls
     * @param int|null $clang Sprache der Seiten; null = Sprache aus der Seitenliste (Adressen unbekannter Seiten: Hauptsprache)
     * @return int|string Scan-ID oder Fehlermeldung
     */
    public static function runUrls(array $urls, ?int $clang = null): int|string
    {
        $hosts = self::siteHosts();
        $known = [];
        foreach (self::collectUrls($clang) as $u) {
            $known[$u['url']] = $u;
        }
        $targets = [];
        foreach (array_slice(array_values(array_unique(array_filter(array_map('trim', $urls)))), 0, 50) as $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (!BitvTools::urlSyntaxOk($url) || '' === $host || !isset($hosts[$host])) {
                continue;
            }
            $targets[] = ['url' => $url, 'article_id' => $known[$url]['article_id'] ?? null, 'clang' => (int) ($known[$url]['clang'] ?? $clang ?? BitvService::mainClang())];
        }
        return $targets ? self::runTargets($targets, [], $clang ?? (int) $targets[0]['clang']) : 'Keine gültige Adresse dieser Website ausgewählt.';
    }

    /** @param list<array{url:string,article_id:?int,clang:int}> $targets @param list<string> $skipped */
    private static function runTargets(array $targets, array $skipped, int $clang): int
    {
        $scan = rex_sql::factory();
        $scan->setTable(rex::getTable('bitv_test_scans'));
        $scan->setValue('clang_id', $clang);
        $scan->setValue('started_at', rex_sql::datetime());
        $scan->setValue('status', 'running');
        $scan->setValue('trigger_by', 'einzeln');
        $scan->setValue('urls_total', count($targets));
        $scan->setValue('note', $skipped ? 'Nicht geprüft (offline oder ohne Adresse): ' . implode(', ', $skipped) : null);
        $scan->insert();
        $scanId = (int) $scan->getLastId();
        self::$titles = [];
        $total = 0;
        $blocked = $pagesOk = $doneCount = 0;
        $blockedNote = null;
        foreach ($targets as $t) {
            $url = $t['url'];
            $id = $t['article_id'];
            $res = self::scanUrl(['url' => $url, 'article_id' => $id, 'type' => $id ? 'html' : 'yform']);
            ++$doneCount;
            // Zugangsschutz, Wartungsmodus oder IP-Sperre: nach drei Sperrantworten ohne eine abrufbare Seite sofort abbrechen
            if (!$res['ok'] && isset($res['findings'][0]['message']) && preg_match('~HTTP (401|403|503)\)~', (string) $res['findings'][0]['message'])) {
                ++$blocked;
            } elseif ($res['ok']) {
                ++$pagesOk;
            }
            self::storePage($scanId, ['url' => $url, 'article_id' => $id, 'clang' => (int) $t['clang']], $res['ok'], $res['findings'], (string) ($res['title'] ?? ''), $res['evaluated'] ?? []);
            $err = $warn = 0;
            foreach ($res['findings'] as $f) {
                $f['fingerprint'] = self::fingerprint((string) $url, (string) $f['rule'], $f['selector'] ?? null);
                $f['is_new'] = 0;
                self::storeFinding($scanId, ['url' => $url, 'article_id' => $id, 'clang' => (int) $t['clang']], $f);
                ++$total;
                $err += 'error' === $f['severity'] ? 1 : 0;
                $warn += 'warning' === $f['severity'] ? 1 : 0;
            }
            if ($id) {
                BitvService::setRescan((int) $id, (int) $t['clang'], $err, $warn);
            }
            BitvService::withClang((int) $t['clang'], static function () use ($err, $warn, $res, $id, $url, $scanId): void {
                BitvEvents::record('check', ['errors' => $err, 'warnings' => $warn, 'findings' => count($res['findings'])], $id ? (int) $id : null, (string) $url, $scanId);
            });
            if (0 === $pagesOk && $blocked >= 3) {
                $blockedNote = 'Abgebrochen: Die Website antwortet mit 401, 403 oder 503 (Zugangsschutz, Wartungsmodus oder IP-Sperre). Bitte den Schutz für den Server selbst freigeben und erneut prüfen.';
                break;
            }
        }
        $fin = rex_sql::factory();
        $fin->setTable(rex::getTable('bitv_test_scans'));
        $fin->setWhere(['id' => $scanId]);
        $fin->setValue('finished_at', rex_sql::datetime());
        $fin->setValue('status', null === $blockedNote ? 'done' : 'failed');
        if (null !== $blockedNote) {
            $fin->setValue('note', $blockedNote);
        }
        $fin->setValue('urls_done', $doneCount);
        $fin->setValue('findings_total', $total);
        $fin->update();
        return $scanId;
    }

    /** Prüft nach dem Speichern eines Artikels nur diese Seite und ersetzt ihre Befunde im letzten Lauf. */
    public static function rescanArticle(int $articleId, int $clang): void
    {
        BitvService::withClang($clang, fn () => self::rescanArticleIn($articleId, $clang));
    }

    private static function rescanArticleIn(int $articleId, int $clang): void
    {
        $last = (int) BitvService::lastScanId($clang); // letzter Lauf dieser Sprache
        $url = self::articleUrl($articleId, $clang);
        if (!$last || '' === $url) {
            return;
        }
        $found = array_values(array_filter(self::collectUrls($clang), static fn (array $u): bool => $u['url'] === $url));
        if (!$found) {
            return;
        }
        $res = self::scanUrl($found[0]);
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('bitv_test_findings') . ' WHERE scan_id = :s AND url = :u', ['s' => $last, 'u' => $url]);
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('bitv_test_pages') . ' WHERE scan_id = :s AND url = :u', ['s' => $last, 'u' => $url]);
        self::storePage($last, $found[0], $res['ok'], $res['findings'], (string) ($res['title'] ?? ''), $res['evaluated'] ?? []);
        foreach ($res['findings'] as $f) {
            $f['fingerprint'] = self::fingerprint((string) $url, (string) $f['rule'], $f['selector'] ?? null);
            $f['is_new'] = 0;
            self::storeFinding($last, $found[0], $f);
        }
        // war der aufgeführte Befund einer Gruppe auf dieser Seite, wird jeder verwaiste Verweis wieder ein eigener Befund
        rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('bitv_test_findings') . ' f LEFT JOIN ' . rex::getTable('bitv_test_findings') . ' r ON r.id = f.recurring_of SET f.recurring_of = NULL WHERE f.scan_id = :s AND f.recurring_of IS NOT NULL AND r.id IS NULL', ['s' => $last]);
        $n = (int) (rex_sql::factory()->getArray('SELECT COUNT(*) c FROM ' . rex::getTable('bitv_test_findings') . ' WHERE scan_id = :s AND recurring_of IS NULL', ['s' => $last])[0]['c'] ?? 0);
        rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('bitv_test_scans') . ' SET findings_total = :n WHERE id = :s', ['n' => $n, 's' => $last]);
        $err = count(array_filter($res['findings'], static fn (array $f): bool => 'error' === $f['severity']));
        $warn = count(array_filter($res['findings'], static fn (array $f): bool => 'warning' === $f['severity']));
        BitvService::setRescan((int) $articleId, (int) $clang, $err, $warn);
        BitvEvents::record('check', ['errors' => $err, 'warnings' => $warn, 'findings' => count($res['findings'])], (int) $articleId, (string) ($found[0]['url'] ?? ''), $last); // Befunde dieser Seite, nicht des ganzen Laufs
    }

    /** Merkt sich, dass eine Seite geprüft wurde (auch ohne Befunde). */
    private static function storePage(int $scanId, array $u, bool $ok, array $findings, string $title = '', array $evaluated = []): void
    {
        $c = ['error' => 0, 'warning' => 0, 'info' => 0];
        foreach ($findings as $f) {
            ++$c[$f['severity']];
        }
        $i = rex_sql::factory();
        $i->setTable(rex::getTable('bitv_test_pages'));
        $i->setValue('scan_id', $scanId);
        $i->setValue('url', mb_substr((string) $u['url'], 0, 500));
        $i->setValue('article_id', $u['article_id'] ?? null);
        $i->setValue('ok', $ok ? 1 : 0);
        $i->setValue('errors', $c['error']);
        $i->setValue('warnings', $c['warning']);
        $i->setValue('infos', $c['info']);
        $i->setValue('checked_at', rex_sql::datetime());
        $i->setValue('title', '' !== $title ? mb_substr($title, 0, 255) : null);
        $i->setValue('clang_id', (int) ($u['clang'] ?? BitvService::clang()));
        // Geprüfte Schritte je Seite: Nur eine abrufbare Seite hat etwas geprüft (NULL = unbekannt). So zählen Schritte nur, solange es eine Seite gibt, die sie auslöst.
        $i->setValue('evaluated', $ok ? json_encode(array_values(array_unique(array_map('strval', $evaluated)))) : null);
        $i->insert();
    }

    private static function progress(int $scanId, int $done, int $total, int $new): void
    {
        $u = rex_sql::factory();
        $u->setTable(rex::getTable('bitv_test_scans'));
        $u->setWhere(['id' => $scanId]);
        $u->setValue('urls_done', $done);
        $u->setValue('findings_total', $total);
        $u->setValue('findings_new', $new);
        $u->update();
    }

    /** @param array<string,mixed> $u @param array<string,mixed> $f */
    private static function storeFinding(int $scanId, array $u, array $f): void
    {
        $i = rex_sql::factory();
        $i->setTable(rex::getTable('bitv_test_findings'));
        $i->setValue('scan_id', $scanId);
        $i->setValue('url', mb_substr((string) $u['url'], 0, 500));
        $i->setValue('article_id', $u['article_id'] ?? null);
        $i->setValue('clang_id', (int) ($u['clang'] ?? BitvService::clang()));
        $i->setValue('rule', $f['rule']);
        $i->setValue('step_number', $f['step']);
        $i->setValue('severity', $f['severity']);
        $i->setValue('selector', isset($f['selector']) ? mb_substr((string) $f['selector'], 0, 500) : null);
        $i->setValue('snippet', isset($f['snippet']) ? mb_substr((string) $f['snippet'], 0, 400) : null);
        $i->setValue('message', mb_substr((string) $f['message'], 0, 500));
        $i->setValue('fingerprint', $f['fingerprint']);
        $i->setValue('is_new', $f['is_new']);
        $i->insert();
    }

    // ------------------------------------------------------------------ Seite prüfen

    /**
     * @param array{url:string,article_id:?int,type:string} $u
     * @return array{ok:bool,findings:list<array<string,mixed>>,evaluated:list<string>}
     */
    public static function scanUrl(array $u): array
    {
        $r = self::fetch($u['url']);
        if (null === $r || $r['status'] >= 400 || '' === trim($r['body'])) {
            return ['ok' => false, 'evaluated' => [], 'findings' => [[
                'rule' => 'http-status', 'step' => null, 'severity' => 'warning', 'selector' => null, 'snippet' => null,
                'message' => (null !== $r && $r['status'] < 400
                    ? 'Die Seite liefert eine leere Antwort (HTTP ' . $r['status'] . ')'
                    : 'Seite nicht abrufbar' . (null === $r ? ' (keine Antwort)' : ' (HTTP ' . $r['status'] . ')')) . '. Sie wurde nicht geprüft.',
            ]]];
        }
        $res = BitvRules::analyze($r['body'], [
            'content' => BitvSettings::list('content'),
            'exclude_selectors' => BitvSettings::lines('exclude_selectors'),
            'generic_links' => BitvSettings::lines('generic_links'),
            'url' => $u['url'],
            'pdf_status' => static fn (string $href): ?string => BitvMedia::statusForUrl($href),
            'pdf_note' => static fn (string $href): string => (string) BitvMedia::noteForUrl($href),
        ]);
        if ('' !== $res['title']) {
            self::$titles[$res['title']] = (self::$titles[$res['title']] ?? 0) + 1; // doppelte Titel über alle Seiten erkennen
        }
        return ['ok' => true, 'findings' => $res['findings'], 'evaluated' => $res['evaluated'], 'title' => (string) $res['title']];
    }

    // ------------------------------------------------------------------ Auto-Bewertung

    /**
     * Prüfschritte, die mindestens eine abrufbare Seite des Laufs geprüft hat (aus den Seiten des Laufs, auch den übernommenen).
     * Seiten aus einem Lauf vor 0.61.1 kennen ihre Schritte nicht (NULL): Solange es solche Seiten gibt, gilt zusätzlich der alte Sammelstand
     * aus rex_config. Er wird verworfen, sobald jede Seite ihre Schritte kennt (spätestens nach einer Runde über alle Seiten).
     *
     * @return list<string>
     */
    private static function evaluatedSteps(int $scanId, int $clang): array
    {
        $steps = [];
        $unknown = false;
        foreach (rex_sql::factory()->getArray('SELECT evaluated FROM ' . rex::getTable('bitv_test_pages') . ' WHERE scan_id = :s AND ok = 1 AND clang_id = :c', ['s' => $scanId, 'c' => $clang]) as $r) {
            if (null === $r['evaluated']) {
                $unknown = true;
                continue;
            }
            $list = json_decode((string) $r['evaluated'], true);
            foreach (is_array($list) ? $list : [] as $step) {
                $steps[(string) $step] = true;
            }
        }
        $legacy = json_decode((string) rex_config::get('bitv_test', 'scan_evaluated', '[]'), true);
        if ($unknown) {
            foreach (is_array($legacy) ? $legacy : [] as $step) {
                $steps[(string) $step] = true;
            }
        } elseif (rex_config::has('bitv_test', 'scan_evaluated')) {
            rex_config::remove('bitv_test', 'scan_evaluated');
        }
        return array_map('strval', array_keys($steps));
    }

    /**
     * @param list<string> $evaluated Schritt-Nummern, die in diesem Lauf geprüft wurden
     * @param array<string,array<string,array<string,bool>>> $stats Schritt => Schweregrad => Seiten
     */
    private static function applyRatings(int $scanId, array $evaluated, array $stats, int $pages): void
    {
        $catalog = [];
        foreach (rex_sql::factory()->getArray('SELECT id, bitv_number FROM ' . rex::getTable('bitv_test_catalog')) as $r) {
            $catalog[$r['bitv_number']] = (int) $r['id'];
        }
        $runId = BitvService::runId(BitvService::clang()); // Lauf-Sprache (von finishRun gesetzt)
        // Eine automatische Bewertung wird zurückgenommen, wenn keine Seite den Schritt mehr prüft (zum Beispiel die einzige Seite mit Video wurde gelöscht).
        // Manuelle Bewertungen bleiben.
        foreach (rex_sql::factory()->getArray('SELECT r.id, r.rating, r.catalog_id, c.bitv_number FROM ' . rex::getTable('bitv_test_results') . ' r JOIN ' . rex::getTable('bitv_test_catalog') . " c ON c.id = r.catalog_id WHERE r.test_id = :t AND r.source = 'auto'", ['t' => $runId]) as $r) {
            if (!in_array((string) $r['bitv_number'], $evaluated, true)) {
                rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('bitv_test_results') . ' WHERE id = :i', ['i' => (int) $r['id']]);
                BitvService::logChange((int) $r['catalog_id'], (string) $r['rating'], '', 'auto', null);
            }
        }
        foreach ($evaluated as $number) {
            if (!isset($catalog[$number], self::COVERAGE[$number])) {
                continue;
            }
            $existing = rex_sql::factory()->getArray('SELECT id, source, rating FROM ' . rex::getTable('bitv_test_results') . ' WHERE test_id = :t AND catalog_id = :c', ['t' => $runId, 'c' => $catalog[$number]])[0] ?? null;
            if ($existing && 'manual' === $existing['source']) {
                continue; // manuelle Bewertung hat Vorrang
            }
            $err = count($stats[$number]['error'] ?? []);
            $warn = count(array_diff_key($stats[$number]['warning'] ?? [], $stats[$number]['error'] ?? []));
            if (0 === $err) {
                // Ohne Fehler wird nie aufgewertet: nur formal vollständig prüfbare Schritte (COVERAGE full) ohne jeden Befund gelten als erfüllt.
                // Alles andere bleibt ungeprüft; eine frühere automatische Bewertung wird zurückgenommen.
                if ('full' === self::COVERAGE[$number] && 0 === $warn) {
                    $rating = 'passed';
                } else {
                    if ($existing && 'auto' === $existing['source']) {
                        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('bitv_test_results') . ' WHERE id = :i', ['i' => $existing['id']]);
                        BitvService::logChange($catalog[$number], (string) $existing['rating'], '', 'auto', null);
                    }
                    continue;
                }
            } else {
                // Ein Fehler auf einer Seite heißt „nicht (voll) erfüllt“; der Anteil betroffener Seiten stuft nur weiter ab, mildert aber nie auf „eher erfüllt“.
                $share = $err / max(1, $pages);
                $rating = match (true) {
                    $share >= 0.5 => 'failed',
                    $share >= 0.2 => 'mostly_failed',
                    default => 'partially_passed',
                };
            }
            $note = 'Automatisch geprüft am ' . date('d.m.Y H:i') . ': ' . ($err + $warn ? $err . ' Seiten mit Fehlern, ' . $warn . ' mit Hinweisen' : 'keine Befunde') . ' bei ' . $pages . ' Seiten.'
                . ('partial' === self::COVERAGE[$number] ? ' Nur Teilaspekte prüfbar, bitte manuell ergänzen.' : '');
            if ($existing) {
                rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('bitv_test_results') . ' WHERE id = :i', ['i' => $existing['id']]);
            }
            $ins = rex_sql::factory();
            $ins->setTable(rex::getTable('bitv_test_results'));
            $ins->setValue('test_id', $runId);
            $ins->setValue('catalog_id', $catalog[$number]);
            $ins->setValue('rating', $rating);
            $ins->setValue('status', 'completed');
            $ins->setValue('findings', '');
            $ins->setValue('notes', $note);
            $ins->setValue('source', 'auto');
            $ins->setValue('review_date', rex_sql::datetime());
            $ins->insert();
            if (!$existing || $existing['rating'] !== $rating) {
                BitvService::logChange($catalog[$number], (string) ($existing['rating'] ?? ''), $rating, 'auto', null);
            }
        }
    }

    // ------------------------------------------------------------------ Helfer

    /**
     * Vollständige Adresse eines Artikels. Ohne YRewrite-Domain liefert YRewrite nur den Pfad („/pfad/“): dann wird die Server-Adresse
     * der Website (rex::getServer()) vorangestellt, sonst wäre jede Seite „nicht abrufbar“.
     */
    private static function articleUrl(int $id, int $clang): string
    {
        $url = class_exists('rex_yrewrite') ? (string) rex_yrewrite::getFullUrlByArticleId($id, $clang) : '';
        if ('' === $url) {
            return '';
        }
        if (!preg_match('~^https?://~i', $url)) {
            $server = rtrim((string) rex::getServer(), '/');
            return preg_match('~^https?://~i', $server) ? $server . '/' . ltrim($url, '/') : '';
        }
        return $url;
    }

    /**
     * Hosts der eigenen Website (YRewrite-Domains und Server der Installation), kleingeschrieben als Schlüssel.
     * Ohne YRewrite nur der Server der Installation, nie der Host aus einer Eingabe.
     *
     * @return array<string,true>
     */
    private static function siteHosts(): array
    {
        $hosts = [];
        $server = strtolower((string) parse_url((string) rex::getServer(), PHP_URL_HOST));
        if ('' !== $server) {
            $hosts[$server] = true;
        }
        if (class_exists('rex_yrewrite')) {
            foreach (rex_yrewrite::getDomains() as $d) {
                $h = strtolower((string) parse_url($d->getUrl(), PHP_URL_HOST));
                if ('' !== $h) {
                    $hosts[$h] = true;
                }
            }
        }
        return $hosts;
    }

    /** Obergrenze für eine abgerufene Seite (Byte); größere Antworten werden abgebrochen. */
    private const MAX_BODY = 5242880;

    /** Hosts, die der Scanner abrufen darf: nur die eigene Website (siehe siteHosts), nie der Host aus einer Eingabe. @return list<string> */
    private static function allowedHosts(string $url): array
    {
        return array_keys(self::siteHosts());
    }

    /** Ports, die abgerufen werden dürfen: Standardports und der Port des Servers der Installation bzw. einer YRewrite-Domain. @return list<int> */
    private static function allowedPorts(): array
    {
        $ports = [80, 443];
        $urls = [(string) rex::getServer()];
        if (class_exists('rex_yrewrite')) {
            foreach (rex_yrewrite::getDomains() as $d) {
                $urls[] = $d->getUrl();
            }
        }
        foreach ($urls as $u) {
            if ($port = (int) parse_url($u, PHP_URL_PORT)) {
                $ports[] = $port;
            }
        }
        return array_values(array_unique($ports));
    }

    /**
     * Löst eine Weiterleitung nach RFC 3986 gegen die aktuelle Adresse auf (absolut, //host, /pfad, ?query, pfad ohne Schrägstrich, ./ und ../).
     *
     * @param array<string,mixed> $base parse_url() der aktuellen Adresse
     */
    public static function resolveLocation(array $base, string $location): string
    {
        $scheme = (string) ($base['scheme'] ?? 'https');
        if (1 === preg_match('~^[a-z][a-z0-9+.-]*://~i', $location)) {
            return $location;
        }
        $auth = (string) ($base['host'] ?? '') . (isset($base['port']) ? ':' . $base['port'] : '');
        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }
        $location = (string) preg_replace('~#.*$~', '', $location);
        $basePath = (string) ($base['path'] ?? '/');
        if (str_starts_with($location, '?')) {
            return $scheme . '://' . $auth . ('' !== $basePath ? $basePath : '/') . $location;
        }
        $query = '';
        if (false !== ($pos = strpos($location, '?'))) {
            $query = substr($location, $pos);
            $location = substr($location, 0, $pos);
        }
        $path = str_starts_with($location, '/') ? $location : substr($basePath, 0, (int) strrpos($basePath, '/') + 1) . $location;
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ('..' === $seg) {
                array_pop($out);
            } elseif ('.' !== $seg) {
                $out[] = $seg;
            }
        }
        $resolved = implode('/', $out);
        if (!str_starts_with($resolved, '/')) {
            $resolved = '/' . $resolved;
        }
        if (in_array(basename($path), ['.', '..'], true) && !str_ends_with($resolved, '/')) {
            $resolved .= '/';
        }
        return $scheme . '://' . $auth . $resolved . $query;
    }

    /** @return array{status:int,body:string}|null */
    private static function fetch(string $url): ?array
    {
        $allowed = self::allowedHosts($url);
        for ($hop = 0; $hop <= 3; ++$hop) {
            $parts = BitvTools::urlSyntaxOk($url) ? parse_url($url) : false;
            if (!is_array($parts)) {
                return null;
            }
            // Nur http(s) und nur Hosts der eigenen Website; Weiterleitungen werden einzeln geprüft (kein Zugriff auf fremde oder interne Server)
            if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || !in_array(strtolower((string) ($parts['host'] ?? '')), $allowed, true)) {
                return null;
            }
            if (isset($parts['port']) && !in_array((int) $parts['port'], self::allowedPorts(), true)) {
                return null;
            }
            $location = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_TIMEOUT => max(3, (int) BitvSettings::get('timeout')),
                CURLOPT_USERAGENT => 'BITV-Test/0.3 (REDAXO AddOn)',
                CURLOPT_SSL_VERIFYPEER => (bool) BitvSettings::get('ssl_verify'),
                CURLOPT_SSL_VERIFYHOST => BitvSettings::get('ssl_verify') ? 2 : 0,
                CURLOPT_HTTPHEADER => ['Accept: text/html'],
                CURLOPT_NOPROGRESS => false,
                CURLOPT_XFERINFOFUNCTION => static fn ($r, $dlTotal, $dlNow): int => $dlNow > self::MAX_BODY ? 1 : 0,
                CURLOPT_HEADERFUNCTION => static function ($r, string $line) use (&$location): int {
                    if (0 === stripos($line, 'location:')) {
                        $location = trim(substr($line, 9));
                    }
                    return strlen($line);
                },
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            if (in_array($status, [301, 302, 303, 307, 308], true) && '' !== $location) {
                $url = self::resolveLocation($parts, $location);
                continue;
            }
            if (false === $body || ($type && !str_contains($type, 'html'))) {
                return false === $body ? null : ['status' => 0 === $status ? 200 : $status, 'body' => ''];
            }
            return ['status' => $status, 'body' => (string) $body];
        }
        return null; // zu viele Weiterleitungen
    }
}
