<?php

/** BITV-Test: Prüfliste – alle Prüfschritte des Katalogs (EN 301 549 und WCAG-2.2-Ergänzungen) mit Stand. */

use Redaxo\Core\Http\Response;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

BitvService::ensureCatalog();
$e = static fn (?string $s): string => escape((string) $s);
$results = BitvService::results();
$steps = BitvService::steps(null, true);
$labels = BitvService::principles();
$types = ['manual' => 'manuell', 'semi_automatic' => 'teilautomatisch', 'sa11y_related' => 'mit Sa11y'];
$isExtra = static fn (array $s): bool => str_contains((string) $s['title'], '(WCAG 2.2)') || '6_duties' === $s['principle'] || 'AAA' === $s['wcag_level'];

$groups = [];
foreach ($steps as $s) {
    $groups[$s['principle']][] = $s;
}
$total = count($steps);
$extra = count(array_filter($steps, $isExtra));
$group = ['passed' => 'ok', 'mostly_passed' => 'ok', 'partially_passed' => 'mid', 'mostly_failed' => 'bad', 'failed' => 'bad', 'not_applicable' => 'na'];
$chipFor = ['ok' => 'ui-chip--ok', 'mid' => 'ui-chip--warning', 'bad' => 'ui-chip--error', 'na' => '', 'open' => ''];
$counts = ['open' => 0, 'ok' => 0, 'mid' => 0, 'bad' => 0, 'na' => 0];
foreach ($steps as $s) {
    $r = $results[(int) $s['id']] ?? null;
    ++$counts[$r ? ($group[$r['rating']] ?? 'open') : 'open'];
}
?>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Der Stand der Prüfschritte gilt nur für diese Sprache.') ?>
    <div class="ui-listbar hidden-print">
        <div class="ui-bar-main">
            <label class="ui-bar-search"><span class="sr-only">Prüfschritte durchsuchen</span><input type="search" class="rex-input" id="ui-pq" placeholder="Suchen: Nummer, Titel, Notiz …" autocomplete="off"></label>
            <label class="ui-bar-field"><span>Stand</span>
                <select class="rex-input" id="ui-pf">
                    <?php foreach (['all' => ['Alle', $total], 'open' => ['Offen', $counts['open']], 'ok' => ['Erfüllt', $counts['ok']], 'mid' => ['Teilweise', $counts['mid']], 'bad' => ['Nicht erfüllt', $counts['bad']], 'na' => ['Nicht anwendbar', $counts['na']]] as $k => [$label, $n]): ?>
                        <option value="<?= $k ?>"><?= $e($label) ?> (<?= (int) $n ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="ui-bar-end">
            <span class="ui-bar-count" id="ui-pcount" role="status" aria-live="polite"></span>
            <a class="rex-button" href="#" data-bitv-print><i class="rex-icon fa-solid fa-print"></i> Drucken / als PDF</a>
        </div>
    </div>
    <details class="ui-help hidden-print">
        <summary>Über den Katalog</summary>
        <ul>
            <li><strong><?= $total - $extra ?> Prüfschritte</strong> zur EN 301 549 (Web), gegliedert nach dem Vorbild des BITV-Tests der BIK. Titel, Ziele und Anleitungen sind eigene Formulierungen.</li>
            <li><strong><?= $extra ?> Ergänzungen:</strong> sechs aus WCAG 2.2 (im Titel gekennzeichnet), vier Pflichtangaben nach BITV 2.0 (Erklärung, Feedback, Leichte Sprache, Gebärdensprache) und freiwillige AAA-Kriterien (erst sichtbar, wenn in den Einstellungen die Stufe AAA gewählt ist).</li>
            <li>Die Kapitel 5, 6, 7, 11 und 12 betreffen vor allem Software, Echtzeit-Kommunikation, Medienplayer und Dokumentation und sind für reine Websites meist „nicht anwendbar“.</li>
        </ul>
    </details>

    <?php foreach ($labels as $key => $label):
        if (empty($groups[$key])) { continue; } ?>
    <section class="ui-plist" aria-labelledby="ui-pl-<?= $e($key) ?>">
        <h3 class="ui-h" id="ui-pl-<?= $e($key) ?>"><?= $e($label) ?> <span class="ui-fine-inline"><?= count($groups[$key]) ?> Prüfschritte</span></h3>
        <div class="ui-table-wrap">
            <table class="ui-table">
                <thead><tr><th scope="col">Nr.</th><th scope="col">Prüfschritt</th><th scope="col">Art</th><th scope="col">Stand</th><th scope="col">Notiz</th></tr></thead>
                <tbody>
                <?php foreach ($groups[$key] as $s):
                    $r = $results[(int) $s['id']] ?? null;
                    $cov = BitvScanner::COVERAGE[$s['bitv_number']] ?? null;
                    $grp = $r ? ($group[$r['rating']] ?? 'open') : 'open';
                    $stateText = $r ? (BitvService::RATINGS[$r['rating']][0] ?? $r['rating']) : 'offen';
                    $note = (string) ($r['notes'] ?? ''); ?>
                    <tr data-group="<?= $grp ?>" data-search="<?= $e(mb_strtolower($s['bitv_number'] . ' ' . $s['title'] . ' ' . $note)) ?>">
                        <td><code class="ui-nr"><?= $e($s['bitv_number']) ?></code></td>
                        <td><span class="ui-sm-text"><span class="ui-sm-title"><?= $e($s['title']) ?></span><span class="ui-sm-path">WCAG <?= $e($s['wcag_reference'] ?: '–') ?> · Stufe <?= $e($s['wcag_level']) ?></span></span></td>
                        <td><span class="ui-chip"><?= $cov ? ('full' === $cov ? 'automatisch' : 'teilweise automatisch') : 'manuell' ?></span></td>
                        <td><span class="ui-chip <?= $chipFor[$grp] ?>"><?= $e($stateText) ?></span></td>
                        <td class="ui-plist-note"><?= $e($note) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endforeach; ?>
</div>
<script nonce="<?= Response::getNonce() ?>">
(function () {
    var rows = Array.prototype.slice.call(document.querySelectorAll('.ui-plist tbody tr')), f = 'all', q = '', info = document.getElementById('ui-pcount');
    function apply() {
        var shown = 0;
        rows.forEach(function (r) { var ok = (f === 'all' || r.dataset.group === f) && (!q || r.dataset.search.indexOf(q) !== -1); r.hidden = !ok; if (ok) { shown++; } });
        document.querySelectorAll('.ui-plist').forEach(function (s) { s.hidden = !s.querySelector('tbody tr:not([hidden])'); });
        if (info) { info.textContent = shown === rows.length ? '' : shown + ' von ' + rows.length + ' Prüfschritten'; }
    }
    var sf = document.getElementById('ui-pf');
    if (sf) { sf.addEventListener('change', function () { f = sf.value; apply(); }); }
    var sq = document.getElementById('ui-pq');
    if (sq) { sq.addEventListener('input', function () { q = sq.value.trim().toLowerCase(); apply(); }); }
}());
</script>
