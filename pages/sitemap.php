<?php

/**
 * BITV-Test: Sitemap – Seitenbaum mit Prüfstand je Seite. Filter-Pillen mit Zahlen, Suche, Seitenweise Anzeige,
 * beschriftete Aktionen (die selteneren im Menü „Mehr“).
 */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Core;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSitemap;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);
$csrf = CsrfToken::factory('bitv_test_sitemap');
$canScan = Core::getUser()?->admin || Core::getUser()?->hasPerm('bitv_test[frontend]');
$single = null;
$clang = BitvService::clang(); // Sprache der Sitemap (Parameter clang)

if ($canScan && 'POST' === Request::server('REQUEST_METHOD', 'string') && ('' !== Request::post('bitv_ids', 'string', '') || '' !== Request::post('bitv_urls', 'string', ''))) {
    if (!$csrf->isValid()) {
        echo Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $res = '' !== Request::post('bitv_urls', 'string', '')
            ? BitvScanner::runUrls(preg_split('~\s+~', trim(Request::post('bitv_urls', 'string'))) ?: [], $clang)
            : BitvScanner::runSelected(array_filter(explode(',', Request::post('bitv_ids', 'string'))), $clang);
        if (is_int($res)) {
            $single = $res;
        } else {
            echo Message::warning($e($res));
        }
    }
}

$rows = BitvSitemap::rows($clang);
$count = ['bad' => 0, 'warn' => 0, 'ok' => 0, 'none' => 0, 'excluded' => 0, 'offline' => 0];
foreach ($rows as $r) {
    ++$count[$r['state']];
}
$active = $count['bad'] + $count['warn'] + $count['ok'] + $count['none'];

// Aufruf aus dem Artikel-Editor: nur diese eine Seite zeigen
$only = Request::get('article_id', 'int', 0);
$filter = Request::get('f', 'string', 'active');
$filter = in_array($filter, ['active', 'all', 'bad', 'warn', 'ok', 'none', 'excluded', 'offline'], true) ? $filter : 'active';
$q = trim(Request::get('q', 'string', ''));
$sortBy = 'tree' === Request::get('s', 'string', 'state') ? 'tree' : 'state';
$perPage = 50;
$pageNo = max(1, Request::get('p', 'int', 1));

if ($only) {
    $list = array_values(array_filter($rows, static fn (array $r): bool => !$r['dynamic'] && (int) $r['id'] === $only));
} else {
    $list = array_values(array_filter($rows, static function (array $r) use ($filter, $q): bool {
        $ok = match ($filter) {
            'active' => !in_array($r['state'], ['excluded', 'offline'], true),
            'all' => true,
            default => $r['state'] === $filter,
        };
        return $ok && ('' === $q || str_contains(mb_strtolower($r['name']), mb_strtolower($q)));
    }));
}
if ('state' === $sortBy && !$only) { // zuerst, was Aufmerksamkeit braucht: Fehler, Hinweise, nicht geprüft, ohne Befund, dann Ausgeschlossene und Offline
    $rank = ['bad' => 0, 'warn' => 1, 'none' => 2, 'ok' => 3, 'excluded' => 4, 'offline' => 5];
    usort($list, static fn (array $a, array $b): int => [$rank[$a['state']] ?? 9, mb_strtolower($a['name'])] <=> [$rank[$b['state']] ?? 9, mb_strtolower($b['name'])]);
}
$totalShown = count($list);
$pages = max(1, (int) ceil($totalShown / $perPage));
$pageNo = min($pageNo, $pages);
$list = array_slice($list, ($pageNo - 1) * $perPage, $perPage);

