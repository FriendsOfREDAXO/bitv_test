<?php

/**
 * Tests der Prüfregeln (BitvRules): HTML rein, Befunde raus. Ohne REDAXO und ohne Abhängigkeiten:
 *
 *     php tests/run.php
 *
 * Endet mit Exit-Code 1, wenn ein Test fehlschlägt.
 */
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCatalog;
use FriendsOfRedaxo\BitvTest\BitvMedia;
use FriendsOfRedaxo\BitvTest\BitvRules;

require_once __DIR__ . '/../src/BitvRules.php';
require_once __DIR__ . '/../src/BitvCatalog.php';
require_once __DIR__ . '/../src/BitvMedia.php'; // nur altIssue() (rein) wird getestet
require_once __DIR__ . '/../src/BitvBrowser.php'; // nur die reine Zuordnungstabelle (describe) wird getestet

$fail = 0;
$count = 0;

/** @param list<string> $must Regeln, die vorkommen müssen @param list<string> $mustNot Regeln, die nicht vorkommen dürfen */
function check(string $name, string $html, array $must, array $mustNot = [], array $options = []): void
{
    global $fail, $count;
    ++$count;
    $res = BitvRules::analyze($html, $options);
    $rules = array_values(array_unique(array_column($res['findings'], 'rule')));
    $missing = array_diff($must, $rules);
    $unexpected = array_intersect($mustNot, $rules);
    if ($missing || $unexpected) {
        ++$fail;
        echo "FEHLER  $name\n";
        if ($missing) {
            echo '        fehlt:       ' . implode(', ', $missing) . "\n";
        }
        if ($unexpected) {
            echo '        unerwartet:  ' . implode(', ', $unexpected) . "\n";
        }
        echo '        gefunden:    ' . implode(', ', $rules) . "\n";
        return;
    }
    echo "ok      $name\n";
}

$fx = static fn (string $f): string => (string) file_get_contents(__DIR__ . '/fixtures/' . $f);
$page = static fn (string $body, string $lang = 'de'): string => '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><title>Testseite für die Regeln</title><meta name="description" content="x"></head><body><a href="#c">Zum Inhalt</a><main id="c"><h1>Test</h1>' . $body . '</main></body></html>';

// --- Testseite mit absichtlich eingebauten Barrieren: diese Regeln müssen auslösen
check('Barrierentest: erkennt die eingebauten Barrieren', $fx('barrierentest.html'), [
    'lang-missing', 'h1-multiple', 'heading-skip', 'heading-empty', 'img-alt-missing', 'img-alt-filename', 'link-empty', 'link-generic',
    'button-no-name', 'input-no-label', 'table-no-header', 'list-invalid', 'accesskey', 'tabindex-positive', 'iframe-no-title',
    'no-bypass', // „#oben“ hat kein Ziel und es gibt kein main
    'viewport-zoom-blocked', 'blink-marquee', 'duplicate-id', 'media-autoplay', 'label-in-name', 'meta-description-missing',
]);

// --- Eine saubere Seite erzeugt keinen Fehler
$clean = BitvRules::analyze($fx('saubere-seite.html'));
++$count;
$errors = array_filter($clean['findings'], static fn (array $f): bool => 'error' === $f['severity']);
if ($errors) {
    ++$fail;
    echo "FEHLER  Saubere Seite: Fehler gefunden: " . implode(', ', array_column($errors, 'rule')) . "\n";
} else {
    echo "ok      Saubere Seite: keine Fehler\n";
}

// --- Fehlalarme (Berichtspunkte C1–C3, C4, C8, D1, D2)
check('Fehlalarme: Honeypot, Alpine-Name, SVG in Button/Link, stummes Video', $fx('fehlalarme.html'),
    [], ['input-no-label', 'button-no-name', 'svg-no-name', 'video-no-captions', 'link-empty', 'no-skip-link']);
check('C8: Bildlink ohne alt meldet nur das Bild, nicht zusätzlich den Link', $page('<a href="/b"><img src="/l.png"></a>'), ['img-alt-missing'], ['link-empty']);

