<?php

/**
 * BITV-Test: Rechte, Backend-Assets und Navigation mit Prozent-Abzeichen (Muster: Base Quality Check).
 */

use FriendsOfRedaxo\BitvTest\BitvApiRoutes;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$addon = rex_addon::get('bitv_test');

// Alte Klassennamen für eine Übergangszeit weiter anbieten, damit eigener Code (zum Beispiel ein Modul „Barrierefreiheitserklärung“ mit BitvDeclaration::html()) nach dem Update weiterläuft:
// global ohne Namensraum (bis 0.4.0) und Getaweb\BitvTest (bis 0.63.2). Neu schreiben: \FriendsOfRedaxo\BitvTest\BitvDeclaration.
spl_autoload_register(static function (string $class): void {
    static $legacy = ['BitvApiRoutes', 'BitvBrowser', 'BitvCatalog', 'BitvCharts', 'BitvCron', 'BitvDeclaration', 'BitvEvents', 'BitvExport', 'BitvFindings', 'BitvMedia', 'BitvPeriodReport', 'BitvReport', 'BitvRules', 'BitvScanner', 'BitvService', 'BitvSettings', 'BitvSitemap', 'BitvTools'];
    $old = 'Getaweb\\BitvTest\\';
    $short = 0 === stripos($class, $old) ? substr($class, strlen($old)) : $class;
    foreach ($legacy as $name) {
        if (0 === strcasecmp($short, $name)) { // auch die alte Schreibweise BitVCatalog
            class_alias('FriendsOfRedaxo\\BitvTest\\' . $name, $class);
            return;
        }
    }
});

