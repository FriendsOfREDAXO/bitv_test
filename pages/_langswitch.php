<?php

/**
 * BITV-Test: Sprachwähler für das ganze AddOn (wie in der Strukturverwaltung).
 * Nur bei mehrsprachigen Websites sichtbar. Jede Sprache ist ein eigener Prüfstand; die Sprache steht im Parameter clang
 * und wird nicht in der Sitzung gemerkt: Links und Formulare des AddOns führen sie selbst mit.
 */

use FriendsOfRedaxo\BitvTest\BitvService;

if (!BitvService::isMultilingual()) {
    return;
}

$bitvLangCtx = rex_context::fromGet();
$bitvLangCtx->setParam('clang', BitvService::clang());
$bitvLangSwitch = rex_view::clangSwitchAsButtons($bitvLangCtx);
if ('' !== $bitvLangSwitch) {
    echo '<div class="bitv-ui bitv-langbar hidden-print">' . ($bitvLangNote ?? '') . $bitvLangSwitch . '</div>';
}
