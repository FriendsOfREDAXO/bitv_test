<?php

/** BITV-Test: Prüflauf – ganze Website oder einzelne Seiten prüfen (Befunde: eigener Reiter). */

use FriendsOfRedaxo\BitvTest\BitvFindings;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => rex_escape((string) $s);
$csrf = rex_csrf_token::factory('bitv_test_scan');
$canScan = rex::getUser()?->isAdmin() || rex::getUser()?->hasPerm('bitv_test[frontend]');
$clang = BitvService::clang(); // Sprache dieses Laufs (Parameter clang, wird von Formular und Ajax-Aufrufen mitgeführt)
$self = BitvTools::url('bitv_test/website/frontend', [], false);
$single = null;

// Schrittweiser Lauf für die Fortschrittsanzeige: jede Anfrage dauert nur wenige Sekunden (Server-Zeitlimit)
if ($canScan && 'POST' === rex_request::server('REQUEST_METHOD', 'string') && '' !== rex_post('bitv_scan_ajax', 'string', '')) {
    rex_response::cleanOutputBuffers();
    header('Content-Type: application/json; charset=utf-8');
    if (!$csrf->isValid()) {
        http_response_code(403);
        echo json_encode(['error' => 'csrf']);
        exit;
    }
    if ('begin' === rex_post('bitv_scan_ajax', 'string')) {
        $id = BitvScanner::beginRun('manuell', $clang);
        echo json_encode(['scan' => $id] + BitvService::withClang($clang, static fn (): array => BitvScanner::stepRun($id, 1)));
    } elseif ('cancel' === rex_post('bitv_scan_ajax', 'string')) {
        if (BitvScanner::runAllowed(rex_post('scan', 'int', 0))) {
            BitvScanner::cancelRun(rex_post('scan', 'int', 0));
        }
        echo json_encode(['ok' => true]);
    } else {
        echo json_encode(BitvScanner::runAllowed(rex_post('scan', 'int', 0)) ? BitvService::withClang($clang, static fn (): array => BitvScanner::stepRun(rex_post('scan', 'int', 0), 10)) : ['done' => 0, 'total' => 0, 'findings' => 0, 'finished' => true]);
    }
    exit;
}

if ($canScan && 'POST' === rex_request::server('REQUEST_METHOD', 'string') && '' !== rex_post('bitv_scan', 'string', '')) {
    if (!$csrf->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } elseif ('single' === rex_post('bitv_scan', 'string')) {
        $res = BitvScanner::runSelected(array_filter(explode(',', rex_post('bitv_articles', 'string', ''))), $clang);
        if (is_int($res)) {
            $single = $res;
        } else {
            echo rex_view::warning($e($res));
        }
    } else {
        $id = BitvScanner::run('manuell', 100, $clang);
        $row = rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $id])[0] ?? [];
        echo rex_view::success('Prüflauf beendet: ' . (int) ($row['urls_done'] ?? 0) . ' Seiten, ' . (int) ($row['findings_total'] ?? 0) . ' Befunde (' . (int) ($row['findings_new'] ?? 0) . ' neu). ' . $e((string) ($row['note'] ?? '')));
    }
}

$lastId = BitvService::lastScanId($clang);
$last = null === $lastId ? null : (rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $lastId])[0] ?? null);
$urls = BitvScanner::collectUrls($clang);
$max = (int) BitvSettings::get('max_urls');
$checkedUrls = [];
foreach (rex_sql::factory()->getArray('SELECT DISTINCT url FROM ' . rex::getTable('bitv_test_pages') . ' WHERE clang_id = :c', ['c' => $clang]) as $r) {
    $checkedUrls[(string) $r['url']] = true;
}
$coverage = count(array_filter($urls, static fn (array $u): bool => isset($checkedUrls[(string) ($u['url'] ?? '')])));

