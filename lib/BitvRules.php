<?php

/**
 * Prüfregeln des BITV-Tests: HTML rein, Befunde raus. Diese Klasse hängt nicht von REDAXO ab (kein rex_*, keine Datenbank,
 * kein Netzwerk) und lässt sich deshalb einzeln einsetzen und testen (siehe tests/). AddOn und andere Werkzeuge binden sie ein;
 * Einstellungen, Abruf und Speichern übernimmt der Aufrufer (BitvScanner).
 *
 * Grenzen: Geprüft wird nur, was sich aus dem ausgelieferten HTML ableiten lässt (kein JavaScript-Rendering, keine Kontraste,
 * keine Tastaturbedienung). Fehlende Befunde bedeuten daher nie „vollständig erfüllt“.
 */
namespace FriendsOfRedaxo\BitvTest;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

final class BitvRules
{
    /** Inhaltsarten, die ohne Angabe geprüft werden. */
    public const DEFAULT_CONTENT = ['html', 'yform', 'forms', 'images', 'svg', 'video', 'pdf'];

    /** Schritt => Abdeckung der automatischen Prüfung: full = formal vollständig, partial = nur Teilaspekte. */
    public const COVERAGE = [
        '9.3.1.1' => 'full',
        '9.2.4.2' => 'partial',
        '9.1.1.1a' => 'partial',
        '9.1.1.1b' => 'partial',
        '9.1.3.1a' => 'partial',
        '9.1.3.1b' => 'partial',
        '9.1.3.1e' => 'partial',
        '9.2.1.4' => 'partial',
        '9.1.3.5' => 'partial',
        '9.1.4.4' => 'partial',
        '9.2.4.1' => 'partial',
        '9.2.4.3' => 'partial',
        '9.2.4.4' => 'partial',
        '9.3.3.2' => 'partial',
        '9.4.1.1' => 'partial',
        '9.4.1.2' => 'partial',
        '9.1.2.2' => 'partial',
        '9.1.4.2' => 'partial',
        '9.2.2.1' => 'partial',
        '9.2.2.2' => 'partial',
        '9.2.5.3' => 'partial',
    ];

