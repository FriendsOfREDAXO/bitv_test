<?php

/** BITV-Test: Dashboard – Erfüllungsgrad, Prüffortschritt, automatische Prüfung, offene Punkte und nächste Schritte. */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCharts;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvFindings;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);

// Knopf „Reine Website“: EN-Kapitel 5–7, 11, 12 als nicht anwendbar kennzeichnen
$webMsg = '';
$webCsrf = CsrfToken::factory('bitv_test_website_only');
if ('website_only' === Request::post('bitv_action', 'string')) {
    if (!BitvService::canEdit()) {
        $webMsg = Message::error('Dafür fehlt Ihnen das Recht.');
    } elseif (!$webCsrf->isValid()) {
        $webMsg = Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $webMsg = Message::success(BitvService::markWebsiteOnly() . ' Prüfschritte als „nicht anwendbar“ gekennzeichnet (Begründung in der Notiz und im Verlauf).');
    }
}
echo $webMsg;

$all = BitvService::progress();
$clang = BitvService::clang();
$report = BitvReport::data($clang);
$scan = $report['scan'];
$sev = $report['severity'];
$fc = BitvFindings::counts(BitvFindings::cards($clang)); // Schnellprüfung + Genaue Prüfung, wie unter „Befunde“
$sev['error'] = (int) $fc['error'];
$sev['warning'] = (int) $fc['warning'];
$openCount = count($report['open']);
$quota = $all['quota'];
$checkedQuota = $all['total'] ? (int) round($all['checked'] / $all['total'] * 100) : 0;

