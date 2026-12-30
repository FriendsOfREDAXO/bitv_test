<?php

/** BITV-Test: Einstellungen → Genaue Prüfung (Sa11y im Browser). */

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
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
<fieldset class="ui-sets" <?= $dis ?>>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Genaue Prüfung im Browser</h3>
        <p class="ui-hint">Das Frontend schickt das Ergebnis jeder geöffneten Seite an den BITV-Test, nur für angemeldete Benutzer mit Recht „Frontend prüfen“.</p>
        <div class="ui-fields">
            <?= $sCheck('browser_collect', 'Ergebnisse von Sa11y im Frontend einsammeln', (bool) BitvSettings::get('browser_collect')) ?>
            <?= $sCheck('axe_collect', 'axe-core im Browser verwenden', (bool) BitvSettings::get('axe_collect'), 'Kontraste, ARIA, Sichtbarkeit u. a. Läuft in Ihrem Browser, wenn Sie „Website → Genaue Prüfung“ starten. Der Server braucht dafür nichts außer diesem AddOn.') ?>
            <?= $sCheck('collect_passive', 'Auch beim normalen Seitenaufruf einsammeln', (bool) BitvSettings::get('collect_passive'), 'Nicht empfohlen: jeder Aufruf durch angemeldete Benutzer erzeugt dann Last.') ?>
        </div>
        <details class="ui-help">
            <summary>Über axe-core und Sa11y</summary>
            <ul>
                <li><strong>axe-core</strong> ist die Prüfmaschine von Deque (MPL 2.0) und im AddOn mitgeliefert. Ohne Sa11y ist es die Quelle der Genauen Prüfung.</li>
                <li><strong>Sa11y</strong> erkennt zusätzlich Fake-Überschriften, Tabellen und Buttons. Es läuft, wenn Sie angemeldet sind und Sa11y im Frontend eingebunden ist, zum Beispiel über das AddOn <strong>FOR Sa11y</strong>.</li>
            </ul>
        </details>
        <p class="ui-hint">Status: <?= BitvBrowser::sa11yInstalled() ? '<span class="ui-chip ui-chip--ok">FOR Sa11y installiert</span> ' . (BitvBrowser::sa11yAutoInject() ? 'Automatische Einbindung im Frontend ist eingeschaltet.' : '<strong>Achtung:</strong> „Automatisch einbinden“ ist in FOR Sa11y aus; ohne Einbindung im Frontend (oder im Template) kommen keine Ergebnisse.') : '<span class="ui-chip">FOR Sa11y nicht installiert</span> Sie können Sa11y auch auf anderem Weg einbinden; das Ereignis „sa11y-check-complete“ genügt.' ?></p>
    </section>
    <?= $sSave([['save_browser', 'Speichern', 'primary', '']]) ?>
</fieldset>
</form>
</div>