    /** Regel => [Titel, Lösungsvorschlag] */
    public const RULES = [
        'lang-invalid' => ['Ungültiger Sprachcode', 'Im Attribut lang einen gültigen Code setzen, z. B. lang="de" oder lang="de-DE".'],
        'autocomplete-invalid' => ['Ungültiger autocomplete-Wert', 'Nur Werte aus der HTML-Spezifikation verwenden (z. B. given-name, family-name, email, tel, postal-code).'],
        'lang-missing' => ['Seitensprache fehlt', 'Im Template am html-Element lang="de" setzen (bei mehrsprachigen Seiten je Sprache).'],
        'title-missing' => ['Seitentitel fehlt', 'Im Header-Template ein title-Element mit dem Seitentitel ausgeben.'],
        'title-long' => ['Seitentitel sehr lang', 'Titel auf höchstens ca. 70 Zeichen kürzen; das Wichtigste (Seitenname) zuerst, den Websitenamen ans Ende.'],
        'meta-description-missing' => ['Meta-Beschreibung fehlt', 'Pro Seite eine kurze, eigene Beschreibung (meta name="description") pflegen. Sie hilft bei Suchmaschinen und beim Wiederfinden der Seite.'],
        'table-no-header' => ['Tabelle ohne Kopfzellen', 'Datentabellen mit th-Kopfzellen aufbauen; reine Layout-Tabellen vermeiden oder mit role="presentation" kennzeichnen.'],
        'table-no-caption' => ['Tabelle ohne Beschriftung', 'Der Tabelle ein caption-Element geben, das ihren Inhalt kurz beschreibt.'],
        'list-invalid' => ['Liste ohne Listeneinträge', 'In ul und ol nur li-Elemente verwenden; Listen ohne Einträge entfernen.'],
        'accesskey' => ['accesskey verwendet', 'accesskey entfernen: Es kollidiert mit Tastenkürzeln von Browsern und Hilfsmitteln.'],
        'title-short' => ['Seitentitel sehr kurz', 'Einen aussagekräftigen Titel wählen, der Seite und Website benennt.'],
        'title-duplicate' => ['Seitentitel doppelt', 'Jeder Seite einen eigenen, beschreibenden Titel geben (Artikelname bzw. SEO-Titel pflegen).'],
        'h1-missing' => ['Hauptüberschrift (h1) fehlt', 'Jede Seite braucht genau eine h1, zum Beispiel im Hero oder über das Modul „Überschrift“.'],
        'h1-multiple' => ['Mehrere Überschriften der Ebene 1', 'Nur eine h1 je Seite verwenden, weitere als h2 oder tiefer auszeichnen.'],
        'heading-empty' => ['Leere Überschrift', 'Überschrift mit Text füllen oder das Element entfernen.'],
        'heading-skip' => ['Überschriftenebene übersprungen', 'Ebenen lückenlos verwenden (h2, dann h3). Die Optik steuert CSS, nicht die Ebene.'],
        'no-bypass' => ['Kein Weg zum Hauptinhalt', 'Sprunglink „Zum Inhalt springen“ ans Seitenende der Navigation setzen und ein main-Element verwenden.'],
        'no-skip-link' => ['Kein Sprunglink', 'Als ersten fokussierbaren Link „Zum Inhalt springen“ (href="#inhalt") ausgeben.'],
        'no-main' => ['Kein main-Bereich', 'Den Hauptinhalt in ein main-Element (oder role="main") setzen.'],
        'link-empty' => ['Link ohne Namen', 'Linktext ergänzen, bei Bildlinks ein alt oder ein aria-label setzen.'],
        'link-generic' => ['Unklarer Linktext', 'Aussagekräftigen Text wählen („Leistungen ansehen“ statt „mehr“) oder per aria-label den Kontext ergänzen.'],
        'label-in-name' => ['Sichtbarer Text fehlt im Namen', 'Das aria-label soll den sichtbaren Text enthalten (am besten am Anfang).'],
        'button-no-name' => ['Schaltfläche ohne Namen', 'Sichtbaren Text oder ein aria-label ergänzen.'],
        'iframe-no-title' => ['iframe ohne Titel', 'Dem iframe ein title-Attribut geben, das den Inhalt beschreibt.'],
        'input-no-label' => ['Formularfeld ohne Beschriftung', 'Ein label mit for-Attribut verwenden (nicht nur Platzhalter).'],
        'autocomplete-missing' => ['autocomplete fehlt', 'Bei Feldern zu persönlichen Angaben passendes autocomplete setzen (name, email, tel, postal-code …).'],
        'img-alt-missing' => ['Bild ohne alt-Attribut', 'Alternativtext im Medienpool pflegen; rein dekorative Bilder mit alt="" ausgeben.'],
        'img-alt-filename' => ['Alternativtext sieht wie Dateiname aus', 'Den Bildinhalt in einem kurzen Satz beschreiben.'],
        'input-image-alt' => ['Bildschaltfläche ohne Alternativtext', 'alt-Attribut mit der Aktion ergänzen („Suchen“).'],
        'svg-no-name' => ['SVG ohne Namen', 'Dekorative SVGs mit aria-hidden="true" ausgeben, informative mit title bzw. aria-label.'],
        'video-no-captions' => ['Video ohne Untertitel', 'Untertitelspur (track kind="captions") ergänzen. Bei eingebetteten Playern manuell prüfen.'],
        'media-autoplay' => ['Medium startet automatisch', 'Autoplay vermeiden oder stumm starten und eine Steuerung anbieten.'],
        'viewport-zoom-blocked' => ['Zoom gesperrt', 'user-scalable=no und maximum-scale unter 2 aus dem viewport-Meta entfernen.'],
        'tabindex-positive' => ['tabindex größer 0', 'Nur tabindex="0" oder "-1" verwenden, die Reihenfolge ergibt sich aus dem Quelltext.'],
        'blink-marquee' => ['Blinkendes oder laufendes Element', 'Veraltete Elemente entfernen, Bewegung per CSS mit Pause-Möglichkeit.'],
        'meta-refresh' => ['Automatische Weiterleitung', 'Serverseitige Weiterleitung statt meta refresh verwenden.'],
        'duplicate-id' => ['Doppelte ID', 'IDs eindeutig vergeben (gilt auch für Module, die mehrfach vorkommen).'],
        'pdf-inaccessible' => ['Verlinktes PDF nicht barrierefrei', 'Das PDF barrierefrei neu erstellen (Tags, Titel, Sprache, Alternativtexte) oder den Inhalt als Webseite anbieten. Bewertung im BITV-Test unter Website → Medien.'],
        'pdf-partial' => ['Verlinktes PDF nur teilweise barrierefrei', 'Die in der Notiz genannten Mängel im PDF beheben. Bewertung im BITV-Test unter Website → Medien.'],
        'pdf-link' => ['PDF verlinkt', 'PDF manuell prüfen: Tags, Titel, Sprache, Alternativtexte, Lesereihenfolge.'],
        'external-links' => ['Externe Links', 'Manuell prüfen: Ist das Ziel erkennbar? Öffnet sich ein Fenster, steht ein Hinweis dabei?'],
        'aria-role-invalid' => ['Ungültige ARIA-Rolle', 'Nur Rollen aus der ARIA-Spezifikation verwenden (z. B. button, navigation, dialog); bei nativen Elementen die Rolle weglassen.'],
        'aria-attr-invalid' => ['Ungültiges ARIA-Attribut', 'Schreibweise prüfen (aria-label, aria-expanded …); nur Attribute aus der ARIA-Spezifikation verwenden.'],
        'aria-idref-missing' => ['ARIA-Verweis ohne Ziel', 'Die ID, auf die aria-labelledby, aria-describedby oder aria-controls verweisen, muss auf der Seite vorkommen (auch bei mehrfach eingebundenen Modulen eindeutig).'],
        'aria-hidden-body' => ['aria-hidden am body', 'aria-hidden="true" nie am body setzen: Die ganze Seite wäre für Screenreader unsichtbar.'],
        'aria-hidden-focus' => ['Versteckter Bereich enthält bedienbare Elemente', 'In aria-hidden-Bereichen keine Links, Buttons oder Felder lassen, oder tabindex="-1" und disabled setzen; besser den Bereich mit hidden/inert ausblenden.'],
        'label-for-missing' => ['label verweist auf fehlendes Feld', 'Das for-Attribut des label muss die ID eines Formularfeldes auf der Seite nennen.'],
        'headers-ref-missing' => ['Tabelle: headers verweist auf fehlende Zelle', 'Jede ID im Attribut headers muss eine Kopfzelle (th mit id) derselben Tabelle sein.'],
        'scope-invalid' => ['Tabelle: ungültiger scope', 'scope nur mit row, col, rowgroup oder colgroup verwenden, und nur an th.'],
        'nested-interactive' => ['Bedienelement in Bedienelement', 'Links und Buttons nicht ineinander verschachteln (Screenreader und Tastatur erreichen das innere Element nicht zuverlässig); ganze Kacheln über ein Overlay-Link-Muster lösen.'],
        'landmark-multiple-main' => ['Mehrere main-Bereiche', 'Je Seite genau einen main-Bereich (Hauptinhalt) verwenden.'],
        'landmark-unique' => ['Mehrere Navigationen ohne Unterscheidung', 'Jeder nav-Bereich bekommt ein aria-label („Hauptnavigation“, „Fußbereich“), wenn es mehrere gibt.'],
        'object-alt' => ['Eingebettetes Objekt ohne Textalternative', 'Dem object ein aria-label oder title geben und Ersatzinhalt anbieten.'],
        'area-alt' => ['Bildkarte ohne Alternativtext', 'Jeder area mit Link ein alt-Attribut mit dem Linkziel geben.'],
        'role-img-alt' => ['Element mit role="img" ohne Namen', 'aria-label oder aria-labelledby ergänzen (dekorativ: role="presentation").'],
        'lang-xml-mismatch' => ['lang und xml:lang widersprechen sich', 'Beide Attribute auf dieselbe Sprache setzen oder xml:lang weglassen.'],
        'http-status' => ['Seite nicht abrufbar', 'URL und Erreichbarkeit prüfen. Die Seite wurde nicht untersucht.'],
    ];


    /** Gültige ARIA-Rollen (ARIA 1.2 und Grafik-Rollen). */
    private const ARIA_ROLES = ['alert', 'alertdialog', 'application', 'article', 'banner', 'blockquote', 'button', 'caption', 'cell', 'checkbox', 'code', 'columnheader', 'combobox', 'complementary', 'contentinfo', 'definition', 'deletion', 'dialog', 'directory', 'document', 'emphasis', 'feed', 'figure', 'form', 'generic', 'grid', 'gridcell', 'group', 'heading', 'img', 'insertion', 'link', 'list', 'listbox', 'listitem', 'log', 'main', 'marquee', 'math', 'menu', 'menubar', 'menuitem', 'menuitemcheckbox', 'menuitemradio', 'meter', 'navigation', 'none', 'note', 'option', 'paragraph', 'presentation', 'progressbar', 'radio', 'radiogroup', 'region', 'row', 'rowgroup', 'rowheader', 'scrollbar', 'search', 'searchbox', 'separator', 'slider', 'spinbutton', 'status', 'strong', 'subscript', 'superscript', 'switch', 'tab', 'table', 'tablist', 'tabpanel', 'term', 'textbox', 'time', 'timer', 'toolbar', 'tooltip', 'tree', 'treegrid', 'treeitem', 'doc-abstract', 'doc-acknowledgments', 'doc-afterword', 'doc-appendix', 'doc-backlink', 'doc-biblioentry', 'doc-bibliography', 'doc-biblioref', 'doc-chapter', 'doc-colophon', 'doc-conclusion', 'doc-cover', 'doc-credit', 'doc-credits', 'doc-dedication', 'doc-endnote', 'doc-endnotes', 'doc-epigraph', 'doc-epilogue', 'doc-errata', 'doc-example', 'doc-footnote', 'doc-foreword', 'doc-glossary', 'doc-glossref', 'doc-index', 'doc-introduction', 'doc-noteref', 'doc-notice', 'doc-pagebreak', 'doc-pagelist', 'doc-part', 'doc-preface', 'doc-prologue', 'doc-pullquote', 'doc-qna', 'doc-subtitle', 'doc-tip', 'doc-toc', 'graphics-document', 'graphics-object', 'graphics-symbol'];

