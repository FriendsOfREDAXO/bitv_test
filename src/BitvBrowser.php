<?php

/**
 * Browser-Prüfung: Ergebnisse des Sa11y-Skripts (AddOn for_sa11y oder eine andere Sa11y-Einbindung) werden im Frontend
 * eingesammelt und hier gespeichert. Das AddOn for_sa11y ist dafür keine Voraussetzung: Ohne Sa11y kommen keine Ergebnisse,
 * alles andere im BITV-Test funktioniert wie gewohnt.
 */
namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\BackendLogin;
use Redaxo\Core\Security\CsrfToken;

use function array_slice;
use function count;
use function in_array;
use function is_array;
use function Redaxo\Core\View\escape;

final class BitvBrowser
{
    /**
     * Sa11y-Prüfungen (Schlüsselanfang) → [BITV-Prüfschritt, Titel]. Die Reihenfolge zählt: Der erste passende Anfang gewinnt,
     * deshalb stehen spezielle Schlüssel (MISSING_ALT_LINK, LINK_ALT, CONTRAST_UNSUPPORTED …) vor den allgemeinen (MISSING_ALT, LINK, CONTRAST).
     * Schlüssel ohne Eintrag erscheinen mit dem Zusatz „(nicht zugeordnet)“ und ohne Prüfschritt.
     */
    private const MAP = [
        'MISSING_ALT_LINK' => ['9.1.1.1a', 'Bildlink ohne Alternativtext'],
        'LINK_ALT' => ['9.1.1.1a', 'Alternativtext des Bildlinks prüfen'],
        'CONTRAST_UNSUPPORTED' => [null, 'Kontrast nicht prüfbar (z. B. Hintergrundbild oder Verlauf)'],
        'EMBED_VIDEO' => ['9.1.2.2', 'Eingebettetes Video: Untertitel prüfen'],
        'EMBED_AUDIO' => ['9.1.2.1', 'Eingebettetes Audio: Transkript prüfen'],
        'EMBED_DATA_VIZ' => ['9.1.1.1b', 'Eingebettetes Diagramm: Textalternative prüfen'],
        'EMBED_GENERAL' => ['9.4.1.2', 'Eingebetteter Inhalt: Titel und Bedienbarkeit prüfen'],
        'EMBED_UNCAUGHT' => [null, 'Eingebetteter Inhalt nicht prüfbar'],
        'CONTRAST_ERROR_GRAPHIC' => ['9.1.4.11', 'Kontrast Grafik zu gering'],
        'CONTRAST_WARNING_GRAPHIC' => ['9.1.4.11', 'Kontrast Grafik prüfen'],
        'CONTRAST_INPUT' => ['9.1.4.3', 'Kontrast Eingabefeld zu gering'],
        'CONTRAST_PLACEHOLDER' => ['9.1.4.3', 'Kontrast Platzhalter zu gering'],
        'CONTRAST_ERROR' => ['9.1.4.3', 'Kontrast Text zu gering'],
        'CONTRAST_WARNING' => ['9.1.4.3', 'Kontrast Text prüfen'],
        'CONTRAST' => ['9.1.4.3', 'Kontrast prüfen'],
        'MISSING_ALT' => ['9.1.1.1b', 'Alternativtext fehlt'],
        'DUPLICATE_TITLE' => ['9.2.4.2', 'Seitentitel doppelt'],
        'QA_IN_PAGE_LINK' => ['9.2.4.1', 'Sprunglink ohne Ziel'],
        'QA_STRONG_ITALICS' => [null, 'Fett oder Kursiv als Gestaltung'],
        'QA_DOCUMENT' => [null, 'Link auf ein Dokument'],
        'QA_PDF' => [null, 'Link auf ein PDF'],
        'QA_NESTED_COMPONENTS' => [null, 'Verschachtelte Bedienelemente'],
        'UNCONTAINED_LI' => ['9.1.3.1b', 'Listeneintrag ohne Liste'],
        'QA_FAKE_HEADING' => ['9.1.3.1a', 'Überschrift nur optisch hervorgehoben'],
        'QA_FAKE_LIST' => ['9.1.3.1b', 'Liste nur optisch erzeugt'],
        'QA_BLOCKQUOTE' => ['9.1.3.1c', 'Zitat falsch ausgezeichnet'],
        'HEADING' => ['9.1.3.1a', 'Überschrift prüfen'],
        'MISSING_H1' => ['9.1.3.1a', 'Hauptüberschrift fehlt'],
        'TABLES' => ['9.1.3.1e', 'Tabelle prüfen'],
        'LABELS' => ['9.3.3.2', 'Formularbeschriftung prüfen'],
        'ALT' => ['9.1.1.1b', 'Alternativtext prüfen'],
        'IMAGE' => ['9.1.1.1b', 'Bild prüfen'],
        'LINK' => ['9.2.4.4', 'Link prüfen'],
        'QA_BAD_LINK' => ['9.2.4.4', 'Link prüfen'],
        'QA_UPPERCASE' => [null, 'Text in Großbuchstaben'],
        'QA_UNDERLINE' => [null, 'Unterstrichener Text (wirkt wie ein Link)'],
        'QA_JUSTIFY' => [null, 'Blocksatz'],
        'QA_SMALL_TEXT' => [null, 'Sehr kleine Schrift'],
        'BTN' => ['9.4.1.2', 'Button prüfen'],
        'LABEL_IN_NAME' => ['9.2.5.3', 'Sichtbare Beschriftung nicht im Namen'],
        'DUPLICATE_ID' => ['9.4.1.1', 'Doppelte ID'],
        'TABINDEX' => ['9.2.4.3', 'tabindex prüfen'],
        'HIDDEN_FOCUSABLE' => ['9.2.4.3', 'Verstecktes Element ist fokussierbar'],
        'META_LANG' => ['9.3.1.1', 'Sprache der Seite'],
        'LANG' => ['9.3.1.2', 'Sprache von Teilen'],
        'META_TITLE' => ['9.2.4.2', 'Seitentitel prüfen'],
        'META_SCALABLE' => ['9.1.4.4', 'Zoom gesperrt'],
        'META_MAX' => ['9.1.4.4', 'Zoom begrenzt'],
        'META_REFRESH' => ['9.2.2.1', 'Automatische Weiterleitung'],
    ];

