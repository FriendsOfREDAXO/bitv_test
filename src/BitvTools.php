<?php

/** Kleine Helfer für die Darstellung (Prozent-Abzeichen wie im Base Quality Check). */
namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Translation\I18n;
use Yakamara\YRewrite\YRewrite;

use function Redaxo\Core\View\escape;
use function strlen;

final class BitvTools
{
    /** Name der Installation (Umgebungsvariable REX_INSTANCE_NAME), für Berichte und Mails. */
    public static function siteName(): string
    {
        return Core::getProject()->instanceName;
    }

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
        $cat = Category::get($categoryId, $clang);
        if (!$cat) {
            return $out;
        }
        $stack = [$cat];
        while ($stack) {
            $c = array_pop($stack);
            foreach ($c->getArticles(true) as $a) {
                $level = self::level($a->id, $clang);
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
        return (string) preg_replace_callback('~<table\b[^>]*>.*?</table>~s', static fn (array $m): string => self::structureTable($m[0]), $html);
    }

    private static function structureTable(string $table): string
    {
        // Kopfzellen: je hinter „Kategorie“ bzw. „Artikelname“
        $header = '~<th\b[^>]*\bclass="[^"]*\brex-table-(?:category|article-name)\b[^"]*"[^>]*>.*?</th>~s';
        if (!preg_match('~<thead\b[^>]*>.*?</thead>~s', $table, $head) || !preg_match($header, $head[0])) {
            return $table;
        }
        $table = str_replace($head[0], (string) preg_replace($header, '$0<th class="rex-table-bitv">Barrierefreiheit</th>', $head[0], 1), $table);

        $clang = Language::getCurrentId();
        $cat = Request::request('category_id', 'int', 0);
        return (string) preg_replace_callback('~(<tbody\b[^>]*>)(.*)(</tbody>)~s', static function (array $body) use ($clang, $cat): string {
            return $body[1] . preg_replace_callback('~<tr\b[^>]*>(?:(?!</tr>).)*?</tr>~s', static fn (array $m): string => self::structureRow($m[0], $clang, $cat), $body[2]) . $body[3];
        }, $table);
    }

    private static function structureRow(string $row, int $clang, int $categoryId): string
    {
        $nameCell = '~<(t[dh])\b[^>]*\bclass="[^"]*\brex-table-(category|article-name)\b[^"]*"[^>]*>.*?</\1>~s';
        if (!preg_match($nameCell, $row, $name)) {
            // Zeilen ohne Namenszelle (Hinzufügen, Metadaten, leere Liste): eine Spalte mehr überbrücken, damit die Spalten ausgerichtet bleiben
            return (string) preg_replace_callback('~\bcolspan="(\d+)"~', static fn (array $c): string => 'colspan="' . ((int) $c[1] + 1) . '"', $row, 1);
        }
        $isArticle = 'article-name' === $name[2];
        $cell = '<td class="rex-table-bitv"></td>';
        if (preg_match('~<td\b[^>]*\bclass="[^"]*\brex-table-id\b[^"]*"[^>]*>\s*(\d+)\s*</td>~', $row, $id)) {
            $itemId = (int) $id[1];
            $label = [
                'ok' => ['fa-solid fa-circle-check', 'bitv-st-ok', 'keine Befunde'],
                'warn' => ['fa-solid fa-triangle-exclamation', 'bitv-st-warn', 'Hinweise'],
                'bad' => ['fa-solid fa-circle-xmark', 'bitv-st-bad', 'Fehler'],
                'stale' => ['fa-solid fa-circle-question', 'bitv-st-open', 'seit der Prüfung geändert, bitte neu prüfen'],
                'none' => ['fa-regular fa-circle', 'bitv-st-open', 'nicht geprüft'],
            ];
            if ($isArticle) {
                $level = self::level($itemId, $clang);
                $st = BitvService::articleStatus($itemId, $clang);
                [$icon, $class, $text] = $label[$level] ?? $label['none'];
                $parts = [];
                $st['errors'] && $parts[] = $st['errors'] . ' Fehler';
                $st['warnings'] && $parts[] = $st['warnings'] . (1 === $st['warnings'] ? ' Hinweis' : ' Hinweise');
                $detail = $parts ? ' (' . implode(', ', $parts) . ')' : '';
                $url = Url::backendPage('content/bitv', ['category_id' => $categoryId, 'article_id' => $itemId, 'language' => $clang, 'mode' => 'edit']);
            } else {
                $c = self::categoryStatus($itemId, $clang);
                $pages = $c['total'] . (1 === $c['total'] ? ' Seite' : ' Seiten');
                if (0 === $c['total']) {
                    [$icon, $class, $text] = [$label['none'][0], $label['none'][1], 'keine Seiten online'];
                } elseif ($c['bad']) {
                    [$icon, $class] = $label['bad'];
                    $text = 'Fehler auf ' . $c['bad'] . ' von ' . $pages;
                } elseif ($c['warn']) {
                    [$icon, $class] = $label['warn'];
                    $text = 'Hinweise auf ' . $c['warn'] . ' von ' . $pages;
                } elseif ($c['stale']) {
                    [$icon, $class] = $label['stale'];
                    $text = $c['stale'] . ' von ' . $pages . ' seit der Prüfung geändert, bitte neu prüfen';
                } elseif ($c['none']) {
                    [$icon, $class] = $label['none'];
                    $text = $c['none'] . ' von ' . $pages . ' nicht geprüft';
                } else {
                    [$icon, $class] = $label['ok'];
                    $text = 'keine Befunde (' . $pages . ')';
                }
                $detail = '';
                $url = self::url('bitv_test/website/sitemap', [], false, $clang);
            }
            $cell = '<td class="rex-table-bitv" data-title="Barrierefreiheit"><a class="rex-u-link-expanded" href="' . self::e($url) . '"><i class="rex-icon ' . $icon . ' ' . $class . '" aria-hidden="true"></i> ' . self::e($text . $detail) . '</a></td>';
        }
        return str_replace($name[0], $name[0] . $cell, $row);
    }

    /** Basis-Adresse der Website aus der Konfiguration (mit abschließendem „/“): REX_BASE_URL, sonst die erste YRewrite-Domain, sonst nur im Dev-Modus die der Anfrage. */
    public static function baseUrl(): ?string
    {
        $urls = self::siteUrls();
        if ($urls) {
            return $urls[0];
        }
        // Der Host einer Anfrage ist frei wählbar. Außerhalb des Dev-Modus gilt er nie als eigene Website,
        // sonst ließe sich der Scanner auf interne Dienste lenken.
        return Core::isDevMode() && Core::hasRequest() ? Url::absoluteBase() : null;
    }

    /**
     * Alle konfigurierten Basis-Adressen der Website (REX_BASE_URL und YRewrite-Domains). Enthält nie Werte aus der Anfrage.
     *
     * @return list<string>
     */
    public static function siteUrls(): array
    {
        $urls = [];
        $base = Core::getProject()->baseUrl;
        if (null !== $base) {
            $urls[] = $base;
        }
        foreach (YRewrite::getDomains() as $name => $domain) {
            // die Standard-Domain hat keine eigene Adresse, sie wird aus der Anfrage gebildet
            if ('default' !== $name && preg_match('~^https?://[^/]*[a-z0-9\]]~i', $domain->getUrl())) {
                $urls[] = rtrim($domain->getUrl(), '/') . '/';
            }
        }
        return array_values(array_unique($urls));
    }

    /** Öffentliche, vollständige Adresse eines Artikels oder null, wenn keine Basis-Adresse bekannt ist. */
    public static function articleUrl(int $articleId, int $clang): ?string
    {
        $url = YRewrite::getFullUrlByArticleId($articleId, $clang, [], '&');
        if ('' === $url) {
            return null;
        }
        $domain = YRewrite::getDomainByArticleId($articleId, $clang);
        if ('default' !== $domain->getName() && preg_match('~^https?://~i', $url)) {
            return $url;
        }
        $base = self::baseUrl();
        if (null === $base) {
            return null;
        }
        $path = str_starts_with($url, $domain->getUrl())
            ? substr($url, strlen($domain->getUrl()))
            : (string) preg_replace('~^(?:https?://[^/]*/|\./|/)~i', '', $url);
        return $base . ltrim($path, '/');
    }

    public static function e(?string $s): string
    {
        return escape((string) $s);
    }

    /** Link zum Bearbeiten eines Artikels (REDAXO braucht neben article_id auch category_id). */
    public static function editUrl(int $articleId, ?int $clang = null): string
    {
        $clang ??= BitvService::clang();
        $a = Article::get($articleId, $clang) ?? Article::get($articleId);
        return Url::backendPage('content/edit', ['category_id' => $a?->categoryId ?? 0, 'article_id' => $articleId, 'language' => $clang, 'mode' => 'edit']);
    }

    /** Link „Im Frontend zeigen“: öffnet die Seite und hebt die Fundstelle hervor (das Skript dazu liefert bitv_collect.js, nur für angemeldete Benutzer). */
    public static function showLink(string $url, ?string $selector, string $message = '', string $snippet = ''): string
    {
        if ('' === $url || null === $selector || '' === $selector || !preg_match('~^https?://~i', $url)) {
            return '';
        }
        $href = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query(array_filter(['bitv_mark' => $selector, 'bitv_msg' => mb_substr($message, 0, 160), 'bitv_snip' => mb_substr($snippet, 0, 300)], static fn ($v): bool => '' !== $v), '', '&');
        return '<a class="rex-button" data-size="xs" href="' . self::e($href) . '" target="_blank" rel="noopener" title="Öffnet die Seite und markiert die Stelle (Sie müssen im Backend angemeldet sein)"><i class="rex-icon fa-solid fa-up-right-from-square" aria-hidden="true"></i> Im Frontend zeigen</a>';
    }

    /** Kurzer Stand der letzten automatischen Prüfung (der gewählten Sprache) für Listenleisten, z. B. „Stand 24.11.2026 09:40“; leer, wenn es keine gibt. */
    public static function lastScanStamp(?int $clang = null): string
    {
        $id = BitvService::lastScanId($clang);
        $last = null === $id ? null : (Sql::factory()->getArray('SELECT started_at FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . ' WHERE id = :i', ['i' => $id])[0] ?? null);
        return $last ? 'Stand ' . date('d.m.Y H:i', strtotime((string) $last['started_at'])) : '';
    }

    /**
     * Backend-URL einer AddOn-Seite; bei mehreren Sprachen mit clang (die Sprache wird nicht in der Sitzung gemerkt).
     * Standardmäßig ohne HTML-Maskierung (&): beim Ausgeben mit escape() maskieren, sonst doppelt.
     *
     * @param array<string,mixed> $params
     */
    public static function url(string $page, array $params = [], bool $escape = false, ?int $clang = null): string
    {
        if (BitvService::isMultilingual()) {
            $params += ['clang' => $clang ?? BitvService::clang()];
        }
        $url = Url::backendPage($page, $params);
        return $escape ? self::e($url) : $url;
    }

    /**
     * Backend-URL der aktuellen Seite; bei mehreren Sprachen mit clang. Ohne HTML-Maskierung, beim Ausgeben mit escape() maskieren.
     *
     * @param array<string,mixed> $params
     */
    public static function here(array $params = []): string
    {
        if (BitvService::isMultilingual()) {
            $params += ['clang' => BitvService::clang()];
        }
        return Url::currentBackendPage($params);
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
        $l = Language::get($clang ?? BitvService::clang());
        return $l ? I18n::translate($l->name) : '';
    }

    /** Kürzel der Sprache in Großbuchstaben, z. B. „DE“. */
    public static function langCode(?int $clang = null): string
    {
        $l = Language::get($clang ?? BitvService::clang());
        return $l ? strtoupper($l->code) : '';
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
