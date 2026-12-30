<?php

/**
 * Tab „Barrierefreiheit“ im Artikel-Editor: Stand der Prüfung dieser Seite, Befunde, „Seite jetzt prüfen“.
 * Wird aus BitvTestAddon per include aufgerufen und gibt den Inhalt als String zurück.
 *
 * @var int $articleId
 * @var int $clang
 */

use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use Yakamara\YRewrite\YRewrite;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvScanner;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);
$url = class_exists(YRewrite::class) ? (string) BitvTools::articleUrl($articleId, $clang) : '';
if ('' === $url) {
    return '<div class="bitv-ui"><div class="ui-empty"><p class="ui-empty-title">Keine Prüfung möglich</p><p>Für diesen Artikel gibt es keine öffentliche Adresse (offline, weitergeleitet oder ohne Domain).</p></div></div>';
}

$csrf = CsrfToken::factory('bitv_test_article');
$msg = '';
if ('POST' === Request::server('REQUEST_METHOD', 'string') && 'check' === Request::post('bitv_article', 'string', '')) {
    if (!$csrf->isValid()) {
        $msg = Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $res = BitvScanner::runSingle($url, $clang);
        if (!is_int($res)) {
            $msg = Message::warning($e($res));
        }
    }
}

$st = BitvService::articleStatus($articleId, $clang);
$chips = [
    'bad' => ['ui-chip--error', 'Fehler gefunden'], 'warn' => ['ui-chip--warning', 'Hinweise gefunden'],
    'ok' => ['ui-chip--ok', 'Keine Befunde'], 'none' => ['', 'Noch nicht geprüft'],
];
$state = $chips[$st['state']] ?? $chips['none'];
$isStale = 'stale' === BitvService::articleLevel($articleId, $clang);
if ($isStale) {
    $state = ['', 'Geändert seit der letzten Prüfung (?)'];
}

$findings = [];
$scanId = Sql::factory()->getArray('SELECT scan_id FROM ' . Core::TABLE_PREFIX . 'bitv_test_pages' . ' WHERE url = :u ORDER BY id DESC LIMIT 1', ['u' => $url])[0]['scan_id'] ?? null;
if ($scanId) {
    $findings = Sql::factory()->getArray(
        'SELECT severity, rule, message, selector FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . " WHERE scan_id = :s AND url = :u AND severity IN ('error','warning') ORDER BY (severity = 'error') DESC, id LIMIT 200",
        ['s' => $scanId, 'u' => $url],
    );
}

$browser = BitvBrowser::all($url)[$url] ?? null;
$browserStale = false;
if ($browser && BitvBrowser::isStale((int) $browser['ts'], $articleId)) {
    $browserStale = true; // Seite nach der Genauen Prüfung geändert: altes Ergebnis nicht mitzählen
    $staleTs = (int) $browser['ts'];
    $browser = null;
}
if ($browser) {
    $be = count(array_filter($browser['findings'], static fn (array $f): bool => 'error' === $f['severity']));
    $st['errors'] += $be;
    $st['warnings'] += count($browser['findings']) - $be;
    $st['state'] = $st['errors'] ? 'bad' : ($st['warnings'] ? 'warn' : 'ok');
    $state = $chips[$st['state']];
}
$form = '<form class="ui-actions" action="' . $e(Url::currentBackendPage(['article_id' => $articleId, 'category_id' => Request::request('category_id', 'int', 0), 'language' => $clang, 'mode' => Request::request('mode', 'string', 'edit')])) . '" method="post">' . $csrf->getHiddenField()
    . '<button class="rex-button" data-variant="primary" type="submit" name="bitv_article" value="check"><i class="rex-icon fa-solid fa-play"></i> Diese Seite jetzt prüfen</button>'
    . '<a class="rex-button" href="' . $e(BitvTools::url('bitv_test/website/sitemap', ['article_id' => $articleId], false, $clang)) . '">Diese Seite in der Sitemap</a></form>';
if ($browser) {
    foreach ($browser['findings'] as $bf) {
        $findings[] = ['severity' => $bf['severity'], 'rule' => null, 'message' => $bf['message'], 'title' => $bf['title'], 'selector' => $bf['selector'], 'snippet' => $bf['snippet'] ?? '', 'src' => 'Browser'];
    }
}

