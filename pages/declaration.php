<?php

/** BITV-Test: Erklärung zur Barrierefreiheit – Formular, Vorbelegung aus den Prüfergebnissen, Vorschau, Download. */

use Redaxo\Core\Core;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;

$e = static fn (?string $s): string => escape((string) $s);
$csrf = CsrfToken::factory('bitv_test_declaration');
$canEdit = Core::getUser()?->admin || Core::getUser()?->hasPerm('bitv_test[declaration]');
$c = BitvService::clang(); // Sprache der Erklärung (jede Sprache hat eigene Felder; die Hauptsprache die bisherigen Schlüssel)
$multi = BitvService::isMultilingual();
$langName = $multi ? (string) Language::get($c)?->name : '';
$langSuffix = '' !== $langName ? ' (' . $langName . ')' : '';
$isMain = $c === BitvService::mainClang();

// Download als HTML-Datei
if ('declaration' === Request::get('bitv_export', 'string', '')) {
    Response::cleanOutputBuffers();
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="erklaerung-zur-barrierefreiheit.html"');
    echo '<!doctype html><html lang="' . $e($multi ? (string) Language::get($c)?->code : 'de') . '"><head><meta charset="utf-8"><title>' . $e(BitvDeclaration::title($c)) . '</title></head><body><h1>' . $e(BitvDeclaration::title($c)) . '</h1>' . BitvDeclaration::html($c) . '</body></html>';
    exit;
}

if ($canEdit && 'POST' === Request::server('REQUEST_METHOD', 'string') && '' !== Request::post('bitv_decl', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $action = Request::post('bitv_decl', 'string');
        if ('suggest' === $action) {
            BitvDeclaration::set('noncontent', BitvDeclaration::suggestNonAccessible($c), $c);
            BitvDeclaration::set('checked', date('Y-m-d'), $c);
            if ('' === BitvDeclaration::get('created', $c)) {
                BitvDeclaration::set('created', date('Y-m-d'), $c);
            }
            $q = BitvService::progress()['quota'];
            BitvDeclaration::set('status', null !== $q && $q >= 100 && !BitvReport::data()['open'] ? 'full' : 'partial', $c);
            echo Message::success('Aus den Prüfergebnissen vorbelegt: nicht barrierefreie Inhalte, Prüfdatum und Stand. Bitte prüfen und ergänzen.');
        } else {
            foreach (['org', 'url', 'method_note', 'created', 'checked', 'email', 'phone', 'form_url', 'response'] as $k) {
                // Adressen: nur https?:// oder relative Pfade (kein javascript: o. Ä.)
                if ('form_url' === $k && '' !== trim(Request::post('decl_' . $k, 'string')) && '' === BitvDeclaration::safeUrl(Request::post('decl_' . $k, 'string'))) {
                    echo Message::warning('Die Adresse des Meldeformulars wurde nicht übernommen: erlaubt sind nur https://… und relative Pfade.');
                    continue;
                }
                BitvDeclaration::set($k, trim(Request::post('decl_' . $k, 'string')), $c);
            }
            foreach (['noncontent', 'reasons', 'alternatives', 'arbitration', 'service'] as $k) {
                BitvDeclaration::set($k, trim(Request::post('decl_' . $k, 'string')), $c);
            }
            $tp = Request::post('decl_template', 'string');
            BitvDeclaration::set('template', isset(BitvDeclaration::TEMPLATES[$tp]) ? $tp : 'bitv', $c);
            $st = Request::post('decl_status', 'string');
            BitvDeclaration::set('status', isset(BitvDeclaration::STATUS[$st]) ? $st : 'partial', $c);
            $m = Request::post('decl_method', 'string');
            BitvDeclaration::set('method', isset(BitvDeclaration::METHODS[$m]) ? $m : 'self', $c);
            BitvDeclaration::set('published', Request::post('decl_published', 'int', 0) ? '1' : '0', $c);
            echo Message::success('Gespeichert.' . (BitvDeclaration::published($c) ? ' Die Erklärung ist für die Website freigegeben.' : ''));
        }
    }
}