    /** Gültige ARIA-Attribute (ARIA 1.2, dazu aria-description). */
    private const ARIA_ATTRS = ['aria-activedescendant', 'aria-atomic', 'aria-autocomplete', 'aria-braillelabel', 'aria-brailleroledescription', 'aria-busy', 'aria-checked', 'aria-colcount', 'aria-colindex', 'aria-colindextext', 'aria-colspan', 'aria-controls', 'aria-current', 'aria-describedby', 'aria-description', 'aria-details', 'aria-disabled', 'aria-dropeffect', 'aria-errormessage', 'aria-expanded', 'aria-flowto', 'aria-grabbed', 'aria-haspopup', 'aria-hidden', 'aria-invalid', 'aria-keyshortcuts', 'aria-label', 'aria-labelledby', 'aria-level', 'aria-live', 'aria-modal', 'aria-multiline', 'aria-multiselectable', 'aria-orientation', 'aria-owns', 'aria-placeholder', 'aria-posinset', 'aria-pressed', 'aria-readonly', 'aria-relevant', 'aria-required', 'aria-roledescription', 'aria-rowcount', 'aria-rowindex', 'aria-rowindextext', 'aria-rowspan', 'aria-selected', 'aria-setsize', 'aria-sort', 'aria-valuemax', 'aria-valuemin', 'aria-valuenow', 'aria-valuetext'];

    /** Unklare Linktexte (ohne Satzzeichen, kleingeschrieben); weitere lassen sich in den Einstellungen ergänzen. */
    private const GENERIC_LINKS = ['hier', 'mehr', 'weiter', 'mehr erfahren', 'klicken sie hier', 'hier klicken', 'klick hier', 'link', 'mehr lesen', 'weiterlesen', 'details', 'lesen', 'zum artikel', 'zum beitrag', 'mehr dazu', 'mehr infos', 'mehr informationen', 'weitere informationen', 'mehr anzeigen', 'alle anzeigen', 'zur seite', 'jetzt lesen', 'read more', 'more', 'click here'];

    /** Gültige autocomplete-Token (HTML-Spezifikation); dazu section-*, Adressbereiche und Kontaktarten. */
    private const AUTOCOMPLETE = ['on', 'off', 'name', 'honorific-prefix', 'given-name', 'additional-name', 'family-name', 'honorific-suffix', 'nickname', 'username', 'new-password', 'current-password', 'one-time-code', 'organization-title', 'organization', 'street-address', 'address-line1', 'address-line2', 'address-line3', 'address-level1', 'address-level2', 'address-level3', 'address-level4', 'country', 'country-name', 'postal-code', 'cc-name', 'cc-given-name', 'cc-additional-name', 'cc-family-name', 'cc-number', 'cc-exp', 'cc-exp-month', 'cc-exp-year', 'cc-csc', 'cc-type', 'transaction-currency', 'transaction-amount', 'language', 'bday', 'bday-day', 'bday-month', 'bday-year', 'sex', 'url', 'photo', 'tel', 'tel-country-code', 'tel-national', 'tel-area-code', 'tel-local', 'tel-extension', 'email', 'impp', 'shipping', 'billing', 'home', 'work', 'mobile', 'fax', 'pager'];


    /**
     * Prüft eine HTML-Seite.
     *
     * @param array{content?:list<string>,exclude_selectors?:list<string>,generic_links?:list<string>,url?:string,pdf_status?:callable(string):?string,pdf_note?:callable(string):?string} $options
     *        content: Inhaltsarten (html, forms, images, svg, video, pdf, external); exclude_selectors: einfache CSS-Selektoren, die vor der Prüfung entfernt werden;
     *        generic_links: zusätzliche unklare Linktexte; url: Adresse der Seite (für externe Links); pdf_status/pdf_note: Bewertung verlinkter PDFs (ok|partial|no)
     * @return array{findings:list<array<string,mixed>>,evaluated:list<string>,title:string}
     */
    public static function analyze(string $html, array $options = []): array
    {
        $prev = libxml_use_internal_errors(true);
        // Ab PHP 8.4 wird das Markup zuerst nach den HTML5-Regeln aufgebaut (implizite Tags, unbekannte Elemente, template …) und neu serialisiert;
        // die Regeln arbeiten weiter mit dem klassischen DOM. Schlägt das fehl, gilt der Quelltext unverändert.
        if (class_exists('Dom\\HTMLDocument')) {
            try {
                $html = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR)->saveHtml();
            } catch (\Throwable) {
                // Quelltext unverändert verwenden
            }
        }
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($dom);

        // Ausgeschlossene Bereiche (CSS-Selektoren) entfernen; wird im Bericht dokumentiert
        foreach ((array) ($options['exclude_selectors'] ?? []) as $sel) {
            $q = self::selectorToXpath($sel);
            if ($q) {
                foreach (iterator_to_array($xp->query($q) ?: []) as $n) {
                    $n->parentNode?->removeChild($n);
                }
            }
        }
        $content = (array) ($options['content'] ?? self::DEFAULT_CONTENT);
        $f = [];
        $ev = ['9.4.1.1', '9.3.1.1', '9.2.4.2', '9.1.3.1a', '9.2.4.1', '9.2.4.4', '9.4.1.2', '9.1.4.4', '9.2.4.3', '9.2.5.3', '9.2.2.1', '9.2.2.2'];
        $add = static function (string $rule, ?string $step, string $sev, ?DOMNode $node, string $msg) use (&$f): void {
            $f[] = [
                'rule' => $rule, 'step' => $step, 'severity' => $sev, 'message' => $msg,
                'selector' => $node instanceof DOMElement ? self::selectorFor($node) : null,
                'snippet' => $node instanceof DOMElement ? self::snippet($node) : null,
            ];
        };
        $q = static fn (string $expr, ?DOMNode $ctx = null): array => iterator_to_array($xp->query($expr, $ctx) ?: []);
        $text = static fn (DOMNode $n): string => trim(preg_replace('~\s+~u', ' ', $n->textContent) ?? '');

