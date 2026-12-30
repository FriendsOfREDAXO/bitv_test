<?php

/** BITV-Test: Chronik – was ist wann passiert (Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen), mit Wochendiagrammen. */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Http\Request;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvCharts;
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);
$clang = BitvService::clang(); // Chronik der gewählten Sprache
BitvEvents::backfill(); // beim ersten Öffnen die vorhandenen Läufe und Bewertungen nachtragen

$periods = ['7' => 'Letzte 7 Tage', '30' => 'Letzte 30 Tage', '90' => 'Letzte 90 Tage', 'all' => 'Alles'];
$type = Request::get('type', 'string', '');
$type = isset(BitvEvents::TYPES[$type]) ? $type : '';
$period = Request::get('period', 'string', '30');
$period = isset($periods[$period]) ? $period : '30';
$q = trim(Request::get('q', 'string', ''));
$pageNo = max(1, Request::get('p', 'int', 1));
$maxEvents = 1000;

$url = static fn (array $over = []): string => BitvTools::url('bitv_test/report/chronik', array_filter(array_merge(['type' => $type, 'period' => $period, 'q' => $q, 'p' => 1], $over), static fn ($v): bool => '' !== $v && '30' !== $v && 1 !== $v), false);

$filter = ['type' => $type, 'q' => $q];
if ('all' !== $period) {
    $filter['from'] = date('Y-m-d', strtotime('-' . (int) $period . ' days'));
}
$total = BitvEvents::count($filter, $clang);
$events = BitvEvents::list($filter, $maxEvents, 0, $clang);
// Nach Woche (Montag bis Sonntag) gruppieren, neueste Woche zuerst
$weeksList = [];
foreach ($events as $ev) {
    $ts = (int) strtotime((string) $ev['occurred_at']);
    $mon = strtotime('monday this week 00:00:00', $ts);
    $weeksList[$mon]['events'][] = $ev;
    $weeksList[$mon]['counts'][$ev['type']] = ($weeksList[$mon]['counts'][$ev['type']] ?? 0) + 1;
}
krsort($weeksList);

// Wochendiagramme
$w = BitvEvents::weekly(12, $clang);
$chartState = BitvCharts::lines('Fehler und Hinweise der automatischen Prüfung am Ende jeder Woche', $w['labels'], [
    'Fehler' => ['color' => '#d9534f', 'values' => $w['errors']],
    'Hinweise' => ['color' => '#d9a400', 'values' => $w['warnings']],
]);
$chartQuota = BitvCharts::lines('Erfüllungsgrad am Ende jeder Woche in Prozent', $w['labels'], [
    'Erfüllungsgrad' => ['color' => '#4c9aeb', 'values' => $w['quota']],
], 100, ' %');
$chartActivity = BitvCharts::bars('Was pro Woche passiert ist: Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen', $w['labels'], [
    'Gesamtläufe' => ['color' => '#4c9aeb', 'values' => $w['activity']['scan']],
    'Einzelprüfungen' => ['color' => '#8e6fcf', 'values' => $w['activity']['check']],
    'Seiten geändert' => ['color' => '#d9a400', 'values' => $w['activity']['changed']],
    'Bewertungen' => ['color' => '#4caf7d', 'values' => $w['activity']['rating']],
], 1300);

