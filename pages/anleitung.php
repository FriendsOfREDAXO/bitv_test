<?php

/** BITV-Test: Anleitung – Anleitung für die Administration (mit Inhaltsverzeichnis), darunter Readme und Konzept. Der Changelog hat einen eigenen Reiter. */

$addon = rex_addon::get('bitv_test');

// Anleitung wie eine .md-Seite des Cores darstellen (Inhaltsverzeichnis links)
$f = $addon->getPath('docs/anleitung.md');
if (is_file($f)) {
    [$toc, $content] = rex_markdown::factory()->parseWithToc((string) file_get_contents($f), 2, 3, [
        rex_markdown::SOFT_LINE_BREAKS => false,
        rex_markdown::HIGHLIGHT_PHP => true,
    ]);
    $docs = new rex_fragment();
    $docs->setVar('content', $content, false);
    $docs->setVar('toc', $toc, false);
    $fragment = new rex_fragment();
    $fragment->setVar('title', 'Anleitung', false);
    $fragment->setVar('body', $docs->parse('core/page/docs.php'), false);
    echo $fragment->parse('core/page/section.php');
}

// Readme und Konzept (vorher die Seite „Über“)
foreach (['Readme' => 'README.md', 'Konzept' => 'docs/konzept.md'] as $title => $file) {
    $f = $addon->getPath($file);
    $body = is_file($f) ? rex_markdown::factory()->parse((string) file_get_contents($f)) : '';
    $fragment = new rex_fragment();
    $fragment->setVar('title', $title, false);
    $fragment->setVar('body', '<div class="bitv-md">' . $body . '</div>', false);
    echo $fragment->parse('core/page/section.php');
}
