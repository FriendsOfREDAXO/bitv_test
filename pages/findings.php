<?php

/**
 * BITV-Test: Befunde der Schnellprüfung (Server) und der Genauen Prüfung (Browser) als einheitliche Kartenliste:
 * Filter-Pillen mit Zahlen, Suche, Sortierung, je Karte Was/Wie schlimm/Wie viele/So beheben Sie es/Wo.
 */

use Redaxo\Core\Http\Response;
use Redaxo\Core\Http\Request;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvFindings;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);
$clang = BitvService::clang();
$last = BitvService::lastScanId($clang);
$bsum = BitvBrowser::summary();

$source = Request::get('source', 'string', 'all');
$source = in_array($source, ['all', 'server', 'browser'], true) ? $source : 'all';
$sev = Request::get('severity', 'string', '');
$sev = in_array($sev, ['error', 'warning', 'info'], true) ? $sev : '';
$step = Request::get('step', 'string', '');
$onlyNew = 1 === Request::get('new', 'int', 0);
$sort = Request::get('sort', 'string', 'severity');
$sort = in_array($sort, ['severity', 'count', 'step'], true) ? $sort : 'severity';

$current = ['source' => $source, 'severity' => $sev, 'step' => $step, 'new' => $onlyNew ? 1 : '', 'sort' => $sort];
$url = static function (array $over) use ($current): string {
    $p = array_filter(array_merge($current, $over), static fn ($v): bool => '' !== $v && 'all' !== $v && 'severity' !== $v);
    return BitvTools::url('bitv_test/website/findings', $p, false);
};
$pill = static function (string $label, ?int $n, string $href, bool $active, string $class = '') use ($e): string {
    return '<a class="ui-pill' . ($active ? ' is-active' : '') . ('' !== $class ? ' ' . $class : '') . '" href="' . $e($href) . '"' . ($active ? ' aria-current="true"' : '') . '>' . $e($label) . (null !== $n ? ' <span class="ui-pill-n">' . $n . '</span>' : '') . '</a>';
};

$all = BitvFindings::cards($clang);
$startUrl = BitvTools::url('bitv_test/website/frontend');

if (!$all) {
    ?>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Die Befunde gehören zum Lauf dieser Sprache.') ?>
    <div class="ui-empty">
        <p class="ui-empty-title"><?= $last || $bsum['pages'] ? 'Keine Befunde' : 'Noch keine Prüfung gelaufen' ?></p>
        <p><?= $last || $bsum['pages'] ? 'Der letzte Lauf hat nichts gefunden. Das ist ein gutes Zeichen, ersetzt aber nicht die manuelle Prüfung.' : 'Starten Sie die erste Prüfung. Sie dauert je nach Größe der Website einige Minuten.' ?></p>
        <p><a class="rex-button" data-variant="primary" href="<?= $e($startUrl) ?>">Prüfung starten</a></p>
    </div>
</div>
    <?php
    return;
}