// Migration beim ersten Aufruf nach Installation oder Update (nicht in install.php/update.php: dort läuft noch der alte Code, und neue Klassen würden doppelt geladen)
if ((rex::isBackend() || 'cli' === PHP_SAPI) && (string) rex_config::get('bitv_test', 'migrated_version', '') !== (string) $addon->getVersion()) { // auch auf der Konsole: Ein Cronjob-Lauf vor dem ersten Backend-Besuch fände sonst die neuen Spalten nicht
    // Sperre VOR allem anderen (auch vor update.php und der Chronik-Tabelle): Bei mehreren gleichzeitigen Aufrufen direkt nach dem Update läuft die Migration nur einmal.
    // Wer die Sperre nicht sofort bekommt, wartet kurz; ist die Migration dann schon erledigt, wird sie übersprungen. Die Sperre bleibt bis zum Ende des PACKAGES_INCLUDED-Schritts bestehen.
    $migLock = rex_sql::factory();
    $migGot = 0;
    try {
        $migGot = (int) ($migLock->getArray("SELECT GET_LOCK('bitv_test_migration', 15) l")[0]['l'] ?? 0);
    } catch (Throwable $e) {
        rex_logger::logException($e);
    }
    $migRelease = static function () use ($migLock): void {
        try {
            $migLock->setQuery("SELECT RELEASE_LOCK('bitv_test_migration')");
        } catch (Throwable) {
        }
    };
    $migDone = static function () use ($addon): bool {
        $done = rex_sql::factory()->getArray('SELECT `value` FROM ' . rex::getTable('config') . " WHERE namespace = 'bitv_test' AND `key` = 'migrated_version'");
        return [] !== $done && json_decode((string) $done[0]['value'], true) === (string) $addon->getVersion();
    };
    if (1 === $migGot && $migDone()) {
        $migRelease(); // ein anderer Aufruf hat die Migration inzwischen erledigt
        $migGot = 0;
    }
    if (1 === $migGot) {
    try {
        // Tabellen und Spalten zuerst: Bei einem Update per Dateikopie (ohne Installer) läuft update.php nie. Das Skript nutzt nur rex_sql und
        // ist beliebig oft wiederholbar (ensure…), im Installer-Weg also ein zweites Mal harmlos. Eigene Funktion, damit keine Variablen in die Boot-Datei geraten.
        (static function (): void {
            require rex_path::addon('bitv_test', 'update.php');
        })();
        BitvService::ensureCatalog();
        BitvService::runId();
        BitvEvents::ensure();
        // Mehrsprachigkeit: bisherige Daten gehören zur Hauptsprache (idempotent, löscht nichts)
        (static function (): void {
            $main = BitvService::mainClang();
            $p = ['m' => $main];
            $t = static fn (string $n): string => rex::getTable('bitv_test_' . $n);
            // IGNORE: gibt es für den Tag schon einen Stand der Hauptsprache (neuer Code lief vor der Migration), bleibt dieser; der Rest mit 0 fällt weg
            // (sonst bricht die Migration am eindeutigen Index (taken_on, clang_id) ab und läuft bei jedem Aufruf erneut ins Leere)
            rex_sql::factory()->setQuery('UPDATE IGNORE ' . $t('snapshots') . ' SET clang_id = :m WHERE clang_id = 0', $p);
            rex_sql::factory()->setQuery('DELETE FROM ' . $t('snapshots') . ' WHERE clang_id = 0');
            if (rex_sql_table::get($t('events'))->exists()) {
                rex_sql::factory()->setQuery('UPDATE ' . $t('events') . " SET clang_id = :m WHERE clang_id IS NULL AND type = 'rating'", $p);
                foreach (rex_sql::factory()->getArray('SELECT id, data FROM ' . $t('events') . " WHERE clang_id IS NULL AND type = 'changed' AND data LIKE '%clang%'") as $e) {
                    $d = json_decode((string) $e['data'], true);
                    if (is_array($d) && isset($d['clang']) && is_numeric($d['clang'])) {
                        rex_sql::factory()->setQuery('UPDATE ' . $t('events') . ' SET clang_id = :c WHERE id = :i', ['c' => (int) $d['clang'], 'i' => (int) $e['id']]);
                    }
                }
            }
        })();
        // Der Rest erst nach PACKAGES_INCLUDED: YRewrite baut seine Pfade erst dann auf, collectUrls() liefert vorher keine Sprache (Warnung „Undefined array key paths“)
        rex_extension::register('PACKAGES_INCLUDED', static function () use ($addon, $migDone, $migRelease): void {
            // Die Sperre hält dieser Aufruf seit dem Anfang des Blocks; sie wird hier am Ende (oder bei einem Fehler) freigegeben.
            try {
                // Stand frisch aus der Datenbank lesen (rex_config ist je Anfrage zwischengespeichert und kann veraltet sein)
                if ($migDone()) {
                    return;
                }
                // Sprache der bisher geprüften Seiten nachtragen (neue Spalte clang_id, Standard 1); nur mit YRewrite und vorhandenen Spalten, Fehler hier halten den Rest nicht auf
                if (count(rex_clang::getAllIds()) > 1 && class_exists('rex_yrewrite')) {
                    try {
                        $art = rex_sql_table::get(rex::getTable('article'));
                        if ($art->hasColumn('yrewrite_url_type') && $art->hasColumn('yrewrite_index')) {
                            foreach (BitvScanner::collectUrls() as $u) {
                                if (isset($u['clang']) && 1 !== (int) $u['clang']) {
                                    rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('bitv_test_pages') . ' SET clang_id = :c WHERE url = :u', ['c' => (int) $u['clang'], 'u' => $u['url']]);
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        rex_logger::logException($e);
                    }
                }
                // Sprache der Befunde und Browser-Ergebnisse aus den Seiten übernehmen (erst nach dem Nachtrag oben); unbekannte Sprache = Hauptsprache
                $ids = implode(',', array_map('intval', rex_clang::getAllIds()));
                $main = BitvService::mainClang();
                $pg = rex::getTable('bitv_test_pages');
                rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('bitv_test_findings') . ' f JOIN ' . $pg . ' p ON p.scan_id = f.scan_id AND p.url = f.url SET f.clang_id = IF(p.clang_id IN (' . $ids . '), p.clang_id, :m) WHERE f.clang_id IS NULL', ['m' => $main]);
                rex_sql::factory()->setQuery('UPDATE ' . rex::getTable('bitv_test_browser') . ' b JOIN (SELECT url, MAX(clang_id) clang_id FROM ' . $pg . ' GROUP BY url) p ON p.url = b.url SET b.clang_id = IF(p.clang_id IN (' . $ids . '), p.clang_id, :m) WHERE b.clang_id IS NULL', ['m' => $main]);
                // einmalig: Läufe, Einzelprüfungen und Bewertungen vor der Chronik nachtragen
                $eventsReady = BitvEvents::ensure();
                if ($eventsReady) {
                    BitvEvents::backfill();
                }
                // Als erledigt nur vermerken, wenn die Chronik-Tabelle da ist und der Nachtrag gelaufen ist; sonst versucht es der nächste Aufruf erneut
                $flag = rex_sql::factory()->getArray('SELECT `value` FROM ' . rex::getTable('config') . " WHERE namespace = 'bitv_test' AND `key` = 'events_backfilled'");
                if ($eventsReady && [] !== $flag && json_decode((string) $flag[0]['value'], true)) {
                    rex_config::set('bitv_test', 'migrated_version', (string) $addon->getVersion());
                }
            } catch (Throwable $e) {
                rex_logger::logException($e);
            } finally {
                $migRelease();
            }
        }, rex_extension::LATE);
    } catch (Throwable $e) {
        rex_logger::logException($e);
        $migRelease(); // der Schritt nach PACKAGES_INCLUDED wurde nicht eingehängt, also hier freigeben
    }
    }
}


// Rechte für Menüpunkte (Admins dürfen immer alles); „test“ erlaubt das Bewerten der Prüfschritte
foreach (['', 'dashboard', 'test', 'frontend', 'report', 'declaration', 'settings'] as $perm) {
    rex_perm::register('bitv_test[' . $perm . ']');
}
// Eigenes Recht für die Spalte „Barrierefreiheit“ in der Strukturverwaltung (nicht jeder Benutzer soll den Prüfstand sehen)
rex_perm::register('bitv_test[structure]', 'BITV-Test: Barrierefreiheit in der Strukturverwaltung anzeigen');

// REST-Endpunkte im AddOn „api“ (Bearer-Token, Scopes bitv/…), sofern das AddOn vorhanden ist
if (class_exists('FriendsOfRedaxo\\Api\\RouteCollection')) {
    FriendsOfRedaxo\Api\RouteCollection::registerRoutePackage(new BitvApiRoutes());
}

// Cronjob-Typ registrieren (läuft auch im Frontend/Script-Kontext)
if (rex_addon::exists('cronjob') && rex_addon::get('cronjob')->isAvailable()) {
    rex_cronjob_manager::registerType('rex_cronjob_bitv_test');
    rex_cronjob_manager::registerType('rex_cronjob_bitv_test_cleanup');
    rex_cronjob_manager::registerType('rex_cronjob_bitv_test_periodreport');
}

if (rex::isFrontend()) {
    // Browser-Prüfung: Ergebnisse von Sa11y entgegennehmen und das Sammel-Skript für angemeldete Benutzer einfügen
    if ('POST' === rex_request::server('REQUEST_METHOD', 'string') && '' !== rex_post('bitv_collect', 'string', '')) {
        BitvBrowser::handle();
    }
    rex_extension::register('OUTPUT_FILTER', static fn (rex_extension_point $ep): string => BitvBrowser::injectIntoOutput((string) $ep->getSubject()), rex_extension::LATE);
    // Platzhalter für Redakteure: {{bitv_erklaerung}} (Text) und {{bitv_erklaerung_titel}} (Überschrift) lassen sich in jedem Editor
    // und jedem Modul einfügen. Ohne Freigabe der Erklärung werden sie leer ersetzt. Ein umgebendes <p> des Editors fällt weg.
    // Mehrsprachig: Es zählt die Erklärung der Frontend-Sprache. Ist sie dort nicht freigegeben oder ohne eigene Felder, bleibt der Platzhalter leer (kein Text der Hauptsprache als Ersatz).
    rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep): string {
        $html = (string) $ep->getSubject();
        if (!str_contains($html, '{{bitv_erklaerung')) {
            return $html;
        }
        $lang = (int) rex_clang::getCurrentId();
        $ok = BitvDeclaration::published($lang);
        $map = [
            'bitv_erklaerung_titel' => $ok ? rex_escape(BitvDeclaration::title($lang)) : '',
            'bitv_erklaerung' => $ok ? '<div class="bitv-erklaerung">' . BitvDeclaration::html($lang) . '</div>' : '',
        ];
        foreach ($map as $name => $value) {
            $html = (string) preg_replace_callback('~<p[^>]*>\s*\{\{' . $name . '\}\}\s*</p>~i', static fn (): string => $value, $html); // Callback: $0/\\1 im Text bleiben unverändert
            $html = str_replace('{{' . $name . '}}', $value, $html);
        }
        return $html;
    }, rex_extension::NORMAL);
    return;
}

