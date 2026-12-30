<?php

namespace FriendsOfRedaxo\BitvTest;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Backend\ExtensionPoint\BackendPagesPrepared;
use Redaxo\Core\Backend\MainPage;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ExtensionPoint\ArticleContentUpdated;
use Redaxo\Core\Content\ExtensionPoint\ArticleUpdated;
use Redaxo\Core\Content\ExtensionPoint\ContentPageSidebar;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Http\ExtensionPoint\ResponseOutputFilter;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Log\Logger;
use Redaxo\Core\Security\Permission;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Asset;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Throwable;
use Yakamara\Api\RouteCollection;

use function function_exists;
use function in_array;
use function Redaxo\Core\View\escape;

final class BitvTestAddon extends Addon
{
    private const array LEVELS = [
        'ok' => ['fa-solid fa-circle-check', 'bitv-st-ok', 'keine Befunde'],
        'warn' => ['fa-solid fa-triangle-exclamation', 'bitv-st-warn', 'Hinweise'],
        'bad' => ['fa-solid fa-circle-xmark', 'bitv-st-bad', 'Fehler'],
        'stale' => ['fa-solid fa-circle-question', 'bitv-st-open', 'seit der letzten Prüfung geändert, bitte neu prüfen'],
        'none' => ['fa-regular fa-circle', 'bitv-st-open', 'noch nicht geprüft'],
    ];