$browserAll = BitvFindings::cards($clang, true); // Genaue Prüfung vollständig, auch was die Schnellprüfung schon meldet
$both = array_sum(array_column($all, 'both'));
$pool = 'browser' === $source ? $browserAll : $all;
$bySource = BitvFindings::filter($pool, $source);
$cnt = BitvFindings::counts($bySource);
$cntAll = ['server' => BitvFindings::counts($all)['server'], 'browser' => BitvFindings::counts($browserAll)['browser']];
$cards = BitvFindings::filter($pool, $source, $sev, $step, $onlyNew, $sort);
$sevLabel = ['error' => 'Fehler', 'warning' => 'Hinweis', 'info' => 'Info'];
$srcLabel = ['server' => 'Schnellprüfung', 'browser' => 'Genaue Prüfung'];
$total = array_sum(array_column($cards, 'count'));
?>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Die Befunde gehören zum Lauf dieser Sprache.') ?>
    <div class="ui-listbar">
        <div class="ui-bar-main">
            <label class="ui-bar-search"><span class="sr-only">Befunde durchsuchen</span><input type="search" class="rex-input" id="ui-q" placeholder="Suchen: Titel, Seite, Prüfschritt …" autocomplete="off"></label>
            <label class="ui-bar-field"><span>Schweregrad</span>
                <select class="rex-input" data-bitv-nav>
                    <option value="<?= $e($url(['severity' => ''])) ?>"<?= '' === $sev ? ' selected' : '' ?>>Alle (<?= (int) $cnt['all'] ?>)</option>
                    <option value="<?= $e($url(['severity' => 'error'])) ?>"<?= 'error' === $sev ? ' selected' : '' ?>>Fehler (<?= (int) $cnt['error'] ?>)</option>
                    <option value="<?= $e($url(['severity' => 'warning'])) ?>"<?= 'warning' === $sev ? ' selected' : '' ?>>Hinweise (<?= (int) $cnt['warning'] ?>)</option>
                    <option value="<?= $e($url(['severity' => 'info'])) ?>"<?= 'info' === $sev ? ' selected' : '' ?>>Info (<?= (int) $cnt['info'] ?>)</option>
                </select>
            </label>
            <?php if ($cntAll['server'] && $cntAll['browser']): ?>
            <label class="ui-bar-field"><span>Quelle</span>
                <select class="rex-input" data-bitv-nav>
                    <option value="<?= $e($url(['source' => 'all'])) ?>"<?= 'all' === $source ? ' selected' : '' ?>>Alle</option>
                    <option value="<?= $e($url(['source' => 'server'])) ?>"<?= 'server' === $source ? ' selected' : '' ?>>Schnellprüfung (<?= (int) $cntAll['server'] ?>)</option>
                    <option value="<?= $e($url(['source' => 'browser'])) ?>"<?= 'browser' === $source ? ' selected' : '' ?>>Genaue Prüfung (<?= (int) $cntAll['browser'] ?>)</option>
                </select>
            </label>
            <?php endif; ?>
            <label class="ui-bar-field"><span>Sortierung</span>
                <select class="rex-input" data-bitv-nav>
                    <option value="<?= $e($url(['sort' => 'severity'])) ?>"<?= 'severity' === $sort ? ' selected' : '' ?>>Schweregrad</option>
                    <option value="<?= $e($url(['sort' => 'count'])) ?>"<?= 'count' === $sort ? ' selected' : '' ?>>Häufigkeit</option>
                    <option value="<?= $e($url(['sort' => 'step'])) ?>"<?= 'step' === $sort ? ' selected' : '' ?>>Prüfschritt</option>
                </select>
            </label>
            <?php if ($cnt['new'] > 0 || $onlyNew): ?>
            <label class="ui-check ui-bar-check"><input type="checkbox" data-bitv-href="<?= $e($url(['new' => $onlyNew ? '' : 1])) ?>"<?= $onlyNew ? ' checked' : '' ?>> Nur neue (<?= (int) $cnt['new'] ?>)</label>
            <?php endif; ?>
        </div>
        <div class="ui-bar-end">
            <span class="ui-bar-count" id="ui-count" role="status" aria-live="polite"><?= count($cards) ?> Gruppen · <?= $total ?> Befunde<?= '' !== $step ? ' · Prüfschritt ' . $e($step) . ' (<a href="' . $e($url(['step' => ''])) . '">Filter aufheben</a>)' : '' ?></span>
            <?php if ('' !== ($stamp = BitvTools::lastScanStamp($clang))): ?><span class="ui-bar-meta"><?= $e($stamp) ?></span><?php endif; ?>
            <button type="button" class="rex-button" id="ui-toggle" aria-pressed="false">Alle aufklappen</button>
        </div>
    </div>

    <?php if (!$cards): ?>
        <div class="ui-empty"><p class="ui-empty-title">Nichts für diese Auswahl</p><p><a href="<?= $e(BitvTools::url('bitv_test/website/findings')) ?>">Alle Befunde anzeigen</a></p></div>
    <?php endif; ?>

    <?php if ('all' === $source && $both > 0): ?>
    <p class="ui-fine"><?= 1 === $both ? '1 Befund haben beide Prüfungen gefunden. Er zählt' : $both . ' Befunde haben beide Prüfungen gefunden. Sie zählen' ?> hier nur einmal.</p>
    <?php endif; ?>

    <div class="ui-list" id="ui-list">
    <?= BitvFindings::renderCards($cards, static fn (string $st): string => $url(['step' => $st])) ?>
    </div>
</div>
<script nonce="<?= Response::getNonce() ?>">
(function () {
    var q = document.getElementById('ui-q'), list = document.getElementById('ui-list'), count = document.getElementById('ui-count'), toggle = document.getElementById('ui-toggle');
    if (!list) { return; }
    var cards = Array.prototype.slice.call(list.querySelectorAll('.ui-card')), base = count ? count.innerHTML : '';
    if (q) {
        q.addEventListener('input', function () {
            var t = q.value.trim().toLowerCase(), shown = 0;
            cards.forEach(function (c) { var ok = !t || c.getAttribute('data-search').indexOf(t) !== -1; c.hidden = !ok; if (ok) { shown++; } });
            if (count) { count.innerHTML = t ? shown + ' von ' + cards.length + ' Gruppen passen zu „' + t.replace(/[<>&]/g, '') + '“' : base; }
        });
    }
    if (toggle) {
        toggle.addEventListener('click', function () {
            var open = toggle.getAttribute('aria-pressed') !== 'true';
            cards.forEach(function (c) { if (!c.hidden) { c.open = open; } });
            toggle.setAttribute('aria-pressed', open ? 'true' : 'false');
            toggle.textContent = open ? 'Alle zuklappen' : 'Alle aufklappen';
        });
    }
}());
</script>
