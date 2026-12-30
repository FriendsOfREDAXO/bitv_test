<?php

/** BITV-Test: Einstellungen → Ausschlüsse und Befunde. */

use Redaxo\Core\Content\Category;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvExport;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;

require __DIR__ . '/settings._common.php';
?>
<?php
$catOptions = '';
$selectedCats = BitvSettings::list('exclude_cats');
$walk = static function (array $cats, int $depth) use (&$walk, &$catOptions, $selectedCats, $e): void {
    foreach ($cats as $c) {
        $catOptions .= '<option value="' . $c->id . '"' . (in_array((string) $c->id, $selectedCats, true) ? ' selected' : '') . '>' . str_repeat('— ', $depth) . $e($c->name) . '</option>';
        $walk($c->getChildren(), $depth + 1);
    }
};
$walk(Category::getRootCategories(), 0);
?>
<div class="bitv-ui">
<form action="<?= $e(BitvService::pageUrl()) ?>" method="post">
<?= $csrf->getHiddenField() ?>
<fieldset class="ui-sets" <?= $dis ?>>
    <section class="ui-fs">
        <h3 class="ui-fs-title">Ausschlüsse</h3>
        <div class="ui-fields">
            <div class="ui-field ui-field--wide">
                <label for="bitv-cats">Kategorien</label>
                <select class="rex-input" id="bitv-cats" name="exclude_cats[]" multiple size="8"><?= $catOptions ?></select>
                <p class="ui-field-help">Mit allen Unterkategorien. Mehrfachauswahl mit Strg bzw. Cmd.</p>
            </div>
            <div class="ui-field">
                <label for="bitv-articles">Einzelne Artikel</label>
                <textarea class="rex-input" id="bitv-articles" name="exclude_articles" rows="3" placeholder="12, 45, 78"><?= $e((string) BitvSettings::get('exclude_articles')) ?></textarea>
                <p class="ui-field-help">Artikel-IDs, durch Komma oder Zeilenumbruch getrennt.</p>
            </div>
            <div class="ui-field">
                <label for="bitv-urls">URL-Muster</label>
                <textarea class="rex-input" id="bitv-urls" name="exclude_urls" rows="3" placeholder="/aktuelles/*"><?= $e((string) BitvSettings::get('exclude_urls')) ?></textarea>
                <p class="ui-field-help">Eines pro Zeile, <code>*</code> als Platzhalter.</p>
            </div>
            <div class="ui-field ui-field--wide">
                <label for="bitv-sel">Bereiche ausblenden</label>
                <textarea class="rex-input" id="bitv-sel" name="exclude_selectors" rows="2" placeholder=".cookie-banner, #chat"><?= $e((string) BitvSettings::get('exclude_selectors')) ?></textarea>
                <p class="ui-field-help">CSS-Selektoren (<code>.klasse</code>, <code>#id</code>, <code>tag</code>), durch Komma getrennt. Sie werden im Bericht genannt.</p>
            </div>
        </div>
    </section>

    <section class="ui-fs">
        <h3 class="ui-fs-title">Befunde</h3>
        <div class="ui-fields">
            <?= $sCheck('collapse_recurring', 'Wiederkehrende Befunde zusammenfassen', (bool) BitvSettings::get('collapse_recurring'), 'Befunde, die auf mindestens 5 Seiten an derselben Stelle stehen (Kopf, Fuß, Cookie-Banner), erscheinen nur einmal.') ?>
            <div class="ui-field ui-field--wide">
                <label for="bitv-gen">Weitere unklare Linktexte</label>
                <textarea class="rex-input" id="bitv-gen" name="generic_links" rows="2" placeholder="zum Angebot"><?= $e((string) BitvSettings::get('generic_links')) ?></textarea>
                <p class="ui-field-help">Eine Phrase pro Zeile, Groß-/Kleinschreibung egal. Ergänzt die eingebaute Liste („hier“, „mehr erfahren“, „weiterlesen“ …).</p>
            </div>
        </div>
    </section>
    <?= $sSave([['save_exclude', 'Speichern', 'primary', '']]) ?>
</fieldset>
</form>
</div>