        // Sprache und Titel
        $html = $dom->documentElement;
        if (!$html instanceof DOMElement || '' === trim($html->getAttribute('lang'))) {
            $add('lang-missing', '9.3.1.1', 'error', $html, 'Die Seitensprache fehlt (html lang).');
        } elseif (!preg_match('~^[a-z]{2,3}(-[a-z0-9]{2,8})*$~i', trim($html->getAttribute('lang')))) {
            $add('lang-invalid', '9.3.1.1', 'error', $html, 'Der Wert „' . trim($html->getAttribute('lang')) . '“ im Attribut lang ist kein gültiger Sprachcode (z. B. de, de-DE).');
        }
        $titleNode = $q('//title')[0] ?? null;
        $title = $titleNode ? $text($titleNode) : '';
        if ('' === $title) {
            $add('title-missing', '9.2.4.2', 'error', $titleNode, 'Die Seite hat keinen Titel.');
        } else {
            if (mb_strlen($title) > 70) {
                $add('title-long', '9.2.4.2', 'info', $titleNode, 'Der Seitentitel hat ' . mb_strlen($title) . ' Zeichen und wird in Tabs und Suchergebnissen abgeschnitten.');
            }
        }

        // Überschriften
        if ('' !== $title && mb_strlen($title) < 5) {
            $add('title-short', '9.2.4.2', 'info', $titleNode, 'Der Seitentitel „' . $title . '“ ist sehr kurz.');
        }
        foreach ($q('//table') as $t) {
            if (in_array(strtolower($t->getAttribute('role')), ['presentation', 'none'], true)) {
                continue;
            }
            if (!$q('.//th', $t)) {
                $add('table-no-header', '9.1.3.1e', 'warning', $t, 'Die Tabelle hat keine Kopfzellen (th).');
            } elseif (!$q('./caption', $t) && '' === trim($t->getAttribute('aria-label')) && '' === trim($t->getAttribute('aria-labelledby'))) {
                $add('table-no-caption', '9.1.3.1e', 'info', $t, 'Die Tabelle hat keine Beschriftung (caption).');
            }
        }
        foreach ($q('//ul|//ol') as $l) {
            if (!$q('./li', $l) && !$q('./template', $l) && '' === trim($l->getAttribute('role'))) {
                $add('list-invalid', '9.1.3.1b', 'warning', $l, 'Die Liste enthält keine Listeneinträge (li).');
            }
        }
        foreach (array_slice($q('//*[@accesskey]'), 0, 5) as $k) {
            $add('accesskey', null, 'info', $k, 'accesskey="' . $k->getAttribute('accesskey') . '" kann Tastenkürzel von Browsern und Hilfsmitteln überlagern.');
        }
        $headings = $q('//h1|//h2|//h3|//h4|//h5|//h6');
        $h1 = array_filter($headings, static fn (DOMNode $n): bool => 'h1' === $n->nodeName);
        if (!$h1) {
            $add('h1-missing', '9.1.3.1a', 'warning', null, 'Die Seite hat keine Hauptüberschrift (h1).');
        } elseif (count($h1) > 1) {
            $add('h1-multiple', '9.1.3.1a', 'warning', reset($h1), 'Die Seite hat ' . count($h1) . ' Überschriften der Ebene 1.');
        }
        $last = 0;
        foreach ($headings as $h) {
            $level = (int) substr($h->nodeName, 1);
            if ('' === $text($h) && !$q('.//img[@alt!=""]', $h)) {
                $add('heading-empty', '9.1.3.1a', 'error', $h, 'Leere Überschrift.');
            }
            if ($last && $level > $last + 1) {
                $add('heading-skip', '9.1.3.1a', 'warning', $h, 'Überschriftenebene übersprungen (h' . $last . ' → h' . $level . ').');
            }
            $last = $level;
        }

        // Sprunglink und Hauptbereich
        $hasMain = (bool) $q('//main|//*[@role="main"]');
        $hasSkip = false;
        foreach (array_slice($q('//a[@href]'), 0, 6) as $a) {
            $href = $a->getAttribute('href');
            // Ein Sprunglink springt zum Hauptinhalt: Das Ziel muss auf der Seite liegen und darf weder „nach oben“ noch Kopf/Navigation/Fuß sein
            if (!str_starts_with($href, '#') || strlen($href) < 2) {
                continue;
            }
            $id = substr($href, 1);
            $targets = $q('//*[@id=' . self::xq($id) . ' or @name=' . self::xq($id) . ']');
            if (!$targets) {
                continue;
            }
            $t = $targets[0];
            $lower = strtolower($id);
            $isTop = in_array($lower, ['top', 'oben', 'seitenanfang', 'anfang', 'page', 'start'], true) || in_array($t->nodeName, ['html', 'body'], true);
            $inFrame = (bool) $q('ancestor-or-self::header|ancestor-or-self::nav|ancestor-or-self::footer', $t);
            $inMain = (bool) $q('ancestor-or-self::main|ancestor-or-self::*[@role="main"]', $t);
            $named = in_array($lower, ['main', 'content', 'inhalt', 'maincontent', 'main-content', 'hauptinhalt', 'skiptarget', 'mainsection'], true);
            if (!$isTop && !$inFrame && ($inMain || $named || !$hasMain)) {
                $hasSkip = true;
                break;
            }
        }
        if (!$hasMain && !$hasSkip) {
            $add('no-bypass', '9.2.4.1', 'error', null, 'Weder ein Sprunglink noch ein main-Bereich: Wiederkehrende Bereiche lassen sich nicht überspringen.');
        } elseif (!$hasSkip) {
            $add('no-skip-link', '9.2.4.1', 'info', null, 'Kein Sprunglink zum Hauptinhalt unter den ersten Links.');
        } elseif (!$hasMain) {
            $add('no-main', '9.2.4.1', 'warning', null, 'Kein main-Bereich (Landmarke) vorhanden.');
        }