$how = ['ART_UPDATED' => 'Seite gespeichert', 'SLICE_ADDED' => 'Block hinzugefügt', 'SLICE_UPDATED' => 'Block geändert', 'SLICE_DELETED' => 'Block gelöscht'];
$chip = ['scan' => '', 'check' => '', 'changed' => 'ui-chip--warning', 'rating' => 'ui-chip--info', 'report' => 'ui-chip--ok'];
$text = static function (array $ev) use ($how, $e): string {
    $d = $ev['data'];
    switch ($ev['type']) {
        case 'scan':
            $o = (int) ($d['urls'] ?? 0) . ' Seiten geprüft, ' . (int) ($d['findings'] ?? 0) . ' Befunde';
            if (isset($d['fixed']) && null !== $d['fixed']) {
                $o .= ', <strong>' . (int) $d['fixed'] . ' behoben</strong>, <strong>' . (int) ($d['new'] ?? 0) . ' neu</strong>';
            }
            return $o . (!empty($d['trigger']) ? ' <span class="ui-muted">(' . $e((string) $d['trigger']) . ')</span>' : '');
        case 'check':
            return isset($d['errors']) ? (int) $d['errors'] . ' Fehler, ' . (int) $d['warnings'] . ' Hinweise' : (int) ($d['findings'] ?? 0) . ' Befunde';
        case 'changed':
            return $e($how[(string) ($d['how'] ?? '')] ?? 'Seite geändert') . ' <span class="ui-muted">(Stand der Prüfung dazu: Fragezeichen, bis neu geprüft)</span>';
        case 'rating':
            $r = BitvService::RATINGS;
            $old = '' !== (string) ($d['old'] ?? '') ? ($r[$d['old']][0] ?? $d['old']) : 'nicht geprüft';
            $new = '' !== (string) ($d['new'] ?? '') ? ($r[$d['new']][0] ?? $d['new']) : 'nicht geprüft';
            return 'Prüfschritt <code class="ui-nr">' . $e((string) ($d['number'] ?? '')) . '</code> ' . $e((string) ($d['title'] ?? '')) . ': ' . $e($old) . ' → <strong>' . $e($new) . '</strong>' . (!empty($d['note']) ? ', Notiz geändert' : '') . (($d['source'] ?? '') === 'auto' ? ' <span class="ui-muted">(automatisch)</span>' : '');
        default:
            return $e((string) ($d['text'] ?? ''));
    }
};
?>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Die Chronik zeigt nur Ereignisse dieser Sprache.') ?>
    <div class="ui-runs">
        <section class="ui-run" aria-labelledby="ch-1"><header class="ui-run-head"><h3 id="ch-1">Fehler und Hinweise</h3><span class="ui-chip">je Woche</span></header><?= $chartState ?></section>
        <section class="ui-run" aria-labelledby="ch-2"><header class="ui-run-head"><h3 id="ch-2">Erfüllungsgrad</h3><span class="ui-chip">je Woche</span></header><?= $chartQuota ?></section>
    </div>
    <section class="ui-run ui-run--wide" aria-labelledby="ch-3"><header class="ui-run-head"><h3 id="ch-3">Aktivität</h3><span class="ui-chip">je Woche</span></header><?= $chartActivity ?></section>

    <h3 class="ui-h">Ereignisse</h3>
    <form class="ui-listbar" method="get" action="<?= $e(Url::backendController()) ?>" role="search">
        <input type="hidden" name="page" value="bitv_test/report/chronik"><?= BitvTools::clangField() ?>
        <input type="hidden" name="type" value="<?= $e($type) ?>"><input type="hidden" name="period" value="<?= $e($period) ?>">
        <div class="ui-bar-main">
            <label class="ui-bar-search"><span class="sr-only">Ereignisse suchen</span><input type="search" class="rex-input" name="q" value="<?= $e($q) ?>" placeholder="Seite, Benutzer oder Text …" autocomplete="off"></label>
            <label class="ui-bar-field"><span>Art</span>
                <select class="rex-input" data-bitv-nav>
                    <option value="<?= $e($url(['type' => ''])) ?>"<?= '' === $type ? ' selected' : '' ?>>Alle</option>
                    <?php foreach (BitvEvents::TYPES as $k => $label): ?><option value="<?= $e($url(['type' => $k])) ?>"<?= $type === $k ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="ui-bar-field"><span>Zeitraum</span>
                <select class="rex-input" data-bitv-nav>
                    <?php foreach ($periods as $k => $label): $k = (string) $k; ?><option value="<?= $e($url(['period' => $k])) ?>"<?= $period === $k ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="ui-bar-end"><span class="ui-bar-count" role="status"><?= $total ?> Ereignis<?= 1 === $total ? '' : 'se' ?> in <?= count($weeksList) ?> Woche<?= 1 === count($weeksList) ? '' : 'n' ?></span></div>
    </form>

    <?php if (!$events): ?>
        <div class="ui-empty"><p class="ui-empty-title">Keine Ereignisse für diese Auswahl</p><p><a href="<?= $e(BitvTools::url('bitv_test/report/chronik')) ?>">Auswahl zurücksetzen</a></p></div>
    <?php else: ?>
    <?php $plural = ['scan' => ['Gesamtlauf', 'Gesamtläufe'], 'check' => ['Einzelprüfung', 'Einzelprüfungen'], 'changed' => ['Seitenänderung', 'Seitenänderungen'], 'rating' => ['Bewertung', 'Bewertungen'], 'report' => ['Bericht', 'Berichte']]; ?>
    <div class="ui-list">
    <?php $first = true; foreach ($weeksList as $mon => $wk):
        $sun = $mon + 6 * 86400; ?>
        <details class="ui-card ui-card--info ui-week">
            <summary>
                <span class="ui-card-main">
                    <span class="ui-card-title">KW <?= $e(date('W', $mon)) ?> <span class="ui-muted"><?= $e(date('d.m.', $mon)) ?> bis <?= $e(date('d.m.Y', $sun)) ?></span></span>
                    <span class="ui-meta">
                        <?php foreach ($plural as $k => [$one, $many]): if (!empty($wk['counts'][$k])): ?><span class="ui-chip <?= $chip[$k] ?? '' ?>"><?= (int) $wk['counts'][$k] ?> <?= $e(1 === $wk['counts'][$k] ? $one : $many) ?></span><?php endif; endforeach; ?>
                    </span>
                </span>
                <span class="ui-card-count"><strong><?= count($wk['events']) ?></strong> Ereignis<?= 1 === count($wk['events']) ? '' : 'se' ?></span>
                <span class="ui-chev" aria-hidden="true"></span>
            </summary>
            <div class="ui-card-body">
                <table class="ui-table ui-chronik">
                    <thead><tr><th scope="col">Zeit</th><th scope="col">Ereignis</th><th scope="col">Seite</th><th scope="col">Benutzer</th></tr></thead>
                    <tbody>
                    <?php foreach ($wk['events'] as $ev):
                        $ts = (int) strtotime((string) $ev['occurred_at']);
                        $art = $ev['article_id'] ? Article::get((int) $ev['article_id']) : null;
                        $path = '' !== (string) $ev['url'] ? (string) parse_url((string) $ev['url'], PHP_URL_PATH) : ''; ?>
                        <tr>
                            <td class="ui-sm-date"><?= $e(date('d.m.', $ts)) ?> <?= $e(date('H:i', $ts)) ?></td>
                            <td><span class="ui-chip <?= $chip[$ev['type']] ?? '' ?>"><?= $e(BitvEvents::TYPES[$ev['type']] ?? $ev['type']) ?></span> <?= $text($ev) ?></td>
                            <td><?php if ($art): ?><a href="<?= $e(BitvTools::editUrl((int) $ev['article_id'], (int) ($ev['clang_id'] ?? $clang) ?: $clang)) ?>"><?= $e($art->name) ?></a><?php elseif ('' !== $path): ?><span class="ui-sm-path"><?= $e($path) ?></span><?php else: ?><span class="ui-muted">–</span><?php endif; ?></td>
                            <td><?= '' !== (string) $ev['user_login'] ? $e((string) $ev['user_login']) : '<span class="ui-muted">–</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php $first = false; endforeach; ?>
    </div>
    <?php if ($total > $maxEvents): ?><p class="ui-field-help">Gezeigt werden die neuesten <?= $maxEvents ?> von <?= $total ?> Ereignissen. Grenzen Sie den Zeitraum oder die Art ein, um mehr zu sehen.</p><?php endif; ?>
    <?php endif; ?>
</div>