$singleHtml = '';
if (null !== $single) {
    $row = rex_sql::factory()->getArray('SELECT s.*, (SELECT url FROM ' . rex::getTable('bitv_test_findings') . ' f WHERE f.scan_id = s.id LIMIT 1) first_url FROM ' . rex::getTable('bitv_test_scans') . ' s WHERE id = :i', ['i' => $single])[0] ?? [];
    $cardsSingle = BitvFindings::cardsForScan($single);
    $g = ['rows' => array_sum(array_column($cardsSingle, 'count'))];
    $path = '' !== (string) ($row['first_url'] ?? '') ? (string) parse_url((string) $row['first_url'], PHP_URL_PATH) : '';
    $singleHtml = '<section class="ui-run ui-run--wide ui-run--result" id="ui-single-result" aria-labelledby="ui-single-h">'
        . '<header class="ui-run-head"><h3 id="ui-single-h">Ergebnis der Einzelprüfung</h3><span class="ui-chip ' . ($g['rows'] ? 'ui-chip--warning' : 'ui-chip--ok') . '">' . (int) $g['rows'] . ' Befund' . (1 === $g['rows'] ? '' : 'e') . '</span>' . ('' !== $path ? '<span class="ui-muted">' . $e($path) . '</span>' : '') . '</header>'
        . ($cardsSingle ? '<div class="ui-list">' . BitvFindings::renderCards($cardsSingle) . '</div>' : '<p class="ui-run-sub">Keine Befunde auf dieser Seite. Das heißt nicht, dass sie barrierefrei ist: Kontraste, Tastaturbedienung und Verständlichkeit prüft die automatische Prüfung nicht.</p>')
        . '</section><script>document.getElementById("ui-single-result").scrollIntoView({block:"nearest",behavior:"smooth"});</script>';
}
?>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Prüfläufe, Befunde und Bewertungen gelten nur für diese Sprache.') ?>
    <div class="ui-runs">
        <section class="ui-run bitv-run-card" aria-labelledby="ui-run-fast">
            <header class="ui-run-head"><h3 id="ui-run-fast">Schnellprüfung</h3><span class="ui-chip">Server</span></header>
            <p class="ui-run-sub">Prüft das HTML aller Seiten auf formale Fehler. Dauert einige Minuten.</p>
            <ul class="ui-facts" id="bitv-scan-facts">
                <li><span>Seiten zu prüfen</span><strong><?= count($urls) ?></strong><?= BitvTools::langChip() ?><?= count($urls) > $max ? ' <span class="ui-chip" title="Grenze in den Einstellungen">je Lauf ' . (int) $max . '</span>' : '' ?></li>
                <?php if ($last): ?>
                    <li><span>Letzter Lauf</span><strong><?= $e(date('d.m.Y H:i', strtotime((string) $last['started_at']))) ?> Uhr</strong> <span class="ui-chip"><?= $e($last['trigger_by']) ?></span></li>
                    <li><span>Im letzten Lauf</span><strong><?= (int) $last['urls_done'] ?> Seiten</strong></li>
                    <?php if (count($urls) > $max): ?><li><span>Seit Beginn geprüft</span><strong><?= (int) $coverage ?> von <?= count($urls) ?> Seiten</strong> <?php if ($coverage < count($urls)): ?><span class="ui-chip" title="Jeder Lauf nimmt zuerst die Seiten, die noch nie oder am längsten nicht geprüft wurden"><?= count($urls) - (int) $coverage ?> noch offen</span><?php else: ?><span class="ui-chip ui-chip--ok">alle einmal geprüft</span><?php endif; ?></li><?php endif; ?>
                    <li><span>Befunde</span><strong><?= (int) $last['findings_total'] ?></strong><?= (int) $last['findings_new'] > 0 ? ' <span class="ui-chip ui-chip--new">' . (int) $last['findings_new'] . ' neu</span>' : '' ?></li>
                <?php endif; ?>
            </ul>
            <?php if ($canScan): ?>
                <form action="<?= $e($self) ?>" method="post" class="ui-run-actions">
                    <?= BitvTools::clangField() ?><?= $csrf->getHiddenField() ?>
                    <button class="btn btn-send" type="submit" name="bitv_scan" value="start"><i class="rex-icon fa-play"></i> <span id="bitv-scan-label">Prüflauf starten</span></button>
                    <a class="btn btn-default" id="bitv-scan-result" href="<?= $e(BitvTools::url('bitv_test/website/findings', [], false)) ?>" hidden>Befunde ansehen</a>
                    <button class="btn btn-default" type="button" id="bitv-scan-stop" hidden>Abbrechen</button>
                </form>
                <div class="ui-progress-box" id="bitv-scan-progress" hidden>
                    <span class="ui-bar"><span class="ui-bar-fill" id="bitv-scan-bar" style="width:0"></span></span>
                    <p class="ui-run-status"><i class="rex-icon fa-spinner fa-spin" id="bitv-scan-spin" aria-hidden="true"></i> <span id="bitv-scan-out" aria-live="polite"></span></p>
                </div>
            <?php endif; ?>
            <details class="ui-help">
                <summary>So funktioniert es</summary>
                <ul>
                    <li>Die Seiten werden in kleinen Schritten geprüft, Sie sehen den Fortschritt.</li>
                    <li>Lassen Sie das Fenster geöffnet, bis der Lauf fertig ist.</li>
                    <li>Größere Läufe übernimmt der Cronjob (Einstellungen → Automatik).</li>
                    <?php if ($last && '' !== (string) $last['note']): ?><li>Letzter Lauf: <?= $e($last['note']) ?></li><?php endif; ?>
                </ul>
            </details>
        </section>
        <?php include __DIR__ . '/browser.php'; ?>
    </div>

    <div class="ui-runs">
    <?php if ($canScan): ?>
    <section class="ui-run ui-run--wide" aria-labelledby="ui-run-single">
        <header class="ui-run-head"><h3 id="ui-run-single">Einzelne Seiten prüfen</h3></header>
        <p class="ui-run-sub">Prüft nur die gewählten Seiten (bis zu 50) und zeigt das Ergebnis sofort. Prozentwerte und Bericht bleiben unverändert.</p>
        <?php if (BitvService::isMultilingual()): ?>
            <p class="ui-field-help">Die gewählten Seiten werden in der Sprache <strong><?= $e(BitvTools::langName()) ?> (<?= $e(BitvTools::langCode()) ?>)</strong> geprüft. Die Sprache wechseln Sie oben im Sprachwähler.</p>
        <?php endif; ?>
        <form action="<?= $e($self) ?>" method="post">
            <?= BitvTools::clangField() ?><?= $csrf->getHiddenField() ?>
            <label class="ui-run-label">Seiten auswählen <span class="ui-fine-inline">(Linkmap, mehrere möglich)</span></label>
            <?= rex_var_linklist::getWidget('bitv1', 'bitv_articles', rex_post('bitv_articles', 'string', '')) ?>
            <p class="ui-field-help">Seite hinzufügen: Symbol mit dem Seitenbaum rechts neben der Liste. Entfernen: Seite markieren und das Löschen-Symbol anklicken. Die Reihenfolge lässt sich mit den Pfeilen ändern.</p>
            <p class="ui-run-actions"><button class="btn btn-send" type="submit" name="bitv_scan" value="single"><i class="rex-icon fa-search"></i> Seiten prüfen</button></p>
        </form>
    </section>
    <?php endif; ?>
    <?php if (!empty($top)): ?>
    <section class="ui-run" aria-labelledby="ui-top-h">
        <header class="ui-run-head"><h3 id="ui-top-h">Häufigste Befunde aus der Genauen Prüfung</h3><span class="ui-chip">Browser</span></header>
        <ul class="ui-rows">
        <?php foreach (array_slice($top, 0, 5) as $t): [$stepNo, $topTitle] = \FriendsOfRedaxo\BitvTest\BitvBrowser::describe((string) $t['test']); ?>
            <li class="ui-toprow">
                <span class="ui-chip ui-chip--<?= 'error' === $t['severity'] ? 'error' : 'warning' ?>"><?= 'error' === $t['severity'] ? 'Fehler' : 'Hinweis' ?></span>
                <strong><?= $e($topTitle) ?></strong>
                <?php if ($stepNo): ?><span class="ui-chip">Prüfschritt <?= $e($stepNo) ?></span><?php endif; ?>
                <span class="ui-toprow-n"><?= (int) $t['n'] ?> Befunde auf <?= (int) $t['pages'] ?> Seiten</span>
            </li>
        <?php endforeach; ?>
        </ul>
        <p><a class="btn btn-default" href="<?= $e(BitvTools::url('bitv_test/website/findings', ['source' => 'browser'], false)) ?>">Alle Befunde ansehen</a></p>
    </section>
    <?php endif; ?>
    </div>
    <?php if ($canScan): ?>
    <?= $singleHtml ?>
    <?php endif; ?>
