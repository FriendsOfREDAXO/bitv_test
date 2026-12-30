<?php

/**
 * BITV-Test: Rahmen aller Seiten (Titel mit Version, Werkzeugleiste, danach die gewählte Unterseite).
 */

use FriendsOfRedaxo\BitvTest\BitvTestAddon;
use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\ContentSecurityPolicy;
use Redaxo\Core\View\View;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

// Mehrsprachig: Die Sprache steht nur im Parameter clang (nicht in der Sitzung). Damit sie beim Wechsel zwischen den Reitern
// nicht verloren geht, führen die Links der Reiter sie mit.
if (BitvService::isMultilingual() && ($bitvRoot = Controller::getPageObject('bitv_test'))) {
    $bitvTabs = static function (array $pages) use (&$bitvTabs): void {
        foreach ($pages as $p) {
            /** @var Page $p */
            $leaf = $p->getFirstSubpagesLeaf();
            $p->setHref(Url::backendPage($leaf->getFullKey(), ['clang' => BitvService::clang()]));
            $bitvTabs($p->getSubpages());
        }
    };
    $bitvTabs($bitvRoot->getSubpages());
}

// Die Diagramme und das Berichtsblatt kommen mit style-Attributen (dieselbe Ausgabe geht als E-Mail raus). Die Sicherheitsrichtlinie
// des Backends sperrt diese: nur auf Dashboard und Prüfbericht erlauben, <style> und Skripte bleiben unverändert geschützt.
if (in_array((string) Controller::getCurrentPagePart(2), ['dashboard', 'report'], true)) {
    ContentSecurityPolicy::backend()->add('style-src-attr', "'unsafe-inline'");
}

echo '<div class="bitv-addon">';
echo View::title('BITV-Test <small class="bitv-version">v' . BitvTools::e(BitvTestAddon::instance()->getVersion()) . '</small>');

// Die Unterseite wird zuerst erzeugt: Bei mehreren Sprachen steht ihr Hinweis „Geprüft wird: …“ links in derselben Zeile
// wie der Sprachwähler (rechts), nicht als eigene Zeile im Inhalt.
// Keine Statusleiste mehr: Listen, Dashboard und Prüfen zeigen den Stand des letzten Laufs selbst
ob_start();
Controller::includeCurrentPageSubPath();
$bitvPageHtml = (string) ob_get_clean();

// Sprachwähler (nur bei mehreren Sprachen); nicht auf Anleitung und Hilfe. In den Einstellungen nur dort, wo etwas je Sprache gilt
// (Prüfumfang mit dem Alt-Feld, Daten mit dem Zurücksetzen); alle anderen Einstellungen gelten für alle Sprachen.
$bitvPart2 = (string) Controller::getCurrentPagePart(2);
$bitvLangNote = '';
if (!in_array($bitvPart2, ['info', 'howto'], true) && ('settings' !== $bitvPart2 || in_array((string) Controller::getCurrentPagePart(3), ['scan', 'daten'], true))) {
    if (BitvService::isMultilingual() && 1 === preg_match('~<p class="bitv-langnote"[^>]*>.*?</p>~s', $bitvPageHtml, $bitvM)) {
        $bitvLangNote = $bitvM[0];
        $bitvPageHtml = (string) preg_replace('~' . preg_quote($bitvM[0], '~') . '\s*~', '', $bitvPageHtml, 1);
    }
    include __DIR__ . '/_langswitch.php';
}
echo $bitvPageHtml;
echo '</div>';
// Anzeige, solange eine Prüfung läuft (Prüf-Buttons senden das Formular, die Seite lädt erst nach dem Lauf)
echo '<div class="bitv-loader" id="bitv-loader" role="status" hidden><i class="rex-icon fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Bitte warten, die Aktion läuft …</div>';
echo '<script nonce="' . Response::getNonce() . '">document.addEventListener("submit",function(ev){var b=ev.submitter;if(b&&(b.name==="bitv_scan"||b.name==="bitv_ids"||b.name==="bitv_urls"||b.value==="test_mail")){var l=document.getElementById("bitv-loader");if(l){l.hidden=false;}document.querySelectorAll(".bitv-addon button[type=submit]").forEach(function(x){setTimeout(function(){x.disabled=true;},0);});}});</script>';
