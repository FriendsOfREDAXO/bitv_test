<?php

/** BITV-Test: Einstellungen → Prüfumfang (Profil, Umfang, Ablauf). */

use Redaxo\Core\Language\Language;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvExport;
use FriendsOfRedaxo\BitvTest\BitvMedia;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;

require __DIR__ . '/settings._common.php';
?>
<?php
$levels = ['A' => 'Stufe A', 'AA' => 'Stufe AA (BITV 2.0 verlangt A und AA)', 'AAA' => 'Stufe AAA (freiwillig, 14 zusätzliche Prüfschritte)'];
$profile = (string) BitvSettings::get('profile');
$selLevels = BitvSettings::list('levels');
$selContent = BitvSettings::list('content');
?>
<div class="bitv-ui">
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
<fieldset class="ui-sets" <?= $dis ?>>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Prüfumfang</h3>
        <div class="ui-fields">
            <div class="ui-field ui-field--wide">
                <label for="bitv-profile">Prüfprofil</label>
                <select class="rex-input" id="bitv-profile" name="profile">
                    <?php foreach (BitvSettings::PROFILES as $k => [$label]): ?><option value="<?= $k ?>"<?= $profile === $k ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                </select>
                <p class="ui-field-help">WCAG 2.1 blendet die sechs Kriterien aus, die erst mit WCAG 2.2 neu sind.</p>
            </div>
            <div class="ui-field">
                <span class="ui-label">Konformitätsstufen</span>
                <?php foreach ($levels as $k => $label): ?><label class="ui-check"><input type="checkbox" name="levels[]" value="<?= $k ?>"<?= in_array($k, $selLevels, true) ? ' checked' : '' ?>> <?= $e($label) ?></label><?php endforeach; ?>
            </div>
            <div class="ui-field">
                <span class="ui-label">Was wird geprüft?</span>
                <?php foreach (BitvSettings::CONTENT as $k => $label): ?><label class="ui-check"><input type="checkbox" name="content[]" value="<?= $e((string) $k) ?>"<?= in_array((string) $k, $selContent, true) ? ' checked' : '' ?>> <?= $e($label) ?></label><?php endforeach; ?>
                <p class="ui-field-help">PDFs und externe Links werden nur aufgelistet. Ihre Prüfung bleibt manuell.</p>
            </div>
        </div>
    </section>

    <section class="ui-fs">
        <h3 class="ui-fs-title">Ablauf der Prüfung</h3>
        <div class="ui-fields">
            <div class="ui-field">
                <label for="bitv-max">Seiten pro Lauf</label>
                <input class="rex-input" id="bitv-max" type="number" min="1" max="2000" name="max_urls" value="<?= (int) BitvSettings::get('max_urls') ?>">
                <p class="ui-field-help">Höchstens so viele Seiten prüft ein Lauf.</p>
            </div>
            <div class="ui-field">
                <label for="bitv-to">Zeitlimit je Seite (Sekunden)</label>
                <input class="rex-input" id="bitv-to" type="number" min="3" max="60" name="timeout" value="<?= (int) BitvSettings::get('timeout') ?>">
            </div>
            <?= $sCheck('ssl_verify', 'SSL-Zertifikat prüfen', (bool) BitvSettings::get('ssl_verify'), 'Auf lokalen Testumgebungen mit eigenem Zertifikat ausschalten.') ?>
            <?= $sCheck('scan_offline', 'Auch offline gestellte Seiten prüfen', (bool) BitvSettings::get('scan_offline'), 'Liefert die Website für sie 404, erscheinen sie als „offline“.') ?>
            <?= $sCheck('scan_on_save', 'Nach dem Speichern eines Artikels diese Seite automatisch prüfen', (bool) BitvSettings::get('scan_on_save'), 'Ohne diese Einstellung zeigt der Artikel nach einer Änderung ein Fragezeichen (bitte neu prüfen). Mit ihr prüft der Server die Seite direkt nach dem Speichern im Hintergrund, Sie müssen nicht warten. Die Genaue Prüfung im Browser lässt sich nicht automatisch starten.') ?>
            <?php $altC = BitvService::clang(); $altMain = $altC === BitvService::mainClang(); $altLang = BitvService::isMultilingual() ? ' (' . (string) Language::get($altC)?->name . ')' : ''; ?>
            <div class="ui-field ui-field--wide">
                <label for="bitv-alt">Alt-Feld im Medienpool<?= $e($altLang) ?></label>
                <input class="rex-input" id="bitv-alt" name="media_alt_field" value="<?= $e((string) BitvSettings::getLang('media_alt_field', $altC)) ?>" placeholder="<?= $altMain ? 'meta_alt' : 'leer = wie Hauptfeld' ?>">
                <p class="ui-field-help">Name des Metainfo-Felds mit dem Alt-Text<?= $altMain ? '. Leer = automatisch suchen.' : ' für diese Sprache. Leer = dasselbe Feld wie in der Hauptsprache (' . $e((string) BitvMedia::altField(BitvService::mainClang())) . ').' ?></p>
            </div>
        </div>
    </section>
    <?= $sSave([['save_scan', 'Speichern', 'primary', '']]) ?>
</fieldset>
</form>
</div>
