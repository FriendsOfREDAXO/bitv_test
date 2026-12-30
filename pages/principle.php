<?php

/** BITV-Test: Prüfschritte eines WCAG-Prinzips bewerten (ein Tab je Prinzip, siehe BitvTestAddon). */

use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\View\Message;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

$principle = BitvService::principleByPageKey((string) Controller::getCurrentPagePart(3));
if (null === $principle) {
    echo Message::error('Unbekannte Seite.');
    return;
}
$labels = BitvService::principles();

$message = BitvService::handleSave($principle);
if (null !== $message && '' !== Request::post('bitv_ajax', 'string', '')) {
    // Autosave: nur die neuen Prozentwerte zurückgeben (schnell, ohne die Seite neu zu zeichnen)
    $badge = static fn (array $p): array => ['class' => BitvTools::quotaClass($p['quota']), 'text' => null === $p['quota'] ? '–' : $p['quota'] . ' %'];
    $all = BitvService::progress();
    $badges = ['test' => $badge($all), 'menu' => $badge($all)];
    foreach (array_keys(BitvService::principles()) as $k) {
        $badges[BitvService::pageKey($k)] = $badge(BitvService::progress($k));
    }
    $mine = BitvService::progress($principle);
    $badges['panel'] = $badge($mine);
    Response::cleanOutputBuffers();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => '' === $message, 'error' => $message, 'badges' => $badges, 'checked' => $mine['checked'], 'total' => $mine['total']]);
    exit;
}
if ('' === $message) {
    echo Message::success('Bewertungen gespeichert.');
} elseif (null !== $message) {
    echo Message::error($message);
}

$steps = BitvService::steps($principle);
$results = BitvService::results();
$canEdit = BitvService::canEdit();
$progress = BitvService::progress($principle);
$token = CsrfToken::factory(BitvService::CSRF_ID);
$levelLabel = ['A' => 'label-default', 'AA' => 'label-primary', 'AAA' => 'label-success'];
$typeLabel = ['manual' => 'manuell', 'semi_automatic' => 'halbautomatisch', 'sa11y_related' => 'Sa11y-bezogen'];
// Wer hat zuletzt was geändert? Benutzer-Login und Verlauf je Prüfschritt
$logins = [];
foreach (Sql::factory()->getArray('SELECT id, login FROM ' . Core::TABLE_PREFIX . 'user') as $u) {
    $logins[(int) $u['id']] = $u['login'];
}
$history = [];
foreach (Sql::factory()->getArray('SELECT catalog_id, rating_old, rating_new, note_changed, source, user_login, changed_at FROM ' . Core::TABLE_PREFIX . 'bitv_test_history' . ' WHERE test_id = :t ORDER BY id DESC', ['t' => BitvService::runId()]) as $h) {
    if (count($history[(int) $h['catalog_id']] ?? []) < 6) {
        $history[(int) $h['catalog_id']][] = $h;
    }
}
$ratingLabel = static fn (?string $k): string => $k ? (BitvService::RATINGS[$k][0] ?? $k) : 'nicht geprüft';
$stamp = static fn (?string $d): string => $d ? date('d.m.Y \u\m H:i', (int) strtotime($d)) . ' Uhr' : '';
// Statussymbol je Bewertung (schneller Überblick beim Scrollen)
$icon = [
    'passed' => ['fa-solid fa-circle-check', 'bitv-st-ok', 'erfüllt'],
    'mostly_passed' => ['fa-solid fa-circle-check', 'bitv-st-ok', 'eher erfüllt'],
    'partially_passed' => ['fa-solid fa-circle-half-stroke', 'bitv-st-mid', 'teilweise erfüllt'],
    'mostly_failed' => ['fa-solid fa-circle-xmark', 'bitv-st-bad', 'eher nicht erfüllt'],
    'failed' => ['fa-solid fa-circle-xmark', 'bitv-st-bad', 'nicht erfüllt'],
    'not_applicable' => ['fa-solid fa-circle-minus', 'bitv-st-na', 'nicht anwendbar'],
];

