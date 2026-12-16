<?php

/** Kleine Helfer für die Darstellung (Prozent-Abzeichen wie im Base Quality Check). */
namespace FriendsOfRedaxo\BitvTest;

use rex_article;
use rex_category;
use rex_clang;
use rex_request;
use rex_url;

final class BitvTools
{
    /** CSS-Klasse nach Erfüllungsgrad; null = noch nichts bewertet. */
    public static function quotaClass(?int $quota): string
    {
        return match (true) {
            null === $quota => 'bitv-badge-none',
            $quota < 25 => 'bitv-badge-0',
            $quota < 50 => 'bitv-badge-25',
            $quota < 75 => 'bitv-badge-50',
            $quota < 100 => 'bitv-badge-75',
            default => 'bitv-badge-100',
        };
    }

    /** Abzeichen „NN %“ (oder „–“) für Titel von Navigation und Tabs. */
    public static function badge(?int $quota, string $key = ''): string
    {
        return sprintf('<span class="bitv-badge %s"%s>%s</span>', self::quotaClass($quota), '' !== $key ? ' data-bitv-q="' . self::e($key) . '"' : '', null === $quota ? '–' : $quota . ' %');
    }

    /** @var array<int,string> Stand je Artikel, je Anfrage nur einmal berechnet */
    private static array $levelMemo = [];

    /** Stand eines Artikels (ok, warn, bad, none), je Anfrage zwischengespeichert. */
    private static function level(int $articleId, int $clang): string
    {
        return self::$levelMemo[$articleId . '-' . $clang] ??= BitvService::articleLevel($articleId, $clang);
    }

    /**
     * Stand einer Kategorie: alle Artikel der Kategorie und ihrer Unterkategorien, die online sind.
     *
     * @return array{total:int,bad:int,warn:int,none:int,ok:int,stale:int}
     */
    public static function categoryStatus(int $categoryId, int $clang): array
    {
        $out = ['total' => 0, 'bad' => 0, 'warn' => 0, 'none' => 0, 'ok' => 0, 'stale' => 0];
        $cat = rex_category::get($categoryId, $clang);
        if (!$cat) {
            return $out;
        }
        $stack = [$cat];
        while ($stack) {
            $c = array_pop($stack);
            foreach ($c->getArticles(true) as $a) {
                $level = self::level((int) $a->getId(), $clang);
                ++$out['total'];
                ++$out[$level];
            }
            foreach ($c->getChildren(true) as $child) {
                $stack[] = $child;
            }
        }
        return $out;
    }