// Gleiche Befunde (z. B. dasselbe Bild mehrfach) zu einer Karte mit Anzahl zusammenfassen
$groups = [];
foreach ($findings as $f) {
    $title = (string) ($f['title'] ?? (BitvScanner::RULES[$f['rule']][0] ?? $f['rule']));
    $key = $f['severity'] . '|' . $title . '|' . $f['message'] . '|' . ($f['snippet'] ?? '');
    if (!isset($groups[$key])) {
        $groups[$key] = $f + ['title' => $title, 'n' => 0];
    }
    ++$groups[$key]['n'];
}
$bySeverity = ['error' => [], 'warning' => []];
foreach ($groups as $g) {
    $bySeverity['error' === $g['severity'] ? 'error' : 'warning'][] = $g;
}

$card = static function (array $g) use ($e, $url): string {
    $bad = 'error' === $g['severity'];
    $msg = mb_strlen((string) $g['message']) > 240 ? mb_substr((string) $g['message'], 0, 240) . ' …' : (string) $g['message'];
    $html = '<li class="' . ($bad ? 'is-error' : 'is-warning') . '"><div class="ui-fl-head"><span class="ui-chip ' . ($bad ? 'ui-chip--error' : 'ui-chip--warning') . '">' . ($bad ? 'Fehler' : 'Hinweis') . '</span>'
        . '<strong class="ui-fl-title">' . $e($g['title']) . ($g['n'] > 1 ? ' <span class="ui-sm-kind" title="So oft auf dieser Seite gefunden">' . (int) $g['n'] . '×</span>' : '') . '</strong>'
        . (!empty($g['src']) ? '<span class="ui-chip">' . $e($g['src']) . '</span>' : '') . '</div>'
        . '<p class="ui-fl-msg" title="' . $e((string) $g['message']) . '">' . $e($msg) . '</p>';
    if (!empty($g['selector']) || !empty($g['snippet'])) {
        $html .= '<div class="ui-fl-where">' . (!empty($g['selector']) ? '<code class="ui-sel">' . $e((string) $g['selector']) . '</code>' : '')
            . (!empty($g['snippet']) ? '<details class="ui-snip"><summary>HTML-Ausschnitt</summary><pre>' . $e((string) $g['snippet']) . '</pre></details>' : '') . '</div>';
    }
    if (!empty($g['selector'])) {
        $html .= '<div class="ui-fl-btn">' . BitvTools::showLink($url, (string) $g['selector'], (string) $g['title'], (string) ($g['snippet'] ?? '')) . '</div>';
    }
    return $html . '</li>';
};

$out = '<div class="bitv-ui">' . $msg;
if ($isStale) {
    $out .= '<div class="ui-callout"><strong>Diese Seite wurde nach der letzten Prüfung geändert.</strong> Die Befunde unten stammen von früher und können sich erledigt haben oder neu sein. Klicken Sie auf „Diese Seite jetzt prüfen“, um den aktuellen Stand zu sehen.</div>';
}
if ($browserStale) {
    $out .= '<div class="ui-callout">Die letzte Genaue Prüfung dieser Seite (' . $e(date('d.m.Y H:i', $staleTs)) . ' Uhr) ist älter als die letzte Änderung der Seite und zählt deshalb nicht mehr mit. Öffnen Sie die Seite im Frontend, um sie neu zu prüfen.</div>';
}
$out .= '<header class="ui-head"><p class="ui-hint"><span class="ui-chip ' . $state[0] . '">' . $state[1] . '</span> ' . BitvTools::langChip($clang);
if ('none' !== $st['state']) {
    $out .= ' ' . (int) $st['errors'] . ' Fehler · ' . (int) $st['warnings'] . ' Hinweise'
        . (count($groups) && count($groups) < count($findings) ? ' · ' . count($groups) . ' verschiedene Probleme' : '')
        . ('' !== $st['time'] ? ' · geprüft am ' . $e($st['time']) . ' Uhr' : '');
}
$out .= '</p>' . $form . '</header>';
foreach (['error' => 'Fehler', 'warning' => 'Hinweise'] as $sev => $label) {
    if ($bySeverity[$sev]) {
        $out .= '<h3 class="ui-h">' . $label . ' <span class="ui-count">(' . count($bySeverity[$sev]) . ')</span></h3><ul class="ui-fl">' . implode('', array_map($card, $bySeverity[$sev])) . '</ul>';
    }
}
return $out . '</div>';
