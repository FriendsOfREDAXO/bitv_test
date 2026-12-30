<?php

/** BITV-Test: Medien – Alt-Texte und Titel im Medienpool, PDFs, Videos und Dokumente bewerten. */

use Redaxo\Core\Http\Response;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaManager\MediaManager;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Formatter;
use Redaxo\Core\View\Message;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvMedia;
use FriendsOfRedaxo\BitvTest\BitvService;

$e = static fn (?string $s): string => escape((string) $s);
$csrf = CsrfToken::factory('bitv_test_media');
$canEdit = Core::getUser()?->admin || Core::getUser()?->hasPerm('bitv_test[frontend]');
$c = BitvService::clang(); // Sprache, deren Alt-Feld die Liste bearbeitet
$multi = BitvService::isMultilingual();
$self = Url::backendPage('bitv_test/website/media', $multi ? ['clang' => $c] : []);
$langNames = [];
foreach (Language::getAll() as $cl) {
    $langNames[$cl->id] = $cl->name;
}

if ($canEdit && 'POST' === Request::server('REQUEST_METHOD', 'string') && 'save' === Request::post('bitv_media', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $n = 0;
        $old = BitvMedia::ratings();
        foreach (Request::post('rate', 'array', []) as $file => $status) {
            $note = trim((string) (Request::post('note', 'array', [])[$file] ?? ''));
            $prev = $old[$file] ?? null;
            if (($prev['status'] ?? '') !== (string) $status || (string) ($prev['note'] ?? '') !== $note) {
                BitvMedia::save((string) $file, '' === (string) $status ? null : (string) $status, $note);
                ++$n;
            }
        }
        $d = 0;
        // Die Methoden prüfen das Medienpool-Recht auf die Kategorie selbst und melden nur echte Änderungen
        $decoPost = Request::post('deco', 'array', []);
        foreach (Request::post('deco_seen', 'array', []) as $file => $origDeco) {
            $want = isset($decoPost[$file]);
            // in der Liste nicht geändert: den aktuellen Stand im Medienpool nicht überschreiben
            if ($want !== ('1' === (string) $origDeco) && BitvMedia::saveDecorative((string) $file, $want)) {
                ++$d;
            }
        }
        // Alt-Text direkt in der Liste ändern (gleiche Rechte wie „dekorativ“)
        $altPost = Request::post('alt', 'array', []);
        foreach (Request::post('alt_seen', 'array', []) as $file => $origAlt) {
            $alt = trim((string) ($altPost[$file] ?? ''));
            if ($alt !== trim((string) $origAlt) && BitvMedia::saveAlt((string) $file, $c, $alt)) {
                ++$d;
            }
        }
        // Titel direkt in der Liste ändern (gleiche Rechte)
        $titlePost = Request::post('title', 'array', []);
        foreach (Request::post('title_seen', 'array', []) as $file => $origTitle) {
            $title = trim((string) ($titlePost[$file] ?? ''));
            if ($title !== trim((string) $origTitle) && BitvMedia::saveTitle((string) $file, $c, $title)) {
                ++$d;
            }
        }
        $n += $d;
        echo Message::success($n . ' Änderung' . (1 === $n ? '' : 'en') . ' gespeichert.');
    }
}

$kinds = ['all' => 'Alle', 'image' => 'Bilder', 'pdf' => 'PDF', 'av' => 'Video und Audio', 'doc' => 'Dokumente', 'other' => 'Sonstige'];
$kind = Request::get('kind', 'string', 'all');
$kind = isset($kinds[$kind]) ? $kind : 'all';
$problems = 1 === Request::get('problems', 'int', 0);
$q = trim(Request::get('q', 'string', ''));