        // Links
        foreach ($q('//a[@href]') as $a) {
            /** @var DOMElement $a */
            $name = self::accessibleName($a, $xp);
            if ('' === $name) {
                // Bildlink ohne alt: der Befund „Bild ohne alt-Attribut“ meldet den Mangel schon, sonst zählt er doppelt (9.1.1.1b und 9.2.4.4)
                if (in_array('images', $content, true) && $q('.//img[not(@alt)]', $a)) {
                    continue;
                }
                $add('link-empty', '9.2.4.4', 'error', $a, 'Link ohne zugänglichen Namen.');
            } elseif (in_array(trim(preg_replace('~[^\p{L}\p{N}]+~u', ' ', mb_strtolower($name)) ?? ''), array_merge(self::GENERIC_LINKS, array_map('mb_strtolower', (array) ($options['generic_links'] ?? []))), true) && '' === $a->getAttribute('aria-label') && '' === $a->getAttribute('aria-describedby')) {
                $add('link-generic', '9.2.4.4', 'warning', $a, 'Linktext „' . $name . '“ ist ohne Umgebung nicht aussagekräftig.');
            }
            $label = trim($a->getAttribute('aria-label'));
            $vis = $text($a);
            $norm = static fn (string $v): string => preg_replace('~[^\p{L}\p{N}]+~u', '', mb_strtolower($v)) ?? '';
            if ('' !== $label && '' !== $vis && !str_contains($norm($label), $norm($vis))) {
                $add('label-in-name', '9.2.5.3', 'warning', $a, 'Der sichtbare Text „' . $vis . '“ steckt nicht im zugänglichen Namen „' . $label . '“.');
            }
        }
        foreach ($q('//button|//input[@type="button" or @type="submit" or @type="reset"]') as $b) {
            /** @var DOMElement $b */
            if ('' === self::accessibleName($b, $xp) && !self::hasDynamicName($b)) {
                $add('button-no-name', '9.4.1.2', 'error', $b, 'Schaltfläche ohne zugänglichen Namen.');
            }
        }
        foreach ($q('//iframe') as $fr) {
            /** @var DOMElement $fr */
            if ('' === trim($fr->getAttribute('title')) && '' === trim($fr->getAttribute('aria-label'))) {
                $add('iframe-no-title', '9.4.1.2', 'error', $fr, 'iframe ohne Titel.');
            }
        }

        // Formulare
        if (in_array('forms', $content, true)) {
            $ev[] = '9.3.3.2';
            $ev[] = '9.1.3.5';
            foreach ($q('//input[not(@type) or not(@type="hidden" or @type="submit" or @type="button" or @type="reset" or @type="image")]|//select|//textarea') as $in) {
                /** @var DOMElement $in */
                if (self::isHidden($in)) {
                    continue; // z. B. YForm-Honeypot (display:none, aria-hidden): kein sichtbares Feld
                }
                if ('' === self::accessibleName($in, $xp) && !self::hasDynamicName($in)) {
                    $add('input-no-label', '9.3.3.2', 'error', $in, 'Formularfeld ohne Beschriftung.');
                }
                $ac = strtolower(trim($in->getAttribute('autocomplete')));
                if ('' !== $ac) {
                    foreach (preg_split('~\s+~', $ac) ?: [] as $tok) {
                        if (!in_array($tok, self::AUTOCOMPLETE, true) && !str_starts_with($tok, 'section-') && !str_starts_with($tok, 'tel-') && !str_starts_with($tok, 'address-level')) {
                            $add('autocomplete-invalid', '9.1.3.5', 'warning', $in, 'Der autocomplete-Wert „' . $tok . '“ ist nicht gültig.');
                            break;
                        }
                    }
                }
                $type = strtolower($in->getAttribute('type'));
                $name = strtolower($in->getAttribute('name') . ' ' . $in->getAttribute('id'));
                if ('' === trim($in->getAttribute('autocomplete')) && ('email' === $type || 'tel' === $type || preg_match('~(^|[^a-z])(e-?mail|telefon|tel|vorname|nachname|name|plz|postleitzahl|ort|strasse|straße)([^a-z]|$)~', $name))) {
                    $add('autocomplete-missing', '9.1.3.5', 'warning', $in, 'Feld zu persönlichen Angaben ohne autocomplete-Attribut.');
                }
            }
        }

        // Bilder, SVG, Medien
        if (in_array('images', $content, true)) {
            $ev[] = '9.1.1.1a';
            $ev[] = '9.1.1.1b';
            foreach ($q('//img') as $img) {
                /** @var DOMElement $img */
                if (!$img->hasAttribute('alt') && 'presentation' !== $img->getAttribute('role') && 'true' !== $img->getAttribute('aria-hidden')) {
                    $add('img-alt-missing', '9.1.1.1b', 'error', $img, 'Bild ohne alt-Attribut.');
                } elseif (preg_match('~\.(jpe?g|png|gif|webp|svg)$~i', trim($img->getAttribute('alt')))) {
                    $add('img-alt-filename', '9.1.1.1b', 'warning', $img, 'Der Alternativtext sieht wie ein Dateiname aus.');
                }
            }
            foreach ($q('//input[@type="image"]') as $in) {
                /** @var DOMElement $in */
                if ('' === self::accessibleName($in, $xp)) {
                    $add('input-image-alt', '9.1.1.1a', 'error', $in, 'Bildschaltfläche ohne Alternativtext.');
                }
            }
        }
        if (in_array('svg', $content, true)) {
            $ev[] = '9.1.1.1b';
            foreach ($q('//svg') as $svg) {
                /** @var DOMElement $svg */
                $hidden = 'true' === $svg->getAttribute('aria-hidden') || in_array($svg->getAttribute('role'), ['presentation', 'none'], true);
                $named = false;
                for ($p = $svg->parentNode, $i = 0; $p instanceof DOMElement && $i < 3; $p = $p->parentNode, ++$i) {
                    if (in_array($p->nodeName, ['a', 'button'], true)) {
                        // Ein SVG in Link oder Button wird über den Namen des Links/Buttons geprüft (link-empty/button-no-name), sonst entstünde ein Doppelbefund
                        $named = true;
                        break;
                    }
                }
                if (!$hidden && !$named && !$q('./title', $svg) && '' === trim($svg->getAttribute('aria-label')) && '' === trim($svg->getAttribute('aria-labelledby'))) {
                    $add('svg-no-name', '9.1.1.1b', 'warning', $svg, 'SVG ohne Namen und nicht als dekorativ gekennzeichnet (aria-hidden="true").');
                }
            }
        }
        if (in_array('video', $content, true)) {
            $ev[] = '9.1.2.2';
            $ev[] = '9.1.4.2';
            foreach ($q('//video') as $v) {
                /** @var DOMElement $v */
                // Stummes Hintergrundvideo (muted, ohne Bedienelemente) hat keinen Ton und braucht keine Untertitel
                $silentLoop = $v->hasAttribute('muted') && !$v->hasAttribute('controls');
                if (!$silentLoop && !$q('.//track[@kind="captions" or @kind="subtitles"]', $v)) {
                    $add('video-no-captions', '9.1.2.2', 'warning', $v, 'Video ohne Untertitelspur (track). Bei eingebetteten Playern manuell prüfen.');
                }
                if ($v->hasAttribute('autoplay') && !$v->hasAttribute('muted')) {
                    $add('media-autoplay', '9.1.4.2', 'warning', $v, 'Video startet automatisch mit Ton.');
                }
            }
            foreach ($q('//audio[@autoplay]') as $a) {
                $add('media-autoplay', '9.1.4.2', 'warning', $a, 'Audio startet automatisch.');
            }
        }

