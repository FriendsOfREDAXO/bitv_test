<?php

/** BITV-Test: Wochen- und Monatsbericht – Vorschau für Kunden oder intern, drucken und per E-Mail senden. */

use FriendsOfRedaxo\BitvTest\BitvPeriodReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => rex_escape((string) $s);
$csrf = rex_csrf_token::factory('bitv_test_period');
$periods = ['week:last' => 'Letzte Woche', 'week:this' => 'Diese Woche', 'month:last' => 'Letzter Monat', 'month:this' => 'Dieser Monat'];
$sel = rex_get('period', 'string', 'week:last');
$sel = isset($periods[$sel]) ? $sel : 'week:last';
$mode = 'internal' === rex_get('mode', 'string', 'customer') ? 'internal' : 'customer';
[$kind, $which] = explode(':', $sel);

if ('POST' === rex_request::server('REQUEST_METHOD', 'string') && 'mail' === rex_post('bitv_period', 'string', '')) {
    $emails = BitvSettings::periodEmails(); // dieselbe Empfängerliste wie der automatische Versand
    if (!$csrf->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } elseif (!$emails) {
        echo rex_view::warning('Bitte zuerst in den Einstellungen unter „Automatik“ eine E-Mail-Adresse eintragen (Wochen- und Monatsbericht oder Prüfbericht).');
    } else {
        echo BitvPeriodReport::send($emails, $kind, $which, $mode, BitvService::clang())
            ? rex_view::success('Bericht gesendet an ' . $e(implode(', ', $emails)) . ' (Darstellung: ' . ('internal' === $mode ? 'intern' : 'für Kunden') . ').')
            : rex_view::error('Der Versand ist fehlgeschlagen' . ('' !== BitvPeriodReport::$lastError ? ': ' . $e(BitvPeriodReport::$lastError) : '.'));
    }
}

$url = static fn (array $o): string => BitvTools::url('bitv_test/report/periode', array_merge(['period' => $sel, 'mode' => $mode], $o), false);
$clang = BitvService::clang();
$d = BitvPeriodReport::data(BitvPeriodReport::range($kind, $which), $clang);
?>
<div class="bitv-ui hidden-print">
    <?= BitvTools::langNotice('Der Bericht umfasst nur diese Sprache.') ?>
    <div class="ui-listbar">
        <div class="ui-bar-main">
            <label class="ui-bar-field"><span>Zeitraum</span>
                <select class="form-control" data-bitv-nav>
                    <?php foreach ($periods as $k => $label): ?><option value="<?= $e($url(['period' => $k])) ?>"<?= $sel === $k ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="ui-bar-field"><span>Darstellung</span>
                <select class="form-control" data-bitv-nav>
                    <option value="<?= $e($url(['mode' => 'customer'])) ?>"<?= 'customer' === $mode ? ' selected' : '' ?>>Für Kunden</option>
                    <option value="<?= $e($url(['mode' => 'internal'])) ?>"<?= 'internal' === $mode ? ' selected' : '' ?>>Intern (mit Einzelheiten)</option>
                </select>
            </label>
        </div>
        <div class="ui-bar-end">
            <form class="ui-inline-form" action="<?= $e($url([])) ?>" method="post">
                <?= BitvTools::clangField() ?><?= $csrf->getHiddenField() ?>
                <button class="btn btn-default" type="submit" name="bitv_period" value="mail" data-confirm="<?= $e('Bericht (' . ('internal' === $mode ? 'intern' : 'für Kunden') . ') an die eingetragenen Empfänger senden?') ?>" onclick="return confirm(this.getAttribute('data-confirm'));"><i class="rex-icon fa-envelope-o"></i> Per E-Mail senden</button>
            </form>
            <a class="btn btn-default" href="#" onclick="window.print();return false;"><i class="rex-icon fa-print"></i> Drucken / als PDF</a>
        </div>
    </div>
</div>
<div class="bitv-report-paper"><?= BitvPeriodReport::html($d, $mode) ?></div>