$g = static fn (string $k): string => $e(BitvDeclaration::get($k, $c));
$dis = $canEdit ? '' : ' disabled';
$field = static fn (string $key, string $label, string $help = '', string $type = 'text', string $ph = '', string $cls = ''): string =>
    '<div class="ui-field' . ('' !== $cls ? ' ' . $cls : '') . '"><label for="decl-' . $key . '">' . $label . '</label>'
    . '<input class="rex-input" id="decl-' . $key . '" type="' . $type . '" name="decl_' . $key . '" value="' . escape(BitvDeclaration::get($key, $c)) . '" placeholder="' . escape($ph) . '">'
    . ('' !== $help ? '<p class="ui-field-help">' . $help . '</p>' : '') . '</div>';
$area = static fn (string $key, string $label, int $rows, string $help = '', bool $wide = true): string =>
    '<div class="ui-field' . ($wide ? ' ui-field--wide' : '') . '"><label for="decl-' . $key . '">' . $label . '</label>'
    . '<textarea class="rex-input" id="decl-' . $key . '" name="decl_' . $key . '" rows="' . $rows . '">' . escape(BitvDeclaration::get($key, $c)) . '</textarea>'
    . ('' !== $help ? '<p class="ui-field-help">' . $help . '</p>' : '') . '</div>';