        // Zoom, Tastaturreihenfolge, Zeit
        $desc = $q('//meta[@name="description"]')[0] ?? null;
        if (!$desc instanceof DOMElement || '' === trim($desc->getAttribute('content'))) {
            $add('meta-description-missing', null, 'info', null, 'Die Seite hat keine Meta-Beschreibung.');
        }
        $viewport = $q('//meta[@name="viewport"]')[0] ?? null;
        if ($viewport instanceof DOMElement) {
            $c = strtolower($viewport->getAttribute('content'));
            if (str_contains($c, 'user-scalable=no') || str_contains($c, 'user-scalable=0') || (preg_match('~maximum-scale\s*=\s*([0-9.]+)~', $c, $m) && (float) $m[1] < 2)) {
                $add('viewport-zoom-blocked', '9.1.4.4', 'error', $viewport, 'Das Vergrößern der Seite ist gesperrt (viewport).');
            }
        }
        foreach ($q('//*[@tabindex>0]') as $n) {
            $add('tabindex-positive', '9.2.4.3', 'warning', $n, 'tabindex größer 0 verändert die natürliche Fokusreihenfolge.');
        }
        foreach ($q('//marquee|//blink') as $n) {
            $add('blink-marquee', '9.2.2.2', 'error', $n, 'Veraltetes Element mit Bewegung (' . $n->nodeName . ').');
        }
        foreach ($q('//meta[@http-equiv="refresh"]') as $n) {
            /** @var DOMElement $n */
            if ((int) $n->getAttribute('content') > 0) {
                $add('meta-refresh', '9.2.2.1', 'error', $n, 'Automatische Weiterleitung mit Verzögerung.');
            }
        }

        // Doppelte IDs (stören Beschriftungen und ARIA-Bezüge)
        $ids = [];
        foreach ($q('//*[@id]') as $n) {
            /** @var DOMElement $n */
            $ids[$n->getAttribute('id')][] = $n;
        }
        $reported = 0;
        foreach ($ids as $id => $nodes) {
            if (count($nodes) > 1 && $reported++ < 5) {
                $add('duplicate-id', '9.4.1.1', 'warning', $nodes[1], 'Die ID „' . $id . '“ kommt ' . count($nodes) . '-mal vor.');
            }
        }