$url = static fn (array $over = []): string => BitvTools::url('bitv_test/website/sitemap', array_filter(array_merge(['f' => $filter, 'q' => $q, 'p' => $pageNo, 's' => $sortBy], $over), static fn ($v): bool => '' !== $v && 'active' !== $v && 1 !== $v && 'state' !== $v), false);
$chip = [
    'bad' => ['Fehler', 'ui-chip--error'], 'warn' => ['Hinweise', 'ui-chip--warning'], 'ok' => ['ohne Befund', 'ui-chip--ok'],
    'none' => ['nicht geprüft', ''], 'excluded' => ['ausgeschlossen', ''], 'offline' => ['offline', ''],
];
$pill = static function (string $label, int $n, string $key, string $class = '') use ($filter, $e, $url): string {
    return '<a class="ui-pill' . ($filter === $key ? ' is-active' : '') . ('' !== $class ? ' ' . $class : '') . '" href="' . $e($url(['f' => $key, 'p' => 1])) . '"' . ($filter === $key ? ' aria-current="true"' : '') . '>' . $e($label) . ' <span class="ui-pill-n">' . $n . '</span></a>';
};

if (null !== $single) {
    $g = BitvReport::groups($single, '', '', 'm');
    $body = $g['rows'] ? $g['html'] : '<p class="bitv-ok"><i class="rex-icon fa-solid fa-circle-check" aria-hidden="true"></i> Keine Befunde auf den gewählten Seiten. Das heißt nicht, dass sie barrierefrei sind: Kontraste, Tastaturbedienung und Verständlichkeit prüfen Sie von Hand.</p>';
    echo new Section(
        Html::raw('Ergebnis <small>' . $g['rows'] . ' Befund' . (1 === $g['rows'] ? '' : 'e') . '</small>'),
        Html::raw('<div class="bitv-groups">' . $body . '</div>'),
    )->render();
}
?>
<div class="bitv-ui">
    <?= BitvTools::langNotice('Die Sitemap zeigt die Seiten und den Prüfstand dieser Sprache.') ?>
    <?php if ($only): ?>
        <header class="ui-head">
            <p class="ui-hint">Nur diese Seite.</p>
            <div class="ui-actions"><a class="rex-button" href="<?= $e(BitvTools::url('bitv_test/website/sitemap')) ?>">Alle Seiten anzeigen</a></div>
        </header>
    <?php else: ?>
        <?php $states = ['active' => ['Aktive Seiten', $active], 'bad' => ['Fehler', $count['bad']], 'warn' => ['Hinweise', $count['warn']], 'none' => ['Nicht geprüft', $count['none']], 'ok' => ['Ohne Befund', $count['ok']], 'excluded' => ['Ausgeschlossen', $count['excluded']], 'offline' => ['Offline', $count['offline']], 'all' => ['Alle', count($rows)]]; ?>
        <form class="ui-listbar" method="get" action="<?= $e(Url::backendController()) ?>" role="search">
            <input type="hidden" name="page" value="bitv_test/website/sitemap"><?= BitvTools::clangField() ?>
            <input type="hidden" name="f" value="<?= $e($filter) ?>">
            <input type="hidden" name="s" value="<?= $e($sortBy) ?>">
            <div class="ui-bar-main">
                <label class="ui-bar-search"><span class="sr-only">Seite suchen</span><input type="search" class="rex-input" name="q" value="<?= $e($q) ?>" placeholder="Seite suchen …" autocomplete="off"></label>
                <label class="ui-bar-field"><span>Stand</span>
                    <select class="rex-input" data-bitv-nav>
                        <?php foreach ($states as $k => [$label, $n]): ?><option value="<?= $e($url(['f' => $k, 'p' => 1])) ?>"<?= $filter === $k ? ' selected' : '' ?>><?= $e($label) ?> (<?= (int) $n ?>)</option><?php endforeach; ?>
                    </select>
                </label>
                <div class="ui-bar-view" role="group" aria-label="Ansicht">
                    <a class="rex-button" href="<?= $e($url(['s' => 'state', 'p' => 1])) ?>"<?= 'state' === $sortBy ? ' aria-current="true"' : '' ?>>Nach Stand</a>
                    <a class="rex-button" href="<?= $e($url(['s' => 'tree', 'p' => 1])) ?>"<?= 'tree' === $sortBy ? ' aria-current="true"' : '' ?>>Seitenbaum</a>
                </div>
                <?php if ('' !== $q): ?><a href="<?= $e($url(['q' => '', 'p' => 1])) ?>">Suche zurücksetzen</a><?php endif; ?>
            </div>
            <div class="ui-bar-end">
                <span class="ui-bar-count" role="status"><?= $totalShown ?> Seite<?= 1 === $totalShown ? '' : 'n' ?><?= $pages > 1 ? ' · Seite ' . $pageNo . ' von ' . $pages : '' ?></span>
                <?php if ('' !== ($stamp = BitvTools::lastScanStamp($clang))): ?><span class="ui-bar-meta"><?= $e($stamp) ?></span><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>

    <?php if (!$list): ?>
        <div class="ui-empty"><p class="ui-empty-title">Keine Seiten für diese Auswahl</p><p><a href="<?= $e(BitvTools::url('bitv_test/website/sitemap')) ?>">Aktive Seiten anzeigen</a></p></div>
    <?php else: ?>
    <form action="<?= $e($url()) ?>" method="post">
    <?= $csrf->getHiddenField() ?>
    <div class="ui-table-wrap">
        <table class="ui-table ui-sitemap">
            <thead><tr><th scope="col">Seite</th><th scope="col">Stand</th><th scope="col">Zuletzt geprüft</th><th scope="col"><span class="sr-only">Aktionen</span></th></tr></thead>
            <tbody>
            <?php foreach ($list as $r): [$label, $cls] = $chip[$r['state']];
                $muted = in_array($r['state'], ['excluded', 'offline'], true) || !empty($r['isOffline']);
                $path = '' !== $r['url'] ? (string) parse_url($r['url'], PHP_URL_PATH) : ''; ?>
                <tr class="<?= $muted ? 'is-muted ' : '' ?><?= $r['findings'] ? 'is-clickable' : '' ?>"<?= $r['findings'] ? ' data-has-findings' : '' ?>>
                    <td>
                        <span class="ui-sm-name" data-depth="<?= 'tree' === $sortBy && '' === $q ? min(8, (int) $r['depth']) : 0 ?>">
                            <span class="ui-sm-text">
                                <span class="ui-sm-title"><?= $e($r['name']) ?><?= $r['cat'] ? ' <span class="ui-sm-kind">Kategorie</span>' : '' ?><?= !empty($r['isOffline']) ? ' <span class="ui-sm-kind">offline</span>' : '' ?></span>
                                <?= '' !== $path && '/' !== $path ? '<span class="ui-sm-path">' . $e($path) . '</span>' : '' ?>
                            </span>
                        </span>
                    </td>
                    <td>
                        <span class="ui-sm-counts">
                        <?php if (in_array($r['state'], ['bad', 'warn'], true)): ?>
                            <?= $r['errors'] ? '<span class="ui-chip ui-chip--error">' . (int) $r['errors'] . ' Fehler</span>' : '' ?>
                            <?= $r['warnings'] ? '<span class="ui-chip ui-chip--warning">' . (int) $r['warnings'] . ' Hinweise</span>' : '' ?>
                        <?php else: ?>
                            <span class="ui-chip <?= $cls ?>"><?= $e($label) ?></span>
                        <?php endif; ?>
                            <?= !empty($r['changed']) ? '<span class="ui-chip" title="Die Seite wurde nach der letzten Prüfung geändert. Der Stand stimmt vielleicht nicht mehr. Bitte neu prüfen (Menü ⋯ → Diese Seite prüfen).">? geändert</span>' : '' ?>
                            <?= !empty($r['browserStale']) ? '<span class="ui-chip" title="Die Seite wurde nach der letzten Genauen Prüfung geändert. Das alte Ergebnis zählt nicht mit. Öffnen Sie die Seite im Frontend, um sie neu zu prüfen.">Genaue Prüfung veraltet</span>' : '' ?>
                        </span>
                    </td>
                    <td class="ui-sm-date"><?= $r['ts'] ? $e(date('d.m.Y H:i', $r['ts'])) : '–' ?></td>
                    <td>
                        <div class="ui-sm-actions">
                            <?php if ($r['findings']): ?><button type="button" class="ui-rowtoggle bitv-toggle" aria-expanded="false" aria-label="Befunde zu <?= $e($r['name']) ?> anzeigen"><span class="ui-chev" aria-hidden="true"></span></button><?php endif; ?>
                            <details class="ui-menu">
                                <summary aria-label="Weitere Aktionen für <?= $e($r['name']) ?>">⋯</summary>
                                <div class="ui-menu-list">
                                    <?php if (!$r['dynamic']): ?><a href="<?= $e(BitvTools::editUrl((int) $r['id'], $clang)) ?>">Artikel bearbeiten</a>
                                    <?php elseif ('' !== ($r['edit'] ?? '')): ?><a href="<?= $e($r['edit']) ?>">Datensatz bearbeiten</a><?php endif; ?>
                                    <?php if ('' !== $r['url']): ?><a href="<?= $e($r['url']) ?>" target="_blank" rel="noopener">Seite im Frontend öffnen</a><?php endif; ?>
                                    <?php if ($canScan && '' !== $r['url']): ?>
                                        <?php if ($r['dynamic']): ?>
                                            <button type="submit" name="bitv_urls" value="<?= $e($r['url']) ?>">Diese Seite prüfen</button>
                                        <?php else: ?>
                                            <button type="submit" name="bitv_ids" value="<?= (int) $r['id'] ?>">Diese Seite prüfen</button>
                                            <?php if ($r['cat'] && count($r['ids']) > 1): ?><button type="submit" name="bitv_ids" value="<?= $e(implode(',', array_slice($r['ids'], 0, 50))) ?>">Diese Seite und alle darunter prüfen (bis 50)</button><?php endif; ?>
                                            <?php if ($r['dynUrls']): ?><button type="submit" name="bitv_urls" value="<?= $e(implode(' ', $r['dynUrls'])) ?>">Dynamische Seiten darunter prüfen (bis 50)</button><?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </div>
                    </td>
                </tr>
                <?php if ($r['findings']): ?>
                <tr class="ui-detail" hidden>
                    <td colspan="4">
                        <?php // gleiche Fundstellen zusammenfassen („2×“)
                        $grouped = [];
                        foreach ($r['findings'] as $f) {
                            $k = $f['severity'] . '|' . $f['title'] . '|' . $f['message'] . '|' . ($f['selector'] ?? '');
                            if (isset($grouped[$k])) { ++$grouped[$k]['n']; } else { $grouped[$k] = $f + ['n' => 1]; }
                        } ?>
                        <ul class="ui-fl">
                            <?php foreach ($grouped as $f): ?>
                                <li class="<?= 'error' === $f['severity'] ? 'is-error' : 'is-warning' ?>">
                                    <div class="ui-fl-head">
                                        <span class="ui-chip <?= 'error' === $f['severity'] ? 'ui-chip--error' : 'ui-chip--warning' ?>"><?= 'error' === $f['severity'] ? 'Fehler' : 'Hinweis' ?></span>
                                        <strong class="ui-fl-title"><?= $e($f['title']) ?><?= $f['n'] > 1 ? ' <span class="ui-sm-kind">' . (int) $f['n'] . '×</span>' : '' ?></strong>
                                        <?php if ($f['step']): ?><span class="ui-chip">Prüfschritt <?= $e($f['step']) ?></span><?php endif; ?>
                                        <?php if (!empty($f['src'])): ?><span class="ui-chip"><?= $e($f['src']) ?></span><?php endif; ?>
                                    </div>
                                    <p class="ui-fl-msg" title="<?= $e($f['message']) ?>"><?= $e($f['message']) ?></p>
                                    <?php if (!empty($f['selector']) || !empty($f['snippet'])): ?>
                                    <div class="ui-fl-where">
                                        <?= !empty($f['selector']) ? '<code class="ui-sel">' . $e($f['selector']) . '</code>' : '' ?>
                                        <?= !empty($f['snippet']) ? '<details class="ui-snip"><summary>HTML-Ausschnitt</summary><pre>' . $e($f['snippet']) . '</pre></details>' : '' ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($f['selector'])): ?><div class="ui-fl-btn"><?= BitvTools::showLink($r['url'], $f['selector'], $f['title'], (string) ($f['snippet'] ?? '')) ?></div><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </td>
                </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    </form>
    <?php if ($pages > 1): ?>
        <nav class="ui-pager" aria-label="Seiten der Liste">
            <?php if ($pageNo > 1): ?><a href="<?= $e($url(['p' => $pageNo - 1])) ?>" rel="prev">Zurück</a><?php endif; ?>
            <?php $last = 0; for ($n = 1; $n <= $pages; ++$n):
                if (1 !== $n && $n !== $pages && abs($n - $pageNo) > 1) { continue; }
                if ($n - $last > 1): ?><span class="is-gap" aria-hidden="true">…</span><?php endif;
                $last = $n; ?>
                <?= $n === $pageNo ? '<span class="is-current" aria-current="page">' . $n . '</span>' : '<a href="' . $e($url(['p' => $n])) . '">' . $n . '</a>' ?>
            <?php endfor; ?>
            <?php if ($pageNo < $pages): ?><a href="<?= $e($url(['p' => $pageNo + 1])) ?>" rel="next">Weiter</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php endif; ?>

    <details class="ui-help">
        <summary>Was bedeuten die Stände?</summary>
        <dl>
            <dt><span class="ui-chip">nicht geprüft</span></dt><dd>Die Seite war noch nicht Teil eines Prüflaufs (Limit in den Einstellungen) oder ist neu.</dd>
            <dt><span class="ui-chip">ausgeschlossen</span></dt><dd>In den Einstellungen ausgeschlossen oder ohne eigene Adresse.</dd>
            <dt><span class="ui-chip">offline</span></dt><dd>Die Seite ist offline gestellt.</dd>
            <dt><span class="ui-chip ui-chip--ok">ohne Befund</span></dt><dd>Die Automatik fand nichts. Das heißt nicht „barrierefrei“.</dd>
        </dl>
    </details>
</div>
<script nonce="<?= Response::getNonce() ?>">
(function () {
    document.addEventListener('click', function (ev) {
        // Klick auf die Zeile (nicht auf Link, Knopf oder Menü) klappt die Befunde auf
        var row = ev.target.closest('tr[data-has-findings]');
        var b = ev.target.closest('.bitv-toggle') || (row && !ev.target.closest('a, button, summary, .ui-menu, input, label') ? row.querySelector('.bitv-toggle') : null);
        if (b) {
            var d = b.closest('tr').nextElementSibling, open = d.hidden;
            d.hidden = !open;
            b.setAttribute('aria-expanded', open ? 'true' : 'false');
            b.setAttribute('aria-label', b.getAttribute('aria-label').replace(open ? 'anzeigen' : 'ausblenden', open ? 'ausblenden' : 'anzeigen'));
            b.closest('tr').classList.toggle('is-open', open);
            return;
        }
        document.querySelectorAll('.ui-menu[open]').forEach(function (m) { if (!m.contains(ev.target)) { m.removeAttribute('open'); } });
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') { document.querySelectorAll('.ui-menu[open]').forEach(function (m) { m.removeAttribute('open'); }); }
    });
})();
</script>