    #[Override]
    public function boot(): void
    {
        // REST-Endpunkte im AddOn „api“ (Bearer-Token, Scopes bitv/…), sofern vorhanden
        if (Addon::exists('api')) {
            RouteCollection::registerRoutePackage(new BitvApiRoutes());
        }

        if (Core::isFrontend()) {
            $this->bootFrontend();
            return;
        }

        // Chronik und Prüfung nach dem Speichern (im Backend und auf der Konsole)
        Extension::register(ArticleUpdated::class, static function (ArticleUpdated $ep): void {
            self::contentChanged($ep->article, 'ART_UPDATED');
        });
        Extension::register(ArticleContentUpdated::class, static function (ArticleContentUpdated $ep): void {
            if (0 !== ($ep->slice?->revision ?? 0)) {
                return; // Arbeitsversion: die Website zeigt die Änderung noch nicht
            }
            self::contentChanged($ep->article, match ($ep->action) {
                'slice_added' => 'SLICE_ADDED',
                'slice_deleted' => 'SLICE_DELETED',
                default => 'SLICE_UPDATED',
            });
        });

        if (!Core::isBackend()) {
            return;
        }

        // Rechte für Menüpunkte (Admins dürfen immer alles); „test“ erlaubt das Bewerten der Prüfschritte
        foreach (['', 'dashboard', 'test', 'frontend', 'report', 'declaration', 'settings', 'structure'] as $perm) {
            Permission::register('bitv_test[' . $perm . ']', I18n::msg('bitv_test_perm_' . ($perm ?: 'main')));
        }

        BitvMedia::takeOverDecorative();

        if (!Core::getUser()) {
            return;
        }

        Asset::addCssFile($this->getAssetsUrl('bitv_test.css'));
        Extension::register(BackendPagesPrepared::class, $this->preparePages(...));
        Extension::register(ResponseOutputFilter::class, static function (ResponseOutputFilter $ep): string {
            $html = $ep->subject;
            $user = Core::getUser();
            $page = Controller::getCurrentPagePart(1);
            if ('bitv_test' === $page) {
                // Das Prozent-Abzeichen steht als HTML im Seitentitel der Navigation; der Browser-Titel (Screenreader) soll nur Text enthalten
                return preg_replace_callback('~<title>(.*?)</title>~s', static fn (array $m): string => '<title>' . escape(trim((string) preg_replace('~\s+~', ' ', strip_tags(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))))) . '</title>', $html, 1) ?? $html;
            }
            if ('structure' === $page && $user?->hasPerm('bitv_test[structure]')) {
                return BitvTools::structureColumn($html);
            }
            return $html;
        });
    }

    #[Override]
    public function getPages(): iterable
    {
        $page = new MainPage('addons', $this->name, 'BITV-Test');
        $page->setIcon('rex-icon fa-solid fa-universal-access');
        $page->setRequiredPermissions('bitv_test[]');

        $add = function (Page $parent, string $key, string $title, string $file): void {
            $parent->addSubpage(new Page($key, $title)->setSubPath($this->getPath($file)));
        };

        $page->addSubpage(new Page('dashboard', 'Dashboard')->setSubPath($this->getPath('pages/dashboard.php'))->setRequiredPermissions('bitv_test[dashboard]'));

        $website = new Page('website', 'Website')->setRequiredPermissions('bitv_test[frontend]');
        foreach (['frontend' => 'Prüfen', 'findings' => 'Befunde', 'sitemap' => 'Sitemap', 'media' => 'Medien'] as $key => $title) {
            $add($website, $key, $title, 'pages/' . $key . '.php');
        }
        $page->addSubpage($website);

        $test = new Page('test', 'Tests')->setRequiredPermissions('bitv_test[test]');
        foreach (['p1' => 'Wahrnehmbar', 'p2' => 'Bedienbar', 'p3' => 'Verständlich', 'p4' => 'Robust', 'p5' => 'Weitere Anforderungen', 'p6' => 'Weitere Pflichtangaben'] as $key => $title) {
            $add($test, $key, $title, 'pages/principle.php');
        }
        $page->addSubpage($test);

        $report = new Page('report', 'Prüfbericht')->setRequiredPermissions('bitv_test[report]');
        $add($report, 'bericht', 'Bericht', 'pages/report.php');
        $add($report, 'schritte', 'Prüfliste', 'pages/steps.php');
        $add($report, 'chronik', 'Chronik', 'pages/chronik.php');
        $add($report, 'periode', 'Wochen- und Monatsbericht', 'pages/periode.php');
        $page->addSubpage($report);

        $page->addSubpage(new Page('declaration', 'Erklärung')->setSubPath($this->getPath('pages/declaration.php'))->setRequiredPermissions('bitv_test[declaration]'));

        $howto = new Page('howto', 'So prüfen Sie');
        foreach ([
            'start' => ['Überblick', '01-ueberblick'],
            'automatisch' => ['1 · Automatisch prüfen', '02-automatisch-pruefen'],
            'befunde' => ['2 · Befunde beheben', '03-befunde-beheben'],
            'browser' => ['3 · Genaue Prüfung', '04-genaue-pruefung'],
            'handarbeit' => ['4 · Von Hand prüfen', '05-von-hand-pruefen'],
            'bericht' => ['5 · Bericht und Erklärung', '06-bericht-und-erklaerung'],
            'begriffe' => ['Begriffe erklärt', '07-begriffe-erklaert'],
        ] as $key => [$title, $file]) {
            $add($howto, $key, $title, 'docs/pruefen/' . $file . '.md');
        }
        $page->addSubpage($howto);

        $settings = new Page('settings', 'Einstellungen')->setRequiredPermissions('bitv_test[settings]');
        foreach (['scan' => 'Prüfumfang', 'exclude' => 'Ausschlüsse und Befunde', 'automatik' => 'Automatik', 'browser' => 'Genaue Prüfung', 'daten' => 'Daten'] as $key => $title) {
            $add($settings, $key, $title, 'pages/settings.' . $key . '.php');
        }
        $page->addSubpage($settings);

        $info = new Page('info', 'Info');
        $add($info, 'anleitung', 'Anleitung', 'pages/anleitung.php');
        $add($info, 'changelog', 'Changelog', 'CHANGELOG.md');
        $add($info, 'lizenz', 'Lizenz', 'LICENSE.md');
        $page->addSubpage($info);

        yield $page;
    }

    #[Override]
    public function install(): void
    {
        Schema::ensure();
        BitvService::ensureCatalog();
        BitvService::runId();
        BitvMedia::takeOverDecorative();
    }

    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        return new OwnedSchema(tables: Schema::TABLES);
    }

    private function bootFrontend(): void
    {
        // Genaue Prüfung: Ergebnisse aus dem Browser entgegennehmen und das Sammel-Skript für angemeldete Benutzer einfügen
        if ('POST' === Request::server('REQUEST_METHOD', 'string') && '' !== Request::post('bitv_collect', 'string')) {
            BitvBrowser::handle();
        }
        Extension::register(ResponseOutputFilter::class, static fn (ResponseOutputFilter $ep): string => BitvBrowser::injectIntoOutput($ep->subject), ExtensionLevel::Late);
        Extension::register(ResponseOutputFilter::class, static fn (ResponseOutputFilter $ep): string => BitvDeclaration::replacePlaceholders($ep->subject));
    }

    /** Hält die Änderung in der Chronik fest und prüft die Seite auf Wunsch nach dem Speichern (nach der Antwort). */
    private static function contentChanged(Article $article, string $how): void
    {
        static $seen = [];
        $id = $article->id;
        $clang = $article->languageId;
        if (isset($seen[$id . '-' . $clang])) {
            return;
        }
        $seen[$id . '-' . $clang] = true;
        BitvEvents::record('changed', ['how' => $how, 'clang' => $clang], $id, null, null, null, null, Language::exists($clang) ? $clang : null); // Sprache der Seite, nicht die des Prüfstands

        if (!BitvSettings::get('scan_on_save')) {
            return;
        }
        Extension::register(ContentPageSidebar::class, static fn (ContentPageSidebar $ep): string => $ep->subject . new Section(
            Html::raw('<i class="rex-icon fa-solid fa-universal-access" aria-hidden="true"></i> Barrierefreiheit'),
            Html::raw('<p role="status">Diese Seite wird jetzt automatisch geprüft. Das Ergebnis sehen Sie nach dem Neuladen im Tab „Barrierefreiheit“.</p>'),
        )->render());
        register_shutdown_function(static function () use ($id, $clang): void {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                BitvScanner::rescanArticle($id, $clang);
            } catch (Throwable $e) {
                Logger::logException($e); // die Prüfung darf das Speichern nie stören
            }
        });
    }

    /** Navigation: Abzeichen mit dem Erfüllungsgrad und der Tab „Barrierefreiheit“ im Artikel-Editor. */
    private function preparePages(BackendPagesPrepared $ep): void
    {
        $user = Core::getUser();
        $content = $ep->subject['content'] ?? null;
        if ($content && 'content' === Controller::getCurrentPagePart(1) && $user?->hasPerm('bitv_test[frontend]')) {
            $level = BitvService::articleLevel(Request::request('article_id', 'int', 0), Request::request('language', 'int', Language::getStartId()));
            [$icon, $class, $text] = self::LEVELS[$level];
            $tab = new Page('bitv', 'Barrierefreiheit')
                ->setIcon('rex-icon ' . $icon . ' ' . $class)
                ->setLinkAttr('title', 'Barrierefreiheit: ' . $text)
                ->setLinkAttr('aria-label', 'Barrierefreiheit, Stand: ' . $text)
                ->setSubPath($this->getPath('pages/article_tab.php'));
            $tabs = [];
            foreach ($content->getSubpages() as $sub) {
                if ('functions' === $sub->getKey()) {
                    $tabs[] = $tab;
                }
                $tabs[] = $sub;
            }
            in_array($tab, $tabs, true) || $tabs[] = $tab;
            $content->setSubpages($tabs);
        }

        $page = $ep->subject['bitv_test'] ?? null;
        if (!$page || !$user?->hasPerm('bitv_test[]')) {
            return;
        }
        if ('bitv_test' === Controller::getCurrentPagePart(1)) {
            Asset::addJsFile($this->getAssetsUrl('bitv_autosave.js'));
            Asset::addJsFile($this->getAssetsUrl('bitv_bar.js'));
        }

        $badge = static fn (?int $quota, string $key): string => null === $quota ? '' : ' ' . BitvTools::badge($quota, $key);
        $total = BitvService::progress()['quota'];
        if ($test = $page->getSubpage('test')) {
            foreach (['1_perceivable', '2_operable', '3_understandable', '4_robust', '5_general', '6_duties'] as $principle) {
                $key = BitvService::pageKey($principle);
                $sub = $test->getSubpage($key);
                if (!isset(BitvService::principles()[$principle])) {
                    $sub?->setHidden(true); // im gewählten Profil nicht gefordert
                    continue;
                }
                $sub?->setTitle(BitvService::principles()[$principle] . $badge(BitvService::progress($principle)['quota'], $key));
            }
            $test->setTitle($test->getTitle() . $badge($total, 'test'));
        }
        $page->setTitle($page->getTitle() . $badge($total, 'menu'));
    }
}