// --- Lücken (D1, D2, D6)
check('D1: select ohne Label gilt nicht als beschriftet', $page('<form><select name="a"><option>A</option></select></form>'), ['input-no-label']);
check('D1: textarea mit Inhalt, aber ohne Label', $page('<form><textarea name="t">Text</textarea></form>'), ['input-no-label']);
check('D2: „#oben“ mit Ziel am Seitenanfang zählt nicht', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><a id="oben"></a><a href="#oben">Nach oben</a><main><h1>T</h1></main></body></html>', ['no-skip-link']);
check('D2: Sprunglink zum main-Bereich zählt', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><a href="#inhalt">Zum Inhalt</a><nav><a href="/">Start</a></nav><main id="inhalt"><h1>T</h1></main></body></html>', [], ['no-skip-link', 'no-bypass']);
check('Weg 2: Ungültige ARIA-Rolle', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div role="buton">x</div></main></body></html>', ['aria-role-invalid'], []);
check('Weg 2: Gültige ARIA-Rolle', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div role="button" tabindex="0">x</div></main></body></html>', [], ['aria-role-invalid']);
check('Weg 2: Ungültiges ARIA-Attribut', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div aria-lable="x">x</div></main></body></html>', ['aria-attr-invalid'], []);
check('Weg 2: Gültiges ARIA-Attribut', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div aria-label="x">x</div></main></body></html>', [], ['aria-attr-invalid']);
check('Weg 2: aria-labelledby ohne Ziel', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><section aria-labelledby="fehlt">x</section></main></body></html>', ['aria-idref-missing'], []);
check('Weg 2: aria-labelledby mit Ziel', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1 id="t">T</h1><section aria-labelledby="t">x</section></main></body></html>', [], ['aria-idref-missing']);
check('Weg 2: aria-hidden mit Link darin', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div aria-hidden="true"><a href="/x">Weiter</a></div></main></body></html>', ['aria-hidden-focus'], []);
check('Weg 2: aria-hidden ohne Bedienelement', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><span aria-hidden="true">→</span></main></body></html>', [], ['aria-hidden-focus']);
check('Weg 2: label for ohne Feld', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><label for="x">Name</label></main></body></html>', ['label-for-missing'], []);
check('Weg 2: headers ohne Zelle', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><table><caption>c</caption><tr><th id="a">A</th></tr><tr><td headers="b">1</td></tr></table></main></body></html>', ['headers-ref-missing'], []);
check('Weg 2: scope ungültig', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><table><caption>c</caption><tr><th scope="spalte">A</th></tr></table></main></body></html>', ['scope-invalid'], []);
check('Weg 2: Button im Link', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><a href="/a">Außen <button type="button">innen</button></a></main></body></html>', ['nested-interactive'], []);
check('Weg 2: Zwei main-Bereiche', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1></main><div role="main">x</div></body></html>', ['landmark-multiple-main'], []);
check('Weg 2: Zwei nav ohne Namen', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1></main><nav><a href="/a">A</a></nav><nav><a href="/b">B</a></nav></body></html>', ['landmark-unique'], []);
check('Weg 2: Zwei nav mit Namen', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1></main><nav aria-label="Haupt"><a href="/a">A</a></nav><nav aria-label="Fuß"><a href="/b">B</a></nav></body></html>', [], ['landmark-unique']);
check('Weg 2: area ohne alt', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><map name="m"><area href="/a" shape="rect" coords="0,0,1,1"></map></main></body></html>', ['area-alt'], []);
check('Weg 2: role=img ohne Namen', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div role="img"></div></main></body></html>', ['role-img-alt'], []);
check('Weg 2: role=img mit Namen', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><main><h1>T</h1><div role="img" aria-label="Logo"></div></main></body></html>', [], ['role-img-alt']);
check('D2: Sprunglink ohne Ziel zählt nicht', '<!doctype html><html lang="de"><head><title>Seite mit ordentlichem Titel</title></head><body><a href="#oben">Nach oben</a><main><h1>T</h1></main></body></html>', ['no-skip-link']);
check('D6: ungültiger lang-Wert', $page('<p>x</p>', 'deutsch'), ['lang-invalid']);
check('D6: gültiger lang-Wert (de-DE)', $page('<p>x</p>', 'de-DE'), [], ['lang-invalid', 'lang-missing']);
check('D6: ungültiger autocomplete-Wert', $page('<form><label for="v">V</label><input id="v" type="text" autocomplete="firstname"></form>'), ['autocomplete-invalid']);
check('D6: gültiger autocomplete-Wert', $page('<form><label for="v">V</label><input id="v" type="text" autocomplete="given-name"></form>'), [], ['autocomplete-invalid', 'autocomplete-missing']);

// --- D5: unklare Linktexte, mit Satzzeichen und ergänzbarer Liste
check('D5: „» Mehr erfahren…“ ist unklar', $page('<a href="/a">» Mehr erfahren…</a>'), ['link-generic']);
check('D5: eigene Phrase aus den Einstellungen', $page('<a href="/a">Zum Angebot</a>'), ['link-generic'], [], ['generic_links' => ['zum angebot']]);
check('D5: aussagekräftiger Linktext', $page('<a href="/preise/">Preise und Leistungen</a>'), [], ['link-generic']);

// --- C-Regeln
check('C4: Video mit Ton und ohne Untertitel', $page('<video src="/v.mp4" controls></video>'), ['video-no-captions']);
check('C5: accesskey ist nur eine Info', $page('<a href="/" accesskey="s">x</a>'), ['accesskey']);
check('Ausgeschlossene Bereiche werden nicht geprüft', $page('<div class="cookie"><button></button></div>'), [], ['button-no-name'], ['exclude_selectors' => ['.cookie']]);
check('Inhaltsarten: ohne „images“ keine Bildregeln', $page('<img src="/a.png">'), [], ['img-alt-missing'], ['content' => ['html']]);

// --- D7: HTML5-Markup (ab PHP 8.4 nach den HTML5-Regeln aufgebaut)
check('D7: Bild in picture/source und ungeschlossene Absätze', $page('<picture><source srcset="a.webp"><img src="a.jpg"></picture><p>Eins<p>Zwei'), ['img-alt-missing']);
check('D7: Inhalt in template zählt nicht als Listenfehler', $page('<ul><template><li>x</li></template><li>y</li></ul>'), [], ['list-invalid']);

// --- D8: doppelte IDs gehören wie bei Sa11y zu 9.4.1.1; Sa11y-Schlüssel exakt zugeordnet
++$count;
$dup = array_values(array_filter(BitvRules::analyze($page('<p id="a">x</p><p id="a">y</p>'))['findings'], static fn (array $f): bool => 'duplicate-id' === $f['rule']))[0] ?? null;
if ($dup && '9.4.1.1' === $dup['step']) {
    echo "ok      D8: doppelte ID gehört zu 9.4.1.1\n";
} else {
    ++$fail;
    echo "FEHLER  D8: doppelte ID gehört zu 9.4.1.1\n";
}
$map = [
    'MISSING_ALT_LINK_NO_TEXT' => '9.1.1.1a', 'LINK_ALT_FILE_EXT' => '9.1.1.1a', 'MISSING_ALT' => '9.1.1.1b', 'CONTRAST_UNSUPPORTED' => null,
    'CONTRAST_ERROR' => '9.1.4.3', 'EMBED_VIDEO' => '9.1.2.2', 'DUPLICATE_ID' => '9.4.1.1', 'ETWAS_NEUES' => null,
];
foreach ($map as $key => $step) {
    ++$count;
    [$got, $title] = BitvBrowser::describe($key);
    if ($got === $step && ('ETWAS_NEUES' !== $key || str_contains($title, 'nicht zugeordnet'))) {
        echo "ok      D8: $key → " . ($step ?? 'ohne Schritt') . "\n";
    } else {
        ++$fail;
        echo "FEHLER  D8: $key → erwartet " . var_export($step, true) . ', war ' . var_export($got, true) . "\n";
    }
}

// --- Befunde tragen Schritt und Schweregrad
++$count;
$res = BitvRules::analyze($page('<img src="/a.png">'));
$img = array_values(array_filter($res['findings'], static fn (array $f): bool => 'img-alt-missing' === $f['rule']))[0] ?? null;
if ($img && '9.1.1.1b' === $img['step'] && 'error' === $img['severity'] && '' !== (string) $img['snippet']) {
    echo "ok      Befund enthält Schritt, Schweregrad und Ausschnitt\n";
} else {
    ++$fail;
    echo "FEHLER  Befund enthält Schritt, Schweregrad und Ausschnitt\n";
}

// --- B4: Jeder Prüfschritt aus WCAG (Stufe A/AA) und die Pflichtangaben haben einen besuchertauglichen Text für die Erklärung
++$count;
$noDecl = [];
foreach (\FriendsOfRedaxo\BitvTest\BitvCatalog::getCatalog() as $step) {
    $needs = (str_starts_with($step['bitv_number'], '9.') && in_array($step['wcag_level'], ['A', 'AA'], true)) || str_starts_with($step['bitv_number'], 'B.');
    if ($needs && '' === trim((string) ($step['declaration_text'] ?? ''))) {
        $noDecl[] = $step['bitv_number'];
    }
}
if ($noDecl) {
    ++$fail;
    echo 'FEHLER  Schritte ohne Erklärungstext: ' . implode(', ', $noDecl) . "\n";
} else {
    echo "ok      Alle WCAG-Schritte (A/AA) und Pflichtangaben haben einen Erklärungstext\n";
}

// --- Jede Regel hat Titel und Hinweis
++$count;
$noText = [];
foreach (BitvRules::RULES as $rule => $t) {
    if (!is_array($t) || '' === ($t[0] ?? '')) {
        $noText[] = $rule;
    }
}
if ($noText) {
    ++$fail;
    echo 'FEHLER  Regeln ohne Titel: ' . implode(', ', $noText) . "\n";
} else {
    echo "ok      Jede Regel hat einen Titel\n";
}

// axe-core: jede zugeordnete Regel verweist auf einen Prüfschritt, den es im Katalog gibt; die Zuordnung liefert Schritt und Titel
$axeMap = (new ReflectionClassConstant(BitvBrowser::class, 'AXE_MAP'))->getValue();
$steps = array_column(BitvCatalog::getCatalog(), 'bitv_number');
$badAxe = [];
foreach ($axeMap as $rule => [$step, $title]) {
    if (null !== $step && !in_array($step, $steps, true)) {
        $badAxe[] = $rule . ' → ' . $step;
    }
    if ('' === $title) {
        $badAxe[] = $rule . ' ohne Titel';
    }
}
++$count;
if ($badAxe) {
    ++$fail;
    echo 'FEHLER  axe-Zuordnung: ' . implode(', ', $badAxe) . "\n";
} else {
    echo 'ok      Jede axe-Regel der Zuordnung verweist auf einen vorhandenen Prüfschritt (' . count($axeMap) . " Regeln)\n";
}
++$count;
[$st, $ti] = BitvBrowser::describe('axe:color-contrast');
[$st2, $ti2] = BitvBrowser::describe('axe:unbekannte-regel');
if ('9.1.4.3' === $st && '' !== $ti && null === $st2 && str_contains($ti2, 'nicht zugeordnet')) {
    echo "ok      axe-Regeln werden Prüfschritten zugeordnet, unbekannte erscheinen als „nicht zugeordnet“\n";
} else {
    ++$fail;
    echo "FEHLER  describe() für axe-Regeln\n";
}

// --- Alt-Text-Befunde der Medienliste (je Sprache gleiche Regeln)
++$count;
if (
    'error' === BitvMedia::altIssue('', 'a.jpg', false, true)[0]
    && null === BitvMedia::altIssue('', 'a.jpg', true, true)
    && 'warning' === BitvMedia::altIssue('foto.png', 'x.jpg', false, true)[0]
    && 'warning' === BitvMedia::altIssue('A', 'a.jpg', false, true)[0]
    && 'warning' === BitvMedia::altIssue(str_repeat('x', 151), 'x.jpg', false, true)[0]
    && null === BitvMedia::altIssue('Ein Hund im Park', 'a.jpg', false, true)
    && str_contains(BitvMedia::altIssue('', 'a.jpg', false, false)[1], 'kein Alt-Feld')
) {
    echo "ok      Alt-Text-Befunde: fehlt, dateinamenähnlich, zu lang, dekorativ\n";
} else {
    ++$fail;
    echo "FEHLER  BitvMedia::altIssue()\n";
}

// Scanner je Sprache (AP2): verbindliche Signaturen, andere Bausteine rufen sie auf
require_once __DIR__ . '/../src/BitvScanner.php';
$sig = static function (string $m): string {
    $r = new ReflectionMethod(\FriendsOfRedaxo\BitvTest\BitvScanner::class, $m);
    return implode(', ', array_map(static fn (ReflectionParameter $p): string => ($p->getType() ?? '') . ' $' . $p->getName() . ($p->isOptional() ? '=' . var_export($p->getDefaultValue(), true) : ''), $r->getParameters())) . ': ' . $r->getReturnType();
};
$expect = [
    'collectUrls' => '?int $clang=NULL: array',
    'run' => "string \$trigger='manual', ?int \$timeBudget=NULL, ?int \$clang=NULL: int",
    'beginRun' => "string \$trigger='manual', ?int \$clang=NULL: int",
    'runUrls' => 'array $urls, ?int $clang=NULL: string|int',
    'runSingle' => 'string $input, int $clang=1: string|int',
    'runSelected' => 'array $articleIds, int $clang=1: string|int',
    'rescanArticle' => 'int $articleId, int $clang: void',
];
foreach ($expect as $m => $want) {
    ++$count;
    if ($sig($m) === $want) {
        echo "ok      Scanner-Signatur $m\n";
    } else {
        ++$fail;
        echo "FEHLER  Scanner-Signatur $m: " . $sig($m) . " statt $want\n";
    }
}
++$count;
if (\FriendsOfRedaxo\BitvTest\BitvScanner::fingerprint('https://x.de/de/a/', 'img-alt', 'div#masonry796415417 > img') === \FriendsOfRedaxo\BitvTest\BitvScanner::fingerprint('https://x.de/de/a/', 'img-alt', 'div#masonry123456789 > img')) {
    echo "ok      Fingerabdruck ignoriert wechselnde Ziffern-IDs\n";
} else {
    ++$fail;
    echo "FEHLER  Fingerabdruck mit wechselnden IDs\n";
}

// Doppelte Befunde: Schnellprüfung und Genaue Prüfung melden dasselbe Element
require_once __DIR__ . '/../src/BitvDedupe.php';
$b = static fn (string $test, string $snippet, string $severity = 'error', string $url = '/a/'): array => ['url' => $url, 'test' => $test, 'severity' => $severity, 'snippet' => $snippet];
$s = static fn (string $rule, string $snippet, string $severity = 'error', string $url = '/a/'): array => ['url' => $url, 'rule' => $rule, 'severity' => $severity, 'snippet' => $snippet];
$img = '<img src="/a.jpg" width="10">';
foreach ([
    // Name => [Browser, Server, so viele Browser-Befunde bleiben, so viele Server-Befunde sind doppelt]
    'gleiches Bild zählt einmal' => [[$b('axe:image-alt', $img)], [$s('img-alt-missing', $img)], 0, 1],
    'andere Seite bleibt' => [[$b('axe:image-alt', $img, 'error', '/b/')], [$s('img-alt-missing', $img)], 1, 0],
    'anderes Element bleibt' => [[$b('axe:image-alt', '<img src="/b.jpg">')], [$s('img-alt-missing', $img)], 1, 0],
    'andere Regel bleibt' => [[$b('axe:color-contrast', $img)], [$s('img-alt-missing', $img)], 1, 0],
    'zwei gleiche Bilder, Server kennt eins' => [[$b('axe:image-alt', $img), $b('axe:image-alt', $img)], [$s('img-alt-missing', $img)], 1, 1],
    'axe und Sa11y zum selben Bild' => [[$b('axe:image-alt', $img), $b('MISSING_ALT', $img)], [$s('img-alt-missing', $img)], 0, 1],
    'Fehler verschwindet nicht hinter Hinweis' => [[$b('axe:video-caption', '<video src="a.mp4"></video>')], [$s('video-no-captions', '<video src="a.mp4"></video>', 'warning')], 1, 0],
    'Schreibweise von PHP und Browser' => [[$b('axe:frame-title', '<iframe allowfullscreen="" src="/ö?a=1&amp;b=2"></iframe>')], [$s('iframe-no-title', "<iframe src='/%C3%B6?a=1&amp;b=2' allowfullscreen></iframe>")], 0, 1],
    'Regel je Seite ohne Element' => [[$b('axe:page-has-heading-one', '<html lang="de">', 'warning')], [$s('h1-missing', '', 'warning')], 0, 1],
    'abgeschnittenes Tag bleibt' => [[$b('axe:image-alt', '<img src="/a')], [$s('img-alt-missing', '<img src="/a')], 1, 0],
] as $name => [$browser, $server, $rest, $same]) {
    ++$count;
    $r = \FriendsOfRedaxo\BitvTest\BitvDedupe::split($browser, $server);
    if (count($r['rest']) === $rest && count($r['same']) === $same) {
        echo "ok      Doppelte Befunde: $name\n";
    } else {
        ++$fail;
        echo "FEHLER  Doppelte Befunde: $name (" . count($r['rest']) . ' bleiben, ' . count($r['same']) . " doppelt)\n";
    }
}
++$count;
$unknown = array_diff(array_merge(...array_values((new ReflectionClassConstant(\FriendsOfRedaxo\BitvTest\BitvDedupe::class, 'SAME'))->getValue())), array_keys(BitvRules::RULES));
if ($unknown) {
    ++$fail;
    echo 'FEHLER  Doppelte Befunde: unbekannte Regeln ' . implode(', ', $unknown) . "\n";
} else {
    echo "ok      Doppelte Befunde: alle zugeordneten Regeln gibt es\n";
}

echo "\n$count Tests, $fail fehlgeschlagen\n";
exit($fail ? 1 : 0);