$ratings = BitvMedia::ratings();
$altField = BitvMedia::altField($c);
// Alt-Felder aller Sprachen (Sprachen mit gleichem Feld teilen sich den Befund)
$altByField = []; // Feld => Sprach-IDs
foreach (array_keys($langNames) as $cid) {
    $altByField[(string) BitvMedia::altField($cid)][] = $cid;
}
$extraFields = []; // Schlüssel => [Feld, Sprachnamen, Alt-Texte je Datei] für Sprachen mit abweichendem Alt-Text
if ($multi) {
    $i = 0;
    $fieldTables = BitvMedia::altFields();
    foreach ($altByField as $f => $cids) {
        if ('' === (string) $f) {
            continue;
        }
        // Ein sprachabhängiges Feld hat je Sprache eigene Werte, ein anderes nur einen für alle zugehörigen Sprachen
        $groups = 'translation' === ($fieldTables[$f] ?? '') ? array_map(static fn (int $x): array => [$x], $cids) : [$cids];
        foreach ($groups as $group) {
            if (in_array($c, $group, true) || ('translation' !== ($fieldTables[$f] ?? '') && (string) $altField === (string) $f)) {
                continue;
            }
            $alts = array_column(BitvMedia::rows($group[0]), 'alt', 'filename');
            $extraFields['alt_x' . $i++] = [$f, implode(', ', array_map(static fn (int $x): string => $langNames[$x], $group)), $alts];
        }
    }
}
$curLangName = $multi ? ($langNames[$c] ?? '') : '';
$noField = array_diff_key($altByField, [(string) $altField => 1]);
if ($multi && isset($noField['']) && null !== $altField) {
    $extraFields['alt_none'] = [null, implode(', ', array_map(static fn (int $x): string => $langNames[$x], $noField[''])), []];
}
$hasDeco = in_array('meta_decorative', array_column(Sql::showColumns(Core::TABLE_PREFIX . 'media'), 'name'), true);
$all = [];
$count = array_fill_keys(array_keys($kinds), 0);
$bad = array_fill_keys(array_keys($kinds), 0);
foreach (BitvMedia::rows($c) as $m) {
    $k = BitvMedia::kind((string) $m['filename']);
    $alt = trim($m['alt']);
    $rating = $ratings[$m['filename']]['status'] ?? null;
    $issues = [];
    $decorative = $m['decorative'];
    if ('image' === $k) {
        if ($i = BitvMedia::altIssue($alt, (string) $m['filename'], $decorative, null !== $altField)) {
            $issues[] = [$i[0], $i[1], $curLangName];
        }
        // weitere Sprachen mit eigenem Alt-Feld: ihre Befunde mit Sprachnennung (nur mehrsprachig)
        foreach ($extraFields as [$xf, $xNames, $xAlts]) {
            if ($i = BitvMedia::altIssue((string) ($xAlts[$m['filename']] ?? ''), (string) $m['filename'], $decorative, null !== $xf)) {
                $issues[] = [$i[0], $i[1], $xNames];
            }
        }
    } else {
        if (null === $rating) {
            $issues[] = ['warning', 'Noch nicht bewertet.', ''];
        } elseif ('no' === $rating) {
            $issues[] = ['error', 'Als nicht barrierefrei bewertet.', ''];
        } elseif ('partial' === $rating) {
            $issues[] = ['warning', 'Nur teilweise barrierefrei.', ''];
        }
    }
    if ('' === trim((string) $m['title'])) {
        $issues[] = ['warning', 'Titel fehlt (Feld „Titel“ im Medienpool).', ''];
    }
    $m['kind'] = $k;
    $m['alt'] = $alt;
    $m['issues'] = $issues;
    $m['worst'] = $issues ? (in_array('error', array_column($issues, 0), true) ? 'error' : 'warning') : 'ok';
    ++$count['all'];
    ++$count[$k];
    if ($issues) {
        ++$bad['all'];
        ++$bad[$k];
    }
    if (('all' === $kind || $kind === $k) && (!$problems || $issues) && ('' === $q || false !== mb_stripos($m['filename'] . ' ' . $m['title'] . ' ' . $alt, $q))) {
        $all[] = $m;
    }
}
$perPage = 100;
$pages = max(1, (int) ceil(count($all) / $perPage));
$page = max(1, min($pages, Request::get('page_no', 'int', 1)));
$rows = array_slice($all, ($page - 1) * $perPage, $perPage);
$url = static fn (array $p): string => $self . '&' . http_build_query($p + ['kind' => $kind, 'problems' => (int) $problems, 'q' => $q], '', '&');
?>
<div class="bitv-ui">
    <form class="ui-listbar" action="<?= $e(Url::backendController()) ?>" method="get" role="search">
        <input type="hidden" name="page" value="bitv_test/website/media"><?php if ($multi): ?><input type="hidden" name="clang" value="<?= (int) $c ?>"><?php endif; ?><input type="hidden" name="kind" value="<?= $e($kind) ?>"><input type="hidden" name="problems" value="<?= (int) $problems ?>">
        <div class="ui-bar-main">
            <label class="ui-bar-search"><span class="sr-only">Medien suchen</span><input type="search" class="rex-input" name="q" value="<?= $e($q) ?>" placeholder="Datei, Titel oder Beschreibung …" autocomplete="off"></label>
            <label class="ui-bar-field"><span>Typ</span>
                <select class="rex-input" data-bitv-nav>
                    <?php foreach ($kinds as $key => $label): ?><option value="<?= $e($url(['kind' => $key, 'page_no' => 1])) ?>"<?= $kind === $key ? ' selected' : '' ?>><?= $e($label) ?> (<?= (int) $count[$key] ?>)</option><?php endforeach; ?>
                </select>
            </label>
            <label class="ui-check ui-bar-check"><input type="checkbox" data-bitv-href="<?= $e($self . '&' . http_build_query(['kind' => $kind, 'problems' => $problems ? 0 : 1, 'q' => $q], '', '&')) ?>"<?= $problems ? ' checked' : '' ?>> Nur mit Befund (<?= (int) $bad[$kind] ?>)</label>
        </div>
        <div class="ui-bar-end">
            <span class="ui-bar-count" role="status"><?= count($all) ?> Datei<?= 1 === count($all) ? '' : 'en' ?><?= $pages > 1 ? ' · Seite ' . $page . ' von ' . $pages : '' ?></span>
            <?php if ('' !== ($stamp = \FriendsOfRedaxo\BitvTest\BitvTools::lastScanStamp())): ?><span class="ui-bar-meta"><?= $e($stamp) ?></span><?php endif; ?>
        </div>
    </form>

    <?php if ($multi): ?>
    <p class="ui-hint">Alt-Texte je Sprache (Bilder, ohne dekorative):
        <?php foreach (BitvMedia::missingAltByLang() as $cid => $st): ?>
            <span class="ui-chip<?= $cid === $c ? ' ui-chip--ok' : '' ?>"><?= $e($langNames[$cid] ?? (string) $cid) ?><?= null !== $st['field'] ? ' (Feld ' . $e($st['field']) . ')' : ' (kein Alt-Feld)' ?>: <?= (int) $st['missing'] ?> fehlen, <?= (int) $st['warning'] ?> auffällig</span>
        <?php endforeach; ?>
        Bearbeitet wird das Alt-Feld der gewählten Sprache (<?= $e($curLangName) ?>).
    </p>
    <?php endif; ?>
    <form action="<?= $e($self . '&' . http_build_query(['kind' => $kind, 'problems' => (int) $problems, 'q' => $q, 'page_no' => $page], '', '&')) ?>" method="post" data-bitv-autosave="bitv_media=save">
    <?= $csrf->getHiddenField() ?>
    <?php if (!$rows): ?>
        <div class="ui-empty"><p class="ui-empty-title">Keine Dateien für diese Auswahl</p><p><a href="<?= $e($self) ?>">Alle Medien anzeigen</a></p></div>
    <?php else: ?>
    <div class="ui-table-wrap">
    <table class="ui-table ui-media">
        <thead><tr><th>Datei</th><th>Titel und Beschreibung</th><th>Befund</th><th>Bewertung</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $m): $isManual = 'image' !== $m['kind']; $r = $ratings[$m['filename']] ?? null; ?>
            <tr data-file="<?= $e($m['filename']) ?>">
                <td><div class="bitv-media-file">
                    <?php
                    $ext = strtolower(pathinfo((string) $m['filename'], PATHINFO_EXTENSION));
                    if ('image' === $m['kind']) {
                        $thumb = 'svg' === $ext ? Url::media($m['filename']) : MediaManager::getUrl('rex_media_small', $m['filename']);
                        echo '<span class="bitv-thumb"><img src="' . $e($thumb) . '" alt="" loading="lazy"></span>';
                    } else {
                        $icon = match (true) {
                            'pdf' === $ext => 'fa-regular fa-file-pdf',
                            in_array($ext, ['doc', 'docx', 'odt'], true) => 'fa-regular fa-file-word',
                            in_array($ext, ['xls', 'xlsx', 'ods'], true) => 'fa-regular fa-file-excel',
                            in_array($ext, ['ppt', 'pptx', 'odp'], true) => 'fa-regular fa-file-powerpoint',
                            in_array($ext, ['mp4', 'webm', 'mov'], true) => 'fa-regular fa-file-video',
                            in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true) => 'fa-regular fa-file-audio',
                            default => 'fa-regular fa-file',
                        };
                        echo '<span class="bitv-thumb bitv-thumb-icon"><i class="rex-icon ' . $icon . '" aria-hidden="true"></i></span>';
                    }
                    ?>
                    <span class="bitv-media-name">
                    <a href="<?= $e(Url::backendPage('mediapool/media', ['file_name' => $m['filename']])) ?>" class="bitv-pool" target="rexmediapopup"><?= $e($m['filename']) ?></a>
                    <br><small class="ui-muted"><?= $e(strtoupper(pathinfo((string) $m['filename'], PATHINFO_EXTENSION))) ?> · <?= $e(Formatter::bytes((int) $m['filesize'])) ?><?= $m['width'] ? ' · ' . (int) $m['width'] . ' × ' . (int) $m['height'] : '' ?></small>
                    </span>
                    </div>
                </td>
                <td>
                    <?php $mayEdit = $canEdit && BitvMedia::mayEdit($m['filename']); ?>
                    <?php if ($mayEdit): ?>
                        <input type="hidden" name="title_seen[<?= $e($m['filename']) ?>]" value="<?= $e($m['title']) ?>">
                        <input class="rex-input ui-title" type="text" name="title[<?= $e($m['filename']) ?>]" value="<?= $e($m['title']) ?>" placeholder="Titel eingeben" aria-label="Titel für <?= $e($m['filename']) ?>">
                    <?php else: ?>
                        <?= '' !== trim((string) $m['title']) ? '<strong>' . $e($m['title']) . '</strong>' : '<span class="ui-muted">kein Titel</span>' ?><br>
                    <?php endif; ?>
                    <?php $mayAlt = 'image' === $m['kind'] && $mayEdit && null !== $altField; ?>
                    <?php if ($mayAlt): ?>
                        <input type="hidden" name="alt_seen[<?= $e($m['filename']) ?>]" value="<?= $e($m['alt']) ?>">
                        <input class="rex-input ui-alt" type="text" name="alt[<?= $e($m['filename']) ?>]" value="<?= $e($m['alt']) ?>" placeholder="<?= $m['decorative'] ? 'dekorativ, kein Alt-Text nötig' : 'Alt-Text eingeben' ?>" aria-label="Alt-Text für <?= $e($m['filename'] . ($multi ? ' (' . $curLangName . ')' : '')) ?>">
                    <?php else: ?>
                    <?= '' !== $m['alt'] ? $e($m['alt']) : ('image' === $m['kind'] ? ($m['decorative'] ? '<span class="ui-muted">dekorativ (ohne Alt-Text)</span>' : '<span class="ui-muted">ohne Beschreibung</span>') : '') ?>
                    <?php endif; ?>
                    <?php if ('pdf' === $m['kind'] && ($h = BitvMedia::pdfHints((string) $m['filename']))): ?>
                        <br><small class="ui-muted">Im PDF erkennbar: <?= implode(' · ', [$h['title'] ? 'Titel' : 'kein Titel', $h['lang'] ? 'Sprache' : 'keine Sprache', $h['tagged'] || $h['structure'] ? 'Struktur-Tags' : 'keine Struktur-Tags']) ?> <span title="Manche PDFs legen diese Angaben komprimiert ab. „keine“ ist dann kein sicheres Ergebnis.">(Hinweis)</span></small>
                    <?php endif; ?>
                </td>
                <td class="ui-media-befund">
                    <?php if ($m['issues']): foreach ($m['issues'] as [$sev, $msg, $ln]): ?>
                        <?php $short = match (true) {
                            str_starts_with($msg, 'Alt-Text fehlt') => 'Alt-Text fehlt',
                            str_contains($msg, 'Dateiname') => 'Alt-Text ist ein Dateiname',
                            str_contains($msg, 'sehr lang') => 'Alt-Text zu lang',
                            str_starts_with($msg, 'Titel fehlt') => 'Titel fehlt',
                            str_starts_with($msg, 'Noch nicht bewertet') => 'nicht bewertet',
                            str_starts_with($msg, 'Als nicht barrierefrei') => 'nicht barrierefrei',
                            str_starts_with($msg, 'Nur teilweise') => 'teilweise barrierefrei',
                            default => $msg,
                        };
                        $lnSuffix = '' !== $ln ? ' (' . $ln . ')' : ''; ?><div class="ui-media-issue"><span class="ui-chip <?= 'error' === $sev ? 'ui-chip--error' : 'ui-chip--warning' ?>" title="<?= $e($msg . $lnSuffix) ?>"><?= $e($short . $lnSuffix) ?></span></div>
                    <?php endforeach; else: ?><span class="ui-chip ui-chip--ok">in Ordnung</span><?php endif; ?>
                    <?php $use = BitvMedia::usage((string) $m['filename']); ?>
                    <div class="bitv-usage">
                        <?php if ($use): ?>
                            <details><summary>Verwendet an <?= count($use) ?> Stelle<?= 1 === count($use) ? '' : 'n' ?></summary><?= implode('', array_map(static fn (string $u): string => '<div>' . $u . '</div>', array_slice($use, 0, 15))) ?></details>
                        <?php endif; ?>
                    </div>
                </td>
                <td>
                    <?php if ($isManual && $canEdit): ?>
                        <select class="rex-input ui-rate" name="rate[<?= $e($m['filename']) ?>]" aria-label="Bewertung für <?= $e($m['filename']) ?>">
                            <option value="">Nicht bewertet</option>
                            <?php foreach (BitvMedia::STATUS as $k => $label): ?><option value="<?= $k ?>"<?= ($r['status'] ?? '') === $k ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?>
                        </select>
                        <input class="rex-input ui-note" type="text" name="note[<?= $e($m['filename']) ?>]" value="<?= $e($r['note'] ?? '') ?>" placeholder="Notiz" aria-label="Notiz zu <?= $e($m['filename']) ?>">
                        <?php if (!empty($r['checked_at'])): ?><small class="ui-muted"><?= $e(date('d.m.Y', strtotime($r['checked_at']))) ?><?= $r['checked_by'] ? ', ' . $e($r['checked_by']) : '' ?></small><?php endif; ?>
                    <?php elseif ($isManual): ?>
                        <?= $e(BitvMedia::STATUS[$r['status'] ?? ''] ?? 'nicht bewertet') ?>
                    <?php elseif ($hasDeco && $canEdit): ?>
                        <input type="hidden" name="deco_seen[<?= $e($m['filename']) ?>]" value="<?= $m['decorative'] ? '1' : '' ?>">
                        <label class="ui-check" title="Dekoratives Bild: kein Alt-Text nötig. Der Befund wird automatisch geprüft."><input type="checkbox" name="deco[<?= $e($m['filename']) ?>]" value="1"<?= $m['decorative'] ? ' checked' : '' ?>> Dekoratives Bild</label>
                        
                    <?php else: ?><span class="ui-muted">automatisch geprüft</span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
    <?php if ($canEdit): ?>
    <div class="ui-savebar"><button class="rex-button bitv-save" data-variant="primary" type="submit" name="bitv_media" value="save">Speichern</button><span class="bitv-autohint"><i class="rex-icon fa-solid fa-circle-check" aria-hidden="true"></i> Änderungen werden automatisch gespeichert</span></div>
    <?php endif; ?>
    </form>
    <?php if ($pages > 1): ?>
        <nav class="ui-pager" aria-label="Seiten der Liste">
            <?php if ($page > 1): ?><a href="<?= $e($url(['page_no' => $page - 1])) ?>" rel="prev">Zurück</a><?php endif; ?>
            <?php $last = 0; for ($n = 1; $n <= $pages; ++$n):
                if (1 !== $n && $n !== $pages && abs($n - $page) > 1) { continue; }
                if ($n - $last > 1): ?><span class="is-gap" aria-hidden="true">…</span><?php endif;
                $last = $n; ?>
                <?= $n === $page ? '<span class="is-current" aria-current="page">' . $n . '</span>' : '<a href="' . $e($url(['page_no' => $n])) . '">' . $n . '</a>' ?>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a href="<?= $e($url(['page_no' => $page + 1])) ?>" rel="next">Weiter</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
<script nonce="<?= Response::getNonce() ?>">
(function () {
    // Medienpool im Fenster öffnen (wie im Backend üblich); nach dem Schließen die Liste neu laden, damit Alt-Text und Titel stimmen
    document.addEventListener('click', function (ev) {
        var a = ev.target.closest ? ev.target.closest('a.bitv-pool') : null;
        if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) { return; }
        ev.preventDefault();
        var w = window.open(a.href, 'rexmediapopup', 'width=1200,height=' + Math.round(Math.max(screen.height * 0.75, 800)) + ',status=yes,resizable=yes');
        if (!w) { window.location.href = a.href; return; }
        w.focus();
        var t = setInterval(function () {
            if (w.closed) { clearInterval(t); window.location.reload(); }
        }, 500);
    });
})();
</script>