    /**
     * axe-core-Regeln (ohne „axe:“) → [BITV-Prüfschritt, Titel]. axe-core läuft im Browser der prüfenden Person (Genaue Prüfung).
     * Nicht aufgeführte Regeln erscheinen mit der Meldung von axe und ohne Prüfschritt.
     */
    private const AXE_MAP = [
        'color-contrast' => ['9.1.4.3', 'Kontrast Text zu gering'],
        'link-in-text-block' => ['9.1.4.1', 'Link im Fließtext nur durch Farbe erkennbar'],
        'image-alt' => ['9.1.1.1b', 'Alternativtext fehlt'],
        'input-image-alt' => ['9.1.1.1a', 'Bild-Button ohne Alternativtext'],
        'area-alt' => ['9.1.1.1a', 'Bildkarte ohne Alternativtext'],
        'role-img-alt' => ['9.1.1.1b', 'Bild (role="img") ohne Alternativtext'],
        'svg-img-alt' => ['9.1.1.1b', 'SVG-Grafik ohne Alternativtext'],
        'object-alt' => ['9.1.1.1b', 'Eingebettetes Objekt ohne Alternativtext'],
        'video-caption' => ['9.1.2.2', 'Video ohne Untertitel'],
        'audio-caption' => ['9.1.2.1', 'Audio ohne Transkript'],
        'no-autoplay-audio' => ['9.1.4.2', 'Ton startet automatisch'],
        'heading-order' => ['9.1.3.1a', 'Überschriftenebene übersprungen'],
        'empty-heading' => ['9.1.3.1a', 'Leere Überschrift'],
        'page-has-heading-one' => ['9.1.3.1a', 'Hauptüberschrift fehlt'],
        'p-as-heading' => ['9.1.3.1a', 'Überschrift nur optisch hervorgehoben'],
        'list' => ['9.1.3.1b', 'Liste falsch aufgebaut'],
        'listitem' => ['9.1.3.1b', 'Listeneintrag ohne Liste'],
        'definition-list' => ['9.1.3.1b', 'Definitionsliste falsch aufgebaut'],
        'dlitem' => ['9.1.3.1b', 'Definition ohne Definitionsliste'],
        'th-has-data-cells' => ['9.1.3.1e', 'Tabellenkopf ohne Datenzellen'],
        'td-headers-attr' => ['9.1.3.1e', 'Tabellenzellen: headers verweist falsch'],
        'td-has-header' => ['9.1.3.1e', 'Datenzelle ohne Tabellenkopf'],
        'scope-attr-valid' => ['9.1.3.1e', 'Tabelle: scope ungültig'],
        'table-duplicate-name' => ['9.1.3.1e', 'Tabelle: Beschriftung doppelt'],
        'table-fake-caption' => ['9.1.3.1e', 'Tabellenüberschrift nicht als caption'],
        'autocomplete-valid' => ['9.1.3.5', 'Autocomplete-Wert ungültig'],
        'css-orientation-lock' => ['9.1.3.4', 'Bildschirmausrichtung gesperrt'],
        'meta-viewport' => ['9.1.4.4', 'Zoom gesperrt'],
        'meta-viewport-large' => ['9.1.4.4', 'Zoom begrenzt'],
        'avoid-inline-spacing' => ['9.1.4.12', 'Textabstände nicht anpassbar'],
        'scrollable-region-focusable' => ['9.2.1.1', 'Scrollbereich nicht per Tastatur erreichbar'],
        'meta-refresh' => ['9.2.2.1', 'Automatische Weiterleitung'],
        'blink' => ['9.2.2.2', 'Blinkender Inhalt'],
        'marquee' => ['9.2.2.2', 'Laufschrift'],
        'bypass' => ['9.2.4.1', 'Kein Weg zum Hauptinhalt'],
        'skip-link' => ['9.2.4.1', 'Sprunglink ohne Ziel'],
        'region' => ['9.2.4.1', 'Inhalt außerhalb von Landmarken'],
        'landmark-one-main' => ['9.2.4.1', 'Kein (genau ein) main-Bereich'],
        'landmark-no-duplicate-banner' => ['9.2.4.1', 'Mehrere banner-Bereiche'],
        'landmark-no-duplicate-contentinfo' => ['9.2.4.1', 'Mehrere contentinfo-Bereiche'],
        'landmark-no-duplicate-main' => ['9.2.4.1', 'Mehrere main-Bereiche'],
        'landmark-unique' => ['9.2.4.1', 'Landmarken nicht unterscheidbar'],
        'landmark-banner-is-top-level' => ['9.2.4.1', 'banner nicht auf oberster Ebene'],
        'landmark-contentinfo-is-top-level' => ['9.2.4.1', 'contentinfo nicht auf oberster Ebene'],
        'landmark-main-is-top-level' => ['9.2.4.1', 'main nicht auf oberster Ebene'],
        'landmark-complementary-is-top-level' => ['9.2.4.1', 'complementary nicht auf oberster Ebene'],
        'document-title' => ['9.2.4.2', 'Seitentitel fehlt'],
        'tabindex' => ['9.2.4.3', 'tabindex größer als 0'],
        'focus-order-semantics' => ['9.2.4.3', 'Fokusreihenfolge: Element ohne passende Rolle'],
        'link-name' => ['9.2.4.4', 'Link ohne erkennbaren Namen'],
        'identical-links-same-purpose' => ['9.2.4.4', 'Gleicher Linktext, anderes Ziel'],
        'label-content-name-mismatch' => ['9.2.5.3', 'Sichtbare Beschriftung nicht im Namen'],
        'target-size' => ['9.2.5.8', 'Klickfläche zu klein'],
        'html-has-lang' => ['9.3.1.1', 'Sprache der Seite fehlt'],
        'html-lang-valid' => ['9.3.1.1', 'Sprache der Seite ungültig'],
        'html-xml-lang-mismatch' => ['9.3.1.1', 'lang und xml:lang widersprechen sich'],
        'valid-lang' => ['9.3.1.2', 'Sprache von Teilen ungültig'],
        'label' => ['9.3.3.2', 'Formularfeld ohne Beschriftung'],
        'label-title-only' => ['9.3.3.2', 'Formularfeld nur mit title beschriftet'],
        'select-name' => ['9.4.1.2', 'Auswahlfeld ohne Namen'],
        'button-name' => ['9.4.1.2', 'Button ohne Namen'],
        'input-button-name' => ['9.4.1.2', 'Eingabe-Button ohne Namen'],
        'frame-title' => ['9.4.1.2', 'iframe ohne Titel'],
        'nested-interactive' => ['9.4.1.2', 'Verschachtelte Bedienelemente'],
        'presentation-role-conflict' => ['9.4.1.2', 'Dekoratives Element ist bedienbar'],
        'aria-valid-attr' => ['9.4.1.2', 'Ungültiges ARIA-Attribut'],
        'aria-valid-attr-value' => ['9.4.1.2', 'Ungültiger ARIA-Wert'],
        'aria-allowed-attr' => ['9.4.1.2', 'ARIA-Attribut an dieser Stelle nicht erlaubt'],
        'aria-allowed-role' => ['9.4.1.2', 'ARIA-Rolle an diesem Element nicht erlaubt'],
        'aria-required-attr' => ['9.4.1.2', 'Pflicht-ARIA-Attribut fehlt'],
        'aria-required-children' => ['9.4.1.2', 'ARIA: Pflicht-Kindelemente fehlen'],
        'aria-required-parent' => ['9.4.1.2', 'ARIA: Pflicht-Elternelement fehlt'],
        'aria-roles' => ['9.4.1.2', 'Ungültige ARIA-Rolle'],
        'aria-hidden-body' => ['9.4.1.2', 'aria-hidden am body'],
        'aria-hidden-focus' => ['9.4.1.2', 'Versteckter Bereich enthält fokussierbare Elemente'],
        'aria-input-field-name' => ['9.4.1.2', 'ARIA-Eingabefeld ohne Namen'],
        'aria-toggle-field-name' => ['9.4.1.2', 'ARIA-Schalter ohne Namen'],
        'aria-command-name' => ['9.4.1.2', 'ARIA-Befehl ohne Namen'],
        'aria-dialog-name' => ['9.4.1.2', 'Dialog ohne Namen'],
        'aria-meter-name' => ['9.4.1.2', 'Messanzeige ohne Namen'],
        'aria-progressbar-name' => ['9.4.1.2', 'Fortschrittsanzeige ohne Namen'],
        'aria-tooltip-name' => ['9.4.1.2', 'Tooltip ohne Namen'],
        'aria-treeitem-name' => ['9.4.1.2', 'Baumeintrag ohne Namen'],
        'duplicate-id' => ['9.4.1.1', 'Doppelte ID'],
        'duplicate-id-active' => ['9.4.1.1', 'Doppelte ID an bedienbarem Element'],
        'duplicate-id-aria' => ['9.4.1.1', 'Doppelte ID in ARIA-Verweis'],
    ];

