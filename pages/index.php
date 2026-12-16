<?php

/**
 * BITV-Test: Rahmen aller Seiten (Titel mit Version, Werkzeugleiste, danach die gewählte Unterseite).
 *
 * @var rex_addon $this
 */

use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

// Mehrsprachig: Die Sprache steht nur im Parameter clang (nicht in der Sitzung). Damit sie beim Wechsel zwischen den Reitern
// nicht verloren geht, führen die Links der Reiter sie mit.
if (BitvService::isMultilingual() && ($bitvRoot = rex_be_controller::getPageObject('bitv_test'))) {
    $bitvTabs = static function (array $pages) use (&$bitvTabs): void {
        foreach ($pages as $p) {
            /** @var rex_be_page $p */
            $leaf = $p->getFirstSubpagesLeaf();
            $p->setHref(rex_url::backendPage($leaf->getFullKey(), ['clang' => BitvService::clang()]));
            $bitvTabs($p->getSubpages());
        }
    };
    $bitvTabs($bitvRoot->getSubpages());
}

echo '<div class="bitv-addon">';
echo rex_view::title('BITV-Test <small class="bitv-version">v' . BitvTools::e($this->getVersion()) . '</small>');

// Die Unterseite wird zuerst erzeugt: Bei mehreren Sprachen steht ihr Hinweis „Geprüft wird: …“ links in derselben Zeile
// wie der Sprachwähler (rechts), nicht als eigene Zeile im Inhalt.
// Keine Statusleiste mehr: Listen, Dashboard und Prüfen zeigen den Stand des letzten Laufs selbst
ob_start();
rex_be_controller::includeCurrentPageSubPath();
$bitvPageHtml = (string) ob_get_clean();

// Sprachwähler (nur bei mehreren Sprachen); nicht auf Anleitung und Hilfe. In den Einstellungen nur dort, wo etwas je Sprache gilt
// (Prüfumfang mit dem Alt-Feld, Daten mit dem Zurücksetzen); alle anderen Einstellungen gelten für alle Sprachen.
$bitvPart2 = (string) rex_be_controller::getCurrentPagePart(2);
$bitvLangNote = '';
if (!in_array($bitvPart2, ['info', 'howto'], true) && ('settings' !== $bitvPart2 || in_array((string) rex_be_controller::getCurrentPagePart(3), ['scan', 'daten'], true))) {
    if (BitvService::isMultilingual() && 1 === preg_match('~<p class="bitv-langnote"[^>]*>.*?</p>~s', $bitvPageHtml, $bitvM)) {
        $bitvLangNote = $bitvM[0];
        $bitvPageHtml = (string) preg_replace('~' . preg_quote($bitvM[0], '~') . '\s*~', '', $bitvPageHtml, 1);
    }
    include __DIR__ . '/_langswitch.php';
}
echo $bitvPageHtml;
echo '</div>';
// REDAXO-Spinner, solange eine Prüfung läuft (Prüf-Buttons senden das Formular, die Seite lädt erst nach dem Lauf)
echo '<script nonce="' . rex_response::getNonce() . '">document.addEventListener("submit",function(ev){var b=ev.submitter;if(b&&(b.name==="bitv_scan"||b.name==="bitv_ids"||b.name==="bitv_urls"||b.value==="test_mail")){var l=document.getElementById("rex-js-ajax-loader");if(l){l.classList.add("rex-visible");}document.querySelectorAll(".bitv-addon button[type=submit]").forEach(function(x){setTimeout(function(){x.disabled=true;},0);});}});</script>';