</div>
<script>
(function () {
    var btn = document.querySelector('button[name="bitv_scan"][value="start"]'); if (!btn) { return; }
    var form = btn.closest('form'), box = document.getElementById('bitv-scan-progress'), bar = document.getElementById('bitv-scan-bar'), out = document.getElementById('bitv-scan-out'), spin = document.getElementById('bitv-scan-spin');
    function call(data) {
        var fd = new FormData(); fd.set('_csrf_token', form.querySelector('input[name="_csrf_token"]').value);
        var cl = form.querySelector('input[name="clang"]'); if (cl) { fd.set('clang', cl.value); }
        Object.keys(data).forEach(function (k) { fd.set(k, data[k]); });
        return fetch(form.getAttribute('action') || location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error('Serverfehler ' + r.status); } return r.json(); });
    }
    function show(r) { var p = r.total ? Math.round(r.done / r.total * 100) : 0; bar.style.width = p + '%'; out.textContent = r.done + ' von ' + r.total + ' Seiten geprüft · ' + r.findings + ' Befunde'; }
    var stop = document.getElementById('bitv-scan-stop'), cancel = false, scan = 0;
    // Läuft die Genaue Prüfung (in diesem Browser), ist dieser Knopf gesperrt – und umgekehrt
    var own = false, blockTitle = 'Die Genaue Prüfung läuft gerade. Bitte warten, bis sie fertig ist.';
    function checkOther() { if (own) { return; } try { var t = parseInt(localStorage.getItem('bitvBrowserRun') || '0', 10), busy = !!(t && Date.now() - t < 15000); btn.disabled = busy; busy ? btn.setAttribute('title', blockTitle) : btn.removeAttribute('title'); } catch (e) {} }
    checkOther(); setInterval(checkOther, 3000);
    stop.addEventListener('click', function () { cancel = true; stop.disabled = true; out.textContent = 'Wird abgebrochen …'; });
    btn.addEventListener('click', async function (ev) {
        ev.preventDefault(); own = true; cancel = false; var beat = function () { try { localStorage.setItem('bitvServerRun', String(Date.now())); } catch (e) {} }; beat(); var beatTimer = setInterval(beat, 4000); btn.closest('.bitv-run-card').classList.add('is-running'); btn.disabled = true; stop.disabled = false; stop.hidden = false; box.hidden = false; spin.hidden = false; out.textContent = 'Starte …'; bar.style.width = '0';
        try {
            var r = await call({ bitv_scan_ajax: 'begin' }); scan = r.scan; show(r);
            while (!r.finished && !cancel) { r = await call({ bitv_scan_ajax: 'step', scan: scan }); show(r); }
            if (cancel && !r.finished) {
                await call({ bitv_scan_ajax: 'cancel', scan: scan });
                out.textContent = 'Abgebrochen nach ' + r.done + ' von ' + r.total + ' Seiten. Das bisherige Ergebnis ist gespeichert.';
            } else {
                bar.style.width = '100%'; out.textContent = 'Fertig: ' + r.done + ' Seiten geprüft, ' + r.findings + ' Befunde.';
            }
            clearInterval(beatTimer); try { localStorage.removeItem('bitvServerRun'); } catch (e) {}
            stop.hidden = true; spin.hidden = true;
            // Seite bleibt stehen: Zahlen neu holen, Knopf bietet den nächsten Lauf an, Befunde sind einen Klick entfernt
            try {
                var res = await fetch(location.href, { credentials: 'same-origin' }), doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                var nf = doc.getElementById('bitv-scan-facts'); if (nf) { document.getElementById('bitv-scan-facts').innerHTML = nf.innerHTML; }
                var nl = doc.getElementById('bitv-scan-label'); if (nl) { document.getElementById('bitv-scan-label').textContent = nl.textContent; }
            } catch (e2) { /* Anzeige bleibt wie sie ist */ }
            var lab = document.getElementById('bitv-scan-label'); if (lab.textContent === 'Prüflauf starten') { lab.textContent = 'Nächsten Lauf starten'; }
            document.getElementById('bitv-scan-result').hidden = false; own = false; btn.disabled = false; checkOther(); btn.closest('.bitv-run-card').classList.remove('is-running');
        } catch (e) {
            clearInterval(beatTimer); try { localStorage.removeItem('bitvServerRun'); } catch (e2) {}
            out.textContent = 'Abgebrochen: ' + e.message + '. Sie können den Lauf erneut starten, bereits geprüfte Seiten bleiben gespeichert.'; own = false; btn.disabled = false; stop.hidden = true; spin.hidden = true; btn.closest('.bitv-run-card').classList.remove('is-running');
        }
    });
})();
</script>
<?php
if (!$last) {
    echo rex_view::info('Es gibt noch keinen Lauf über die ganze Website. Starten Sie oben die erste Prüfung.');
    return;
}