        // ARIA und Struktur (statisch prüfbar, ohne Layout)
        $ids = [];
        foreach ($q('//*[@id]') as $n) {
            $ids[$n->getAttribute('id')] = true;
        }
        $roleReported = $attrReported = 0;
        foreach ($q('//*[@role]') as $n) {
            /** @var DOMElement $n */
            $tokens = preg_split('~\s+~', strtolower(trim($n->getAttribute('role')))) ?: [];
            $valid = array_filter($tokens, static fn (string $t): bool => in_array($t, self::ARIA_ROLES, true));
            if ($tokens && '' !== $tokens[0] && !$valid && $roleReported++ < 10) {
                $add('aria-role-invalid', '9.4.1.2', 'error', $n, 'Die Rolle „' . trim($n->getAttribute('role')) . '“ gibt es in ARIA nicht.');
            }
        }
        foreach ($q('//*[@*[starts-with(name(), "aria-")]]') as $n) {
            /** @var DOMElement $n */
            foreach ($n->attributes as $a) {
                if (str_starts_with($a->nodeName, 'aria-') && !in_array(strtolower($a->nodeName), self::ARIA_ATTRS, true) && $attrReported++ < 10) {
                    $add('aria-attr-invalid', '9.4.1.2', 'error', $n, 'Das Attribut ' . $a->nodeName . ' gibt es in ARIA nicht (Schreibfehler?).');
                }
            }
        }
        $idrefs = ['aria-labelledby' => 'error', 'aria-describedby' => 'error', 'aria-errormessage' => 'error', 'aria-activedescendant' => 'error', 'aria-controls' => 'warning', 'aria-owns' => 'warning', 'aria-flowto' => 'warning', 'aria-details' => 'warning'];
        $idrefReported = 0;
        foreach ($idrefs as $attr => $sev) {
            foreach ($q('//*[@' . $attr . ']') as $n) {
                /** @var DOMElement $n */
                foreach (preg_split('~\s+~', trim($n->getAttribute($attr))) ?: [] as $ref) {
                    if ('' !== $ref && !isset($ids[$ref]) && $idrefReported++ < 10) {
                        $add('aria-idref-missing', '9.4.1.2', $sev, $n, $attr . ' verweist auf „' . $ref . '“, eine ID, die es auf der Seite nicht gibt.');
                    }
                }
            }
        }
        $bodyNode = $q('//body')[0] ?? null;
        if ($bodyNode instanceof DOMElement && 'true' === $bodyNode->getAttribute('aria-hidden')) {
            $add('aria-hidden-body', '9.4.1.2', 'error', $bodyNode, 'Der body ist mit aria-hidden="true" ausgeblendet: Die Seite ist für Screenreader leer.');
        }
        $focusable = './/a[@href]|.//button[not(@disabled)]|.//input[not(@disabled) and not(@type="hidden")]|.//select[not(@disabled)]|.//textarea[not(@disabled)]|.//*[@tabindex and @tabindex!="-1"]|.//summary';
        foreach (array_slice($q('//*[@aria-hidden="true"]'), 0, 50) as $n) {
            /** @var DOMElement $n */
            $bad = array_filter($q($focusable, $n), static fn (DOMNode $x): bool => $x instanceof DOMElement && '-1' !== $x->getAttribute('tabindex') && !$x->hasAttribute('hidden') && 'body' !== $n->nodeName);
            if ($bad && !self::isHiddenAncestor($n)) {
                // Ohne CSS lässt sich nicht erkennen, ob der Bereich wirklich sichtbar ist: Dialoge, Popover, Offcanvas, Menüs und per style ausgeblendete Bereiche sind meist nur zugeklappt
                $style = false;
                for ($a = $n; $a instanceof DOMElement; $a = $a->parentNode) {
                    if (preg_match('~(display\s*:\s*none|visibility\s*:\s*hidden)~i', $a->getAttribute('style'))) {
                        $style = true;
                    }
                }
                if ($style) {
                    continue;
                }
                $widget = in_array($n->getAttribute('role'), ['dialog', 'alertdialog', 'menu', 'tooltip'], true) || preg_match('~\b(modal|offcanvas|popover|popup|dropdown|collapse|tooltip|flyout|drawer)\b~i', $n->getAttribute('class'));
                $add('aria-hidden-focus', '9.4.1.2', $widget ? 'warning' : 'error', reset($bad), 'In einem mit aria-hidden="true" versteckten Bereich liegt ein bedienbares Element (' . count($bad) . ' im Bereich).' . ($widget ? ' Wahrscheinlich ein zugeklappter Dialog oder ein Popover: bitte mit der Genauen Prüfung im Browser bestätigen.' : ''));
            }
        }
        foreach (array_slice($q('//label[@for]'), 0, 200) as $l) {
            /** @var DOMElement $l */
            if ('' !== $l->getAttribute('for') && !isset($ids[$l->getAttribute('for')])) {
                $add('label-for-missing', '9.3.3.2', 'warning', $l, 'Das label verweist mit for="' . $l->getAttribute('for') . '" auf ein Feld, das es nicht gibt.');
                break;
            }
        }
        foreach ($q('//table') as $t) {
            /** @var DOMElement $t */
            foreach ($q('.//*[@headers]', $t) as $c) {
                /** @var DOMElement $c */
                foreach (preg_split('~\s+~', trim($c->getAttribute('headers'))) ?: [] as $ref) {
                    if ('' !== $ref && !$q('.//*[@id=' . self::xq($ref) . ']', $t)) {
                        $add('headers-ref-missing', '9.1.3.1e', 'error', $c, 'headers verweist auf „' . $ref . '“, eine Zelle, die es in dieser Tabelle nicht gibt.');
                        break 2;
                    }
                }
            }
            foreach ($q('.//*[@scope]', $t) as $c) {
                /** @var DOMElement $c */
                if (!in_array(strtolower($c->getAttribute('scope')), ['row', 'col', 'rowgroup', 'colgroup'], true) || 'th' !== $c->nodeName) {
                    $add('scope-invalid', '9.1.3.1e', 'warning', $c, 'scope="' . $c->getAttribute('scope') . '" an <' . $c->nodeName . '> ist ungültig (erlaubt: row, col, rowgroup, colgroup an th).');
                    break;
                }
            }
        }
        $interactive = './/a[@href]|.//button|.//select|.//textarea|.//input[not(@type="hidden")]';
        foreach (array_slice($q('//a[@href]|//button'), 0, 300) as $outer) {
            $inner = $q($interactive, $outer);
            if ($inner) {
                $add('nested-interactive', '9.4.1.2', 'error', $inner[0], 'Ein Bedienelement (' . $inner[0]->nodeName . ') steckt in einem anderen (' . $outer->nodeName . ').');
                break;
            }
        }
        $mains = array_filter($q('//main|//*[@role="main"]'), static fn (DOMNode $n): bool => $n instanceof DOMElement && !self::isHidden($n));
        if (count($mains) > 1) {
            $add('landmark-multiple-main', '9.2.4.1', 'warning', reset($mains), 'Die Seite hat ' . count($mains) . ' main-Bereiche.');
        }
        $navs = array_filter($q('//nav|//*[@role="navigation"]'), static fn (DOMNode $n): bool => $n instanceof DOMElement && !self::isHidden($n));
        if (count($navs) > 1) {
            $unlabeled = array_filter($navs, static fn (DOMNode $n): bool => '' === trim($n->getAttribute('aria-label')) && '' === trim($n->getAttribute('aria-labelledby')));
            if ($unlabeled) {
                $add('landmark-unique', '9.2.4.1', 'info', reset($unlabeled), count($navs) . ' Navigationen, davon ' . count($unlabeled) . ' ohne aria-label: Sie lassen sich nicht unterscheiden.');
            }
        }
        foreach ($q('//object') as $n) {
            /** @var DOMElement $n */
            if ('' === trim($n->getAttribute('aria-label')) && '' === trim($n->getAttribute('aria-labelledby')) && '' === trim($n->getAttribute('title')) && '' === $text($n)) {
                $add('object-alt', '9.1.1.1b', 'error', $n, 'Das eingebettete Objekt hat keine Textalternative.');
            }
        }
        foreach ($q('//area[@href]') as $n) {
            /** @var DOMElement $n */
            if ('' === trim($n->getAttribute('alt')) && '' === trim($n->getAttribute('aria-label')) && '' === trim($n->getAttribute('aria-labelledby'))) {
                $add('area-alt', '9.1.1.1a', 'error', $n, 'Ein Bereich der Bildkarte (area) hat keinen Alternativtext.');
                break;
            }
        }
        foreach ($q('//*[@role="img"]') as $n) {
            /** @var DOMElement $n */
            if (!in_array($n->nodeName, ['img', 'svg'], true) && '' === self::accessibleName($n, $xp)) {
                $add('role-img-alt', '9.1.1.1b', 'error', $n, 'Ein Element mit role="img" hat keinen Namen (aria-label oder aria-labelledby).');
                break;
            }
        }
        $docLang = $html instanceof DOMElement ? strtolower(trim($html->getAttribute('lang'))) : '';
        $xmlLang = $html instanceof DOMElement ? strtolower(trim($html->getAttribute('xml:lang'))) : '';
        if ('' !== $docLang && '' !== $xmlLang && strtok($docLang, '-') !== strtok($xmlLang, '-')) {
            $add('lang-xml-mismatch', '9.3.1.1', 'warning', $html, 'lang="' . $docLang . '" und xml:lang="' . $xmlLang . '" widersprechen sich.');
        }

