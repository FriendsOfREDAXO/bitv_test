<?php

/** BITV-Test: Prüfbericht (Bildschirm, Druck/PDF, CSV-Export der Befunde, Versand per E-Mail). */

use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => rex_escape((string) $s);
$clang = BitvService::clang();
$multi = BitvService::isMultilingual();
// Bericht aller Sprachen (nur bei Mehrsprachigkeit): je Sprache ein Abschnitt, nur Ansicht und Druck
$allLangs = $multi && 1 === rex_get('bitv_all', 'int', 0);

// CSV-Export der Befunde des letzten Laufs
if ('csv' === rex_get('bitv_export', 'string', '')) {
    $scan = (int) BitvService::lastScanId($clang);
    rex_response::cleanOutputBuffers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bitv-befunde-' . ($multi ? strtolower(BitvTools::langCode($clang)) . '-' : '') . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Schweregrad', 'Regel', 'Prüfschritt', 'URL', 'Selektor', 'Befund', 'neu'], ';', '"', '');
    foreach (rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_findings') . ' WHERE scan_id = :s AND recurring_of IS NULL ORDER BY severity, rule, url', ['s' => $scan]) as $f) {
        // CSV-Injection: Zellen, die mit = + - @ (oder Tab/CR) beginnen, werden in Excel zu Formeln – mit ' entschärfen
        fputcsv($out, array_map(static fn ($v) => is_string($v) && '' !== $v && str_contains("=+-@\t\r", $v[0]) ? "'" . $v : $v, [$f['severity'], $f['rule'], $f['step_number'], $f['url'], $f['selector'], $f['message'], $f['is_new'] ? 'ja' : '']), ';', '"', '');
    }
    fclose($out);
    exit;
}

$csrf = rex_csrf_token::factory('bitv_test_report');
$mailMode = rex_post('bitv_report', 'string', '');
if ('POST' === rex_request::server('REQUEST_METHOD', 'string') && ('mail' === $mailMode || ($multi && 'mail_all' === $mailMode))) {
    $emails = BitvSettings::emails();
    if (!$csrf->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } elseif (!$emails) {
        echo rex_view::warning('Bitte zuerst in den Einstellungen eine E-Mail-Adresse eintragen.');
    } else {
        $chosen = array_values(array_intersect(array_keys(BitvReport::SECTIONS), array_map('strval', rex_post('sections', 'array', []))));
        $sent = 'mail_all' === $mailMode
            ? BitvReport::sendAllLanguages($emails, 'BITV-Test: Prüfbericht aller Sprachen ' . date('d.m.Y'), $chosen, BitvService::allowedClangs())
            : BitvReport::send($emails, 'BITV-Test: Prüfbericht ' . ($multi ? BitvTools::langName($clang) . ' ' : '') . date('d.m.Y'), $chosen, $clang);
        echo $sent
            ? rex_view::success('Bericht gesendet an ' . $e(implode(', ', $emails)) . '.')
            : rex_view::error('Der Versand ist fehlgeschlagen' . ('' !== BitvReport::$lastError ? ': ' . $e(BitvReport::$lastError) : ' (phpmailer prüfen).'));
    }
}
?>
<div class="bitv-ui hidden-print">
    <?php if ($multi): ?>
        <?= $allLangs
            ? '<p class="bitv-langnote" role="note"><strong>Bericht aller Sprachen</strong> <span>Je Sprache ein Abschnitt. <a href="' . $e(BitvTools::url('bitv_test/report/bericht', [], false)) . '">Zurück zum Bericht in ' . $e(BitvTools::langName()) . '</a></span></p>'
            : BitvTools::langNotice('Der Bericht zeigt nur diese Sprache.') ?>
    <?php endif; ?>
    <div class="ui-listbar">
        <div class="ui-bar-main">
            <details class="ui-menu ui-menu--bar">
                <summary>Bereiche im Bericht</summary>
                <div class="ui-menu-list">
                    <?php foreach (BitvReport::SECTIONS as $key => $label): ?>
                        <label class="ui-check"><input type="checkbox" form="bitv-report-mail" name="sections[]" value="<?= $e($key) ?>" data-bitv-toggle="<?= $e($key) ?>" checked> <?= $e($label) ?></label>
                    <?php endforeach; ?>
                    <p class="ui-field-help">Abgewählte Bereiche fehlen am Bildschirm, im Ausdruck, PDF und in der E-Mail. Der Kopf ist immer dabei.</p>
                </div>
            </details>
        </div>
        <div class="ui-bar-end">
            <?php if ($multi && !$allLangs): ?>
                <a class="btn btn-default" href="<?= $e(BitvTools::here(['bitv_all' => 1])) ?>">Bericht aller Sprachen</a>
            <?php endif; ?>
            <?php if (!$allLangs): ?>
            <a class="btn btn-default" href="<?= $e(BitvTools::here(['bitv_export' => 'csv'])) ?>"><i class="rex-icon fa-download"></i> Befunde als CSV<?= $multi ? ' (' . $e(BitvTools::langCode()) . ')' : '' ?></a>
            <form id="bitv-report-mail" class="ui-inline-form" action="<?= $e(BitvTools::here()) ?>" method="post">
                <?= BitvTools::clangField() ?><?= $csrf->getHiddenField() ?>
                <button class="btn btn-default" type="submit" name="bitv_report" value="mail"><i class="rex-icon fa-envelope-o"></i> Per E-Mail senden<?= $multi ? ' (' . $e(BitvTools::langCode()) . ')' : '' ?></button>
            </form>
            <?php else: ?>
            <form id="bitv-report-mail" class="ui-inline-form" action="<?= $e(BitvTools::here(['bitv_all' => 1])) ?>" method="post">
                <?= BitvTools::clangField() ?><?= $csrf->getHiddenField() ?>
                <button class="btn btn-default" type="submit" name="bitv_report" value="mail_all"><i class="rex-icon fa-envelope-o"></i> Alle Sprachen per E-Mail senden</button>
            </form>
            <?php endif; ?>
            <a class="btn btn-default" href="#" onclick="window.print();return false;"><i class="rex-icon fa-print"></i> Drucken / als PDF</a>
        </div>
    </div>
</div>
<div class="bitv-report-paper"><?= $allLangs ? BitvReport::htmlAllLanguages() : BitvReport::html(false, null, $clang) ?></div>
<script>
(function () {
    var boxes = document.querySelectorAll('[data-bitv-toggle]'), key = 'bitv_report_sections', saved = null;
    try { saved = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { saved = null; }
    function apply() {
        var on = [];
        boxes.forEach(function (b) {
            var el = document.querySelector('[data-bitv-sec="' + b.dataset.bitvToggle + '"]');
            if (el) { el.style.display = b.checked ? '' : 'none'; }
            if (b.checked) { on.push(b.dataset.bitvToggle); }
        });
        try { localStorage.setItem(key, JSON.stringify(on)); } catch (e) { /* ohne Speicher: Auswahl gilt nur für diese Ansicht */ }
    }
    boxes.forEach(function (b) {
        if (Array.isArray(saved)) { b.checked = saved.indexOf(b.dataset.bitvToggle) !== -1; }
        b.addEventListener('change', apply);
    });
    apply();
})();
</script>
