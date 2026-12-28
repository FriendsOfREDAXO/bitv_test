<?php

/**
 * Doppelte Befunde: Findet die Genaue Prüfung (Browser: axe-core, Sa11y) denselben Fehler am selben Element wie die Schnellprüfung (Server),
 * soll er in Befunden, Sitemap, Artikel und Dashboard nur einmal zählen. Es bleibt der Befund der Schnellprüfung, weil er den Lösungsvorschlag kennt.
 *
 * Reine Funktionen ohne REDAXO (siehe tests/run.php). Im Zweifel gelten zwei Befunde als verschieden, damit nie ein echter Fehler verschwindet.
 */
namespace FriendsOfRedaxo\BitvTest;

final class BitvDedupe
{
    /** Regel der Genauen Prüfung => gleichbedeutende Regeln der Schnellprüfung (lib/BitvRules.php). Nur Regeln, die wirklich dasselbe Problem melden. */
    private const SAME = [
        // axe-core
        'axe:image-alt' => ['img-alt-missing'],
        'axe:input-image-alt' => ['input-image-alt'],
        'axe:area-alt' => ['area-alt'],
        'axe:role-img-alt' => ['role-img-alt'],
        'axe:svg-img-alt' => ['svg-no-name', 'role-img-alt'],
        'axe:object-alt' => ['object-alt'],
        'axe:video-caption' => ['video-no-captions'],
        'axe:no-autoplay-audio' => ['media-autoplay'],
        'axe:heading-order' => ['heading-skip'],
        'axe:empty-heading' => ['heading-empty'],
        'axe:page-has-heading-one' => ['h1-missing'],
        'axe:td-headers-attr' => ['headers-ref-missing'],
        'axe:scope-attr-valid' => ['scope-invalid'],
        'axe:autocomplete-valid' => ['autocomplete-invalid'],
        'axe:meta-viewport' => ['viewport-zoom-blocked'],
        'axe:meta-refresh' => ['meta-refresh'],
        'axe:blink' => ['blink-marquee'],
        'axe:marquee' => ['blink-marquee'],
        'axe:bypass' => ['no-bypass'],
        'axe:landmark-one-main' => ['no-main'],
        'axe:document-title' => ['title-missing'],
        'axe:tabindex' => ['tabindex-positive'],
        'axe:link-name' => ['link-empty'],
        'axe:html-has-lang' => ['lang-missing'],
        'axe:html-lang-valid' => ['lang-invalid'],
        'axe:html-xml-lang-mismatch' => ['lang-xml-mismatch'],
        'axe:label' => ['input-no-label'],
        'axe:select-name' => ['input-no-label'],
        'axe:button-name' => ['button-no-name'],
        'axe:input-button-name' => ['button-no-name'],
        'axe:frame-title' => ['iframe-no-title'],
        'axe:aria-valid-attr' => ['aria-attr-invalid'],
        'axe:aria-roles' => ['aria-role-invalid'],
        'axe:aria-hidden-body' => ['aria-hidden-body'],
        // Sa11y
        'MISSING_ALT' => ['img-alt-missing'],
        'MISSING_ALT_LINK' => ['img-alt-missing'],
        'MISSING_ALT_LINK_HAS_TEXT' => ['img-alt-missing'],
        'HEADING_EMPTY' => ['heading-empty'],
        'HEADING_SKIPPED_LEVEL' => ['heading-skip'],
        'HEADING_MISSING_ONE' => ['h1-missing'],
        'LABELS_MISSING_LABEL' => ['input-no-label'],
        'LABELS_MISSING_IMAGE_INPUT' => ['input-image-alt'],
        'LINK_EMPTY' => ['link-empty'],
        'BTN_EMPTY' => ['button-no-name'],
        'EMBED_MISSING_TITLE' => ['iframe-no-title'],
        'META_LANG' => ['lang-missing'],
        'META_TITLE' => ['title-missing'],
        'META_SCALABLE' => ['viewport-zoom-blocked'],
        'META_REFRESH' => ['meta-refresh'],
        'TABINDEX_ATTR' => ['tabindex-positive'],
        'TABLES_MISSING_HEADINGS' => ['table-no-header'],
    ];