// Automatisch / manuell je Prinzip
$results = BitvService::results();
$src = [];
foreach (BitvService::steps(null) as $s) {
    if (isset($results[(int) $s['id']])) {
        $k = ($results[(int) $s['id']]['source'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
        $src[$s['principle']][$k] = ($src[$s['principle']][$k] ?? 0) + 1;
    }
}

// Kreisdiagramm (Erfüllungsgrad)
$r = 52;
$circ = 2 * M_PI * $r;
$ring = '<svg class="bitv-ring" viewBox="0 0 120 120" role="img" aria-label="Erfüllungsgrad ' . (null === $quota ? 'noch nicht ermittelt' : $quota . ' Prozent') . '">'
    . '<circle class="bitv-ring-track" cx="60" cy="60" r="' . $r . '"/>'
    . '<circle class="bitv-ring-fill ' . BitvTools::quotaClass($quota) . '" cx="60" cy="60" r="' . $r . '" stroke-dasharray="' . round($circ, 1) . '" stroke-dashoffset="' . round($circ * (1 - ($quota ?? 0) / 100), 1) . '" transform="rotate(-90 60 60)"/>'
    . '<text x="60" y="66" text-anchor="middle" class="bitv-ring-text">' . (null === $quota ? '–' : $quota . ' %') . '</text></svg>';

// Vergleich mit dem Lauf davor: behoben / neu
$diff = $scan ? BitvEvents::diffToPrevious((int) $scan['id']) : null; // gleicher Vergleich wie in der Chronik (nur Seiten, die in beiden Läufen geprüft wurden)

// Einstieg: drei Schritte, solange nicht alle erledigt sind
$onb = [
    [(bool) $scan, 'Schnellprüfung starten', 'Prüft das HTML aller Seiten auf formale Fehler.', BitvTools::url('bitv_test/website/frontend')],
    [BitvBrowser::summary()['pages'] > 0, 'Genaue Prüfung im Browser starten (optional)', 'Findet zusätzlich Kontraste, ARIA-Fehler und optische Überschriften. Läuft mit axe-core in Ihrem Browser, der Server braucht dafür nichts.', BitvTools::url('bitv_test/website/frontend')],
    [count(array_filter(BitvService::results(), static fn (array $r): bool => 'manual' === ($r['source'] ?? 'manual'))) > 0, 'Prüfschritte bewerten', 'Was kein Programm erkennt (Tastatur, Verständlichkeit), bewerten Sie selbst.', BitvTools::url('bitv_test/test/p1')],
];
$onbOpen = count(array_filter($onb, static fn ($o) => !$o[0]));

// Nächste Schritte
$steps = [];
if (!$scan) {
    $steps[] = ['fa-solid fa-play', 'Erste Schnellprüfung starten', 'Findet formale Fehler im HTML und bewertet ein Teil der Prüfschritte vor.', BitvTools::url('bitv_test/website/frontend')];
} elseif ($sev['error'] > 0) {
    $steps[] = ['fa-solid fa-triangle-exclamation', $sev['error'] . ' Fehler beheben', 'Die Befunde nennen Seite, Selektor und HTML-Ausschnitt.', BitvTools::url('bitv_test/website/findings', ['severity' => 'error'], false)];
}
$changedPages = BitvService::changedSinceLastScan();
if ($scan && $changedPages > 0) {
    $steps[] = ['fa-solid fa-circle-question', $changedPages . (1 === $changedPages ? ' Seite wurde' : ' Seiten wurden') . ' seit der Prüfung geändert', 'Der Prüfstand dieser Seiten ist nicht mehr sicher (Fragezeichen). Prüfen Sie sie neu: Schnellprüfung oder einzelne Seiten.', BitvTools::url('bitv_test/website/frontend')];
}
if (!BitvCron::active()) {
    $steps[] = ['fa-regular fa-clock', 'Regelmäßige Prüfung einrichten', 'Automatische Prüfung mit E-Mail-Bericht in den Einstellungen einschalten (braucht einen Systemcron).', Url::backendPage('bitv_test/settings/automatik')];
} elseif (!BitvSettings::emails()) {
    $steps[] = ['fa-regular fa-envelope', 'Empfänger für den Bericht eintragen', 'Ohne E-Mail-Adresse läuft die Prüfung, der Bericht wird aber nicht gesendet.', Url::backendPage('bitv_test/settings/automatik')];
}
$worst = null;
foreach (BitvService::principles() as $key => $label) {
    $p = BitvService::progress($key);
    $unchecked = $p['total'] - $p['checked'];
    if ($unchecked > 0 && (null === $worst || $unchecked > $worst[1])) {
        $worst = [$label, $unchecked, BitvService::pageKey($key)];
    }
}
if ($worst) {
    $steps[] = ['fa-regular fa-square-check', $worst[1] . ' Prüfschritte in „' . $worst[0] . '“ noch offen', 'Hier ist der größte Rest. Manuell bewerten, was der Scanner nicht erkennt.', BitvTools::url('bitv_test/test/' . $worst[2])];
}
$steps[] = ['fa-regular fa-file-lines', 'Prüfbericht ansehen', 'Zusammenfassung zum Drucken, als CSV oder per E-Mail.', BitvTools::url('bitv_test/report')];

// Entwicklung der letzten 8 Wochen (ab dem ersten Wochenwert; bis drei Wochen vorliegen, steht ein Hinweis dabei)
$wk = BitvEvents::weekly(8);
$trendWeeks = count(array_filter($wk['errors'], static fn ($v): bool => null !== $v));
$hasTrend = $trendWeeks >= 1;
$chartTrend = $hasTrend ? BitvCharts::lines('Fehler und Hinweise der automatischen Prüfung, letzte 8 Wochen', $wk['labels'], [
    'Fehler' => ['color' => '#d9534f', 'values' => $wk['errors']],
    'Hinweise' => ['color' => '#d9a400', 'values' => $wk['warnings']],
], null, '', 640, false) : '';
$chartQuotaDb = $hasTrend ? BitvCharts::lines('Erfüllungsgrad in Prozent, letzte 8 Wochen', $wk['labels'], [
    'Erfüllungsgrad' => ['color' => '#4c9aeb', 'values' => $wk['quota']],
], 100, ' %', 640, false) : '';
$bsum = BitvBrowser::summary();
$page = static fn (string $p, array $q = []): string => BitvTools::url($p, $q, false);
$sevLabelRing = $ring;
?>
<?php if ($cronWarn = BitvCron::overdue()): ?>
<div class="ui-callout" role="alert"><?= escape($cronWarn) ?> <a href="<?= escape(Url::backendPage('bitv_test/settings/automatik')) ?>">Zu den Einstellungen</a></div>
<?php endif; ?>
<div class="bitv-ui">
    <?php if (BitvService::isMultilingual()): ?>
        <p class="ui-actions ui-actions--langtop"><a class="rex-button" data-variant="primary" href="<?= $e($page('bitv_test/website/frontend')) ?>">Neue Prüfung starten</a></p>
    <?php endif; ?>
    <?= BitvTools::langNotice('Kennzahlen, Bewertungen und Verlauf auf dieser Seite gelten nur für diese Sprache.') ?>
    <header class="ui-head">
        <p class="ui-hint"><?php if ('' !== ($stamp = BitvTools::lastScanStamp())): ?><?= $e($stamp) ?> · <?= $scan ? (int) $scan['urls_done'] . ' Seiten · ' . (int) $scan['findings_total'] . ' Befunde' : '' ?><?php else: ?>Noch keine automatische Prüfung.<?php endif; ?><?php if ($diff): ?> · seit dem Lauf davor <span class="ui-chip ui-chip--ok"><?= (int) $diff['fixed'] ?> behoben</span> <span class="ui-chip ui-chip--new"><?= (int) $diff['new'] ?> neu</span><?php endif; ?></p>
        <?php if (!BitvService::isMultilingual()): ?>
        <div class="ui-actions">
            <a class="rex-button" data-variant="primary" href="<?= $e($page('bitv_test/website/frontend')) ?>">Neue Prüfung starten</a>
        </div>
        <?php endif; ?>
    </header>

    <section aria-labelledby="ui-todo-h">
        <h3 class="ui-h" id="ui-todo-h"><?= $onbOpen > 0 ? 'So starten Sie' : 'Was ist jetzt zu tun?' ?></h3>
        <ol class="ui-todo">
        <?php if ($onbOpen > 0): foreach ($onb as $n => [$done, $title, $text, $url]): ?>
            <li class="ui-todo-item<?= $done ? ' is-done' : '' ?>">
                <span class="ui-todo-mark" aria-hidden="true"><?= $done ? '✓' : $n + 1 ?></span>
                <span class="ui-todo-text"><strong><?= $e($title) ?></strong><small><?= $e($text) ?><?= $done ? ' · erledigt' : '' ?></small></span>
                <a class="rex-button" data-variant="<?= $done ? 'default' : 'primary' ?>" href="<?= $e($url) ?>"><?= $done ? 'Ansehen' : 'Los' ?><span class="sr-only">: <?= $e($title) ?></span></a>
            </li>
        <?php endforeach; else: foreach (array_slice($steps, 0, 3) as $n => [$icon, $title, $text, $url]): ?>
            <li class="ui-todo-item ui-todo-item--link<?= 0 === $n ? ' is-first' : '' ?>">
                <a class="ui-todo-link" href="<?= $e($url) ?>">
                    <span class="ui-todo-mark" aria-hidden="true"><?= $n + 1 ?></span>
                    <span class="ui-todo-text"><strong><?= $e($title) ?></strong><small><?= $e($text) ?></small></span>
                    <span class="ui-todo-go" aria-hidden="true">→</span>
                </a>
            </li>
        <?php endforeach; endif; ?>
        </ol>
    </section>

    <section aria-labelledby="ui-kpi-h">
        <h3 class="ui-h" id="ui-kpi-h">Kennzahlen</h3>
        <div class="ui-kpis">
            <a class="ui-kpi" href="<?= $e($page('bitv_test/test/' . ($worst ? $worst[2] : 'p1'))) ?>">
                <span class="ui-kpi-label">Erfüllungsgrad (intern)</span>
                <span class="ui-kpi-num"><?= null === $quota ? '–' : (int) $quota . ' %' ?></span>
                <span class="ui-kpi-sub">Punkte von <?= (int) $all['applicable'] ?> anwendbaren Schritten. Keine Konformitätsaussage.</span>
                <span class="ui-kpi-go" aria-hidden="true">Tests öffnen</span>
            </a>
            <a class="ui-kpi" href="<?= $e($page('bitv_test/website/findings')) ?>">
                <span class="ui-kpi-label">Befunde</span>
                <span class="ui-kpi-num <?= $scan && $sev['error'] ? 'is-error' : '' ?>"><?= $scan ? (int) $sev['error'] : '–' ?> <small>Fehler</small></span>
                <span class="ui-kpi-sub"><?= $scan ? (int) $sev['warning'] . ' Hinweise' . ((int) $scan['findings_new'] > 0 ? ' · <strong>' . (int) $scan['findings_new'] . ' neu</strong>' : '') : 'Noch kein Lauf' ?></span>
                <span class="ui-kpi-go" aria-hidden="true">Befunde ansehen</span>
            </a>
            <a class="ui-kpi" href="<?= $e($page('bitv_test/test/' . ($worst ? $worst[2] : 'p1'))) ?>">
                <span class="ui-kpi-label">Prüffortschritt</span>
                <span class="ui-kpi-num"><?= (int) $all['checked'] ?> <small>von <?= (int) $all['total'] ?></small></span>
                <span class="ui-bar" role="img" aria-label="<?= $checkedQuota ?> Prozent des Katalogs bewertet"><span class="ui-bar-fill bitv-w<?= $checkedQuota ?>"></span></span>
                <span class="ui-kpi-sub"><?= $checkedQuota ?> % des Katalogs bewertet</span>
                <span class="ui-kpi-go" aria-hidden="true">Prüfschritte bewerten</span>
            </a>
            <a class="ui-kpi" href="<?= $e($page('bitv_test/report')) ?>">
                <span class="ui-kpi-label">Offene Punkte</span>
                <span class="ui-kpi-num <?= $openCount ? 'is-warn' : '' ?>"><?= (int) $openCount ?></span>
                <span class="ui-kpi-sub">Schritte „nicht“, „eher nicht“ oder nur „teilweise“ erfüllt</span>
                <span class="ui-kpi-go" aria-hidden="true">Liste im Prüfbericht</span>
            </a>
        </div>
    </section>

    <?php
    // Übersicht aller Sprachen: je Sprache der letzte Lauf und der eigene Erfüllungsgrad
    $langRows = [];
    if (BitvService::isMultilingual()) {
        foreach (BitvService::allowedClangs() as $lc) {
            foreach (BitvService::languageBreakdown(BitvService::lastScanId($lc)) as $row) {
                if ($row['id'] === $lc) {
                    $row['quota'] = BitvService::withClang($lc, static fn (): ?int => BitvService::progress()['quota']);
                    $cnt = BitvFindings::counts(BitvFindings::cards($lc)); // dieselben Zahlen wie „Befunde“ (Server + Genaue Prüfung)
                    $row['errors'] = (int) $cnt['error'];
                    $row['warnings'] = (int) $cnt['warning'];
                    $langRows[] = $row;
                }
            }
        }
    }
    ?>
    <?php if ($langRows): ?>
    <section aria-labelledby="ui-lang-h">
        <h3 class="ui-h" id="ui-lang-h">Stand je Sprache</h3>
        <ul class="ui-rows">
        <?php foreach ($langRows as $l): $share = (int) ($l['quota'] ?? 0); $isCur = $l['id'] === $clang; ?>
            <li>
                <div class="ui-row">
                    <span class="ui-row-name"><a href="<?= $e(BitvTools::url('bitv_test/dashboard', [], false, $l['id'])) ?>"<?= $isCur ? ' aria-current="true"' : '' ?>><?= $e($l['name']) ?><?= $isCur ? ' (gewählt)' : '' ?></a><small><?= $e(strtoupper($l['code'])) ?> · Erfüllungsgrad <?= null === $l['quota'] ? 'noch nicht ermittelt' : (int) $l['quota'] . ' %' ?> · <?= (int) $l['checked'] ?> von <?= (int) $l['urls'] ?> Seiten im letzten Schnellprüfungslauf · <?= (int) $l['warnings'] ?> Hinweise</small></span>
                    <span class="ui-bar" role="img" aria-label="Erfüllungsgrad <?= $share ?> Prozent"><span class="ui-bar-fill bitv-w<?= $share ?>"></span></span>
                    <span class="ui-row-q <?= $l['errors'] ? 'is-error' : '' ?>"><?= (int) $l['errors'] ?> <small>Fehler</small></span>
                </div>
            </li>
        <?php endforeach; ?>
        </ul>
        <p class="ui-fine">Die Bewertung der Prüfschritte gilt je Sprache: Jede Sprache ist ein eigener Prüfstand mit eigenen Bewertungen, Verlauf und Läufen. Hier steht, wie die Sprachen im Überblick abschneiden (Balken: Erfüllungsgrad; Fehler und Hinweise wie unter „Befunde“, aus Schnellprüfung und Genauer Prüfung). Ein Klick auf den Namen wechselt in die Sprache.</p>
    </section>
    <?php endif; ?>

    <?php if ($hasTrend): ?>
    <section aria-labelledby="ui-trend-h">
        <h3 class="ui-h" id="ui-trend-h">Entwicklung <a class="ui-h-link" href="<?= $e($page('bitv_test/report/chronik')) ?>">Zur Chronik →</a></h3>
        <div class="ui-runs">
            <div class="ui-run"><header class="ui-run-head"><h3>Fehler und Hinweise</h3><span class="ui-chip">8 Wochen</span></header><?= $chartTrend ?></div>
            <div class="ui-run"><header class="ui-run-head"><h3>Erfüllungsgrad</h3><span class="ui-chip">8 Wochen</span></header><?= $chartQuotaDb ?></div>
        </div>
    </section>
    <?php endif; ?>

    <section aria-labelledby="ui-pr-h">
        <h3 class="ui-h" id="ui-pr-h">Stand je Prinzip</h3>
        <ul class="ui-rows">
        <?php foreach (BitvService::principles() as $key => $label):
            $p = BitvService::progress($key);
            $cnt = $src[$key] ?? []; ?>
            <li>
                <a class="ui-row" href="<?= $e($page('bitv_test/test/' . BitvService::pageKey($key))) ?>">
                    <span class="ui-row-name"><?= $e($label) ?><small title="<?= (int) ($cnt['auto'] ?? 0) ?> automatisch, <?= (int) ($cnt['manual'] ?? 0) ?> manuell bewertet"><?= (int) $p['checked'] ?> von <?= (int) $p['total'] ?> geprüft</small></span>
                    <span class="ui-bar" role="img" aria-label="Erfüllungsgrad <?= null === $p['quota'] ? 'noch nicht ermittelt' : (int) $p['quota'] . ' Prozent' ?>"><span class="ui-bar-fill <?= $e(BitvTools::quotaClass($p['quota'])) ?> bitv-w<?= (int) ($p['quota'] ?? 0) ?>"></span></span>
                    <span class="ui-row-q"><?= null === $p['quota'] ? '–' : (int) $p['quota'] . ' %' ?></span>
                </a>
            </li>
        <?php endforeach; ?>
        </ul>
    </section>

    <section class="ui-conf" aria-labelledby="ui-bik-h">
        <div class="ui-conf-main">
            <h3 class="ui-h" id="ui-bik-h">Konformität (BIK-Logik)</h3>
            <p class="ui-fine">Konform ist die Website, wenn alle anwendbaren Schritte mindestens „eher erfüllt“ sind.</p>
        </div>
        <div class="ui-statrow">
            <div class="ui-stat is-error"><strong><?= (int) $all['notMet'] ?></strong><span>nicht erfüllt</span></div>
            <div class="ui-stat"><strong><?= (int) $all['open'] ?></strong><span>offen</span></div>
            <div class="ui-stat is-ok"><strong><?= (int) $all['met'] ?></strong><span>erfüllt</span></div>
        </div>
        <div class="ui-conf-foot">
            <details class="ui-help">
                <summary>Was bedeutet das?</summary>
                <ul>
                    <li>Der Prozentwert oben ist eine <strong>interne Anzeige</strong>, keine Aussage zur Konformität mit BITV 2.0, WCAG oder EN 301 549.</li>
                    <li>Automatische Prüfungen erkennen nur Teilaspekte. Die manuelle Prüfung bleibt nötig.</li>
                </ul>
            </details>
            <?php if (BitvService::canEdit()): ?>
                <form method="post" action="<?= $e(BitvTools::here()) ?>" data-confirm="Alle noch unbewerteten Schritte aus EN-Kapitel 5–7, 11 und 12 als nicht anwendbar kennzeichnen?">
                    <?= $webCsrf->getHiddenField() ?>
                    <input type="hidden" name="bitv_action" value="website_only"><?= BitvTools::clangField() ?>
                    <button type="submit" class="rex-button" data-size="sm">Reine Website: Kapitel 5–7, 11, 12 als nicht anwendbar kennzeichnen</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