$group = ['passed' => 'ok', 'mostly_passed' => 'ok', 'partially_passed' => 'mid', 'mostly_failed' => 'bad', 'failed' => 'bad', 'not_applicable' => 'na'];
$e = static fn (?string $v): string => BitvTools::e($v);
$counts = ['open' => 0, 'ok' => 0, 'mid' => 0, 'bad' => 0, 'na' => 0];
foreach ($steps as $s) {
    $r = $results[(int) $s['id']] ?? null;
    ++$counts[$r ? ($group[$r['rating']] ?? 'open') : 'open'];
}
$pct = $progress['total'] ? (int) round($progress['checked'] / $progress['total'] * 100) : 0;
?>
<noscript><style nonce="<?= Response::getNonce() ?>">.bitv-ui .ui-step-body[hidden] { display: block; } .bitv-ui .ui-step-toggle { display: none; }</style></noscript>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Bewertungen und Notizen gelten nur für diese Sprache. Jede Sprache wird getrennt geprüft.') ?>
    <div class="ui-progress">
        <strong class="bitv-count"><?= (int) $progress['checked'] ?> von <?= (int) $progress['total'] ?> geprüft</strong>
        <span class="ui-bar" role="img" aria-label="<?= $pct ?> Prozent der Schritte bewertet"><span class="ui-bar-fill bitv-w<?= $pct ?>"></span></span>
        <span class="ui-fine-inline">Erfüllungsgrad</span> <?= BitvTools::badge($progress['quota'], 'panel') ?>
    </div>

    <div class="ui-listbar" data-steps-filter>
        <div class="ui-bar-main">
            <label class="ui-bar-search"><span class="sr-only">Prüfschritte durchsuchen</span><input type="search" class="rex-input" id="ui-sq" placeholder="Suchen: Nummer, Titel, Ziel …" autocomplete="off"></label>
            <label class="ui-bar-field"><span>Stand</span>
                <select class="rex-input" id="ui-sf">
                    <?php foreach (['all' => ['Alle', count($steps)], 'open' => ['Offen', $counts['open']], 'ok' => ['Erfüllt', $counts['ok']], 'mid' => ['Teilweise', $counts['mid']], 'bad' => ['Nicht erfüllt', $counts['bad']], 'na' => ['Nicht anwendbar', $counts['na']]] as $k => [$label, $n]): ?>
                        <option value="<?= $k ?>" data-label="<?= $e($label) ?>" data-n="<?= $k ?>"><?= $e($label) ?> (<?= (int) $n ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="ui-check ui-bar-check"><input type="checkbox" data-k="manual"> Nur manuell prüfbar</label>
            <label class="ui-check ui-bar-check"><input type="checkbox" data-k="note"> Mit Notiz</label>
        </div>
        <div class="ui-bar-end"><span class="ui-bar-count" id="ui-scount" role="status" aria-live="polite"></span></div>
    </div>

    <form action="<?= $e(BitvTools::here()) ?>" method="post" data-bitv-autosave="bitv_action=save" data-bitv-json>
        <input type="hidden" name="bitv_action" value="save"><?= BitvTools::clangField() ?><?= $token->getHiddenField() ?>
        <div class="ui-steps" id="ui-steps">
        <?php foreach ($steps as $s):
            $id = (int) $s['id'];
            $r = $results[$id] ?? null;
            [$ic, $icClass, $icText] = $r ? $icon[$r['rating']] : ['fa-regular fa-circle', 'bitv-st-open', 'noch nicht geprüft'];
            $grp = $r ? ($group[$r['rating']] ?? 'open') : 'open';
            $cov = BitvScanner::COVERAGE[$s['bitv_number']] ?? null;
            $hasNote = '' !== trim((string) ($r['notes'] ?? ''));
            $by = $r ? ('auto' === ($r['source'] ?? 'manual') ? 'Automatik' : ($logins[(int) $r['reviewer_id']] ?? 'unbekannt')) : '';
            $searchText = mb_strtolower($s['bitv_number'] . ' ' . $s['title'] . ' ' . $s['goal'] . ' ' . $s['wcag_reference']); ?>
            <article class="ui-step" data-rating="<?= $e($r['rating'] ?? '') ?>" data-group="<?= $grp ?>" data-kind="<?= $cov ? 'auto' : 'manual' ?>" data-note="<?= $hasNote ? '1' : '0' ?>" data-search="<?= $e($searchText) ?>">
                <span class="bitv-col-status ui-step-status"><i class="rex-icon <?= $ic ?> <?= $icClass ?>" aria-hidden="true"></i><span class="sr-only"><?= $e($icText) ?></span></span>
                <div class="ui-step-main">
                    <div class="ui-step-head">
                        <code class="ui-nr"><?= $e($s['bitv_number']) ?></code>
                        <strong class="ui-step-title"><?= $e($s['title']) ?></strong>
                        <span class="ui-chip" title="WCAG-Konformitätsstufe">Stufe <?= $e($s['wcag_level']) ?></span>
                        <?php if (!$cov): ?><span class="ui-chip" title="Dieser Schritt lässt sich nicht automatisch prüfen.">nur manuell</span>
                        <?php else: ?><span class="ui-chip" title="<?= 'full' === $cov ? 'Der Prüflauf kann diesen Schritt vollständig bewerten.' : 'Der Prüflauf erkennt nur Teilaspekte, bitte ergänzen Sie manuell.' ?>"><?= 'full' === $cov ? 'automatisch' : 'teilweise automatisch' ?></span><?php endif; ?>
                        <?php if ($hasNote): ?><span class="ui-chip ui-chip--new" title="Zu diesem Schritt gibt es eine Notiz">Notiz</span><?php endif; ?>
                    </div>
                    <p class="ui-step-goal"><?= $e($s['goal']) ?></p>
                </div>
                <div class="ui-step-rate">
                    <label class="sr-only" for="rating-<?= $id ?>">Bewertung zu <?= $e($s['bitv_number']) ?></label>
                    <select class="rex-input" id="rating-<?= $id ?>" name="rating[<?= $id ?>]"<?= $canEdit ? '' : ' disabled' ?>>
                        <option value="">Nicht geprüft</option>
                        <?php foreach (BitvService::RATINGS as $key => [$label]): ?><option value="<?= $key ?>"<?= $r && $r['rating'] === $key ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                    </select>
                    <?php if ($r): ?><span class="ui-fine" title="Wer die Bewertung zuletzt geändert hat"><?= $e($by) ?> · <?= $e(date('d.m.Y', (int) strtotime((string) $r['review_date']))) ?></span><?php endif; ?>
                    <button type="button" class="ui-linkbtn ui-step-toggle" aria-expanded="false" aria-controls="step-body-<?= $id ?>">Anleitung und Notiz</button>
                </div>
<div class="ui-step-body" id="step-body-<?= $id ?>" hidden>
                            <h4>So prüfen Sie</h4>
                            <p><?= $e($s['instructions']) ?></p>
                            <p class="ui-fine">WCAG <?= $e($s['wcag_reference']) ?><?= BitvBrowser::covers($s['bitv_number']) ? ' · die Genaue Prüfung (axe-core, Sa11y) liefert Hinweise zu diesem Schritt' : '' ?>
                                <?= ($r['source'] ?? 'manual') === 'auto' ? ' · <a href="' . $e(BitvTools::url('bitv_test/website/findings', ['step' => $s['bitv_number']], false)) . '">Befunde der automatischen Prüfung ansehen</a>' : '' ?></p>
                            <h4><label for="notes-<?= $id ?>">Befund / Notiz</label></h4>
                            <textarea class="rex-input" id="notes-<?= $id ?>" rows="3" name="notes[<?= $id ?>]"<?= $canEdit ? '' : ' disabled' ?>><?= $e((string) ($r['notes'] ?? '')) ?></textarea>
                            <?php if (!empty($history[$id])): ?>
                                <h4>Verlauf</h4>
                                <ul class="ui-history">
                                <?php foreach ($history[$id] as $h): ?>
                                    <li><?= $e($stamp($h['changed_at'])) ?> · <strong><?= $e($h['user_login'] ?: ('auto' === $h['source'] ? 'automatische Prüfung' : 'unbekannt')) ?></strong>: <?= $e($ratingLabel($h['rating_old'])) ?> → <?= $e($ratingLabel($h['rating_new'])) ?><?= (int) $h['note_changed'] ? ' (Notiz geändert)' : '' ?></li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ($canEdit): ?>
            <div class="ui-savebar"><button class="rex-button bitv-save" data-variant="primary" type="submit">Speichern</button><span class="bitv-autohint"><i class="rex-icon fa-solid fa-circle-check" aria-hidden="true"></i> Änderungen werden automatisch gespeichert</span></div>
        <?php endif; ?>
    </form>
</div>
<script nonce="<?= Response::getNonce() ?>">
(function () {
    var wrap = document.getElementById('ui-steps'); if (!wrap) { return; }
    var steps = Array.prototype.slice.call(wrap.querySelectorAll('.ui-step')), f = 'all', kinds = {}, q = '', info = document.getElementById('ui-scount');
    var GROUP = { passed: 'ok', mostly_passed: 'ok', partially_passed: 'mid', mostly_failed: 'bad', failed: 'bad', not_applicable: 'na', '': 'open' };
    function recount() {
        var n = { all: steps.length, open: 0, ok: 0, mid: 0, bad: 0, na: 0 };
        steps.forEach(function (s) { n[s.dataset.group]++; });
        document.querySelectorAll('option[data-n]').forEach(function (el) { el.textContent = el.dataset.label + ' (' + n[el.dataset.n] + ')'; });
    }
    function apply() {
        var shown = 0;
        steps.forEach(function (s) {
            var ok = (f === 'all' || s.dataset.group === f) && (!kinds.manual || s.dataset.kind === 'manual') && (!kinds.note || s.dataset.note === '1') && (!q || s.dataset.search.indexOf(q) !== -1);
            s.hidden = !ok; if (ok) { shown++; }
        });
        if (info) { info.textContent = shown === steps.length ? steps.length + ' Schritte' : shown + ' von ' + steps.length + ' Schritten'; }
    }
    var sf = document.getElementById('ui-sf');
    if (sf) { sf.addEventListener('change', function () { f = sf.value; apply(); }); }
    document.querySelectorAll('[data-k]').forEach(function (b) {
        b.addEventListener('change', function () { kinds[b.dataset.k] = b.checked; apply(); });
    });
    wrap.addEventListener('click', function (ev) {
        var b = ev.target.closest('.ui-step-toggle'); if (!b) { return; }
        var panel = document.getElementById(b.getAttribute('aria-controls')), open = panel.hidden;
        panel.hidden = !open; b.setAttribute('aria-expanded', open ? 'true' : 'false');
        b.textContent = open ? 'Anleitung ausblenden' : 'Anleitung und Notiz';
    });
    var sq = document.getElementById('ui-sq');
    if (sq) { sq.addEventListener('input', function () { q = sq.value.trim().toLowerCase(); apply(); }); }
    // Bewertung geändert: Gruppe der Karte nachführen, Zähler neu rechnen (der Filter wirkt erst beim nächsten Klick, damit die Karte nicht unter dem Finger verschwindet)
    wrap.addEventListener('change', function (ev) {
        var sel = ev.target.closest('select[name^="rating["]'); if (!sel) { return; }
        var card = sel.closest('.ui-step'); card.dataset.rating = sel.value; card.dataset.group = GROUP[sel.value] || 'open';
        recount();
    });
    recount(); apply();
}());
</script>