    /** Regeln, die es je Seite nur einmal gibt: Hier genügt dieselbe Adresse, das gemeldete Element ist je Werkzeug ein anderes. */
    private const PER_PAGE = ['lang-missing', 'lang-invalid', 'lang-xml-mismatch', 'title-missing', 'h1-missing', 'no-bypass', 'no-main', 'viewport-zoom-blocked', 'aria-hidden-body'];

    private const RANK = ['error' => 0, 'warning' => 1, 'info' => 2];

    /**
     * Trennt die Befunde der Genauen Prüfung in neue und solche, die die Schnellprüfung schon meldet.
     * Jeder Befund der Schnellprüfung deckt je Werkzeug (axe, Sa11y) höchstens einen Befund ab: Zwei gleiche Bilder bleiben zwei Fehler.
     * Meldet die Schnellprüfung nur einen Hinweis, der Browser aber einen Fehler, bleiben beide stehen (der Fehler darf nicht verschwinden).
     *
     * @template T of array<string,mixed>
     * @param list<T> $browser mit url, test, severity, snippet
     * @param list<array<string,mixed>> $server mit url, rule, severity, snippet
     * @return array{rest:list<T>,same:list<int>} rest: nur im Browser gefunden, same: Positionen in $server, die beide Prüfungen gefunden haben
     */
    public static function split(array $browser, array $server): array
    {
        $index = [];
        foreach ($server as $pos => $s) {
            $index[$s['url'] . '|' . $s['rule']][] = $pos;
        }
        $tags = [];
        $used = [];
        $rest = [];
        foreach ($browser as $b) {
            $test = (string) $b['test'];
            $tool = str_starts_with($test, 'axe:') ? 'axe' : 'sa11y';
            $tag = self::tag((string) ($b['snippet'] ?? ''));
            foreach (self::SAME[$test] ?? [] as $rule) {
                foreach ($index[$b['url'] . '|' . $rule] ?? [] as $pos) {
                    if (isset($used[$tool][$pos]) || (self::RANK[$server[$pos]['severity']] ?? 3) > (self::RANK[$b['severity']] ?? 3)) {
                        continue;
                    }
                    if (!in_array($rule, self::PER_PAGE, true)) {
                        $tags[$pos] ??= self::tag((string) ($server[$pos]['snippet'] ?? '')) ?? false;
                        if (null === $tag || $tag !== $tags[$pos]) {
                            continue;
                        }
                    }
                    $used[$tool][$pos] = true;
                    continue 3;
                }
            }
            $rest[] = $b;
        }
        $same = array_keys(($used['axe'] ?? []) + ($used['sa11y'] ?? []));
        sort($same);
        return ['rest' => $rest, 'same' => $same];
    }

    /**
     * Öffnendes Tag eines HTML-Ausschnitts in einheitlicher Form (Name und Attribute sortiert), damit sich die Schreibweise von PHP und Browser
     * vergleichen lässt (controls und controls="", Umlaute in Adressen, &amp;). null, wenn das Tag fehlt oder abgeschnitten ist.
     */
    public static function tag(string $html): ?string
    {
        if (!preg_match('~^\s*<([a-z][\w:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~iu', $html, $m)) {
            return null;
        }
        preg_match_all('~([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~u', $m[2], $attrs, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $out = [];
        foreach ($attrs as $a) {
            $value = html_entity_decode((string) ($a[2] ?? $a[3] ?? $a[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $name = strtolower($a[1]);
            if (in_array($name, ['href', 'src'], true)) {
                $value = rawurldecode($value);
            }
            $out[$name] = $name . '=' . ($value === $name ? '' : trim(preg_replace('~\s+~u', ' ', $value) ?? $value));
        }
        ksort($out);
        return strtolower($m[1]) . '|' . implode('|', $out);
    }
}
