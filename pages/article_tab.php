<?php

/**
 * Tab „Barrierefreiheit“ im Artikel-Editor (neben „Funktionen“): Stand der Prüfung dieser Seite, Befunde, „Seite jetzt prüfen“.
 * Wird von der Strukturseite „content“ per includeCurrentPageSubPath geladen.
 *
 * @var int $articleId
 * @var int $clang
 */

$body = include rex_path::addon('bitv_test', 'pages/article.php');
$fragment = new rex_fragment();
$fragment->setVar('title', '<i class="rex-icon fa-universal-access"></i> Barrierefreiheit', false);
$fragment->setVar('body', '<div class="bitv-addon">' . $body . '</div>', false);
return $fragment->parse('core/page/section.php');
