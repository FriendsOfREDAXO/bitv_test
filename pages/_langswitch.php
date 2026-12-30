<?php

/**
 * BITV-Test: Sprachwähler für das ganze AddOn (wie in der Strukturverwaltung).
 * Nur bei mehrsprachigen Websites sichtbar. Jede Sprache ist ein eigener Prüfstand; die Sprache steht im Parameter clang
 * und wird nicht in der Sitzung gemerkt: Links und Formulare des AddOns führen sie selbst mit.
 */

use Redaxo\Core\Http\Context;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\SegmentedControl;
use Redaxo\Core\View\Component\SegmentedControlItem;
use Redaxo\Core\View\HtmlAttributes;
use FriendsOfRedaxo\BitvTest\BitvService;

if (!BitvService::isMultilingual()) {
    return;
}

// Eigener Parameter clang: View::languageSwitch() des Cores würde „language“ setzen.
$bitvLangCtx = Context::fromGet();
$bitvLangItems = [];
foreach (BitvService::allowedClangs() as $bitvLangId) {
    if ($bitvLang = Language::get($bitvLangId)) {
        $bitvLangItems[] = new SegmentedControlItem(
            I18n::translate($bitvLang->name, false),
            $bitvLangCtx->getUrl(['clang' => $bitvLangId]),
            $bitvLangId === BitvService::clang(),
            $bitvLang->isOnline(),
        );
    }
}
if ($bitvLangItems) {
    echo '<div class="bitv-ui bitv-langbar rex-u-print-hidden hidden-print">' . ($bitvLangNote ?? '')
        . new SegmentedControl(I18n::rawMsg('language'), $bitvLangItems, new HtmlAttributes(['class' => ['rex-language']]))->render() . '</div>';
}
