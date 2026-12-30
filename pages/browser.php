<?php

/** BITV-Test: Genaue Prüfung (optional, mit Sa11y) – Ergebnisse einsammeln und alle Seiten im Browser prüfen. */

use Redaxo\Core\Http\Response;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);
$canScan = Core::getUser()?->admin || Core::getUser()?->hasPerm('bitv_test[frontend]');
$enabled = (bool) BitvSettings::get('browser_collect');
$clang = BitvService::clang();
$langUrls = BitvScanner::collectUrls($clang);
$sum = BitvBrowser::summary($clang);
// Schonend für den Server: nur Seiten ohne frisches Browser-Ergebnis (24 Stunden), je Lauf höchstens 30, mit Pause zwischen den Seiten
$fresh = array_column(Sql::factory()->getArray('SELECT DISTINCT url FROM ' . Core::TABLE_PREFIX . 'bitv_test_browser' . " WHERE test = '_checked' AND checked_at > :since", ['since' => Sql::datetime(time() - 86400)]), 'url');
$all = array_values(array_diff(array_column($langUrls, 'url'), $fresh));
$urls = array_slice($all, 0, 30);
$serverRunning = BitvScanner::isRunning();
$top = BitvBrowser::rules(12, $clang);
?>
<?php
$reqs = [
    [(bool) BitvSettings::get('axe_collect'), BitvSettings::get('axe_collect') ? 'axe-core ist eingeschaltet' : 'axe-core ist ausgeschaltet', 'Prüft Kontraste, ARIA, Überschriften und Formulare direkt im Browser, ohne Anforderungen an den Server. Einstellung unter Einstellungen → Genaue Prüfung.', true],
    [BitvBrowser::sa11yInstalled(), BitvBrowser::sa11yInstalled() ? 'FOR Sa11y ist installiert und aktiv' : 'FOR Sa11y ist nicht installiert', 'Optional: Jede andere Sa11y-Einbindung im Frontend genügt ebenfalls.', false],
];
if (BitvBrowser::sa11yInstalled() && !BitvBrowser::sa11yAutoInject()) {
    $reqs[] = [false, 'In FOR Sa11y ist „Automatisch einbinden“ aus', 'Ohne Einbindung im Frontend kommen keine Sa11y-Ergebnisse. In FOR Sa11y „Automatisch einbinden“ einschalten.', true];
} elseif (BitvBrowser::sa11yInstalled() && !BitvBrowser::sa11yDeveloperChecks()) {
    $reqs[] = [false, 'Das Developer-Plugin von Sa11y ist ausgeschaltet', 'Ohne Plugin fehlen die Entwicklerprüfungen (Labels, Buttons, IDs, tabindex, Zoom). In FOR Sa11y „Developer-Plugin“ einschalten.', false];
}
$reqs[] = [$enabled, 'Einsammeln ist ' . ($enabled ? 'eingeschaltet' : 'ausgeschaltet'), 'Einstellungen → Genaue Prüfung.', true];
$reqs[] = [true, 'Sie sind im Backend angemeldet', 'Das Frontend muss auf derselben Domain liegen wie das Backend.', true];
$missing = count(array_filter($reqs, static fn (array $r): bool => !$r[0] && $r[3]));
?>
<section class="ui-run" aria-labelledby="ui-run-deep">
    <header class="ui-run-head"><h3 id="ui-run-deep">Genaue Prüfung</h3><span class="ui-chip">Browser</span><?= BitvTools::langChip() ?></header>
    <p class="ui-run-sub">Prüft die Seiten im Browser: Kontraste, ARIA, Überschriften, Formulare, Tabellen.</p>
    <ul class="ui-facts" id="bitv-br-facts">
        <li><span>Seiten mit Ergebnis</span><strong><?= (int) $sum['pages'] ?></strong></li>
        <li><span>Fehler</span><strong class="ui-fact-error"><?= (int) $sum['errors'] ?></strong></li>
        <li><span>Hinweise</span><strong class="ui-fact-warn"><?= (int) $sum['warnings'] ?></strong></li>
        <li><span>Nächster Lauf</span><strong><?= count($urls) ?> Seiten</strong><?= count($all) > count($urls) ? ' <span class="ui-chip">' . (count($all) - count($urls)) . ' weitere offen</span>' : '' ?></li>
    </ul>
    <?php if (!$enabled): ?>
        <p class="ui-callout">Das Einsammeln ist ausgeschaltet. Einschalten unter <a href="<?= $e(Url::backendPage('bitv_test/settings/browser')) ?>">Einstellungen → Genaue Prüfung</a>.</p>
    <?php elseif ($canScan): ?>
        <div class="ui-run-actions">
            <button type="button" class="rex-button" data-variant="primary" id="bitv-br-start" data-urls="<?= $e((string) json_encode($urls)) ?>"><i class="rex-icon fa-solid fa-play"></i> <span id="bitv-br-label">Prüfung starten</span></button>
            <a class="rex-button" id="bitv-br-result" href="<?= $e(BitvTools::url('bitv_test/website/sitemap')) ?>" hidden>Ergebnisse ansehen</a>
            <button type="button" class="rex-button" id="bitv-br-stop" hidden>Abbrechen</button>
        </div>
        <div class="ui-progress-box" id="bitv-br-progress" hidden>
            <span class="ui-bar"><span class="ui-bar-fill bitv-w0" id="bitv-br-bar"></span></span>
            <p class="ui-run-status"><i class="rex-icon fa-solid fa-spinner fa-spin" id="bitv-br-spin" aria-hidden="true"></i> <span id="bitv-br-out" aria-live="polite"></span></p>
        </div>
    <?php endif; ?>
    <details class="ui-help">
        <summary>Voraussetzungen <?= $missing ? '(' . $missing . ' fehlt)' : '(alles bereit)' ?></summary>
        <ul class="ui-checks">
            <?php foreach ($reqs as [$okReq, $titleReq, $textReq, $needed]): ?>
                <li class="<?= $okReq ? 'is-ok' : ($needed ? 'is-bad' : 'is-off') ?>"><span class="ui-checks-mark" aria-hidden="true"><?= $okReq ? '✓' : ($needed ? '!' : '–') ?></span><span><strong><?= $e($titleReq) ?></strong><small><?= $e($textReq) ?></small></span></li>
            <?php endforeach; ?>
        </ul>
        <ul>
            <li>Es sind je Lauf höchstens 30 Seiten ohne Ergebnis der letzten 24 Stunden, mit kurzer Pause dazwischen. Starten Sie den Lauf erneut für die nächsten.</li>
            <li>Lassen Sie das Fenster geöffnet, bis der Lauf fertig ist.</li>
        </ul>
    </details>