    /**
     * Strukturverwaltung: Spalte „Barrierefreiheit“ in der Artikel- und in der Kategorienliste (Stand der automatischen Prüfung).
     * Die Spalte wird nachträglich in das HTML der Strukturseite eingefügt (REDAXO bietet dafür keinen Einhängepunkt).
     * Der Stand steht als Text neben dem Symbol (nicht nur als Farbe). Artikel führen zum Tab „Barrierefreiheit“, Kategorien zur Sitemap des BITV-Tests.
     */
    public static function structureColumn(string $html): string
    {
        $clang = rex_clang::getCurrentId();
        $cat = rex_request::request('category_id', 'int', 0);
        $label = ['ok' => ['fa-check-circle', 'bitv-st-ok', 'keine Befunde'], 'warn' => ['fa-exclamation-triangle', 'bitv-st-warn', 'Hinweise'], 'bad' => ['fa-times-circle', 'bitv-st-bad', 'Fehler'], 'stale' => ['fa-question-circle', 'bitv-st-open', 'seit der Prüfung geändert, bitte neu prüfen'], 'none' => ['fa-circle-o', 'bitv-st-open', 'nicht geprüft']];
        $th = '<th class="rex-table-bitv">Barrierefreiheit</th>';
        // Kopfzellen: je hinter „Kategoriename“ bzw. „Artikelname“
        $html = (string) preg_replace('~(<th class="rex-table-(?:category|article-name)">.*?</th>)~s', '$1' . $th, $html);
        return (string) preg_replace_callback('~<tr\b[^>]*>(?:(?!</tr>).)*?</tr>~s', static function (array $m) use ($clang, $cat, $label): string {
            $row = $m[0];
            $isArticle = str_contains($row, 'class="rex-table-article-name"');
            $isCategory = !$isArticle && str_contains($row, 'class="rex-table-category"');
            if (!$isArticle && !$isCategory) {
                // Leerzeile unter der Kategorienliste: eine Zelle mehr, damit die Spalten ausgerichtet bleiben
                return str_contains($row, '<td>&nbsp;</td>') && str_contains($row, '<td colspan=') ? (string) preg_replace('~(<td>&nbsp;</td>(?:<td></td>){2})~', '$1<td></td>', preg_replace('~>\s+<~', '><', $row), 1) : $row;
            }
            $cell = '<td class="rex-table-bitv"></td>';
            if (preg_match('~<td class="rex-table-id"[^>]*>\s*(\d+)\s*</td>~', $row, $id)) {
                $itemId = (int) $id[1];
                if ($isArticle) {
                    $level = self::level($itemId, $clang);
                    $st = BitvService::articleStatus($itemId, $clang);
                    [$icon, $class, $text] = $label[$level] ?? $label['none'];
                    $parts = [];
                    $st['errors'] && $parts[] = $st['errors'] . ' Fehler';
                    $st['warnings'] && $parts[] = $st['warnings'] . (1 === $st['warnings'] ? ' Hinweis' : ' Hinweise');
                    $detail = $parts ? ' (' . implode(', ', $parts) . ')' : '';
                    $url = rex_url::backendPage('content/bitv', ['category_id' => $cat, 'article_id' => $itemId, 'clang' => $clang, 'mode' => 'edit'], false);
                } else {
                    $c = self::categoryStatus($itemId, $clang);
                    if (0 === $c['total']) {
                        $icon = 'fa-circle-o';
                        $class = 'bitv-st-open';
                        $text = 'keine Seiten online';
                    } elseif ($c['bad']) {
                        [$icon, $class] = [$label['bad'][0], $label['bad'][1]];
                        $text = 'Fehler auf ' . $c['bad'] . ' von ' . $c['total'] . (1 === $c['total'] ? ' Seite' : ' Seiten');
                    } elseif ($c['warn']) {
                        [$icon, $class] = [$label['warn'][0], $label['warn'][1]];
                        $text = 'Hinweise auf ' . $c['warn'] . ' von ' . $c['total'] . (1 === $c['total'] ? ' Seite' : ' Seiten');
                    } elseif ($c['stale']) {
                        [$icon, $class] = [$label['stale'][0], $label['stale'][1]];
                        $text = $c['stale'] . ' von ' . $c['total'] . (1 === $c['total'] ? ' Seite' : ' Seiten') . ' seit der Prüfung geändert, bitte neu prüfen';
                    } elseif ($c['none']) {
                        [$icon, $class] = [$label['none'][0], $label['none'][1]];
                        $text = $c['none'] . ' von ' . $c['total'] . (1 === $c['total'] ? ' Seite' : ' Seiten') . ' nicht geprüft';
                    } else {
                        [$icon, $class] = [$label['ok'][0], $label['ok'][1]];
                        $text = 'keine Befunde (' . $c['total'] . (1 === $c['total'] ? ' Seite' : ' Seiten') . ')';
                    }
                    $detail = '';
                    $url = rex_url::backendPage('bitv_test/website/sitemap', [], false);
                }
                $cell = '<td class="rex-table-bitv" data-title="Barrierefreiheit"><a class="rex-link-expanded" href="' . self::e($url) . '"><i class="rex-icon ' . $icon . ' ' . $class . '" aria-hidden="true"></i> ' . self::e($text . $detail) . '</a></td>';
            }
            $pattern = $isArticle ? '~(<td class="rex-table-article-name"[^>]*>.*?</td>)~s' : '~(<td class="rex-table-category"[^>]*>.*?</td>)~s';
            return (string) preg_replace($pattern, '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $cell), $row, 1);
        }, $html);
    }

    public static function e(?string $s): string
    {
        return rex_escape((string) $s);
    }

    /** Link zum Bearbeiten eines Artikels (REDAXO braucht neben article_id auch category_id). */
    public static function editUrl(int $articleId, ?int $clang = null): string
    {
        $clang ??= BitvService::clang();
        $a = rex_article::get($articleId, $clang) ?? rex_article::get($articleId);
        return rex_url::backendPage('content/edit', ['category_id' => $a ? $a->getCategoryId() : 0, 'article_id' => $articleId, 'clang' => $clang, 'mode' => 'edit'], false);
    }

    /** Link „Im Frontend zeigen“: öffnet die Seite und hebt die Fundstelle hervor (das Skript dazu liefert bitv_collect.js, nur für angemeldete Benutzer). */
    public static function showLink(string $url, ?string $selector, string $message = '', string $snippet = ''): string
    {
        if ('' === $url || null === $selector || '' === $selector || !preg_match('~^https?://~i', $url)) {
            return '';
        }
        $href = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query(array_filter(['bitv_mark' => $selector, 'bitv_msg' => mb_substr($message, 0, 160), 'bitv_snip' => mb_substr($snippet, 0, 300)], static fn ($v): bool => '' !== $v), '', '&');
        return '<a class="btn btn-default" href="' . self::e($href) . '" target="_blank" rel="noopener" title="Öffnet die Seite und markiert die Stelle (Sie müssen im Backend angemeldet sein)"><i class="rex-icon fa-external-link" aria-hidden="true"></i> Im Frontend zeigen</a>';
    }

    /** Kurzer Stand der letzten automatischen Prüfung (der gewählten Sprache) für Listenleisten, z. B. „Stand 24.11.2026 09:40“; leer, wenn es keine gibt. */
    public static function lastScanStamp(?int $clang = null): string
    {
        $id = BitvService::lastScanId($clang);
        $last = null === $id ? null : (\rex_sql::factory()->getArray('SELECT started_at FROM ' . \rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $id])[0] ?? null);
        return $last ? 'Stand ' . date('d.m.Y H:i', strtotime((string) $last['started_at'])) : '';
    }

