<?php

/** BITV-Test: Anleitung – Anleitung für die Administration (mit Inhaltsverzeichnis), darunter Readme und Konzept. Der Changelog hat einen eigenen Reiter. */

use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Util\Markdown\Markdown;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Fragment;
use Redaxo\Core\View\Html;

$addon = Addon::get('bitv_test');

// Anleitung wie eine .md-Seite des Cores darstellen (Inhaltsverzeichnis links)
$f = $addon->getPath('docs/anleitung.md');
if (is_file($f)) {
    [$toc, $content] = Markdown::factory()->parseWithToc((string) file_get_contents($f), 2, 3, softLineBreaks: false, highlightPhp: true);
    $docs = new Fragment();
    $docs->setVar('content', $content, false);
    $docs->setVar('toc', $toc, false);
    echo new Section('Anleitung', Html::raw($docs->parse('core/page/docs.php')))->render();
}

// Readme und Konzept (vorher die Seite „Über“)
foreach (['Readme' => 'README.md', 'Konzept' => 'docs/konzept.md'] as $title => $file) {
    $f = $addon->getPath($file);
    $body = is_file($f) ? Markdown::factory()->parse((string) file_get_contents($f)) : '';
    echo new Section($title, Html::raw('<div class="bitv-md">' . $body . '</div>'))->render();
}