$published = BitvDeclaration::published($c);
$flagged = '1' === BitvDeclaration::get('published', $c); // Freigabe-Häkchen (weitere Sprachen zählen zusätzlich nur mit eigenen Feldern)
?>
<div class="bitv-ui">
    <div class="ui-listbar">
        <div class="ui-bar-main">
            <?php if ($multi): ?><span class="ui-chip">Sprache: <?= $e($langName) ?></span><?php endif; ?>
            <?= $published ? '<span class="ui-chip ui-chip--ok">freigegeben</span>' : ($flagged ? '<span class="ui-chip">freigegeben, aber noch ohne eigene Angaben</span>' : '<span class="ui-chip">Entwurf, nicht freigegeben</span>') ?>
            <span class="ui-bar-meta">Vorlage, keine Rechtsberatung: bitte vor der Veröffentlichung von der verantwortlichen Stelle prüfen lassen.</span>
        </div>
        <div class="ui-bar-end">
            <?php if ($canEdit): ?><button class="rex-button" type="submit" form="decl-form" name="bitv_decl" value="suggest"><i class="rex-icon fa-solid fa-wand-magic-sparkles"></i> Aus Prüfergebnissen vorbelegen</button><?php endif; ?>
            <a class="rex-button" href="<?= $e(BitvService::pageUrl(['bitv_export' => 'declaration'])) ?>"><i class="rex-icon fa-solid fa-download"></i> Als HTML-Datei laden</a>
        </div>
    </div>
        <?php if ($multi && !$isMain): ?>
            <div class="ui-callout">Die Erklärung gilt nur für <strong><?= $e($langName) ?></strong>. Es wird nichts von der Hauptsprache (<?= $e((string) Language::get(BitvService::mainClang())?->name) ?>) übernommen. Solange sie hier nicht freigegeben ist oder keine eigenen Angaben hat, bleibt der Platzhalter in dieser Sprache auf der Website leer.</div>
        <?php endif; ?>
        <details class="ui-help ui-help--bar">
            <summary>Hinweise zur Vorlage</summary>
            <?php if ('bfsg' === BitvDeclaration::template($c)): ?>
                <ul>
                    <li>Die Vorlage für private Anbieter orientiert sich an den Informationspflichten des Barrierefreiheitsstärkungsgesetzes (BFSG).</li>
                    <li>Ob und in welchem Umfang das BFSG für Ihr Angebot gilt (zum Beispiel Ausnahmen für Kleinstunternehmen) und welche Angaben Sie machen müssen, klären Sie mit Ihrer Rechtsberatung.</li>
                    <li>Das AddOn behauptet keine Konformität.</li>
                </ul>
            <?php else: ?>
                <ul>
                    <li>Die Erklärung folgt dem EU-Muster (Durchführungsbeschluss (EU) 2018/1523).</li>
                    <li>Das AddOn behauptet keine Konformität.</li>
                </ul>
            <?php endif; ?>
        </details>

    <div class="ui-split">
        <form id="decl-form" class="ui-form" action="<?= $e(BitvService::pageUrl()) ?>" method="post" data-bitv-autosave="bitv_decl=save">
            <?= $csrf->getHiddenField() ?>
            <?php if ($multi && !$isMain): ?>
                <div class="ui-callout" role="note"><strong>Bitte in dieser Sprache (<?= $e($langName) ?>) schreiben:</strong> Name der Stelle, Angaben, Kontakt und alle Textfelder tragen Sie bitte in <?= $e($langName) ?> ein. Haben Sie die Erklärung schon auf <?= $e((string) Language::get(BitvService::mainClang())?->name) ?> geschrieben, wechseln Sie oben in diese Sprache, kopieren den Text und fügen ihn hier ein. Danach übersetzen Sie ihn. Die festen Sätze und Überschriften der Vorlage in der Vorschau sind noch deutsch.</div>
            <?php endif; ?>
            <fieldset <?= $dis ?>>
                <section class="ui-fs ui-tabpanel" id="decl-panel-1" data-tab="Website und Stand">
                    <h3 class="ui-fs-title">Website und Stand</h3>
                    <div class="ui-fields">
                        <div class="ui-field">
                            <label for="decl-template">Vorlage</label>
                            <select class="rex-input" id="decl-template" name="decl_template">
                                <?php foreach (BitvDeclaration::TEMPLATES as $k => $label): ?>
                                    <option value="<?= $k ?>"<?= BitvDeclaration::template($c) === $k ? ' selected' : '' ?>><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="ui-field-help">Öffentliche Stellen: BITV-Vorlage. Private Anbieter (BFSG): BFSG-Vorlage. Nach dem Wechsel die Seite neu laden.</p>
                        </div>
                        <div class="ui-field">
                            <label for="decl-status">Stand der Vereinbarkeit</label>
                            <select class="rex-input" id="decl-status" name="decl_status">
                                <?php foreach (BitvDeclaration::STATUS as $k => [$label]): ?>
                                    <option value="<?= $k ?>"<?= BitvDeclaration::get('status', $c) === $k ? ' selected' : '' ?>><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="ui-field-help">„Vollständig vereinbar“ nur mit vollständiger Prüfung. Automatische Tests genügen nicht.</p>
                        </div>
                        <?= $field('org', 'Name der Stelle', '', 'text', 'z. B. Musterverein e. V.') ?>
                        <?= $field('url', 'Adresse der Website', 'Leer lassen für die Standarddomain.', 'text', BitvDeclaration::siteUrl($c)) ?>
                        <?php if ('bfsg' === BitvDeclaration::template($c)): ?><?= $area('service', 'Angebot', 2, 'Kurze Beschreibung, zum Beispiel „Online-Shop für …“.') ?><?php endif; ?>
                    </div>
                </section>

                <section class="ui-fs ui-tabpanel" id="decl-panel-2" data-tab="Nicht barrierefreie Inhalte">
                    <h3 class="ui-fs-title">Nicht barrierefreie Inhalte</h3>
                    <div class="ui-fields">
                        <?= $area('noncontent', 'Inhalte (ein Eintrag pro Zeile)', 4, 'Mit „Aus Prüfergebnissen vorbelegen“ (oben) übernehmen Sie die offenen Prüfschritte.') ?>
                        <?= $area('reasons', 'Gründe', 3, 'z. B. unverhältnismäßige Belastung oder Inhalte von Dritten.', false) ?>
                        <?= $area('alternatives', 'Barrierefreie Alternativen', 3, '', false) ?>
                    </div>
                </section>

                <section class="ui-fs ui-tabpanel" id="decl-panel-3" data-tab="Erstellung">
                    <h3 class="ui-fs-title">Erstellung</h3>
                    <div class="ui-fields ui-fields--3">
                        <div class="ui-field ui-field--wide">
                            <label for="decl-method">Art der Bewertung</label>
                            <select class="rex-input" id="decl-method" name="decl_method">
                                <?php foreach (BitvDeclaration::METHODS as $k => $label): ?>
                                    <option value="<?= $k ?>"<?= BitvDeclaration::get('method', $c) === $k ? ' selected' : '' ?>><?= $e(ucfirst($label)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?= $field('method_note', 'Ergänzung zur Methode (optional)', 'z. B. Name der Prüfstelle.') ?>
                        <?= $field('created', 'Erstellt am', '', 'date') ?>
                        <?= $field('checked', 'Zuletzt überprüft am', '', 'date') ?>
                    </div>
                </section>

                <section class="ui-fs ui-tabpanel" id="decl-panel-4" data-tab="Rückmeldung und Durchsetzung">
                    <h3 class="ui-fs-title">Rückmeldung und Durchsetzung</h3>
                    <div class="ui-fields">
                        <?= $field('form_url', 'Adresse des Meldeformulars', '', 'text', 'https://…/barriere-melden/', 'ui-field--wide') ?>
                        <?= $field('email', 'E-Mail', '', 'email') ?>
                        <?= $field('phone', 'Telefon') ?>
                        <?= $field('response', 'Antwortzeit', '', 'text', '', 'ui-field--wide') ?>
                        <?= $area('arbitration', 'Durchsetzungsverfahren (Schlichtung)', 4, 'Öffentliche Stellen: Schlichtungsstelle nach BGG. Für private Anbieter gelten andere Regeln (BFSG). Bitte vor der Veröffentlichung prüfen.') ?>
                    </div>
                </section>

                <section class="ui-fs ui-tabpanel" id="decl-panel-5" data-tab="Veröffentlichen">
                    <h3 class="ui-fs-title">Veröffentlichen</h3>
                    <div class="ui-fields">
                        <div class="ui-field ui-field--wide">
                            <label class="ui-check"><input type="checkbox" name="decl_published" value="1"<?= $flagged ? ' checked' : '' ?>> Erklärung für die Website freigeben<?= $e($langSuffix) ?></label>
                            <p class="ui-field-help">Ohne Freigabe erscheint die Erklärung nirgends (weder im Modul noch über den Platzhalter).</p>
                            <p class="ui-field-help">Platzhalter für jeden Editor und jedes Modul: <code>{{bitv_erklaerung}}</code> (Text) und <code>{{bitv_erklaerung_titel}}</code> (Überschrift).</p>
                        </div>
                    </div>
                </section>

            </fieldset>
        </form>

        <aside class="ui-preview" aria-label="Vorschau der Erklärung">
            <h3 class="ui-h">So erscheint die Erklärung auf der Website<?= $e($langSuffix) ?></h3>
            <div class="bitv-decl-preview">
                <h1><?= $e(BitvDeclaration::title($c) . $langSuffix) ?></h1>
                <?= BitvDeclaration::html($c) ?>
            </div>
        </aside>
    </div>
    <?php if ($canEdit): ?>
    <div class="ui-savebar">
        <span class="bitv-autohint"><i class="rex-icon fa-solid fa-circle-check" aria-hidden="true"></i> Änderungen werden automatisch gespeichert</span>
        <button class="rex-button bitv-save" data-variant="primary" type="submit" form="decl-form" name="bitv_decl" value="save">Speichern</button>
    </div>
    <?php endif; ?>
</div>
<script nonce="<?= Response::getNonce() ?>">
(function () {
    var form = document.getElementById('decl-form'); if (!form) { return; }
    var panels = Array.prototype.slice.call(form.querySelectorAll('.ui-tabpanel')); if (panels.length < 2) { return; }
    var names = ['Website', 'Inhalte', 'Erstellung', 'Rückmeldung', 'Freigabe'], KEY = 'bitv_decl_tab', cur = 0;
    try { cur = Math.min(panels.length - 1, Math.max(0, parseInt(sessionStorage.getItem(KEY) || '0', 10) || 0)); } catch (e) { cur = 0; }
    var list = document.createElement('div'); list.className = 'ui-tabs'; list.setAttribute('role', 'tablist'); list.setAttribute('aria-label', 'Abschnitte der Erklärung');
    var tabs = panels.map(function (p, i) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'ui-tab'; b.setAttribute('role', 'tab');
        b.id = 'decl-tab-' + (i + 1); b.setAttribute('aria-controls', p.id); b.textContent = names[i] || p.dataset.tab;
        p.setAttribute('role', 'tabpanel'); p.setAttribute('aria-labelledby', b.id);
        b.addEventListener('click', function () { show(i, true); });
        b.addEventListener('keydown', function (ev) {
            var d = ev.key === 'ArrowRight' ? 1 : ev.key === 'ArrowLeft' ? -1 : 0; if (!d) { return; }
            ev.preventDefault(); show((i + d + panels.length) % panels.length, true);
        });
        list.appendChild(b); return b;
    });
    function show(n, focus) {
        cur = n;
        panels.forEach(function (p, i) { p.hidden = i !== n; tabs[i].setAttribute('aria-selected', i === n ? 'true' : 'false'); tabs[i].tabIndex = i === n ? 0 : -1; });
        if (focus) { tabs[n].focus(); }
        try { sessionStorage.setItem(KEY, String(n)); } catch (e) { /* ohne Speicher: Reiter gilt nur für diese Ansicht */ }
    }
    form.classList.add('has-tabs');
    form.insertBefore(list, form.querySelector('fieldset'));
    show(cur, false);
})();
</script>
