<?php

/**
 * Prüfchronik: Ereignislog („Was ist wann passiert?“). Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen und Berichte.
 * Schreiben darf nie etwas stören: Fehler werden verschluckt.
 */
namespace FriendsOfRedaxo\BitvTest;

use DateTimeImmutable;
use Redaxo\Core\Config;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Database\Table;
use Redaxo\Core\Log\Logger;
use Throwable;

use function count;

final class BitvEvents
{
    /** Ereignisarten und ihre Bezeichnung. */
    public const TYPES = [
        'scan' => 'Gesamtlauf',
        'check' => 'Einzelprüfung',
        'changed' => 'Seite geändert',
        'rating' => 'Bewertung',
        'report' => 'Bericht',
    ];

    private static ?bool $ready = null;

    /** Legt die Tabelle an, falls sie fehlt (neue Version ohne erneute Installation). */
    public static function ensure(): bool
    {
        if (null !== self::$ready) {
            return self::$ready;
        }
        try {
            $t = Table::get(Core::TABLE_PREFIX . 'bitv_test_events');
            if (!$t->exists()) {
                self::createTable();
            }
            self::$ready = true;
        } catch (Throwable) {
            // Gleichzeitiger Aufruf hat die Tabelle gerade angelegt („already exists“, „Duplicate column“): erneut prüfen, statt den Fehler für die ganze Anfrage zu merken
            try {
                self::$ready = Table::get(Core::TABLE_PREFIX . 'bitv_test_events')->exists();
            } catch (Throwable) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    public static function createTable(): void
    {
        Table::get(Core::TABLE_PREFIX . 'bitv_test_events')
            ->ensureColumn(new Column('id', 'int(11) unsigned', false, null, 'AUTO_INCREMENT'))
            ->setPrimaryKey('id')
            ->ensureColumn(new Column('occurred_at', 'datetime', false))
            ->ensureColumn(new Column('type', 'varchar(20)', false))
            ->ensureColumn(new Column('article_id', 'int(11) unsigned', true))
            ->ensureColumn(new Column('url', 'varchar(500)', true))
            ->ensureColumn(new Column('scan_id', 'int(11) unsigned', true))
            ->ensureColumn(new Column('user_login', 'varchar(255)', true))
            ->ensureColumn(new Column('data', 'text', true))
            ->ensureColumn(new Column('clang_id', 'int(11) unsigned', true)) // Sprache; NULL = Altbestand/alle
            ->ensureIndex(new Index('idx_when', ['occurred_at']))
            ->ensureIndex(new Index('idx_type', ['type']))
            ->ensureIndex(new Index('idx_article', ['article_id']))
            ->ensure();
    }

    /**
     * Ereignis eintragen.
     *
     * @param array<string,mixed> $data Zusatzangaben (Zahlen, Alt- und Neuwerte), als JSON gespeichert
     * @param int|null $clang Sprache des Ereignisses; ohne Angabe BitvService::clang()
     */
    public static function record(string $type, array $data = [], ?int $articleId = null, ?string $url = null, ?int $scanId = null, ?string $user = null, ?int $ts = null, ?int $clang = null): void
    {
        try {
            if (!self::ensure()) {
                return;
            }
            if (null === $user) {
                $u = Core::isBackend() ? Core::getUser() : null;
                $user = $u ? (string) $u->login : null;
            }
            // Name und Sprache mitspeichern: bleiben auch nach dem Löschen des Artikels lesbar
            if ($articleId && $articleId > 0 && !isset($data['article_name']) && ($art = Article::get($articleId, $clang) ?? Article::get($articleId))) {
                $data['article_name'] = mb_substr((string) $art->name, 0, 200);
            }
            $ins = Sql::factory();
            $ins->setTable(Core::TABLE_PREFIX . 'bitv_test_events');
            $ins->setValue('occurred_at', null !== $ts ? date('Y-m-d H:i:s', $ts) : Sql::datetime());
            $ins->setValue('type', $type);
            $ins->setValue('article_id', $articleId && $articleId > 0 ? $articleId : null);
            $ins->setValue('url', null !== $url && '' !== $url ? mb_substr($url, 0, 500) : null);
            $ins->setValue('scan_id', $scanId && $scanId > 0 ? $scanId : null);
            $ins->setValue('user_login', $user);
            $ins->setValue('data', $data ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
            $ins->setValue('clang_id', $clang ?? BitvService::clang());
            $ins->insert();
        } catch (Throwable $ex) {
            // Die Chronik darf Prüfungen und Speichern nie stören; der Fehler steht im REDAXO-System-Log
            try {
                Logger::logException($ex);
            } catch (Throwable) {
            }
        }
    }

    /**
     * Anzahl behobener und neuer Befunde im Vergleich zum Lauf davor (gleiche Schlüssel wie auf dem Dashboard).
     *
     * @return array{fixed:int,new:int}|null null, wenn es keinen Lauf davor gibt
     */
    public static function diffToPrevious(int $scanId): ?array
    {
        // Mehrsprachig: nur mit dem Lauf davor derselben Sprache vergleichen (NULL = Altbestand der Hauptsprache)
        $sameClang = '';
        $cp = ['i' => $scanId];
        if (BitvService::isMultilingual()) {
            $row = Sql::factory()->getArray('SELECT clang_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . ' WHERE id = :i', ['i' => $scanId])[0] ?? null;
            $sameClang = ' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m))';
            $cp += ['c' => null !== ($row['clang_id'] ?? null) ? (int) $row['clang_id'] : BitvService::mainClang(), 'm' => BitvService::mainClang()];
        }
        $prev = (int) (Sql::factory()->getArray('SELECT id FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . " WHERE status = 'done' AND trigger_by <> 'einzeln' AND id < :i" . $sameClang . ' ORDER BY id DESC LIMIT 1', $cp)[0]['id'] ?? 0);
        if ($prev <= 0) {
            return null;
        }
        // Nur Seiten vergleichen, die in beiden Läufen geprüft wurden (Läufe mit „Seiten pro Lauf“ prüfen jedes Mal andere Seiten)
        $pagesOf = static function (int $id): array {
            $o = [];
            foreach (Sql::factory()->getArray('SELECT DISTINCT url FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s', ['s' => $id]) as $r) {
                $o[(string) $r['url']] = 1;
            }
            return $o;
        };
        $common = array_intersect_key($pagesOf($prev), $pagesOf($scanId));
        if (!$common) {
            return null;
        }
        $keys = static function (int $id) use ($common): array {
            $o = [];
            foreach (Sql::factory()->getArray('SELECT rule, url, selector FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . ' WHERE scan_id = :s', ['s' => $id]) as $f) {
                if ('' === (string) $f['url'] || isset($common[(string) $f['url']])) { // seitenübergreifende Befunde (ohne Adresse) zählen immer
                    $o[$f['rule'] . '|' . $f['url'] . '|' . $f['selector']] = 1;
                }
            }
            return $o;
        };
        $a = $keys($prev);
        $b = $keys($scanId);
        return ['fixed' => count(array_diff_key($a, $b)), 'new' => count(array_diff_key($b, $a))];
    }

    /**
     * Ereignisse für die Chronik, neueste zuerst.
     *
     * Sprache: $clang (oder $f['clang']); ohne Angabe die aktuelle (BitvService::clang()), 0 = alle Sprachen. Einsprachig wird nie gefiltert.
     *
     * @param array{type?:string,article?:int,from?:string,to?:string,q?:string,clang?:int} $f
     * @return list<array<string,mixed>>
     */
    public static function list(array $f = [], int $limit = 50, int $offset = 0, ?int $clang = null): array
    {
        if (!self::ensure()) {
            return [];
        }
        [$where, $params] = self::where($f, $clang);
        $rows = Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . ($where ? ' WHERE ' . $where : '') . ' ORDER BY occurred_at DESC, id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
        foreach ($rows as &$r) {
            $r['data'] = '' !== (string) $r['data'] ? (json_decode((string) $r['data'], true) ?: []) : [];
        }
        unset($r);
        return $rows;
    }

    /** @param array<string,mixed> $f */
    public static function count(array $f = [], ?int $clang = null): int
    {
        if (!self::ensure()) {
            return 0;
        }
        [$where, $params] = self::where($f, $clang);
        return (int) (Sql::factory()->getArray('SELECT COUNT(*) c FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . ($where ? ' WHERE ' . $where : ''), $params)[0]['c'] ?? 0);
    }

    /**
     * @param array<string,mixed> $f
     * @return array{0:string,1:array<string,mixed>}
     */
    private static function where(array $f, ?int $clang = null): array
    {
        $w = [];
        $p = [];
        $c = $clang ?? (isset($f['clang']) ? (int) $f['clang'] : BitvService::clang());
        if (0 !== $c && BitvService::isMultilingual()) {
            $w[] = '(clang_id = :cl OR (clang_id IS NULL AND :cl = :cm))'; // NULL = Altbestand der Hauptsprache
            $p['cl'] = $c;
            $p['cm'] = BitvService::mainClang();
        }
        if (!empty($f['type']) && isset(self::TYPES[(string) $f['type']])) {
            $w[] = 'type = :t';
            $p['t'] = (string) $f['type'];
        }
        if (!empty($f['after_id'])) {
            $w[] = 'id > :aid';
            $p['aid'] = (int) $f['after_id'];
        }
        if (!empty($f['article'])) {
            $w[] = 'article_id = :a';
            $p['a'] = (int) $f['article'];
        }
        if (!empty($f['from']) && preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $f['from'])) {
            $w[] = 'occurred_at >= :f';
            $p['f'] = $f['from'] . ' 00:00:00';
        }
        if (!empty($f['to']) && preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $f['to'])) {
            $w[] = 'occurred_at <= :e';
            $p['e'] = $f['to'] . ' 23:59:59';
        }
        if (!empty($f['q'])) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string) $f['q']) . '%';
            // auch nach dem Namen der Seite suchen (ältere Ereignisse speichern den Namen nicht in den Angaben)
            $ids = array_map('intval', array_column(Sql::factory()->getArray('SELECT DISTINCT article_id FROM ' . Core::TABLE_PREFIX . 'article_translation WHERE name LIKE :n LIMIT 200', ['n' => $like]), 'article_id'));
            $w[] = '(url LIKE :q OR user_login LIKE :q OR data LIKE :q' . ($ids ? ' OR article_id IN (' . implode(',', $ids) . ')' : '') . ')';
            $p['q'] = $like;
        }
        return [implode(' AND ', $w), $p];
    }

    /**
     * Trägt aus den vorhandenen Läufen, Einzelprüfungen und Bewertungen Ereignisse nach (einmalig, solange die Chronik leer ist).
     * Seitenänderungen früherer Zeit lassen sich nicht rekonstruieren.
     */
    public static function backfill(): int
    {
        // Nur einmal: Wer die Chronik aufräumt (alles löscht), bekommt die alten Einträge nicht wieder zurück
        if (!self::ensure()) {
            return 0;
        }
        // frisch aus der Datenbank (nicht aus dem Zwischenspeicher von Config): gleichzeitige Aufrufe tragen nichts doppelt nach
        $flag = Sql::factory()->getArray('SELECT `value` FROM ' . Core::TABLE_PREFIX . 'config' . " WHERE namespace = 'bitv_test' AND `key` = 'events_backfilled'");
        if ([] !== $flag && json_decode((string) $flag[0]['value'], true)) {
            return 0;
        }
        Config::set('bitv_test', 'events_backfilled', 1);
        $n = 0;
        // Schon vorhandene Ereignisse (nach dem Update entstanden, bevor nachgetragen wurde) nicht doppelt eintragen
        $haveScans = array_column(Sql::factory()->getArray('SELECT DISTINCT scan_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . ' WHERE scan_id IS NOT NULL'), 'scan_id', 'scan_id');
        $firstRating = (string) (Sql::factory()->getArray('SELECT MIN(occurred_at) m FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . " WHERE type = 'rating'")[0]['m'] ?? '');
        $main = BitvService::mainClang();
        $scans = Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . " WHERE status = 'done' ORDER BY id");
        foreach ($scans as $s) {
            $sc = null !== ($s['clang_id'] ?? null) ? (int) $s['clang_id'] : $main; // Lauf ohne Sprache = Altbestand der Hauptsprache
            if (isset($haveScans[$s['id']])) {
                continue;
            }
            $ts = (int) strtotime((string) ($s['finished_at'] ?: $s['started_at']));
            if ('einzeln' === $s['trigger_by']) {
                $url = (string) (Sql::factory()->getArray('SELECT url FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s LIMIT 1', ['s' => $s['id']])[0]['url'] ?? '');
                $art = (int) (Sql::factory()->getArray('SELECT article_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE scan_id = :s LIMIT 1', ['s' => $s['id']])[0]['article_id'] ?? 0);
                self::record('check', ['findings' => (int) $s['findings_total']], $art, $url, (int) $s['id'], null, $ts, $sc);
            } else {
                $d = self::diffToPrevious((int) $s['id']);
                self::record('scan', ['trigger' => (string) $s['trigger_by'], 'urls' => (int) $s['urls_done'], 'findings' => (int) $s['findings_total'], 'new' => (int) $s['findings_new'], 'fixed' => $d['fixed'] ?? null], null, null, (int) $s['id'], null, $ts, $sc);
            }
            ++$n;
        }
        $titles = [];
        foreach (Sql::factory()->getArray('SELECT id, bitv_number, title FROM ' . Core::TABLE_PREFIX . 'bitv_test_catalog') as $c) {
            $titles[(int) $c['id']] = [$c['bitv_number'], $c['title']];
        }
        $runClang = []; // Prüflauf => Sprache der Bewertung
        foreach (Sql::factory()->getArray('SELECT id, clang_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_runs') as $ru) {
            $runClang[(int) $ru['id']] = null !== $ru['clang_id'] ? (int) $ru['clang_id'] : $main;
        }
        foreach (Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_history' . ' ORDER BY id') as $h) {
            if ('' !== $firstRating && (string) $h['changed_at'] >= $firstRating) {
                continue;
            }
            [$no, $title] = $titles[(int) $h['catalog_id']] ?? ['', ''];
            self::record('rating', ['number' => $no, 'title' => $title, 'old' => $h['rating_old'], 'new' => $h['rating_new'], 'note' => (bool) $h['note_changed'], 'source' => $h['source']], null, null, null, (string) $h['user_login'], (int) strtotime((string) $h['changed_at']), $runClang[(int) $h['test_id']] ?? $main);
            ++$n;
        }
        return $n;
    }

    /**
     * Wochenwerte für die Diagramme der Chronik (älteste Woche zuerst): Stand am Ende der Woche (Erfüllungsgrad, Fehler, Hinweise)
     * aus den Tagesständen und Zahl der Ereignisse je Art, für eine Sprache (ohne Angabe BitvService::clang(); einsprachig ungefiltert).
     *
     * @return array{labels:list<string>,quota:list<?float>,errors:list<?float>,warnings:list<?float>,activity:array<string,list<int>>}
     */
    /**
     * Montage 00:00 der letzten $weeks Kalenderwochen (aufsteigend), mit Kalenderrechnung statt festen 7 × 86400 Sekunden.
     *
     * @return list<int>
     */
    public static function weekStarts(int $weeks): array
    {
        $mon = new DateTimeImmutable('monday this week 00:00:00');
        $o = [];
        for ($w = $weeks - 1; $w >= 0; --$w) {
            $o[] = $mon->modify('-' . $w . ' weeks')->getTimestamp();
        }
        return $o;
    }

    public static function weekly(int $weeks = 12, ?int $clang = null): array
    {
        $c = $clang ?? BitvService::clang();
        $multi = BitvService::isMultilingual();
        $weeks = max(2, min(52, $weeks));
        $starts = self::weekStarts($weeks);
        $firstMonday = $starts[0];
        $labels = [];
        foreach ($starts as $w => $st) {
            $labels[$w] = 'KW ' . date('W', $st);
        }
        $idx = static function (int $ts) use ($starts, $weeks): ?int {
            if ($ts < $starts[0]) {
                return null;
            }
            for ($w = $weeks - 1; $w >= 0; --$w) { // Wochengrenzen je Kalender, nicht je 7 × 86400 s (Sommerzeit)
                if ($ts >= $starts[$w]) {
                    return $w;
                }
            }
            return null;
        };
        // Stand je Woche: letzter Tagesstand der Woche; Wochen davor bleiben leer, Wochen ohne Eintrag übernehmen den Stand davor
        $quota = $errors = $warnings = array_fill(0, $weeks, null);
        $last = null;
        $snap = Sql::factory()->getArray('SELECT taken_on, quota, errors, warnings FROM ' . Core::TABLE_PREFIX . 'bitv_test_snapshots' . ($multi ? ' WHERE clang_id = :c' : '') . ' ORDER BY taken_on', $multi ? ['c' => $c] : []);
        $byWeek = [];
        foreach ($snap as $r) {
            $ts = (int) strtotime((string) $r['taken_on'] . ' 12:00:00');
            if ($ts < $firstMonday) {
                $last = $r;
                continue;
            }
            $w = $idx($ts);
            if (null !== $w) {
                $byWeek[$w] = $r;
            }
        }
        for ($w = 0; $w < $weeks; ++$w) {
            $r = $byWeek[$w] ?? $last;
            if ($r) {
                $last = $r;
                $quota[$w] = null !== $r['quota'] ? (float) $r['quota'] : null;
                $errors[$w] = (float) $r['errors'];
                $warnings[$w] = (float) $r['warnings'];
            }
        }
        $activity = array_fill_keys(array_keys(self::TYPES), array_fill(0, $weeks, 0));
        if (self::ensure()) {
            $ev = ['f' => date('Y-m-d H:i:s', $firstMonday)];
            if ($multi) {
                $ev += ['c' => $c, 'm' => BitvService::mainClang()];
            }
            foreach (Sql::factory()->getArray('SELECT type, occurred_at FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . ' WHERE occurred_at >= :f' . ($multi ? ' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m))' : ''), $ev) as $e) {
                $w = $idx((int) strtotime((string) $e['occurred_at']));
                if (null !== $w && isset($activity[$e['type']])) {
                    ++$activity[$e['type']][$w];
                }
            }
        }
        return ['labels' => $labels, 'quota' => $quota, 'errors' => $errors, 'warnings' => $warnings, 'activity' => $activity];
    }

    /** Anzahl der Ereignisse, die älter sind als die angegebene Zahl Monate. */
    public static function countOlderThan(int $months): int
    {
        if (!self::ensure()) {
            return 0;
        }
        return (int) (Sql::factory()->getArray('SELECT COUNT(*) c FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . ' WHERE occurred_at < :d', ['d' => self::cutoff($months)])[0]['c'] ?? 0);
    }

    /** Löscht alle Ereignisse, die älter sind als die angegebene Zahl Monate. @return int Anzahl der gelöschten Einträge */
    public static function purgeOlderThan(int $months): int
    {
        if (!self::ensure() || $months < 1) {
            return 0;
        }
        $n = self::countOlderThan($months);
        if ($n > 0) {
            Sql::factory()->setQuery('DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_events' . ' WHERE occurred_at < :d', ['d' => self::cutoff($months)]);
        }
        return $n;
    }

    private static function cutoff(int $months): string
    {
        // Monatsrechnung ohne Überlauf (31. − 1 Monat ergäbe sonst den 3. des Monats und löschte zu viel)
        $now = new DateTimeImmutable('now');
        $first = $now->modify('first day of this month')->modify('-' . max(1, $months) . ' months');
        $day = min((int) $now->format('j'), (int) $first->format('t'));
        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day)->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'))->format('Y-m-d H:i:s');
    }
}
