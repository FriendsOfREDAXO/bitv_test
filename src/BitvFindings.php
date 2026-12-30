<?php

/**
 * Befunde für die Übersichtsseite: Schnellprüfung (Server) und Genaue Prüfung (Browser: axe-core, Sa11y) als einheitliche Karten
 * („Was ist das, wie schlimm, wie viele, wie behebe ich es, wo“), filterbar nach Quelle, Schweregrad, Prüfschritt und „neu“.
 */
namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Language\Language;
use function Redaxo\Core\View\escape;

final class BitvFindings
{
    private const RANK = ['error' => 0, 'warning' => 1, 'info' => 2];

    /**
     * Alle Befunde des letzten Gesamtlaufs und der Genauen Prüfung als Karten, für eine Sprache (ohne Angabe: BitvService::clang()).
     * Was beide Prüfungen am selben Element finden, steht nur einmal da: beim Befund der Schnellprüfung, mit der Zahl „both“.
     *
     * @param bool $browserOnly nur die Genaue Prüfung, vollständig (auch was die Schnellprüfung schon meldet)
     * @return list<array{key:string,source:string,severity:string,title:string,hint:string,step:?string,count:int,pages:int,new:int,both:int,items:list<array<string,mixed>>}>
     */
    public static function cards(?int $clang = null, bool $browserOnly = false): array
    {
        $clang ??= BitvService::clang();
        $rows = 0 === BitvBrowser::summary($clang)['pages'] ? [] : BitvBrowser::findingRows('', '', 2000, $clang);
        if ($browserOnly) {
            return self::browserCards($rows);
        }
        $cards = self::serverCards($clang);
        $last = $rows ? BitvService::lastScanId($clang) : null;
        if ($last) {
            // Auch wiederkehrende Befunde (Kopf, Fuß) abgleichen: Sie stehen je Seite in der Tabelle, die Karte zeigt sie einmal
            $server = Sql::factory()->getArray('SELECT id, recurring_of, url, rule, severity, snippet FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . " WHERE scan_id = :s AND severity IN ('error', 'warning') ORDER BY id", ['s' => $last]);
            ['rest' => $rows, 'same' => $same] = BitvDedupe::split($rows, $server);
            $both = [];
            foreach ($same as $pos) {
                $both['server:' . $server[$pos]['rule']][(int) ($server[$pos]['recurring_of'] ?? 0) ?: (int) $server[$pos]['id']] = true;
            }
            foreach ($cards as &$card) {
                $card['both'] = count($both[$card['key']] ?? []);
            }
            unset($card);
        }
        return array_merge($cards, self::browserCards($rows));
    }

    /** @return list<array<string,mixed>> */
    private static function serverCards(int $clang): array
    {
        $last = BitvService::lastScanId($clang);
        return $last ? self::serverCardsFor($last) : [];
    }

    /**
     * Befunde eines einzelnen Laufs (zum Beispiel einer Einzelprüfung) als Karten; der Lauf kennt seine Sprache.
     *
     * @return list<array<string,mixed>>
     */
    public static function cardsForScan(int $scanId): array
    {
        return self::serverCardsFor($scanId);
    }

    /** @return list<array<string,mixed>> */
    private static function serverCardsFor(int $scanId): array
    {
        $t = Core::TABLE_PREFIX . 'bitv_test_findings';
        $rows = Sql::factory()->getArray("SELECT * FROM $t WHERE scan_id = :s AND recurring_of IS NULL ORDER BY url, id", ['s' => $scanId]);
        $members = [];
        $ids = array_map('intval', array_column($rows, 'id'));
        if ($ids) {
            foreach (Sql::factory()->getArray("SELECT recurring_of, url FROM $t WHERE recurring_of IN (" . implode(',', $ids) . ') ORDER BY url') as $m) {
                $members[(int) $m['recurring_of']][] = (string) $m['url'];
            }
        }
        $by = [];
        foreach ($rows as $r) {
            $by[$r['rule']][] = $r;
        }
        $cards = [];
        foreach ($by as $rule => $items) {
            [$title, $hint] = BitvScanner::RULES[$rule] ?? [$rule, ''];
            $pages = [];
            $new = 0;
            $out = [];
            foreach ($items as $f) {
                $pages[(string) $f['url']] = true;
                foreach ($members[(int) $f['id']] ?? [] as $u) {
                    $pages[$u] = true;
                }
                $new += (int) $f['is_new'];
                $out[] = [
                    'url' => (string) $f['url'], 'article_id' => $f['article_id'] ? (int) $f['article_id'] : null, 'selector' => (string) $f['selector'],
                    'snippet' => (string) $f['snippet'], 'message' => (string) $f['message'], 'is_new' => (bool) $f['is_new'], 'also' => $members[(int) $f['id']] ?? [],
                    'clang' => isset($f['clang_id']) ? (int) $f['clang_id'] : null,
                ];
            }
            $cards[] = [
                'key' => 'server:' . $rule, 'source' => 'server', 'severity' => (string) $items[0]['severity'], 'title' => $title, 'hint' => $hint,
                'step' => $items[0]['step_number'] ? (string) $items[0]['step_number'] : null, 'count' => count($items), 'pages' => count(array_filter(array_keys($pages))), 'new' => $new, 'both' => 0, 'items' => $out,
            ];
        }
        return $cards;
    }

    /**
     * @param list<array<string,mixed>> $rows aus BitvBrowser::findingRows()
     * @return list<array<string,mixed>>
     */
    private static function browserCards(array $rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['severity'] . '|' . $r['title']][] = $r;
        }
        $cards = [];
        foreach ($groups as $key => $items) {
            [$severity, $title] = explode('|', $key, 2);
            $seen = [];
            $items = array_values(array_filter($items, static function (array $r) use (&$seen): bool {
                $k = $r['url'] . '|' . ('' !== $r['snippet'] ? $r['snippet'] : $r['selector']);
                return !isset($seen[$k]) && ($seen[$k] = true);
            }));
            $cards[] = [
                'key' => 'browser:' . md5($key), 'source' => 'browser', 'severity' => $severity, 'title' => $title, 'hint' => '', 'step' => $items[0]['step'] ?: null,
                'count' => count($items), 'pages' => count(array_unique(array_column($items, 'url'))), 'new' => 0, 'both' => 0,
                'items' => array_map(static fn (array $r): array => ['url' => (string) $r['url'], 'article_id' => null, 'selector' => (string) $r['selector'], 'snippet' => (string) $r['snippet'], 'message' => (string) $r['message'], 'is_new' => false, 'also' => [], 'clang' => $r['clang']], $items),
            ];
        }
        return $cards;
    }

    /**
     * Karten filtern und sortieren.
     *
     * @param list<array<string,mixed>> $cards
     * @return list<array<string,mixed>>
     */
    public static function filter(array $cards, string $source = 'all', string $severity = '', string $step = '', bool $onlyNew = false, string $sort = 'severity'): array
    {
        $cards = array_values(array_filter($cards, static fn (array $c): bool => ('all' === $source || $c['source'] === $source)
            && ('' === $severity || $c['severity'] === $severity)
            && ('' === $step || $c['step'] === $step)
            && (!$onlyNew || $c['new'] > 0)));
        usort($cards, static function (array $a, array $b) use ($sort): int {
            if ('count' === $sort) {
                return [$b['count'], self::RANK[$a['severity']] ?? 3] <=> [$a['count'], self::RANK[$b['severity']] ?? 3];
            }
            if ('step' === $sort) {
                return strnatcmp((string) $a['step'], (string) $b['step']) ?: ($b['count'] <=> $a['count']);
            }
            return [self::RANK[$a['severity']] ?? 3, $b['count']] <=> [self::RANK[$b['severity']] ?? 3, $a['count']];
        });
        return $cards;
    }

    /**
     * Zahlen für die Filter-Pillen (Befunde, nicht Karten).
     *
     * @param list<array<string,mixed>> $cards
     * @return array{error:int,warning:int,info:int,new:int,server:int,browser:int,all:int}
     */
    public static function counts(array $cards): array
    {
        $n = ['error' => 0, 'warning' => 0, 'info' => 0, 'new' => 0, 'server' => 0, 'browser' => 0, 'all' => 0];
        foreach ($cards as $c) {
            $n[$c['severity']] = ($n[$c['severity']] ?? 0) + $c['count'];
            $n[$c['source']] += $c['count'];
            $n['new'] += $c['new'];
            $n['all'] += $c['count'];
        }
        return $n;
    }

    /**
     * Befundkarten als HTML (gemeinsam für die Seite „Befunde“ und das Ergebnis der Einzelprüfung).
     *
     * @param list<array<string,mixed>> $cards
     * @param (callable(string):string)|null $stepUrl Adresse, die nur diesen Prüfschritt zeigt (null: kein Link)
     */
    public static function renderCards(array $cards, ?callable $stepUrl = null): string
    {
        $e = static fn (?string $v): string => escape((string) $v);
        $sevLabel = ['error' => 'Fehler', 'warning' => 'Hinweis', 'info' => 'Info'];
        $srcLabel = ['server' => 'Schnellprüfung', 'browser' => 'Genaue Prüfung'];
        $o = '';
        $multi = BitvService::isMultilingual();
        foreach ($cards as $c) {
            $search = mb_strtolower($c['title'] . ' ' . ($c['step'] ?? '') . ' ' . ($srcLabel[$c['source']] ?? '') . ' ' . implode(' ', array_slice(array_column($c['items'], 'url'), 0, 30)));
            $o .= '<details class="ui-card ui-card--' . $e($c['severity']) . '" data-search="' . $e($search) . '"><summary><span class="ui-card-main">'
                . '<span class="ui-card-title">' . $e($c['title']) . '</span><span class="ui-meta">'
                . '<span class="ui-chip ui-chip--' . $e($c['severity']) . '">' . $e($sevLabel[$c['severity']] ?? $c['severity']) . '</span>';
            if ($c['step']) {
                $o .= null !== $stepUrl
                    ? '<a class="ui-chip ui-chip--link" href="' . $e($stepUrl((string) $c['step'])) . '" title="Nur Befunde zu diesem Prüfschritt zeigen">Prüfschritt ' . $e($c['step']) . '</a>'
                    : '<span class="ui-chip">Prüfschritt ' . $e($c['step']) . '</span>';
            }
            $o .= '<span class="ui-chip">' . $e($srcLabel[$c['source']] ?? $c['source']) . '</span>';
            if (($c['both'] ?? 0) > 0) {
                $o .= '<span class="ui-chip" title="So viele dieser Befunde hat auch die Genaue Prüfung gefunden. Sie zählen nur einmal.">auch Genaue Prüfung' . ($c['both'] < $c['count'] ? ' (' . (int) $c['both'] . ')' : '') . '</span>';
            }
            if ($c['new'] > 0) {
                $o .= '<span class="ui-chip ui-chip--new">' . (int) $c['new'] . ' neu</span>';
            }
            $o .= '</span>';
            if ('' !== $c['hint']) {
                $o .= '<span class="ui-card-text"><strong>So beheben Sie es:</strong> ' . $e($c['hint']) . '</span>';
            } elseif (!empty($c['items'][0]['message']) && $c['items'][0]['message'] !== $c['title']) {
                $o .= '<span class="ui-card-text">' . $e(mb_strimwidth((string) $c['items'][0]['message'], 0, 220, '…')) . '</span>';
            }
            $o .= '</span><span class="ui-card-count"><strong>' . (int) $c['count'] . '</strong> Befund' . (1 === $c['count'] ? '' : 'e') . '<br><span>' . (int) $c['pages'] . ' Seite' . (1 === $c['pages'] ? '' : 'n') . '</span></span><span class="ui-chev" aria-hidden="true"></span></summary><div class="ui-card-body">';
            $sameMsg = 1 === count(array_unique(array_column($c['items'], 'message')));
            // Gleiche Stelle (Selektor, Ausschnitt und Meldung) auf mehreren Seiten, zum Beispiel im Kopf oder Fuß: einmal zeigen, die übrigen Seiten einklappbar darunter
            $groups = [];
            $index = [];
            foreach ($c['items'] as $i) {
                $k = $i['selector'] . '|' . $i['snippet'] . '|' . $i['message'];
                $located = '' !== $i['selector'] || '' !== $i['snippet'];
                if ($located && isset($index[$k])) {
                    $groups[$index[$k]]['also'][] = $i['url'];
                    continue;
                }
                $groups[] = $i;
                if ($located) {
                    $index[$k] = array_key_last($groups);
                }
            }
            $o .= '<ul class="ui-occ">';
            foreach (array_slice($groups, 0, 40) as $i) {
                $path = (string) parse_url($i['url'], PHP_URL_PATH);
                $label = '' !== $path ? $path : ('' !== $i['url'] ? $i['url'] : 'Mehrere Seiten');
                $o .= '<li><div class="ui-occ-main">'
                    . (preg_match('~^https?://~i', (string) $i['url']) ? '<a class="ui-occ-page" href="' . $e($i['url']) . '" target="_blank" rel="noopener">' . $e($label) . '</a>' : '<span class="ui-occ-page">' . $e($label) . '</span>')
                    . ($multi ? self::langChip($i) : '')
                    . ($i['is_new'] ? '<span class="ui-chip ui-chip--new">neu</span>' : '')
                    . ($sameMsg && count($c['items']) > 1 ? '' : '<span class="ui-occ-msg">' . $e($i['message']) . '</span>')
                    . ('' !== $i['selector'] ? '<code class="ui-sel">' . $e($i['selector']) . '</code>' : '')
                    . ('' !== $i['snippet'] ? '<details class="ui-snip"><summary>HTML-Ausschnitt</summary><pre>' . $e($i['snippet']) . '</pre></details>' : '');
                if ($i['also']) {
                    $o .= '<details class="ui-snip"><summary>Auch auf ' . count($i['also']) . ' weiteren Seiten</summary><ul class="ui-also">';
                    foreach (array_slice($i['also'], 0, 60) as $u) {
                        if (!preg_match('~^https?://~i', (string) $u)) { continue; }
                        $o .= '<li><a href="' . $e($u) . '" target="_blank" rel="noopener">' . $e((string) parse_url($u, PHP_URL_PATH) ?: $u) . '</a></li>';
                    }
                    $o .= '</ul></details>';
                }
                $o .= '</div><div class="ui-occ-actions">'
                    . ('' !== $i['selector'] ? BitvTools::showLink($i['url'], $i['selector'], $c['title'], (string) ($i['snippet'] ?? '')) : '')
                    . ($i['article_id'] ? '<a class="rex-button" data-size="xs" href="' . $e(BitvTools::editUrl((int) $i['article_id'], isset($i['clang']) ? (int) $i['clang'] : null)) . '">Artikel bearbeiten</a>' : '')
                    . '</div></li>';
            }
            $o .= '</ul>';
            if (count($groups) > 40) {
                $o .= '<p class="ui-fine">… und ' . (count($groups) - 40) . ' weitere Stellen. Alle stehen im Prüfbericht (CSV-Export).</p>';
            }
            $o .= '</div></details>';
        }
        return $o;
    }

    /** @var array<string,int|null> */
    private static array $urlClang = [];

    /** Sprach-Chip (DE, EN, FR) für einen Treffer; leer, wenn die Sprache nicht zu ermitteln ist. @param array<string,mixed> $item */
    private static function langChip(array $item): string
    {
        $id = self::itemClang($item);
        $code = null !== $id ? Language::get($id)?->code : null;
        return $code ? '<span class="ui-chip ui-chip--lang">' . escape(mb_strtoupper((string) $code)) . '</span>' : '';
    }

    /**
     * Sprache eines Treffers: findings.clang_id, sonst pages.clang_id über die Adresse, sonst Sprachkürzel im URL-Pfad (/en/…), sonst Hauptsprache.
     *
     * @param array<string,mixed> $item
     */
    private static function itemClang(array $item): ?int
    {
        if (!empty($item['clang']) && Language::exists((int) $item['clang'])) {
            return (int) $item['clang'];
        }
        $url = (string) ($item['url'] ?? '');
        if ('' === $url) {
            return null;
        }
        if (!array_key_exists($url, self::$urlClang)) {
            $c = Sql::factory()->getArray('SELECT clang_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE url = :u ORDER BY id DESC LIMIT 1', ['u' => $url])[0]['clang_id'] ?? null;
            if (null === $c || !Language::exists((int) $c)) {
                $c = null;
                $first = strtolower((string) strtok(trim((string) parse_url($url, PHP_URL_PATH), '/'), '/'));
                foreach (Language::getAll() as $cl) {
                    if ('' !== $first && strtolower((string) $cl->code) === $first) {
                        $c = (int) $cl->id;
                    }
                }
                $c ??= BitvService::mainClang();
            }
            self::$urlClang[$url] = (int) $c;
        }
        return self::$urlClang[$url];
    }
}