</section>

<script nonce="<?= Response::getNonce() ?>">
(function () {
    var start = document.getElementById('bitv-br-start'); if (!start) { return; }
    // Läuft die Schnellprüfung (in diesem Browser per Herzschlag, sonst nach Stand beim Laden der Seite: anderes Fenster, Cronjob), ist dieser Knopf gesperrt
    var own = false, serverNow = <?= $serverRunning ? 'true' : 'false' ?>, blockTitle = 'Die Schnellprüfung läuft gerade. Bitte warten, bis sie fertig ist.';
    var loaded = Date.now(), seen = false;
    function checkServer() { if (own) { return; } try { var t = parseInt(localStorage.getItem('bitvServerRun') || '0', 10); if (t) { seen = true; } else if (seen) { serverNow = false; } var busy = !!((t && Date.now() - t < 15000) || (serverNow && !t && Date.now() - loaded < 120000)); start.disabled = busy; busy ? start.setAttribute('title', blockTitle) : start.removeAttribute('title'); } catch (e) {} }
    var stop = document.getElementById('bitv-br-stop'), out = document.getElementById('bitv-br-out'), box = document.getElementById('bitv-br-progress'), bar = document.getElementById('bitv-br-bar');
    var urls = JSON.parse(start.dataset.urls || '[]'), cancel = false, current = null;
    checkServer(); setInterval(checkServer, 3000);
    function load(url) {
        return new Promise(function (resolve) {
            var fr = document.createElement('iframe'), done = false;
            fr.setAttribute('aria-hidden', 'true'); fr.tabIndex = -1;
            fr.style.cssText = 'position:absolute;left:-9999px;top:0;width:1280px;height:900px;border:0';
            function finish(ok) { if (done) { return; } done = true; window.removeEventListener('message', onMsg); clearTimeout(t); fr.remove(); resolve(ok); }
            function onMsg(ev) { if (ev.origin === location.origin && ev.data && ev.data.bitvCollected !== undefined && ev.source === fr.contentWindow) { finish(!!ev.data.bitvCollected); } }
            var t = setTimeout(function () { finish(false); }, 20000);
            window.addEventListener('message', onMsg); current = finish;
            document.body.appendChild(fr); fr.src = url + (url.indexOf('?') < 0 ? '?' : '&') + 'bitv_run=1';
        });
    }
    start.addEventListener('click', async function () {
        own = true; cancel = false; var beat = function () { try { localStorage.setItem('bitvBrowserRun', String(Date.now())); } catch (e) {} }; beat(); var beatTimer = setInterval(beat, 4000); start.disabled = true; stop.hidden = false; box.hidden = false; document.getElementById('bitv-br-spin').hidden = false;
        var ok = 0, fail = 0, streak = 0, stopped = false, failed = [];
        for (var i = 0; i < urls.length && !cancel; i++) {
            out.textContent = 'Seite ' + (i + 1) + ' von ' + urls.length + ' (' + new URL(urls[i], location.href).pathname + ') · ' + ok + ' mit Ergebnis, ' + fail + ' ohne';
            bar.style.width = Math.round(i / urls.length * 100) + '%';
            if (i > 0) { await new Promise(function (r) { setTimeout(r, 1500); }); }
            if (await load(urls[i])) { ok++; streak = 0; } else { fail++; failed.push(new URL(urls[i], location.href).pathname); if (++streak >= 3) { stopped = true; out.textContent = 'Angehalten: Bei drei Seiten in Folge kam kein Ergebnis. Sind Sie im Backend angemeldet (und ist axe-core in den Einstellungen eingeschaltet oder Sa11y im Frontend eingebunden) und liegen Frontend und Backend auf derselben Domain?'; break; } }
        }
        if (!stopped) { bar.style.width = '100%'; out.textContent = (cancel ? 'Abgebrochen. ' : 'Fertig. ') + ok + ' Seiten mit Ergebnis, ' + fail + ' ohne. Die Befunde stehen in der Sitemap.' + (failed.length ? ' Ohne Ergebnis: ' + failed.slice(0, 8).join(', ') + (failed.length > 8 ? ' … (' + failed.length + ' Seiten)' : '') + '.' : ''); }
        clearInterval(beatTimer); try { localStorage.removeItem('bitvBrowserRun'); } catch (e) {}
        own = false; start.disabled = false; stop.hidden = true; document.getElementById('bitv-br-spin').hidden = true;
        // Seite bleibt stehen: Zahlen und nächste Seiten neu holen, Knopf bietet den nächsten Lauf an
        try {
            var res = await fetch(location.href, { credentials: 'same-origin' }), doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            var nf = doc.getElementById('bitv-br-facts'), ns = doc.getElementById('bitv-br-start');
            if (nf) { document.getElementById('bitv-br-facts').innerHTML = nf.innerHTML; }
            if (ns) {
                start.dataset.urls = ns.dataset.urls; urls = JSON.parse(ns.dataset.urls || '[]');
                var lab = document.getElementById('bitv-br-label');
                lab.textContent = urls.length ? 'Nächste ' + urls.length + ' Seiten prüfen' : 'Alle Seiten sind geprüft';
                start.disabled = !urls.length;
            }
            document.getElementById('bitv-br-result').hidden = false;
        } catch (e) { /* Anzeige bleibt wie sie ist */ }
        checkServer();
    });
    window.addEventListener('pagehide', function () { try { localStorage.removeItem('bitvBrowserRun'); } catch (e) {} });
    stop.addEventListener('click', function () { cancel = true; out.textContent = 'Wird abgebrochen …'; if (current) { current(false); } });
})();
</script>