// Optional: Nach dem Speichern eines Artikels oder Slices diese Seite automatisch prüfen (nach der Antwort)
foreach (['ART_UPDATED', 'SLICE_ADDED', 'SLICE_UPDATED', 'SLICE_DELETED'] as $ep) {
    rex_extension::register($ep, static function (rex_extension_point $ep): void {
        $id = (int) ($ep->getParam('article_id') ?? $ep->getParam('id'));
        $clang = (int) ($ep->getParam('clang') ?? $ep->getParam('clang_id') ?? 1);
        // Chronik: jede Änderung an einer Seite festhalten (je Anfrage und Artikel einmal)
        static $logged = [];
        if ($id > 0 && !isset($logged[$id . '-' . $clang])) {
            $logged[$id . '-' . $clang] = true;
            BitvEvents::record('changed', ['how' => $ep->getName(), 'clang' => $clang], $id, null, null, null, null, rex_clang::exists($clang) ? $clang : null); // Sprache der Seite, nicht die des Prüfstands
        }
        if (!BitvSettings::get('scan_on_save')) {
            return;
        }
        static $queued = [];
        if ($id <= 0 || isset($queued[$id . '-' . $clang])) {
            return;
        }
        $queued[$id . '-' . $clang] = true;
        // Hinweis direkt im Backend: Die Prüfung läuft gleich im Hintergrund. PAGE_TITLE_SHOWN ist beim Speichern schon vorbei
        // (der Seitenkopf wird vor der Aktion ausgegeben); die Seitenleiste des Editors entsteht danach.
        rex_extension::register('STRUCTURE_CONTENT_SIDEBAR', static function (rex_extension_point $t): string {
            $fragment = new rex_fragment();
            $fragment->setVar('title', '<i class="rex-icon fa-universal-access" aria-hidden="true"></i> Barrierefreiheit', false);
            $fragment->setVar('body', '<p role="status">Diese Seite wird jetzt automatisch geprüft. Das Ergebnis sehen Sie nach dem Neuladen im Tab „Barrierefreiheit“.</p>', false);
            $fragment->setVar('class', 'info', false);
            return (string) $t->getSubject() . $fragment->parse('core/page/section.php');
        });
        register_shutdown_function(static function () use ($id, $clang): void {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                BitvScanner::rescanArticle($id, $clang);
            } catch (Throwable $e) {
                // Prüfung darf das Speichern nie stören, der Fehler wird aber protokolliert
                rex_logger::logException($e);
            }
        });
    });
}

