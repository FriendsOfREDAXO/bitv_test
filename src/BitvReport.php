<?php

/** Prüfbericht: Zahlen aus Bewertungen und letztem automatischen Lauf, als HTML (Seite, E-Mail) und Text. */
namespace FriendsOfRedaxo\BitvTest;

use Closure;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Log\Logger;
use Symfony\Component\Mime\Email;
use Throwable;

use function array_slice;
use function count;
use function in_array;
use function Redaxo\Core\View\escape;

use const E_WARNING;

final class BitvReport
{
    /**
     * Zahlen des Berichts für eine Sprache (ohne Angabe: BitvService::clang()). Rückgabe wie bisher plus 'clang'.
     *
     * @return array<string,mixed>
     */
    public static function data(?int $clang = null): array
    {
        $c = self::resolveClang($clang);
        return BitvService::withClang($c, static fn (): array => self::dataFor($c));
    }

    /** Sprache prüfen: unbekannte Sprachen fallen auf die Hauptsprache zurück. */
    private static function resolveClang(?int $clang): int
    {
        $c = $clang ?? BitvService::clang();
        return Language::exists($c) ? $c : BitvService::mainClang();
    }

    /** Anzeigename der Sprache, nur bei mehrsprachigen Websites (sonst leer). */
    private static function langName(int $clang): string
    {
        return BitvService::isMultilingual() ? (string) (Language::get($clang)?->name ?? '') : '';
    }