    /**
     * Backend-URL einer AddOn-Seite; bei mehreren Sprachen mit clang (die Sprache wird nicht in der Sitzung gemerkt).
     * Standardmäßig ohne HTML-Maskierung (&): beim Ausgeben mit rex_escape() maskieren, sonst doppelt.
     *
     * @param array<string,mixed> $params
     */
    public static function url(string $page, array $params = [], bool $escape = false, ?int $clang = null): string
    {
        if (BitvService::isMultilingual()) {
            $params += ['clang' => $clang ?? BitvService::clang()];
        }
        return rex_url::backendPage($page, $params, $escape);
    }

    /**
     * Backend-URL der aktuellen Seite; bei mehreren Sprachen mit clang. Ohne HTML-Maskierung, beim Ausgeben mit rex_escape() maskieren.
     *
     * @param array<string,mixed> $params
     */
    public static function here(array $params = []): string
    {
        if (BitvService::isMultilingual()) {
            $params += ['clang' => BitvService::clang()];
        }
        return rex_url::currentBackendPage($params, false);
    }

    /** Verstecktes clang-Feld für Formulare (nur bei mehreren Sprachen). */
    public static function clangField(?int $clang = null): string
    {
        return BitvService::isMultilingual() ? '<input type="hidden" name="clang" value="' . (int) ($clang ?? BitvService::clang()) . '">' : '';
    }

    /** Adresse ohne Backslash, Leerzeichen, Steuerzeichen und ohne Zugangsdaten-Teil („user@“)? */
    public static function urlSyntaxOk(string $url): bool
    {
        // Backslash, Leerzeichen und Steuerzeichen oder „@“ vor dem ersten „/“ (Zugangsdaten-Trick): Browser und Server lesen so etwas verschieden
        return !preg_match('~[\\\\\x00-\x20\x7f]~', $url) && !preg_match('~^[a-z][a-z0-9+.-]*://[^/?#]*@~i', $url);
    }

    /** Name der Sprache (übersetzt), z. B. „Deutsch“. */
    public static function langName(?int $clang = null): string
    {
        $l = rex_clang::get($clang ?? BitvService::clang());
        return $l ? \rex_i18n::translate((string) $l->getName()) : '';
    }

    /** Kürzel der Sprache in Großbuchstaben, z. B. „DE“. */
    public static function langCode(?int $clang = null): string
    {
        $l = rex_clang::get($clang ?? BitvService::clang());
        return $l ? strtoupper((string) $l->getCode()) : '';
    }

    /** Sprach-Chip für Listen, nur bei mehreren Sprachen. */
    public static function langChip(?int $clang = null): string
    {
        return BitvService::isMultilingual() ? '<span class="ui-chip ui-chip--lang" title="' . self::e(self::langName($clang)) . '">' . self::e(self::langCode($clang)) . '</span>' : '';
    }

    /** Hinweisbox „Geprüft wird: Deutsch (DE)“, nur bei mehreren Sprachen. */
    public static function langNotice(string $text = 'Bewertungen werden für diese Sprache gespeichert und gelten nur dafür.'): string
    {
        if (!BitvService::isMultilingual()) {
            return '';
        }
        return '<p class="bitv-langnote" role="note"><strong>Geprüft wird: ' . self::e(self::langName()) . ' (' . self::e(self::langCode()) . ')</strong> <span>' . self::e($text) . '</span></p>';
    }
}