        // Nur listen (manuell zu prüfen)
        if (in_array('pdf', $content, true)) {
            $pdfs = [];
            foreach ($q('//a[@href]') as $a) {
                /** @var DOMElement $a */
                if (preg_match('~\.pdf($|\?)~i', $a->getAttribute('href'))) {
                    $pdfs[$a->getAttribute('href')] = $a;
                }
            }
            foreach (array_slice($pdfs, 0, 10, true) as $href => $a) {
                $status = isset($options['pdf_status']) ? $options['pdf_status']((string) $href) : null;
                if ('ok' === $status) {
                    continue;
                }
                $note = isset($options['pdf_note']) ? (string) $options['pdf_note']((string) $href) : '';
                if ('no' === $status) {
                    $add('pdf-inaccessible', null, 'error', $a, 'Verlinktes PDF ist als nicht barrierefrei bewertet: ' . $href . ('' !== $note ? ' (' . $note . ')' : ''));
                } elseif ('partial' === $status) {
                    $add('pdf-partial', null, 'warning', $a, 'Verlinktes PDF ist nur teilweise barrierefrei: ' . $href . ('' !== $note ? ' (' . $note . ')' : ''));
                } else {
                    $add('pdf-link', null, 'info', $a, 'PDF verlinkt, noch nicht bewertet (Website → Medien): ' . $href);
                }
            }
        }
        if (in_array('external', $content, true)) {
            $host = (string) parse_url((string) ($options['url'] ?? ''), PHP_URL_HOST);
            $ext = [];
            foreach ($q('//a[@href]') as $a) {
                /** @var DOMElement $a */
                $h = (string) parse_url($a->getAttribute('href'), PHP_URL_HOST);
                if ('' !== $h && $h !== $host) {
                    $ext[$h] = true;
                }
            }
            if ($ext) {
                $add('external-links', null, 'info', null, 'Externe Ziele (' . count($ext) . '): ' . implode(', ', array_slice(array_keys($ext), 0, 6)) . '. Linkziel erkennbar, Hinweis bei neuem Fenster?');
            }
        }
        return ['findings' => $f, 'evaluated' => array_values(array_unique($ev)), 'title' => $title];
    }

    private static function accessibleName(DOMElement $el, DOMXPath $xp): string
    {
        foreach (['aria-label', 'title'] as $a) {
            if ('' !== trim($el->getAttribute($a))) {
                return trim($el->getAttribute($a));
            }
        }
        if ('' !== trim($el->getAttribute('aria-labelledby'))) {
            $txt = '';
            foreach (preg_split('~\s+~', trim($el->getAttribute('aria-labelledby'))) ?: [] as $id) {
                $n = $xp->query('//*[@id=' . self::xq($id) . ']')->item(0);
                $txt .= $n ? ' ' . $n->textContent : '';
            }
            if ('' !== trim($txt)) {
                return trim($txt);
            }
        }
        $isField = in_array($el->nodeName, ['select', 'textarea'], true); // Optionstext bzw. Inhalt ist kein Name
        $own = $isField ? '' : trim(preg_replace('~\s+~u', ' ', $el->textContent) ?? '');
        if ('' !== $own) {
            return $own;
        }
        foreach ($isField ? [] : ($xp->query('.//img[@alt]|.//*[@aria-label]', $el) ?: []) as $c) {
            /** @var DOMElement $c */
            $v = trim($c->getAttribute('img' === $c->nodeName ? 'alt' : 'aria-label'));
            if ('' !== $v) {
                return $v;
            }
        }
        if (in_array($el->nodeName, ['input', 'button'], true) && '' !== trim($el->getAttribute('value'))) {
            return trim($el->getAttribute('value'));
        }
        if ('' !== trim($el->getAttribute('alt')) && 'image' === $el->getAttribute('type')) {
            return trim($el->getAttribute('alt'));
        }
        // Formularfelder: Label per for-Attribut oder umschließendes Label
        if ('' !== $el->getAttribute('id')) {
            $l = $xp->query('//label[@for=' . self::xq($el->getAttribute('id')) . ']')->item(0);
            if ($l && '' !== trim($l->textContent)) {
                return trim($l->textContent);
            }
        }
        $p = $el->parentNode;
        while ($p instanceof DOMElement) {
            if ('label' === $p->nodeName && '' !== trim(preg_replace('~\s+~u', ' ', $p->textContent) ?? '')) {
                return trim($p->textContent);
            }
            $p = $p->parentNode;
        }
        return '';
    }

    /** Liegt das Element in einem für alle unsichtbaren Bereich (hidden, aria-hidden, display:none, visibility:hidden)? */
    /** Liegt ein Elternelement (nicht das Element selbst) schon in einem versteckten Bereich (hidden, display:none)? Dann ist der innere aria-hidden-Bereich kein eigenes Problem. */
    private static function isHiddenAncestor(DOMElement $el): bool
    {
        $p = $el->parentNode;
        return $p instanceof DOMElement && self::isHidden($p); // auch ein aria-hidden-Elternelement: nur der äußerste Bereich wird gemeldet
    }

    private static function isHidden(DOMElement $el): bool
    {
        for ($n = $el; $n instanceof DOMElement; $n = $n->parentNode) {
            if ($n->hasAttribute('hidden') || 'true' === $n->getAttribute('aria-hidden')) {
                return true;
            }
            if (preg_match('~(display\s*:\s*none|visibility\s*:\s*hidden)~i', $n->getAttribute('style'))) {
                return true;
            }
        }
        return false;
    }

    /** Wird der Name erst im Browser gesetzt (Alpine.js/Vue: :aria-label, x-bind:aria-label, v-bind:aria-label, x-text …)? Das lässt sich ohne JavaScript nicht beurteilen. */
    private static function hasDynamicName(DOMElement $el): bool
    {
        foreach ($el->attributes ?? [] as $attr) {
            if (preg_match('~^(:|x-bind:|v-bind:)(aria-label|aria-labelledby|title)$~i', $attr->nodeName) || in_array(strtolower($attr->nodeName), ['x-text', 'x-html', 'v-text', 'v-html'], true)) {
                return true;
            }
        }
        return false;
    }

    private static function xq(string $v): string
    {
        return str_contains($v, "'") ? 'concat(\'' . str_replace("'", "',\"'\",'", $v) . '\')' : "'" . $v . "'";
    }

    /** Einfache CSS-Selektoren (.klasse, #id, tag) in XPath. */
    private static function selectorToXpath(string $sel): ?string
    {
        $sel = trim($sel);
        if (preg_match('~^\.([\w-]+)$~', $sel, $m)) {
            return "//*[contains(concat(' ',normalize-space(@class),' '),' " . $m[1] . " ')]";
        }
        if (preg_match('~^#([\w-]+)$~', $sel, $m)) {
            return "//*[@id='" . $m[1] . "']";
        }
        if (preg_match('~^[a-z][a-z0-9]*$~i', $sel)) {
            return '//' . strtolower($sel);
        }
        return null;
    }

    private static function selectorFor(DOMElement $n): string
    {
        $parts = [];
        for ($i = 0; $n instanceof DOMElement && $i < 5; ++$i, $n = $n->parentNode) {
            if ('' !== $n->getAttribute('id')) {
                array_unshift($parts, $n->nodeName . '#' . $n->getAttribute('id'));
                break;
            }
            $idx = 1;
            for ($s = $n->previousSibling; $s; $s = $s->previousSibling) {
                if ($s instanceof DOMElement && $s->nodeName === $n->nodeName) {
                    ++$idx;
                }
            }
            $cls = preg_split('~\s+~', trim($n->getAttribute('class')))[0] ?? '';
            array_unshift($parts, $n->nodeName . ('' !== $cls ? '.' . preg_replace('~[^\w-]~', '', $cls) : '') . ($idx > 1 ? ':nth-of-type(' . $idx . ')' : ''));
        }
        return implode(' > ', $parts);
    }

    private static function snippet(DOMElement $n): string
    {
        $html = $n->ownerDocument?->saveHTML($n) ?: '';
        return mb_substr(trim(preg_replace('~\s+~u', ' ', $html) ?? ''), 0, 240);
    }
}
