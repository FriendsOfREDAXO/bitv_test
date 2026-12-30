<?php

/** BITV-Test: Einstellungen → Daten (Sicherung, Übernahme, Zurücksetzen). */

use Redaxo\Core\Language\Language;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvExport;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;

require __DIR__ . '/settings._common.php';
?>
<div class="bitv-ui">
<?php if (!$canEdit): ?>
<div class="ui-callout">Für diese Seite fehlt Ihnen das Recht „Einstellungen“.</div>
<?php else: ?>
<div class="ui-cols">
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post" enctype="multipart/form-data">
<?= $csrf->getHiddenField() ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Sicherung</h3>
        <p class="ui-hint">Bewertungen mit Bearbeiter, Datum und Verlauf, Medienbewertungen, Erklärung und Einstellungen als JSON-Datei. Prüfläufe und Befunde gehören nicht dazu, sie lassen sich neu erzeugen. Sinnvoll vor einer Neuinstallation oder für die Übernahme von DEV auf LIVE.</p>
        <p><button class="rex-button" type="submit" name="bitv_settings" value="export"><i class="rex-icon fa-solid fa-download" aria-hidden="true"></i> Sicherung herunterladen</button></p>
    </section>

    <section class="ui-fs">
        <h3 class="ui-fs-title">Sicherung übernehmen</h3>
        <div class="ui-callout"><strong>Achtung:</strong> Bewertungen, Verlauf und Medienbewertungen werden <strong>ersetzt</strong>. Das lässt sich nicht rückgängig machen. Laden Sie vorher eine Sicherung herunter.</div>
        <div class="ui-fields">
            <div class="ui-field ui-field--wide">
                <label for="bitv-import-file">JSON-Datei (bis 5 MB)</label>
                <input type="file" class="rex-input" id="bitv-import-file" name="bitv_import" accept="application/json,.json">
            </div>
            <?= $sCheck('import_config', 'Erklärung und Einstellungen mit übernehmen', true) ?>
            <div class="ui-field ui-field--wide">
                <label for="bitv-import-confirm">Bestätigung</label>
                <div class="ui-inline">
                    <input class="rex-input" id="bitv-import-confirm" type="text" name="import_confirm" placeholder="ÜBERNEHMEN eintippen" autocomplete="off">
                    <button class="rex-button" data-variant="danger" type="submit" name="bitv_settings" value="import"><i class="rex-icon fa-solid fa-upload" aria-hidden="true"></i> Sicherung übernehmen</button>
                </div>
            </div>
        </div>
    </section>
</form>
<div>
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
    <?php $pm = max(1, (int) BitvSettings::get('events_purge_months')); $evAll = BitvEvents::count(); $evOld = BitvEvents::countOlderThan($pm); ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Chronik aufräumen</h3>
        <p class="ui-hint">Löscht Einträge der Chronik (Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen), die älter sind als die gewählte Zahl Monate. Die Wochenwerte der Diagramme und die Bewertungen selbst bleiben erhalten.</p>
        <div class="ui-fields">
            <div class="ui-field">
                <label for="bitv-ev-months">Älter als (Monate)</label>
                <input class="rex-input" id="bitv-ev-months" type="number" min="1" max="120" name="events_months" value="<?= $pm ?>">
                <p class="ui-field-help">Aktuell <?= (int) $evAll ?> Einträge, davon <?= (int) $evOld ?> älter als <?= $pm ?> Monate.</p>
            </div>
            <div class="ui-field">
                <label for="bitv-ev-confirm">Bestätigung</label>
                <div class="ui-inline">
                    <input class="rex-input" id="bitv-ev-confirm" type="text" name="purge_confirm" placeholder="LÖSCHEN eintippen" autocomplete="off">
                    <button class="rex-button" data-variant="danger" type="submit" name="bitv_settings" value="purge_events"><i class="rex-icon fa-solid fa-trash" aria-hidden="true"></i> Jetzt löschen</button>
                </div>
            </div>
        </div>
        <p class="ui-field-help">Automatisch aufräumen lässt sich unter „Automatik“ einschalten.</p>
    </section>
</form>
<?php if (!BitvService::isMultilingual()): ?>
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Prüfungen zurücksetzen</h3>
        <div class="ui-callout">Löscht alle Bewertungen, Prüfläufe, Befunde, Seitenstände, die Prüfchronik und die Tagesstände (Verlauf der Prozentwerte). Prüfkatalog, Einstellungen, Erklärung und Automatik bleiben erhalten. Das lässt sich nicht rückgängig machen.</div>
        <div class="ui-inline">
            <input class="rex-input" type="text" name="reset_confirm" placeholder="ZURÜCKSETZEN eintippen" autocomplete="off" aria-label="Zur Bestätigung ZURÜCKSETZEN eintippen">
            <button class="rex-button" data-variant="danger" type="submit" name="bitv_settings" value="reset"><i class="rex-icon fa-solid fa-trash"></i> Alle Prüfungen zurücksetzen</button>
        </div>
    </section>
</form>
<?php else: $rName = (string) Language::get(BitvService::clang())?->name; ?>
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Prüfungen zurücksetzen: nur <?= $e($rName) ?></h3>
        <div class="ui-callout">Löscht <strong>nur für die Sprache „<?= $e($rName) ?>“</strong> alle Bewertungen, Prüfläufe, Befunde, Seitenstände, die Prüfchronik und die Tagesstände. Alle anderen Sprachen bleiben unverändert. Medienbewertungen (PDF, Video), Prüfkatalog, Einstellungen, Erklärung und Automatik bleiben erhalten. Das lässt sich nicht rückgängig machen.</div>
        <div class="ui-inline">
            <input class="rex-input" type="text" name="reset_confirm" placeholder="ZURÜCKSETZEN eintippen" autocomplete="off" aria-label="Zur Bestätigung ZURÜCKSETZEN eintippen">
            <button class="rex-button" data-variant="danger" type="submit" name="bitv_settings" value="reset"><i class="rex-icon fa-solid fa-trash"></i> Nur <?= $e($rName) ?> zurücksetzen</button>
        </div>
    </section>
</form>
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Prüfungen zurücksetzen: alle Sprachen</h3>
        <div class="ui-callout"><strong>Achtung, betrifft alle Sprachen:</strong> Löscht die Bewertungen, Prüfläufe, Befunde, Seitenstände, die Chronik und die Tagesstände <strong>jeder</strong> Sprache sowie alle Medienbewertungen. Einstellungen, Erklärung, Prüfkatalog und Automatik bleiben erhalten. Das lässt sich nicht rückgängig machen. Laden Sie vorher eine Sicherung herunter.</div>
        <div class="ui-inline">
            <input class="rex-input" type="text" name="reset_all_confirm" placeholder="ALLE SPRACHEN ZURÜCKSETZEN eintippen" autocomplete="off" aria-label="Zur Bestätigung ALLE SPRACHEN ZURÜCKSETZEN eintippen">
            <button class="rex-button" data-variant="danger" type="submit" name="bitv_settings" value="reset_all"><i class="rex-icon fa-solid fa-trash"></i> Alle Sprachen zurücksetzen</button>
        </div>
    </section>
</form>
<?php endif; ?>
</div>
</div>
<?php endif; ?>
</div>