    /** @return array<string,mixed> */
    private static function dataFor(int $c): array
    {
        $multi = BitvService::isMultilingual();
        $principles = [];
        foreach (BitvService::principles() as $key => $label) {
            $principles[$label] = BitvService::progress($key);
        }
        $scanId = BitvService::lastScanId($c);
        $scan = $scanId ? (Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_scans' . ' WHERE id = :i', ['i' => $scanId])[0] ?? null) : null;
        $rules = [];
        $sev = ['error' => 0, 'warning' => 0, 'info' => 0];
        if ($scan) {
            // Mehrsprachig nur die Befunde dieser Sprache (NULL = Altbestand der Hauptsprache); einsprachig wie bisher alle des Laufs
            $cw = $multi ? ' AND (clang_id = :c OR (clang_id IS NULL AND :c = :m))' : '';
            $cp = ['s' => $scan['id']] + ($multi ? ['c' => $c, 'm' => BitvService::mainClang()] : []);
            foreach (Sql::factory()->getArray('SELECT severity, COUNT(*) n FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . ' WHERE scan_id = :s AND recurring_of IS NULL' . $cw . ' GROUP BY severity', $cp) as $r) {
                $sev[$r['severity']] = (int) $r['n'];
            }
            $rules = Sql::factory()->getArray(
                'SELECT rule, severity, step_number, MIN(message) message, COUNT(*) n, COUNT(DISTINCT url) pages FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings'
                . " WHERE scan_id = :s AND recurring_of IS NULL AND severity <> 'info'" . $cw . ' GROUP BY rule, severity, step_number ORDER BY (severity = \'error\') DESC, n DESC LIMIT 15',
                $cp,
            );
        }
        $results = BitvService::results();
        $open = [];
        $last = []; // letzte Änderung je Prüfschritt (wer, wann)
        foreach (Sql::factory()->getArray('SELECT catalog_id, user_login, source, changed_at FROM ' . Core::TABLE_PREFIX . 'bitv_test_history' . ' WHERE test_id = :t ORDER BY id', ['t' => BitvService::runId($c)]) as $h) {
            $last[(int) $h['catalog_id']] = $h;
        }
        foreach (BitvService::steps() as $s) {
            $r = $results[(int) $s['id']] ?? null;
            if ($r && in_array($r['rating'], ['failed', 'mostly_failed', 'partially_passed'], true)) {
                $open[] = ['number' => $s['bitv_number'], 'title' => $s['title'], 'rating' => BitvService::RATINGS[$r['rating']][0], 'source' => $r['source'] ?? 'manual', 'notes' => (string) $r['notes'], 'by' => (string) ($last[(int) $s['id']]['user_login'] ?? ''), 'at' => isset($last[(int) $s['id']]['changed_at']) ? date('d.m.Y H:i', strtotime((string) $last[(int) $s['id']]['changed_at'])) . ' Uhr' : '', 'rank' => BitvService::RATINGS[$r['rating']][1]];
            }
        }
        usort($open, static fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);
        return ['clang' => $c, 'overall' => BitvService::progress(), 'principles' => $principles, 'scan' => $scan, 'severity' => $sev, 'rules' => $rules, 'open' => $open, 'browser' => ['sum' => BitvBrowser::summary($c), 'rules' => BitvBrowser::rules(10, $c)]];
    }

    /** Einstellungen als lesbare Zeilen (Prüfumfang und Ausschlüsse gehören in jeden Bericht). */
    public static function config(): array
    {
        $cats = [];
        foreach (BitvSettings::list('exclude_cats') as $id) {
            $c = Category::get((int) $id);
            $cats[] = $c ? $c->name : '#' . $id;
        }
        return [
            'Prüfprofil' => BitvSettings::PROFILES[(string) BitvSettings::get('profile')][0] ?? '–',
            'Stufen' => implode(', ', BitvSettings::list('levels')) ?: '–',
            'Geprüfte Inhalte' => implode(', ', array_map(static fn (string $k): string => BitvSettings::CONTENT[$k] ?? $k, BitvSettings::list('content'))) ?: '–',
            'Ausgeschlossene Kategorien' => $cats ? implode(', ', $cats) : 'keine',
            'Ausgeschlossene Artikel' => implode(', ', BitvSettings::lines('exclude_articles')) ?: 'keine',
            'Ausgeschlossene URL-Muster' => implode(', ', BitvSettings::lines('exclude_urls')) ?: 'keine',
            'Ausgeblendete Bereiche (CSS)' => implode(', ', BitvSettings::lines('exclude_selectors')) ?: 'keine',
        ];
    }

    /**
     * Befunde eines Laufs, gruppiert nach Regel (aufklappbar, mit Lösungsvorschlag).
     *
     * @return array{html:string,groups:int,rows:int}
     */
    public static function groups(int $scanId, string $severity = '', string $step = '', string $uid = 'g', string $url = ''): array
    {
        $e = static fn (?string $v): string => escape((string) $v);
        $where = 'scan_id = :s AND recurring_of IS NULL';
        $params = ['s' => $scanId];
        if (in_array($severity, ['error', 'warning', 'info'], true)) {
            $where .= ' AND severity = :v';
            $params['v'] = $severity;
        }
        if ('' !== $step) {
            $where .= ' AND step_number = :n';
            $params['n'] = $step;
        }
        if ('' !== $url) {
            $where .= ' AND url = :u';
            $params['u'] = $url;
        }
        $rows = Sql::factory()->getArray('SELECT * FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . ' WHERE ' . $where . ' ORDER BY url, id', $params);
        // Seiten, auf denen ein aufgeführter Befund nur wiederkehrt (Kopf, Fuß, Vorlage)
        $members = [];
        $ids = array_map('intval', array_column($rows, 'id'));
        if ($ids) {
            foreach (Sql::factory()->getArray('SELECT recurring_of, url FROM ' . Core::TABLE_PREFIX . 'bitv_test_findings' . ' WHERE recurring_of IN (' . implode(',', $ids) . ') ORDER BY url') as $m) {
                $members[(int) $m['recurring_of']][] = (string) $m['url'];
            }
        }
        $groups = [];
        foreach ($rows as $f) {
            $groups[$f['rule']][] = $f;
        }
        uasort($groups, static function (array $a, array $b): int {
            $rank = static fn (array $g): int => 'error' === $g[0]['severity'] ? 0 : ('warning' === $g[0]['severity'] ? 1 : 2);
            return [$rank($a), -count($a)] <=> [$rank($b), -count($b)];
        });
        $lab = ['error' => ['Fehler', 'ui-chip--error'], 'warning' => ['Hinweis', 'ui-chip--warning'], 'info' => ['Info', 'ui-chip--info']];
        $h = '';
        foreach ($groups as $rule => $items) {
            [$title, $hint] = BitvScanner::RULES[$rule] ?? [$rule, ''];
            [$sevText, $sevClass] = $lab[$items[0]['severity']];
            $pages = count(array_unique(array_column($items, 'url')));
            $h .= '<details class="bitv-bgroup bitv-ui"><summary>'
                . '<span class="ui-chip ' . $sevClass . '">' . $sevText . '</span>'
                . '<span class="bitv-group-title">' . $e($title) . ($items[0]['step_number'] ? ' <small>Prüfschritt ' . $e($items[0]['step_number']) . '</small>' : '') . '</span>'
                . '<span class="bitv-bgroup-count">' . count($items) . ' Befund' . (1 === count($items) ? '' : 'e') . ($pages > 1 ? ' · ' . $pages . ' Seiten' : '') . '</span>'
                . '</summary>';
            if ('' !== $hint) {
                $h .= '<p class="bitv-fix"><strong>So beheben Sie es:</strong> ' . $e($hint) . '</p>';
            }
            $h .= '<table class="rex-table bitv-occ" data-hover><tbody>';
            foreach (array_slice($items, 0, 60) as $f) {
                $path = (string) parse_url((string) $f['url'], PHP_URL_PATH);
                $edit = $f['article_id'] ? ' <a class="rex-button" data-size="xs" href="' . $e(BitvTools::editUrl((int) $f['article_id'], (int) $f['clang_id'] ?: null)) . '" title="Artikel bearbeiten" aria-label="Artikel bearbeiten"><i class="rex-icon fa-solid fa-pen" aria-hidden="true"></i></a>' : '';
                $h .= '<tr><td class="bitv-occ-page">' . ('' !== (string) $f['url'] ? '<a href="' . $e($f['url']) . '" target="_blank" rel="noopener">' . $e('' !== $path ? $path : $f['url']) . '</a>' : '<em>mehrere Seiten</em>') . $edit
                    . ((int) $f['is_new'] ? ' <span class="ui-chip ui-chip--new">neu</span>' : '') . '</td>'
                    . '<td>' . $e($f['message']) . ($f['selector'] ? '<code class="bitv-sel">' . $e($f['selector']) . '</code>' : '')
                    . ($f['snippet'] ? '<details class="bitv-details-inline"><summary>HTML-Ausschnitt</summary><pre>' . $e($f['snippet']) . '</pre></details>' : '')
                    . (isset($members[(int) $f['id']]) ? '<details class="bitv-details-inline"><summary>Betroffene Seiten (' . (count($members[(int) $f['id']]) + 1) . ')</summary><ul>'
                        . implode('', array_map(static fn (string $u): string => '<li><a href="' . $e($u) . '" target="_blank" rel="noopener">' . $e((string) parse_url($u, PHP_URL_PATH) ?: $u) . '</a></li>', array_slice($members[(int) $f['id']], 0, 100)))
                        . (count($members[(int) $f['id']]) > 100 ? '<li>… und ' . (count($members[(int) $f['id']]) - 100) . ' weitere</li>' : '') . '</ul></details>' : '') . '</td></tr>';
            }
            $h .= '</tbody></table>' . (count($items) > 60 ? '<p class="bitv-bgroup-text">… und ' . (count($items) - 60) . ' weitere. Alle stehen im CSV-Export des Prüfberichts.</p>' : '') . '</details>';
        }
        return ['html' => $h, 'groups' => count($groups), 'rows' => count($rows)];
    }

    /** Farbe je Erfüllungsgrad (wie die Abzeichen im Backend). */
    private static function color(?int $q): string
    {
        return match (true) {
            null === $q => '#8a8f95', $q < 25 => '#d9534f', $q < 50 => '#cfb550', $q < 75 => '#4b9ad9', $q < 100 => '#72b897', default => '#3c9a6e',
        };
    }

    /**
     * Bericht als weißes „Blatt“ mit Inline-Stilen: sieht am Bildschirm, im Druck und in E-Mails gleich aus.
     * Aufbau: Kopf mit Erfüllungsgrad, Kennzahlenzeile, Prinzipien, automatische Prüfung, offene Punkte, Prüfumfang, Grenzen.
     */
    /**
     * Verlauf für den Bericht: Erfüllungsgrad und Fehler über die Zeit (Linien als SVG, in E-Mails nur die Tabelle).
     * Zeigt nur an, dass sich etwas tut: je Tag ein Stand, höchstens die letzten 24 Einträge.
     */
    private static function trend(bool $mail, Closure $h2, string $th, string $td, int $clang): string
    {
        $multi = BitvService::isMultilingual(); // einsprachig wie bisher ohne Sprachfilter
        $rows = array_reverse(Sql::factory()->getArray('SELECT taken_on, quota, rated, applicable, errors, warnings, urls FROM ' . Core::TABLE_PREFIX . 'bitv_test_snapshots' . ($multi ? ' WHERE clang_id = :c' : '') . ' ORDER BY taken_on DESC LIMIT 24', $multi ? ['c' => $clang] : []));
        if (!$rows) {
            return '';
        }
        $o = $h2('Entwicklung');
        if (1 === count($rows)) {
            $o .= '<p style="margin:0 0 12px;color:#52606d">Erster Messpunkt am ' . date('d.m.Y', strtotime((string) $rows[0]['taken_on'])) . '. Ab dem nächsten Stand entsteht hier ein Verlauf.</p>';
        } elseif (!$mail) {
            $chart = static function (string $title, array $vals, string $color, ?int $max = null, string $unit = ''): string {
                $w = 800;
                $h = 120;
                $padL = 40;
                $padR = 14;
                $padT = 12;
                $padB = 24;
                $n = count($vals);
                $top = $max ?? max(1, ...array_map(static fn ($v): int => (int) $v, array_filter($vals, static fn ($v): bool => null !== $v)));
                $top = $max ?? (int) (ceil($top / 5) * 5 ?: 5);
                $x = static fn (int $i): float => $padL + ($n > 1 ? $i * ($w - $padL - $padR) / ($n - 1) : 0);
                $y = static fn (int $v): float => $padT + ($h - $padT - $padB) * (1 - $v / $top);
                $pts = [];
                $dots = '';
                foreach ($vals as $i => $v) {
                    if (null === $v) {
                        continue;
                    }
                    $pts[] = round($x($i), 1) . ',' . round($y((int) $v), 1);
                    $dots .= '<circle cx="' . round($x($i), 1) . '" cy="' . round($y((int) $v), 1) . '" r="3.5" fill="' . $color . '"/>';
                }
                $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" role="img" aria-label="' . escape($title) . '" style="display:block;max-width:100%">'
                    . '<line x1="' . $padL . '" y1="' . round($y(0), 1) . '" x2="' . ($w - $padR) . '" y2="' . round($y(0), 1) . '" stroke="#d9dde1"/>'
                    . '<line x1="' . $padL . '" y1="' . round($y($top), 1) . '" x2="' . ($w - $padR) . '" y2="' . round($y($top), 1) . '" stroke="#eef0f2"/>'
                    . '<text x="' . ($padL - 6) . '" y="' . round($y(0) + 4, 1) . '" font-size="11" fill="#52606d" text-anchor="end">0</text>'
                    . '<text x="' . ($padL - 6) . '" y="' . round($y($top) + 4, 1) . '" font-size="11" fill="#52606d" text-anchor="end">' . $top . $unit . '</text>'
                    . ($pts ? '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $color . '" stroke-width="2.5" stroke-linejoin="round"/>' : '') . $dots . '</svg>';
                return '<div style="margin:0 0 14px"><div style="font-size:13px;color:#52606d;margin:0 0 4px">' . escape($title) . '</div>' . $svg . '</div>';
            };
            $o .= $chart('Erfüllungsgrad in %', array_map(static fn (array $r): ?int => null === $r['quota'] ? null : (int) $r['quota'], $rows), '#2a6fb0', 100, ' %')
                . $chart('Fehler der automatischen Prüfung', array_map(static fn (array $r): int => (int) $r['errors'], $rows), '#d9534f');
            $o .= '<div style="display:flex;justify-content:space-between;font-size:12px;color:#52606d;margin:-4px 0 10px 40px"><span>' . date('d.m.Y', strtotime((string) $rows[0]['taken_on'])) . '</span><span>' . date('d.m.Y', strtotime((string) $rows[count($rows) - 1]['taken_on'])) . '</span></div>';
        }
        $o .= '<table style="width:100%;border-collapse:collapse"><tr><th style="' . $th . '">Datum</th><th style="' . $th . ';text-align:right">Erfüllungsgrad</th><th style="' . $th . ';text-align:right">Fehler</th><th style="' . $th . ';text-align:right">Hinweise</th><th style="' . $th . ';text-align:right">Seiten geprüft</th></tr>';
        foreach (array_slice(array_reverse($rows), 0, 8) as $r) {
            $o .= '<tr><td style="' . $td . '">' . date('d.m.Y', strtotime((string) $r['taken_on'])) . '</td>'
                . '<td style="' . $td . ';text-align:right">' . (null === $r['quota'] ? '–' : (int) $r['quota'] . ' %') . ' <span style="color:#52606d;font-size:12px">(' . (int) $r['rated'] . ' von ' . (int) $r['applicable'] . ' Schritten)</span></td>'
                . '<td style="' . $td . ';text-align:right">' . (int) $r['errors'] . '</td><td style="' . $td . ';text-align:right">' . (int) $r['warnings'] . '</td><td style="' . $td . ';text-align:right">' . (int) $r['urls'] . '</td></tr>';
        }
        return $o . '</table>';
    }

    /** Abschnitte des Berichts (Kopf mit Erfüllungsgrad ist immer dabei), Schlüssel => Beschriftung für die Auswahl. */
    public const SECTIONS = [
        'kennzahlen' => 'Kennzahlen',
        'entwicklung' => 'Entwicklung (Verlauf)',
        'prinzipien' => 'Stand je Prinzip',
        'automatisch' => 'Automatische Prüfung',
        'browser' => 'Genaue Prüfung (Browser, Sa11y)',
        'offen' => 'Offene Punkte',
        'umfang' => 'Prüfumfang',
        'grenzen' => 'Hinweis zu den Grenzen',
    ];

    /**
     * @param list<string>|null $sections Abschnittsschlüssel, die ausgegeben werden; null = alle
     * @param int|null $clang Sprache (ohne Angabe BitvService::clang()); Titel nennt sie nur bei mehrsprachigen Websites
     */
    public static function html(bool $mail = false, ?array $sections = null, ?int $clang = null): string
    {
        $c = self::resolveClang($clang);
        return BitvService::withClang($c, static fn (): string => self::htmlFor($mail, $sections, $c));
    }

    /** @param list<string>|null $sections */
    private static function htmlFor(bool $mail, ?array $sections, int $clang): string
    {
        $d = self::data($clang);
        $langName = self::langName($clang);
        $e = static fn (?string $s): string => escape((string) $s);
        $q = $d['overall']['quota'];
        $pct = static fn (?int $v): string => null === $v ? '–' : $v . ' %';
        // Farbige Kennzeichnung mit gleicher Breite und nur leicht gerundeten Ecken; dunkle Töne für weißen Text (Kontrast)
        $pill = static fn (string $text, string $bg, int $w = 66): string => '<span style="display:inline-block;box-sizing:border-box;width:' . $w . 'px;margin-right:8px;padding:2px 0;border-radius:3px;background:' . (['#d9534f' => '#b3261e', '#b8860b' => '#8a6500'][$bg] ?? $bg) . ';color:#fff;font-size:12px;line-height:18px;text-align:center;white-space:nowrap">' . $e($text) . '</span>';
        $h2 = static fn (string $t): string => '<h2 style="margin:34px 0 12px;padding:0 0 8px;border-bottom:1px solid #d9dde1;font-size:17px;font-weight:600;color:#1f2933">' . $t . '</h2>';
        $th = 'text-align:left;padding:9px 10px;font-size:12px;font-weight:600;color:#52606d;border-bottom:1px solid #d9dde1';
        $td = 'padding:11px 10px;border-bottom:1px solid #eef0f2;vertical-align:top;font-size:14px;color:#1f2933';
        $sc = $d['scan'];
        $sev = $d['severity'];

        $o = '<div class="bitv-sheet" style="max-width:880px;margin:0 auto;padding:36px 40px;background:#fff;color:#1f2933;font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;border:1px solid #d9dde1;border-radius:4px">';

        // Abschnitte markieren, damit abgewählte Bereiche am Ende entfernt (bzw. am Bildschirm per Schalter ausgeblendet) werden können
        $cur = '';
        $sec = static function (string $key) use (&$o, &$cur): void {
            if ('' !== $cur) {
                $o .= '<!--/s:' . $cur . '-->';
            }
            $cur = $key;
            if ('' !== $key) {
                $o .= '<!--s:' . $key . '-->';
            }
        };

        // Kopf
        $o .= '<table role="presentation" style="width:100%;border-collapse:collapse"><tr>'
            . '<td style="vertical-align:top"><div style="font-size:12px;color:#52606d">Prüfbericht Barrierefreiheit' . ('' !== $langName ? ' – ' . $e($langName) : '') . '</div>'
            . '<div style="font-size:26px;font-weight:600;line-height:1.2;margin:4px 0 6px">' . $e(BitvTools::siteName() ?: 'Website') . '</div>'
            . '<div style="color:#52606d">Stand ' . date('d.m.Y, H:i') . ' Uhr · ' . $e(BitvSettings::PROFILES[(string) BitvSettings::get('profile')][0] ?? '') . ' · Stufen ' . $e(implode(', ', BitvSettings::list('levels'))) . '</div></td>'
            . '<td style="vertical-align:top;text-align:right;white-space:nowrap"><div style="display:inline-block;min-width:132px;padding:14px 18px;border-radius:4px;background:' . self::color($q) . ';color:#fff;text-align:center">'
            . '<div style="font-size:36px;font-weight:600;line-height:1.1">' . $pct($q) . '</div><div style="font-size:12px;opacity:.95">Fortschritt (intern)</div></div>'
            . '<div style="margin-top:8px;font-size:12px;color:#52606d">Konformität (BIK-Logik): ' . (int) $d['overall']['notMet'] . ' nicht erfüllt · ' . (int) $d['overall']['open'] . ' offen · ' . (int) $d['overall']['met'] . ' erfüllt</div></td></tr></table>';
        // Ehrlicher Hinweis, wenn sich Seiten nach dem letzten Lauf geändert haben: für sie zeigt der Bericht den alten Stand
        $changed = BitvService::changedSinceLastScan();
        if ($changed > 0) {
            $o .= '<div style="margin:14px 0 0;padding:8px 12px;border-left:3px solid #8a5a00;background:#fff3d6;color:#6b4a00;font-size:13px">Hinweis: ' . $changed . ($changed === 1 ? ' Seite wurde' : ' Seiten wurden') . ' nach dem letzten Prüflauf geändert. Für ' . ($changed === 1 ? 'sie' : 'diese Seiten') . ' zeigt der Bericht den älteren Stand.</div>';
        }

        // Kennzahlen
        $sec('kennzahlen');
        $cell = static fn (string $big, string $label): string => '<td style="width:25%;padding:14px 12px;border:1px solid #eef0f2;text-align:center;vertical-align:top"><div style="font-size:24px;font-weight:600;line-height:1.2">' . $big . '</div><div style="font-size:12px;color:#52606d;margin-top:2px">' . $label . '</div></td>';
        $o .= '<table role="presentation" style="width:100%;border-collapse:collapse;margin-top:26px"><tr>'
            . $cell($d['overall']['checked'] . ' <span style="font-size:13px;color:#52606d;font-weight:400">von ' . $d['overall']['total'] . '</span>', 'Prüfschritte geprüft')
            . $cell((string) $sev['error'], 'Fehler (automatisch)')
            . $cell((string) $sev['warning'], 'Hinweise (automatisch)')
            . $cell((string) (int) ($sc['findings_new'] ?? 0), 'neu seit dem Lauf davor')
            . '</tr></table>';

        // Entwicklung (Verlauf)
        $sec('entwicklung');
        BitvService::snapshot();
        $o .= self::trend($mail, $h2, $th, $td, $clang);

        // Prinzipien
        $sec('prinzipien');
        $o .= $h2('Stand je Prinzip') . '<table style="width:100%;border-collapse:collapse"><tr><th style="' . $th . '">Prinzip</th><th style="' . $th . '">Geprüft</th><th style="' . $th . ';width:42%">Erfüllung</th><th style="' . $th . ';text-align:right">Prozent</th></tr>';
        foreach ($d['principles'] as $label => $p) {
            $o .= '<tr><td style="' . $td . '">' . $e($label) . '</td><td style="' . $td . ';white-space:nowrap">' . $p['checked'] . ' von ' . $p['total'] . '</td>'
                . '<td style="' . $td . '"><div style="height:10px;border-radius:5px;background:#e9ecef"><div style="height:10px;border-radius:5px;background:' . self::color($p['quota']) . ';width:' . (int) ($p['quota'] ?? 0) . '%"></div></div></td>'
                . '<td style="' . $td . ';text-align:right;font-weight:600">' . $pct($p['quota']) . '</td></tr>';
        }
        $o .= '</table>';

        // Automatische Prüfung
        $sec('automatisch');
        $o .= $h2('Automatische Prüfung');
        if ($sc) {
            $o .= '<p style="margin:0 0 12px;color:#52606d">Letzter Lauf am ' . $e(date('d.m.Y, H:i', strtotime((string) $sc['started_at']))) . ' Uhr (' . $e($sc['trigger_by']) . '): ' . (int) $sc['urls_done'] . ' von ' . (int) $sc['urls_total'] . ' Seiten geprüft.'
                . ('' !== (string) $sc['note'] ? ' ' . $e($sc['note']) : '') . '</p>';
            if ($d['rules']) {
                $o .= '<table style="width:100%;border-collapse:collapse"><tr><th style="' . $th . '">Befund und Lösungsvorschlag</th><th style="' . $th . '">Schritt</th><th style="' . $th . ';text-align:right">Befunde</th><th style="' . $th . ';text-align:right">Seiten</th></tr>';
                foreach ($d['rules'] as $r) {
                    [$title, $hint] = BitvScanner::RULES[$r['rule']] ?? [$r['rule'], ''];
                    $o .= '<tr><td style="' . $td . '">' . $pill('error' === $r['severity'] ? 'Fehler' : 'Hinweis', 'error' === $r['severity'] ? '#d9534f' : '#b8860b') . ' <strong>' . $e($title) . '</strong>'
                        . ('' !== $hint ? '<div style="color:#52606d;font-size:13px;margin-top:3px">' . $e($hint) . '</div>' : '') . '</td>'
                        . '<td style="' . $td . ';white-space:nowrap">' . $e($r['step_number'] ?: '–') . '</td><td style="' . $td . ';text-align:right">' . (int) $r['n'] . '</td><td style="' . $td . ';text-align:right">' . (int) $r['pages'] . '</td></tr>';
                }
                $o .= '</table>';
            } else {
                $o .= '<p>Keine Befunde.</p>';
            }
        } else {
            $o .= '<p style="color:#52606d">Es gibt noch keinen automatischen Lauf.</p>';
        }

        // Genaue Prüfung (Browser, Sa11y), optional
        $sec('browser');
        $br = $d['browser'];
        if ($br['sum']['pages'] > 0) {
            $o .= $h2('Genaue Prüfung (Browser, Sa11y)') . '<p style="margin:0 0 12px;color:#52606d">' . (int) $br['sum']['pages'] . ' Seiten im Browser geprüft: ' . (int) $br['sum']['errors'] . ' Fehler, ' . (int) $br['sum']['warnings'] . ' Hinweise. Zusätzliche Quelle, vor allem für Kontraste; die Hinweise sind keine Bewertung der Prüfschritte.</p>';
            if ($br['rules']) {
                $o .= '<table style="width:100%;border-collapse:collapse"><tr><th style="' . $th . '">Befund</th><th style="' . $th . '">Schritt</th><th style="' . $th . ';text-align:right">Befunde</th><th style="' . $th . ';text-align:right">Seiten</th></tr>';
                foreach ($br['rules'] as $r) {
                    $o .= '<tr><td style="' . $td . '">' . $pill('error' === $r['severity'] ? 'Fehler' : 'Hinweis', 'error' === $r['severity'] ? '#d9534f' : '#b8860b') . ' <strong>' . $e($r['title']) . '</strong></td>'
                        . '<td style="' . $td . ';white-space:nowrap">' . $e($r['step'] ?: '–') . '</td><td style="' . $td . ';text-align:right">' . $r['n'] . '</td><td style="' . $td . ';text-align:right">' . $r['pages'] . '</td></tr>';
                }
                $o .= '</table>';
            }
        }

        // Offene Punkte
        $sec('offen');
        $o .= $h2('Offene Punkte') . '<p style="margin:0 0 12px;color:#52606d">Prüfschritte, die nicht, eher nicht oder nur teilweise erfüllt sind.</p>';
        if ($d['open']) {
            $o .= '<table style="width:100%;border-collapse:collapse"><tr><th style="' . $th . '">Nr.</th><th style="' . $th . '">Prüfschritt</th><th style="' . $th . '">Bewertung</th><th style="' . $th . '">Notiz</th></tr>';
            foreach (array_slice($d['open'], 0, 40) as $x) {
                $rc = $x['rank'] >= 50 ? '#b8860b' : '#d9534f';
                $o .= '<tr><td style="' . $td . ';white-space:nowrap">' . $e($x['number']) . '</td><td style="' . $td . '"><strong>' . $e($x['title']) . '</strong></td>'
                    . '<td style="' . $td . '">' . $pill($x['rating'], $rc, 116) . '<div style="font-size:12px;color:#52606d;margin-top:3px">' . ('auto' === $x['source'] ? 'automatisch' : 'manuell') . ('' !== $x['by'] ? ' · ' . $e($x['by']) : '') . ('' !== $x['at'] ? '<br>' . $e($x['at']) : '') . '</div></td>'
                    . '<td style="' . $td . ';color:#52606d;font-size:13px">' . $e($x['notes']) . '</td></tr>';
            }
            $o .= '</table>';
        } else {
            $o .= '<p>Keine.</p>';
        }

        // Prüfumfang
        $sec('umfang');
        $o .= $h2('Prüfumfang') . '<table style="width:100%;border-collapse:collapse">';
        foreach (self::config() as $k => $v) {
            $o .= '<tr><td style="' . $td . ';width:34%;color:#52606d">' . $e($k) . '</td><td style="' . $td . '">' . $e($v) . '</td></tr>';
        }
        $o .= '</table>';

        // Grenzen
        $sec('grenzen');
        $o .= '<div style="margin-top:34px;padding:14px 16px;border-radius:4px;background:#f4f5f7;color:#3e4c59;font-size:13px"><strong>Grenzen dieses Berichts.</strong> '
            . 'Der Erfüllungsgrad bildet nur die erfassten Prüfschritte ab. Automatische Prüfungen erkennen Teilaspekte im HTML (kein JavaScript, keine Kontraste, keine Tastaturbedienung). '
            . 'Fehlende Befunde bedeuten nicht, dass eine Anforderung erfüllt ist. Der Bericht ist keine Aussage zur Konformität mit BITV 2.0, WCAG oder EN 301 549 und ersetzt keine manuelle Prüfung.</div>';
        $sec('');
        $o .= '</div>';

        return (string) preg_replace_callback('~<!--s:(\w+)-->(.*?)<!--/s:\1-->~s', static function (array $m) use ($sections, $mail): string {
            if (null !== $sections && !in_array($m[1], $sections, true)) {
                return '';
            }
            return $mail ? $m[2] : '<div data-bitv-sec="' . $m[1] . '">' . $m[2] . '</div>';
        }, $o);
    }

    public static function text(?int $clang = null): string
    {
        $c = self::resolveClang($clang);
        return BitvService::withClang($c, static fn (): string => self::textFor($c));
    }

    private static function textFor(int $clang): string
    {
        $d = self::data($clang);
        $langName = self::langName($clang);
        $t = 'BITV-Test: Prüfbericht' . ('' !== $langName ? ' – ' . $langName : '') . "\nStand: " . date('d.m.Y H:i') . "\n\n";
        $t .= 'Fortschritt (intern): ' . (null === $d['overall']['quota'] ? '–' : $d['overall']['quota'] . ' %') . ' (' . $d['overall']['checked'] . ' von ' . $d['overall']['total'] . " Prüfschritten geprüft)\n";
        $t .= 'Konformität (BIK-Logik): ' . (int) $d['overall']['notMet'] . ' Schritte nicht erfüllt, ' . (int) $d['overall']['open'] . ' offen, ' . (int) $d['overall']['met'] . " erfüllt\n";
        foreach ($d['principles'] as $label => $p) {
            $t .= ' - ' . $label . ': ' . (null === $p['quota'] ? '–' : $p['quota'] . ' %') . "\n";
        }
        $t .= "\nAutomatische Prüfung: " . ($d['scan'] ? $d['severity']['error'] . ' Fehler, ' . $d['severity']['warning'] . ' Hinweise, ' . (int) $d['scan']['findings_new'] . ' neu' : 'noch kein Lauf') . "\n";
        if ($d['browser']['sum']['pages'] > 0) {
            $t .= 'Genaue Prüfung (Browser, Sa11y): ' . $d['browser']['sum']['pages'] . ' Seiten, ' . $d['browser']['sum']['errors'] . ' Fehler, ' . $d['browser']['sum']['warnings'] . " Hinweise\n";
        }
        $t .= "\nOffene Punkte: " . count($d['open']) . "\n\nHinweis: Keine Aussage über Konformität; automatische Tests ersetzen die manuelle Prüfung nicht.\n";
        return $t;
    }

    /**
     * @param list<string> $emails
     * @param list<string>|null $sections
     * @param int|null $clang Sprache (ohne Angabe BitvService::clang())
     */
    public static function send(array $emails, string $subject, ?array $sections = null, ?int $clang = null): bool
    {
        if (!$emails) {
            self::$lastError = 'Kein Empfänger.';
            return false;
        }
        // Je Empfänger eine eigene Mail (keine fremden Adressen im Verteiler); Fehler mit Grund merken und protokollieren
        self::$lastError = '';
        return self::deliver($emails, $subject, self::html(true, $sections, $clang), self::text($clang));
    }

    /**
     * Sprachen für Sammelberichte: Auswahl, sonst die Einstellung „cron_clangs“ (leer = alle Sprachen); einsprachig nur die Hauptsprache.
     *
     * @param list<int>|null $clangs
     * @return list<int>
     */
    private static function clangList(?array $clangs, bool $fromSettings): array
    {
        if (!BitvService::isMultilingual()) {
            return [BitvService::mainClang()];
        }
        $all = array_map('intval', Language::getAllIds());
        $sel = null !== $clangs ? array_map('intval', $clangs) : ($fromSettings ? array_map('intval', BitvSettings::list('cron_clangs')) : BitvService::allowedClangs());
        $out = array_values(array_intersect($all, $sel));
        return $out ?: ($fromSettings ? $all : BitvService::allowedClangs());
    }

    /**
     * Ein Dokument mit allen (berechtigten oder gewählten) Sprachen: je Sprache ein Blatt, vorn eine Übersicht.
     *
     * @param list<string>|null $sections
     * @param list<int>|null $clangs null = alle Sprachen, für die der Benutzer Rechte hat
     */
    public static function htmlAllLanguages(bool $mail = false, ?array $sections = null, ?array $clangs = null): string
    {
        return self::allHtml($mail, $sections, self::clangList($clangs, false));
    }

    /**
     * @param list<string>|null $sections
     * @param list<int> $list
     */
    private static function allHtml(bool $mail, ?array $sections, array $list): string
    {
        if (1 === count($list) && !BitvService::isMultilingual()) {
            return self::html($mail, $sections, $list[0]);
        }
        $th = 'text-align:left;padding:9px 10px;font-size:12px;font-weight:600;color:#52606d;border-bottom:1px solid #d9dde1';
        $td = 'padding:11px 10px;border-bottom:1px solid #eef0f2;font-size:14px;color:#1f2933';
        $rows = '';
        $sheets = '';
        foreach ($list as $c) {
            $d = self::data($c);
            $name = escape((string) (Language::get($c)?->name ?? '#' . $c));
            $q = $d['overall']['quota'];
            $rows .= '<tr><td style="' . $td . '"><strong>' . $name . '</strong></td><td style="' . $td . ';text-align:right">' . (null === $q ? '–' : $q . ' %') . '</td><td style="' . $td . ';text-align:right">' . (int) $d['severity']['error'] . '</td><td style="' . $td . ';text-align:right">' . (int) $d['severity']['warning'] . '</td><td style="' . $td . '">'
                . ($d['scan'] ? escape(date('d.m.Y', strtotime((string) $d['scan']['started_at']))) : 'noch kein Lauf') . '</td></tr>';
            $sheets .= '<div style="margin:24px 0 0;page-break-before:always">' . self::html($mail, $sections, $c) . '</div>';
        }
        $over = '<div class="bitv-sheet" style="max-width:880px;margin:0 auto;padding:28px 40px;background:#fff;color:#1f2933;font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;border:1px solid #d9dde1;border-radius:4px">'
            . '<div style="font-size:12px;color:#52606d">Prüfbericht Barrierefreiheit – alle Sprachen</div><div style="font-size:26px;font-weight:600;margin:4px 0 14px">' . escape(BitvTools::siteName() ?: 'Website') . '</div>'
            . '<table style="width:100%;border-collapse:collapse"><tr><th style="' . $th . '">Sprache</th><th style="' . $th . ';text-align:right">Fortschritt</th><th style="' . $th . ';text-align:right">Fehler</th><th style="' . $th . ';text-align:right">Hinweise</th><th style="' . $th . '">Letzter Lauf</th></tr>' . $rows . '</table></div>';
        return $over . $sheets;
    }

    /** @param list<int>|null $clangs null = alle Sprachen, für die der Benutzer Rechte hat */
    public static function textAllLanguages(?array $clangs = null): string
    {
        return self::allText(self::clangList($clangs, false));
    }

    /** @param list<int> $list */
    private static function allText(array $list): string
    {
        if (1 === count($list) && !BitvService::isMultilingual()) {
            return self::text($list[0]);
        }
        $t = '';
        foreach ($list as $c) {
            $t .= '=== ' . (string) (Language::get($c)?->name ?? '#' . $c) . " ===\n" . self::text($c) . "\n";
        }
        return $t;
    }

    /**
     * Ein Bericht über mehrere Sprachen in einer E-Mail (ein Abschnitt je Sprache), für den Cronjob.
     * Sprachen: $clangs, sonst Einstellung „cron_clangs“ (leer = alle).
     *
     * @param list<string> $emails
     * @param list<string>|null $sections
     * @param list<int>|null $clangs
     */
    public static function sendAllLanguages(array $emails, string $subject, ?array $sections = null, ?array $clangs = null): bool
    {
        if (!$emails) {
            self::$lastError = 'Kein Empfänger.';
            return false;
        }
        self::$lastError = '';
        $list = self::clangList($clangs, true);
        return self::deliver($emails, $subject, self::allHtml(true, $sections, $list), self::allText($list));
    }

    /** @param list<string> $emails */
    private static function deliver(array $emails, string $subject, string $html, string $text): bool
    {
        $ok = true;
        foreach ($emails as $to) {
            $error = self::mail($to, $subject, $html, $text);
            if (null !== $error) {
                $ok = false;
                self::$lastError .= ('' !== self::$lastError ? ' ' : '') . $to . ': ' . $error;
                Logger::logError(E_WARNING, 'BITV-Test: Bericht an ' . $to . ' nicht gesendet: ' . $error, __FILE__, __LINE__);
            }
        }
        return $ok;
    }

    /**
     * Eine Mail an genau einen Empfänger. Absender ist REX_MAILER_FROM.
     *
     * @return string|null null = gesendet, sonst der Fehlergrund
     */
    public static function mail(string $to, string $subject, string $html, string $text): ?string
    {
        try {
            Core::getMailer()->send(new Email()->to($to)->subject($subject)->html($html)->text($text));
            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    /** Grund des letzten Versandfehlers (leer, wenn alles gesendet wurde). */
    public static string $lastError = '';
}
