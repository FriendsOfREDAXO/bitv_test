<?php

/**
 * Tab „Barrierefreiheit“ im Artikel-Editor (neben „Funktionen“): Stand der Prüfung dieser Seite, Befunde, „Seite jetzt prüfen“.
 * Wird von der Strukturseite „content“ per includeCurrentPageSubPath geladen.
 *
 * @var int $articleId
 * @var int $languageId
 */

use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

$clang = $languageId;
$body = include Path::addon('bitv_test', 'pages/article.php');

return new Section(
    Html::raw('<i class="rex-icon fa-solid fa-universal-access" aria-hidden="true"></i> Barrierefreiheit'),
    Html::raw('<div class="bitv-addon">' . $body . '</div>'),
)->render()->__toString();