    /** Liefert die Browser-Prüfung (Sa11y) Hinweise zu diesem BITV-Prüfschritt? */
    public static function covers(string $step): bool
    {
        foreach (self::MAP as [$s]) {
            if ($s === $step) {
                return true;
            }
        }
        // Ohne axe-Lauf gibt es keine axe-Ergebnisse: nur zählen, wenn axe in den Einstellungen eingeschaltet ist
        if (BitvSettings::get('axe_collect')) {
            foreach (self::AXE_MAP as [$s]) {
                if ($s === $step) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Bindet FOR Sa11y sich selbst im Frontend ein (Einstellung „Automatisch einbinden“)? Ohne Einbindung kommen keine Ergebnisse der Genauen Prüfung. */
    public static function sa11yAutoInject(): bool
    {
        return self::sa11yInstalled() && 1 === (int) Addon::get('for_sa11y')?->getConfig('auto_inject', 0);
    }

    /**
     * Ist das Developer-Plugin von Sa11y in FOR Sa11y eingeschaltet? Nur dann kann der Sammellauf die Developer-Prüfungen
     * (Labels, Buttons, IDs, tabindex, Zoom) selbst einschalten; das tut bitv_collect.js je Sammellauf.
     */
    public static function sa11yDeveloperChecks(): bool
    {
        return self::sa11yInstalled() && 1 === (int) Addon::get('for_sa11y')?->getConfig('developer_plugin', 0);
    }

    public static function sa11yInstalled(): bool
    {
        return Addon::exists('for_sa11y'); // installierte AddOns sind in REDAXO 6 immer aktiv
    }

    /** @return array{0:?string,1:string} */
    public static function describe(string $test): array
    {
        if (str_starts_with($test, 'axe:')) {
            $id = substr($test, 4);
            return self::AXE_MAP[$id] ?? [null, 'axe: ' . $id . ' (nicht zugeordnet)'];
        }
        foreach (self::MAP as $prefix => $info) {
            if (str_starts_with($test, $prefix)) {
                return $info;
            }
        }
        return [null, ucfirst(strtolower(str_replace('_', ' ', $test))) . ' (nicht zugeordnet)'];
    }

    private static function allowed(): bool
    {
        // Im Frontend ist der Backend-Benutzer nicht automatisch geladen; ohne Anmelde-Cookie passiert hier nichts
        $user = BackendLogin::createUser();
        return $user && ($user->admin || $user->hasPerm('bitv_test[frontend]'));
    }

    /** Script-Tag für das Frontend: nur für angemeldete Backend-Benutzer mit Recht, wenn aktiviert. */
    public static function injectIntoOutput(string $html): string
    {
        if (!BitvSettings::get('browser_collect') || !self::allowed() || !str_contains($html, '</body>')) {
            return $html;
        }
        $nonce = ' nonce="' . Response::getNonce() . '"'; // für Websites mit Content-Security-Policy
        // axe-core läuft im Browser der prüfenden Person (keine Anforderung an den Server); Sprache und auszuschließende Bereiche geben wir mit
        $axe = BitvSettings::get('axe_collect')
            ? ' data-axe="' . escape(self::assetUrl('axe.min.js')) . '" data-axe-locale="' . escape(self::assetUrl('axe-de.json')) . '" data-axe-exclude="' . escape(implode(',', BitvSettings::lines('exclude_selectors'))) . '"'
            : '';
        $tag = '<script' . $nonce . ' src="' . escape(self::assetUrl('bitv_collect.js')) . '" data-token="' . escape(CsrfToken::factory('bitv_collect')->getValue()) . '"' . $axe . (BitvSettings::get('collect_passive') ? ' data-passive="1"' : '') . '></script>';
        self::closeSession(); // Sitzungssperre früh freigeben, damit parallele Anfragen nicht warten
        if ('' !== Request::get('bitv_run', 'string', '')) {
            // Sammellauf: den Link-Checker von Sa11y weglassen, er löst sonst je Seite viele Serveranfragen aus (blockiert kleine Server)
            $html = preg_replace(['~<div id="sa11y-lc-config"[^>]*></div>~i', '~<script[^>]*sa11y-linkchecker[^>]*></script>~i'], '', $html) ?? $html;
            // Die Einstellung „Developer-Prüfungen“ muss stehen, bevor Sa11y sie liest: das kleine Skript steht deshalb im <head>
            $early = '<script' . $nonce . ' src="' . escape(self::assetUrl('bitv_early.js')) . '"></script>';
            $html = preg_replace('~<head([^>]*)>~i', '<head$1>' . $early, $html, 1) ?? $html;
        }
        return preg_replace('~</body>~i', $tag . '</body>', $html, 1) ?? $html;
    }

    private static function closeSession(): void
    {
        if (Core::hasRequest() && Core::getRequest()->hasSession() && Core::getRequest()->getSession()->isStarted()) {
            Core::getRequest()->getSession()->save();
        }
    }

    /**
     * Adresse einer Datei des AddOns ab dem Wurzelpfad. Der Kern liefert im Frontend relative Adressen („./assets/…“), die auf
     * Unterseiten ohne <base> ins Leere gingen.
     */
    private static function assetUrl(string $file): string
    {
        $base = Core::hasRequest() ? Core::getRequest()->getBasePath() : '';
        return rtrim($base, '/') . '/' . (string) preg_replace('~^(?:\./|/)+~', '', BitvTestAddon::instance()->getAssetsUrl($file));
    }

    /**
     * Prüft Adresse und Einträge einer eingesandten Browser-Prüfung (Sammelskript oder externer Prüfer über die API).
     * Nur http/https, nur die eigenen Domains, höchstens 200 Einträge, axe-Einträge tragen immer den Schlüssel „axe:“.
     *
     * @param array<mixed> $items
     * @return array{0:?string,1:list<array<string,mixed>>} Fehlercode (scheme, host) oder null, bereinigte Einträge
     */
    public static function validate(string $url, array $items, string $source): array
    {
        if (!BitvTools::urlSyntaxOk($url)) {
            return ['host', []];
        }
        if (!in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) { // keine javascript:-/data:-Adressen speichern
            return ['scheme', []];
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $hosts = [];
        foreach (BitvTools::siteUrls() ?: array_filter([(string) BitvTools::baseUrl()]) as $siteUrl) {
            $hosts[strtolower((string) parse_url($siteUrl, PHP_URL_HOST))] = true;
        }
        if ('' === $host || !isset($hosts[$host])) {
            return ['host', []];
        }
        $items = array_slice($items, 0, 200);
        if ('axe' === $source) { // axe-Ergebnisse tragen immer den Schlüssel „axe:“, damit sie sich nicht mit Sa11y mischen
            $items = array_values(array_filter($items, static fn ($i): bool => is_array($i) && str_starts_with((string) ($i['test'] ?? ''), 'axe:')));
        }
        return [null, $items];
    }

    /** Nimmt die Ergebnisse einer Seite entgegen (POST aus bitv_collect.js), antwortet mit JSON und beendet die Anfrage. */
    public static function handle(): never
    {
        $out = static function (array $data, string $status = Response::HTTP_OK): never {
            Response::cleanOutputBuffers();
            Response::setStatus($status);
            Response::sendContent((string) json_encode($data), 'application/json');
            exit;
        };
        if (!BitvSettings::get('browser_collect') || !self::allowed()) {
            $out(['ok' => false, 'error' => 'not allowed'], Response::HTTP_FORBIDDEN);
        }
        // Ergebnisse nimmt nur der Sammellauf (?bitv_run=1) entgegen; normale Seitenaufrufe von Redakteuren überschreiben nichts
        if (!BitvSettings::get('collect_passive') && '' === Request::get('bitv_run', 'string', '')) {
            $out(['ok' => false, 'error' => 'collect only in run'], '409 Conflict');
        }
        if (!CsrfToken::factory('bitv_collect')->isValid()) {
            $out(['ok' => false, 'error' => 'csrf'], Response::HTTP_FORBIDDEN);
        }
        self::closeSession();
        $url = (string) Request::post('url', 'string', '');
        $items = json_decode((string) Request::post('items', 'string', '[]'), true);
        $source = 'axe' === Request::post('source', 'string', 'sa11y') ? 'axe' : 'sa11y';
        [$error, $items] = self::validate($url, is_array($items) ? $items : [], $source);
        if (null !== $error) {
            $out(['ok' => false, 'error' => $error], Response::HTTP_BAD_REQUEST);
        }
        // Sprache der geprüften Seite (Frontend-Sprache dieser Anfrage als Rückfall); nur für Sprachen mit Berechtigung
        $pageClang = self::clangOfUrl($url, (int) Language::getCurrentId());
        if (!in_array($pageClang, BitvService::allowedClangs(), true)) {
            $out(['ok' => false, 'error' => 'language not allowed'], Response::HTTP_FORBIDDEN);
        }
        self::store($url, $items, $source, $pageClang);
        $out(['ok' => true]);
    }

    /**
     * @param list<array<string,mixed>> $items test, type (error|warning), message, selector
     * @param string $source 'sa11y' oder 'axe': ersetzt nur die Ergebnisse dieser Quelle, die der anderen Quelle bleiben
     * @param int|null $clang Sprache der Seite; ohne Angabe aus der Adresse ermittelt (clangOfUrl)
     *
     * @return int Zahl der gespeicherten Befunde
     */
    public static function store(string $url, array $items, string $source = 'sa11y', ?int $clang = null): int
    {
        $clang ??= self::clangOfUrl($url);
        $del = Sql::factory();
        $del->setQuery('DELETE FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . ' WHERE url = :u AND ' . ('axe' === $source ? "test LIKE 'axe:%'" : "test NOT LIKE 'axe:%'"), ['u' => $url]);
        $rows = [];
        $hasMarker = (bool) Sql::factory()->getArray('SELECT id FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . " WHERE url = :u AND test = '_checked' LIMIT 1", ['u' => $url]);
        if (!$hasMarker) {
            $rows[] = ['_checked', 'info', '', '', ''];
        }
        foreach ($items as $i) {
            if (!is_array($i) || !in_array($i['type'] ?? '', ['error', 'warning'], true)) {
                continue;
            }
            $msg = (string) ($i['message'] ?? '');
            $rows[] = [mb_substr((string) ($i['test'] ?? ''), 0, 80), $i['type'], str_contains($msg, '[object ') ? '' : mb_substr($msg, 0, 600), mb_substr((string) ($i['selector'] ?? ''), 0, 500), mb_substr((string) ($i['snippet'] ?? ''), 0, 600)];
        }
        $stored = count($rows) - ($hasMarker ? 0 : 1);
        foreach ($rows as [$test, $sev, $msg, $sel, $snip]) {
            $ins = Sql::factory();
            $ins->setTable(Core::TABLE_PREFIX . 'bitv_test_browser');
            $ins->setValue('url', mb_substr($url, 0, 500));
            $ins->setValue('test', $test);
            $ins->setValue('severity', $sev);
            $ins->setValue('message', $msg);
            $ins->setValue('selector', $sel);
            $ins->setValue('snippet', $snip);
            $ins->setValue('checked_at', Sql::datetime());
            $ins->setValue('checked_by', Core::getUser()?->login);
            $ins->setValue('clang_id', $clang);
            $ins->insert();
        }
        return max(0, $stored);
    }

    /**
     * Ergebnisse je Adresse. Ohne Befunde, die die Schnellprüfung an derselben Stelle schon meldet (sie zählen sonst doppelt).
     *
     * @param bool $withDuplicates auch diese doppelten Befunde liefern
     * @return array<string,array{ts:int,findings:list<array<string,mixed>>}>
     */
    public static function all(?string $onlyUrl = null, bool $withDuplicates = false): array
    {
        $out = [];
        $sql = 'SELECT url, test, severity, message, selector, snippet, checked_at checked_raw FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser'
            . (null !== $onlyUrl ? ' WHERE url = :u' : '') . " ORDER BY (severity = 'error') DESC, id";
        $rows = Sql::factory()->getArray($sql, null !== $onlyUrl ? ['u' => $onlyUrl] : []);
        if ($rows && !$withDuplicates) {
            $rows = BitvDedupe::split($rows, self::latestServerFindings($onlyUrl))['rest'];
        }
        foreach ($rows as $r) {
            $out[$r['url']]['ts'] = max((int) ($out[$r['url']]['ts'] ?? 0), (int) strtotime((string) $r['checked_raw']));
            $out[$r['url']]['findings'] ??= [];
            if ('_checked' === $r['test'] || count($out[$r['url']]['findings']) >= 30) {
                continue;
            }
            [$step, $title] = self::describe((string) $r['test']);
            $out[$r['url']]['findings'][] = ['severity' => $r['severity'], 'title' => $title, 'fix' => '', 'step' => $step, 'selector' => $r['selector'], 'snippet' => (string) $r['snippet'], 'message' => '' !== trim((string) $r['message']) && !str_contains((string) $r['message'], '[object ') ? $r['message'] : $title . ' (Prüfung im Browser)', 'src' => 'Browser'];
        }
        return $out;
    }

    /**
     * Fehler und Hinweise der Schnellprüfung, je Adresse aus ihrer letzten Prüfung (Gesamtlauf oder Einzelprüfung).
     *
     * @return list<array<string,mixed>>
     */
    private static function latestServerFindings(?string $onlyUrl): array
    {
        $p = Core::TABLE_PREFIX . 'bitv_test_pages';
        return Sql::factory()->getArray(
            'SELECT f.url, f.rule, f.severity, f.snippet FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . " f JOIN $p p ON p.url = f.url AND p.scan_id = f.scan_id"
            . " JOIN (SELECT MAX(id) mid FROM $p" . (null !== $onlyUrl ? ' WHERE url = :u' : '') . " GROUP BY url) m ON m.mid = p.id WHERE f.severity IN ('error', 'warning') ORDER BY f.id",
            null !== $onlyUrl ? ['u' => $onlyUrl] : [],
        );
    }

    /**
     * Sprache einer Seitenadresse: bekannte Seite aus den Läufen, sonst Sprachkürzel als erster Pfadteil (/en/…), sonst $fallback bzw. aktuelle Sprache des Prüfstands.
     */
    public static function clangOfUrl(string $url, ?int $fallback = null): int
    {
        $c = Sql::factory()->getArray('SELECT clang_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE url = :u ORDER BY id DESC LIMIT 1', ['u' => $url])[0]['clang_id'] ?? null;
        if (null !== $c && Language::exists((int) $c)) {
            return (int) $c;
        }
        $first = strtolower((string) strtok(trim((string) parse_url($url, PHP_URL_PATH), '/'), '/'));
        if ('' !== $first && BitvService::isMultilingual()) {
            foreach (Language::getAll() as $cl) {
                if (strtolower((string) $cl->code) === $first) {
                    return (int) $cl->id;
                }
            }
        }
        return null !== $fallback && Language::exists($fallback) ? $fallback : BitvService::clang();
    }

    /**
     * Sprachfilter (nur bei mehrsprachigen Websites; NULL im Altbestand = Hauptsprache).
     *
     * @return array{0:string,1:array<string,int>}
     */
    private static function clangFilter(?int $clang): array
    {
        if (!BitvService::isMultilingual()) {
            return ['', []];
        }
        return [' AND (clang_id = :bc OR (clang_id IS NULL AND :bc = :bm))', ['bc' => $clang ?? BitvService::clang(), 'bm' => BitvService::mainClang()]];
    }

    /** @return array{pages:int,errors:int,warnings:int} */
    public static function summary(?int $clang = null): array
    {
        [$cw, $cp] = self::clangFilter($clang);
        $r = Sql::factory()->getArray('SELECT COUNT(DISTINCT url) p, SUM(severity = \'error\') e, SUM(severity = \'warning\') w FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . ('' !== $cw ? ' WHERE 1=1' . $cw : ''), $cp)[0] ?? [];
        return ['pages' => (int) ($r['p'] ?? 0), 'errors' => (int) ($r['e'] ?? 0), 'warnings' => (int) ($r['w'] ?? 0)];
    }

    /**
     * Häufigste Befunde je Prüfung.
     *
     * @return list<array{test:string,title:string,step:?string,severity:string,n:int,pages:int}>
     */
    public static function rules(int $limit = 12, ?int $clang = null): array
    {
        $out = [];
        [$cw, $cp] = self::clangFilter($clang);
        foreach (Sql::factory()->getArray('SELECT test, severity, COUNT(*) n, COUNT(DISTINCT url) pages FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . " WHERE test <> '_checked'" . $cw . " GROUP BY test, severity ORDER BY (severity = 'error') DESC, n DESC LIMIT " . max(1, $limit), $cp) as $r) {
            [$step, $title] = self::describe((string) $r['test']);
            $out[] = ['test' => $r['test'], 'title' => $title, 'step' => $step, 'severity' => $r['severity'], 'n' => (int) $r['n'], 'pages' => (int) $r['pages']];
        }
        return $out;
    }

    /**
     * Alle Einzelbefunde (für die Seite „Befunde“ und die API), nach Schweregrad und Prüfschritt filterbar.
     *
     * @return list<array{url:string,test:string,title:string,step:?string,severity:string,message:string,selector:string,clang:?int}>
     */
    public static function findingRows(string $severity = '', string $step = '', int $limit = 500, ?int $clang = null): array
    {
        $out = [];
        [$cw, $cp] = self::clangFilter($clang);
        $where = "test <> '_checked'" . (in_array($severity, ['error', 'warning'], true) ? ' AND severity = ' . Sql::factory()->escape($severity) : '') . $cw;
        foreach (Sql::factory()->getArray('SELECT url, test, severity, message, selector, snippet, clang_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . ' WHERE ' . $where . " ORDER BY (severity = 'error') DESC, test, url LIMIT " . max(1, $limit), $cp) as $r) {
            [$st, $title] = self::describe((string) $r['test']);
            if ('' !== $step && $st !== $step) {
                continue;
            }
            $msg = trim((string) $r['message']);
            $out[] = ['url' => $r['url'], 'test' => (string) $r['test'], 'title' => $title, 'step' => $st, 'severity' => $r['severity'], 'message' => '' !== $msg && !str_contains($msg, '[object ') ? $msg : $title, 'selector' => (string) $r['selector'], 'snippet' => (string) $r['snippet'], 'clang' => null === $r['clang_id'] ? null : (int) $r['clang_id']];
        }
        return $out;
    }

    /**
     * Ist das Ergebnis der Genauen Prüfung älter als die letzte Änderung des Artikels (Inhalt, Block online/offline)?
     * Dann sagt es nichts mehr über die heutige Seite und zählt nicht mit; die Seite muss im Browser neu geprüft werden.
     */
    public static function isStale(int $ts, int $articleId, ?int $clang = null): bool
    {
        if ($articleId <= 0 || $ts <= 0) {
            return false;
        }
        return BitvService::articleChanged($articleId, $clang) > $ts;
    }
}