// Das Prozent-Abzeichen steht als HTML im Seitentitel der Navigation; der Browser-Titel (<title>) und damit die Ansage durch Screenreader soll nur Text enthalten
rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep): string {
    $html = (string) $ep->getSubject();
    if ('bitv_test' !== rex_be_controller::getCurrentPagePart(1)) {
        return $html;
    }
    return preg_replace_callback('~<title>(.*?)</title>~s', static fn (array $m): string => '<title>' . rex_escape(trim(preg_replace('~\s+~', ' ', strip_tags(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '')) . '</title>', $html, 1) ?? $html;
});

// Strukturverwaltung: Spalte „Barrierefreiheit“ in Artikel- und Kategorienliste (Stand der automatischen Prüfung); nur mit dem eigenen Recht bitv_test[structure] (und für Admins)
rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep): string {
    $html = (string) $ep->getSubject();
    $user = rex::getUser();
    if ('structure' !== rex_be_controller::getCurrentPagePart(1) || !$user || !($user->isAdmin() || $user->hasPerm('bitv_test[structure]'))) {
        return $html;
    }
    return BitvTools::structureColumn($html);
});

rex_view::addCssFile($addon->getAssetsUrl('bitv_test.css'));
if ('bitv_test' === rex_be_controller::getCurrentPagePart(1)) {
    rex_view::addJsFile($addon->getAssetsUrl('bitv_autosave.js'));
    rex_view::addJsFile($addon->getAssetsUrl('bitv_bar.js'));
}

