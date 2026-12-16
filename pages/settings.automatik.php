<?php

/** BITV-Test: Einstellungen → Automatik (Cronjob, E-Mail-Bericht, Aufbewahrung, API). */

use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvExport;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;

require __DIR__ . '/settings._common.php';
?>
<div class="bitv-ui">
<form action="<?= BitvService::pageUrl() ?>" method="post">
<?= $csrf->getHiddenField() ?>
<fieldset class="ui-sets" <?= $dis ?>>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Cronjob und E-Mail-Bericht</h3>
        <p class="ui-hint">
            <?php if ($cron): ?>
                <span class="ui-chip ui-chip--ok">Cronjob eingerichtet</span>
                Nächster Lauf: <strong><?= $cron['nexttime'] ? $e(date('d.m.Y H:i', strtotime((string) $cron['nexttime']))) . ' Uhr' : '–' ?></strong> · <?= (int) $cron['status'] ? 'aktiv' : 'inaktiv' ?>
                · <a href="<?= $e(rex_url::backendPage('cronjob/cronjobs')) ?>">in der Cronjob-Verwaltung ansehen</a>
            <?php else: ?>
                <span class="ui-chip">Cronjob noch nicht eingerichtet</span>
            <?php endif; ?>
            <?php if (!BitvCron::available()): ?> <span class="ui-chip ui-chip--error">AddOn „cronjob“ nicht aktiv</span><?php endif; ?>
        </p>
        <?php if ($overdue = BitvCron::overdue()): ?><div class="ui-callout"><?= $e($overdue) ?></div><?php endif; ?>
        <div class="ui-fields">
            <div class="ui-field">
                <label for="bitv-int">Prüfen</label>
                <select class="form-control" id="bitv-int" name="cron_interval">
                    <?php foreach (BitvSettings::INTERVALS as $k => $label): ?><option value="<?= $k ?>"<?= (string) BitvSettings::get('cron_interval') === $k ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                </select>
                <p class="ui-field-help">Wie oft der Cronjob läuft.</p>
            </div>
            <div class="ui-field">
                <label for="bitv-keep">Aufbewahrung der Läufe</label>
                <input class="form-control" type="number" min="0" max="500" id="bitv-keep" name="keep_scans" value="<?= (int) BitvSettings::get('keep_scans') ?>">
                <p class="ui-field-help">Anzahl der letzten Gesamtläufe, ältere werden gelöscht. 0 = nichts löschen.</p>
            </div>
            <div class="ui-field ui-field--wide">
                <label for="bitv-mail">Bericht senden an</label>
                <input class="form-control" id="bitv-mail" type="text" name="cron_emails" value="<?= $e((string) BitvSettings::get('cron_emails')) ?>" placeholder="name@example.org">
                <p class="ui-field-help">E-Mail-Adressen, durch Komma getrennt.</p>
            </div>
            <?php if (BitvService::isMultilingual()): $selCl = BitvSettings::cronClangs(); ?>
            <div class="ui-field ui-field--wide">
                <span class="ui-label">Sprachen im Cronjob und Bericht</span>
                <input type="hidden" name="cron_clangs_form" value="1">
                <?php foreach (rex_clang::getAll() as $cl): ?><label class="ui-check"><input type="checkbox" name="cron_clangs[]" value="<?= (int) $cl->getId() ?>"<?= in_array((int) $cl->getId(), $selCl, true) ? ' checked' : '' ?>> <?= $e($cl->getName()) ?></label><?php endforeach; ?>
                <p class="ui-field-help">Der Cronjob prüft und berichtet nur die angehakten Sprachen, jede für sich. Nichts angehakt = alle Sprachen.</p>
            </div>
            <?php endif; ?>
            <?= $sCheck('cron_only_new', 'Nur bei neuen Befunden senden', (bool) BitvSettings::get('cron_only_new')) ?>
        </div>
        <details class="ui-help">
            <summary>Wichtig: Systemcron</summary>
            <p>Der Cronjob läuft nur mit einem Systemcron (Server-Cron): <code>php redaxo/bin/console cronjob:run</code>, mindestens einmal pro Stunde. Besuche im Frontend oder Backend starten ihn nicht. Ohne Systemcron läuft nie ein automatischer Lauf.</p>
        </details>
    </section>

    <?php $periodCron = BitvCron::periodRow(); ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Wochen- und Monatsbericht per E-Mail</h3>
        <p class="ui-hint">
            <?php if ($periodCron): ?><span class="ui-chip ui-chip--ok">Cronjob eingerichtet</span> nächster Lauf: <strong><?= $periodCron['nexttime'] ? $e(date('d.m.Y H:i', strtotime((string) $periodCron['nexttime']))) . ' Uhr' : '–' ?></strong><?php else: ?><span class="ui-chip">ausgeschaltet</span> (Standard)<?php endif; ?>
        </p>
        <div class="ui-fields">
            <?= $sCheck('period_mail_weekly', 'Wochenbericht senden (montags, für die Woche davor)', (bool) BitvSettings::get('period_mail_weekly')) ?>
            <?= $sCheck('period_mail_monthly', 'Monatsbericht senden (am 1., für den Monat davor)', (bool) BitvSettings::get('period_mail_monthly')) ?>
            <div class="ui-field">
                <label for="bitv-pm-mode">Darstellung</label>
                <select class="form-control" id="bitv-pm-mode" name="period_mail_mode">
                    <option value="customer"<?= 'internal' !== (string) BitvSettings::get('period_mail_mode') ? ' selected' : '' ?>>Für Kunden (verständlich, ohne Technik)</option>
                    <option value="internal"<?= 'internal' === (string) BitvSettings::get('period_mail_mode') ? ' selected' : '' ?>>Intern (mit geänderten Seiten und Bewertungen)</option>
                </select>
            </div>
            <div class="ui-field">
                <label for="bitv-pm-mail">Empfänger</label>
                <input class="form-control" id="bitv-pm-mail" type="text" name="period_mail_emails" value="<?= $e((string) BitvSettings::get('period_mail_emails')) ?>" placeholder="leer = Empfänger des Prüfberichts">
                <p class="ui-field-help">E-Mail-Adressen, durch Komma getrennt.</p>
            </div>
        </div>
        <p class="ui-field-help">Die Berichte kommen aus dem Cronjob (täglich 6 Uhr, nur mit Systemcron) und stehen danach in der Chronik. Vorschau und Versand von Hand: Prüfbericht → Wochen- und Monatsbericht.</p>
    </section>

    <?php $purgeCron = BitvCron::cleanupRow(); ?>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Chronik automatisch aufräumen</h3>
        <p class="ui-hint">
            <?php if ($purgeCron): ?><span class="ui-chip ui-chip--ok">Cronjob eingerichtet</span> nächster Lauf: <strong><?= $purgeCron['nexttime'] ? $e(date('d.m.Y H:i', strtotime((string) $purgeCron['nexttime']))) . ' Uhr' : '–' ?></strong><?php else: ?><span class="ui-chip">ausgeschaltet</span> (Standard)<?php endif; ?>
        </p>
        <div class="ui-fields">
            <?= $sCheck('events_purge_cron', 'Alte Chronik-Einträge täglich automatisch löschen', (bool) BitvSettings::get('events_purge_cron'), 'Läuft als eigener Cronjob um 4 Uhr (wie die automatische Prüfung nur mit Systemcron). Standardmäßig aus.') ?>
            <div class="ui-field">
                <label for="bitv-ev-pm">Einträge löschen, die älter sind als (Monate)</label>
                <input class="form-control" id="bitv-ev-pm" type="number" min="1" max="120" name="events_purge_months" value="<?= max(1, (int) BitvSettings::get('events_purge_months')) ?>">
            </div>
        </div>
    </section>

    <section class="ui-fs">
        <h3 class="ui-fs-title">Externer Abruf (API)</h3>
        <?php if (class_exists('FriendsOfRedaxo\\Api\\RouteCollection')): ?>
            <p class="ui-hint">Stand, Prüfbericht, Prüfschritte und Befunde lassen sich über das AddOn <strong>API</strong> abrufen. Legen Sie unter <a href="<?= $e(rex_url::backendPage('api/token')) ?>">API → Token</a> ein Token an und vergeben Sie die Rechte (Scopes).</p>
            <details class="ui-help">
                <summary>Endpunkte und Beispiel</summary>
                <div class="ui-table-wrap"><table class="ui-table">
                    <thead><tr><th>Scope</th><th>Abruf</th><th>Formate</th></tr></thead>
                    <tr><td><code>bitv/status</code></td><td><code>GET /api/bitv/status</code> Kurzstand</td><td>JSON</td></tr>
                    <tr><td><code>bitv/report</code></td><td><code>GET /api/bitv/report</code> Prüfbericht</td><td>JSON, <code>?format=html</code></td></tr>
                    <tr><td><code>bitv/steps</code></td><td><code>GET /api/bitv/steps</code> alle Prüfschritte mit Bewertung</td><td>JSON, <code>?format=csv</code></td></tr>
                    <tr><td><code>bitv/findings</code></td><td><code>GET /api/bitv/findings</code> Befunde (Filter: severity, step, url, page, per_page)</td><td>JSON, <code>?format=csv</code></td></tr>
                    <tr><td><code>bitv/events</code></td><td><code>GET /api/bitv/events</code> Chronik (Filter: type, article, from, to, q, page, per_page)</td><td>JSON, <code>?format=csv</code></td></tr>
                    <tr><td><code>bitv/events</code></td><td><code>GET /api/bitv/events/weekly</code> Wochenwerte für Diagramme</td><td>JSON</td></tr>
                    <tr><td><code>bitv/reports</code></td><td><code>GET /api/bitv/reports</code> Wochen- oder Monatsbericht (period, which, mode, format)</td><td>JSON, <code>?format=html</code></td></tr>
                    <tr><td><code>bitv/urls</code> (oder <code>bitv/status</code>)</td><td><code>GET /api/bitv/urls</code> Seitenliste für externe Prüfer (<code>only_changed=1</code>: nur Seiten ohne Ergebnis oder seitdem geändert)</td><td>JSON</td></tr>
                    <tr><td><code>bitv/browser</code></td><td><code>POST /api/bitv/browser</code> Ergebnisse der Genauen Prüfung von außen übergeben</td><td>JSON</td></tr>
                    <tr><td><code>bitv/scan</code></td><td><code>POST /api/bitv/scan</code> Prüflauf starten</td><td>JSON</td></tr>
                </table></div>
                <pre>curl -H "Authorization: Bearer IHR_TOKEN" "<?= $e(rtrim(BitvDeclaration::siteUrl(), '/')) ?>/api/bitv/report?format=html"</pre>
                <p class="ui-field-help">Die Endpunkte erscheinen auch in der API-Dokumentation (<a href="<?= $e(rex_url::backendPage('api/openapi')) ?>">API → OpenAPI</a>).</p>
            </details>
        <?php else: ?>
            <p class="ui-hint">Für den externen Abruf wird das AddOn <strong>API</strong> benötigt. Es ist nicht aktiv.</p>
        <?php endif; ?>
    </section>

    <?= $sSave([['save_auto', 'Speichern', 'btn-save', ''], ['save_cron', 'Speichern und Cronjob einrichten', 'btn-default', 'fa-clock-o'], ['test_mail', 'Testbericht senden', 'btn-default', 'fa-envelope-o']]) ?>
    <?php if ($canEdit && $cron): ?>
    <p class="ui-hint"><button class="btn btn-delete btn-xs" type="submit" name="bitv_settings" value="remove_cron">Cronjob entfernen</button> Stoppt die regelmäßige Prüfung und den E-Mail-Bericht.</p>
    <?php endif; ?>
</fieldset>
</form>
</div>