rex_extension::register('PAGES_PREPARED', static function (): void {
    // Artikel-Editor: eigener Tab „Barrierefreiheit“ links neben „Funktionen“, Symbol als Ampel (grün = keine Befunde, gelb = Hinweise, rot = Fehler)
    $content = rex_be_controller::getPageObject('content');
    $viewer = rex::getUser();
    if ('content' === rex_be_controller::getCurrentPagePart(1) && null !== $content && $viewer && ($viewer->isAdmin() || $viewer->hasPerm('bitv_test[frontend]'))) {
        $level = BitvService::articleLevel(rex_request::request('article_id', 'int', 0), rex_request::request('clang', 'int', 1));
        $icon = ['ok' => ['fa-check-circle', 'bitv-st-ok', 'keine Befunde'], 'warn' => ['fa-exclamation-triangle', 'bitv-st-warn', 'Hinweise'], 'bad' => ['fa-times-circle', 'bitv-st-bad', 'Fehler'], 'stale' => ['fa-question-circle', 'bitv-st-open', 'seit der letzten Prüfung geändert, bitte neu prüfen'], 'none' => ['fa-circle-o', 'bitv-st-open', 'noch nicht geprüft']][$level];
        $tab = new rex_be_page('bitv', 'Barrierefreiheit');
        $tab->setIcon('rex-icon ' . $icon[0] . ' ' . $icon[1]);
        $tab->setLinkAttr('title', 'Barrierefreiheit: ' . $icon[2]);
        $tab->setLinkAttr('aria-label', 'Barrierefreiheit, Stand: ' . $icon[2]);
        $tab->setSubPath(rex_path::addon('bitv_test', 'pages/article_tab.php'));
        $tabs = [];
        foreach ($content->getSubpages() as $sub) {
            if ('functions' === $sub->getKey()) {
                $tabs[] = $tab;
            }
            $tabs[] = $sub;
        }
        $content->setSubpages($tabs);
    }

    $page = rex_be_controller::getPageObject('bitv_test');
    if (null === $page) {
        return;
    }

    // Unternavigation „Tests“: je Prinzip mit Erfüllungsgrad; der Tab „Tests“ zeigt den Gesamtwert
    $test = $page->getSubpage('test');
    if (null !== $test) {
        foreach (BitvService::principles() as $principle => $label) {
            $sub = $test->getSubpage(BitvService::pageKey($principle));
            if (null !== $sub) {
                $q = BitvService::progress($principle)['quota'];
                $sub->setTitle($label . (null === $q ? '' : ' ' . BitvTools::badge($q, BitvService::pageKey($principle))));
            }
        }
        // Bereiche, die im gewählten Profil nicht gefordert sind, nicht in der Navigation zeigen
        foreach (['5_general', '6_duties'] as $principle) {
            if (!isset(BitvService::principles()[$principle])) {
                $test->getSubpage(BitvService::pageKey($principle))?->setHidden(true);
            }
        }
        $q = BitvService::progress()['quota'];
        $test->setTitle($test->getTitle() . (null === $q ? '' : ' ' . BitvTools::badge($q, 'test')));
    }

    // Hauptmenü: Gesamt-Erfüllungsgrad
    $q = BitvService::progress()['quota'];
    $page->setTitle($page->getTitle() . (null === $q ? '' : ' ' . BitvTools::badge($q, 'menu')));
});
