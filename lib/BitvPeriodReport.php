<?php

/**
 * Wochen- und Monatsbericht: Was ist in einem Zeitraum erreicht worden? Für Kunden (verständlich, ohne Technik) oder intern (mit Einzelheiten).
 * Grundlage sind die Tagesstände (Verlauf) und die Chronik (Ereignisse).
 */
namespace FriendsOfRedaxo\BitvTest;

use rex;
use rex_article;
use rex_clang;
use rex_sql;

final class BitvPeriodReport
{
    public const KINDS = ['week' => 'Woche', 'month' => 'Monat'];

    /**
     * Zeitraum bestimmen.
     *
     * @param string $kind week|month
     * @param string $which last (vollständiger Zeitraum davor) oder this (laufender Zeitraum)
     * @return array{kind:string,from:int,to:int,label:string,short:string}
     */
    public static function range(string $kind = 'week', string $which = 'last', ?int $ref = null): array
    {
        $ref ??= time();
        if ('month' === $kind) {
            $from = strtotime(('last' === $which ? 'first day of last month' : 'first day of this month') . ' 00:00:00', $ref);
            $to = strtotime('last day of this month 23:59:59', $from);
            $months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
            $label = $months[(int) date('n', $from) - 1] . ' ' . date('Y', $from);
            return ['kind' => 'month', 'from' => $from, 'to' => $to, 'label' => $label, 'short' => $label];
        }
        $mon = strtotime('monday this week 00:00:00', $ref);
        $from = 'last' === $which ? (int) strtotime('-1 week', $mon) : $mon; // Kalenderrechnung, nicht ±7 × 86400 (Sommerzeit)
        $to = strtotime(date('Y-m-d', (int) strtotime('+6 days', $from)) . ' 23:59:59');
        return ['kind' => 'week', 'from' => $from, 'to' => $to, 'label' => 'KW ' . date('W/Y', $from) . ' (' . date('d.m.', $from) . ' bis ' . date('d.m.Y', $to) . ')', 'short' => 'KW ' . date('W/Y', $from)];
    }

    /**
     * Zahlen eines Zeitraums.
     *
     * @param array{kind:string,from:int,to:int,label:string,short:string} $r
     * @param int|null $clang Sprache (ohne Angabe BitvService::clang()); einsprachig ohne Sprachfilter
     * @return array<string,mixed>
     */
    public static function data(array $r, ?int $clang = null): array
    {
        $clang ??= BitvService::clang();
        if (!rex_clang::exists($clang)) {
            $clang = BitvService::mainClang();
        }
        $multi = BitvService::isMultilingual();
        $sc = $multi ? ' AND clang_id = :c' : '';
        $cp = $multi ? ['c' => $clang] : [];
        $db = rex_sql::factory();
        $fromD = date('Y-m-d', $r['from']);
        $toD = date('Y-m-d', $r['to']);
        $snap = rex::getTable('bitv_test_snapshots');
        $before = $db->getArray("SELECT * FROM $snap WHERE taken_on < :f$sc ORDER BY taken_on DESC LIMIT 1", ['f' => $fromD] + $cp)[0] ?? null;
        $inside = $db->getArray("SELECT * FROM $snap WHERE taken_on BETWEEN :f AND :t$sc ORDER BY taken_on", ['f' => $fromD, 't' => $toD] + $cp);
        $start = $before ?: ($inside[0] ?? null);
        $end = $inside ? $inside[count($inside) - 1] : $before;

        $events = BitvEvents::list(['from' => $fromD, 'to' => $toD], 5000, 0, $clang);
        $count = array_fill_keys(array_keys(BitvEvents::TYPES), 0);
        $fixed = 0;
        $new = 0;
        $lastScanTs = 0;
        $urls = 0;
        $changed = []; // article_id => letzte Änderung (Zeit, Benutzer)
        $checks = []; // article_id => Zeitpunkte
        $scanTimes = [];
        $ratings = [];
        $users = [];
        foreach ($events as $e) {
            $count[$e['type']] = ($count[$e['type']] ?? 0) + 1;
            $ts = (int) strtotime((string) $e['occurred_at']);
            if ('' !== (string) $e['user_login']) {
                $users[(string) $e['user_login']] = ($users[(string) $e['user_login']] ?? 0) + 1;
            }
            switch ($e['type']) {
                case 'scan':
                    $fixed += (int) ($e['data']['fixed'] ?? 0);
                    $new += (int) ($e['data']['new'] ?? 0);
                    $scanTimes[] = $ts;
                    if ($ts >= $lastScanTs) {
                        $lastScanTs = $ts;
                        $urls = (int) ($e['data']['urls'] ?? 0);
                    }
                    break;
                case 'check':
                    if ($e['article_id']) {
                        $checks[(int) $e['article_id']][] = $ts;
                    }
                    break;
                case 'changed':
                    if ($e['article_id'] && (!isset($changed[(int) $e['article_id']]) || $ts > $changed[(int) $e['article_id']]['ts'])) {
                        $changed[(int) $e['article_id']] = ['ts' => $ts, 'user' => (string) $e['user_login']];
                    }
                    break;
                case 'rating':
                    $ratings[] = ['ts' => $ts] + $e['data'] + ['user' => (string) $e['user_login']];
                    break;
            }
        }
        // geänderte Seiten: danach neu geprüft (Einzelprüfung dieser Seite oder ein späterer Gesamtlauf)?
        $pages = [];
        foreach ($changed as $aid => $c) {
            $re = false;
            foreach ($checks[$aid] ?? [] as $t) {
                if ($t >= $c['ts']) {
                    $re = true;
                }
            }
            foreach ($scanTimes as $t) {
                if ($t >= $c['ts']) {
                    $re = true;
                }
            }
            $a = rex_article::get($aid, $clang);
            $pages[] = ['id' => $aid, 'name' => $a ? $a->getName() : ('Artikel ' . $aid), 'ts' => $c['ts'], 'user' => $c['user'], 'rechecked' => $re];
        }
        usort($pages, static fn (array $a, array $b): int => $b['ts'] <=> $a['ts']);
        $improved = 0;
        $score = static fn (?string $k): ?int => '' === (string) $k ? null : (BitvService::RATINGS[$k][1] ?? null);
        foreach ($ratings as $r2) {
            $o = $score($r2['old'] ?? null);
            $n = $score($r2['new'] ?? null);
            if (null !== $n && (null === $o || $n > $o)) {
                ++$improved;
            }
        }
        $q = static fn (?array $row, string $k): ?float => $row && null !== $row[$k] ? (float) $row[$k] : null;
        return ($multi ? ['clang' => $clang] : []) + [ // einsprachig ohne Sprachangabe wie bisher
            'range' => $r,
            'start' => ['quota' => $q($start, 'quota'), 'errors' => $q($start, 'errors'), 'warnings' => $q($start, 'warnings')],
            'end' => ['quota' => $q($end, 'quota'), 'errors' => $q($end, 'errors'), 'warnings' => $q($end, 'warnings'), 'rated' => $end ? (int) $end['rated'] : null, 'applicable' => $end ? (int) $end['applicable'] : null],
            'series' => ['labels' => array_map(static fn (array $s): string => date('d.m.', (int) strtotime((string) $s['taken_on'])), $inside),
                'quota' => array_map(static fn (array $s): ?float => null !== $s['quota'] ? (float) $s['quota'] : null, $inside),
                'errors' => array_map(static fn (array $s): float => (float) $s['errors'], $inside),
                'warnings' => array_map(static fn (array $s): float => (float) $s['warnings'], $inside)],
            'counts' => $count,
            'fixed' => $fixed, 'new' => $new, 'urls' => $urls,
            'pages' => $pages,
            'pagesRechecked' => count(array_filter($pages, static fn (array $p): bool => $p['rechecked'])),
            'ratings' => $ratings, 'ratingsImproved' => $improved,
            'users' => $users,
            'truncated' => BitvEvents::count(['from' => $fromD, 'to' => $toD], $clang) > 5000, // der Bericht wertet höchstens 5000 Ereignisse aus
            'openSteps' => $end && $end['applicable'] ? max(0, (int) $end['applicable'] - (int) $end['rated']) : null,
        ];
    }

    /** Kurzer Text zur Veränderung im Zeitraum: „+3, besser“, „−2, schlechter“, „unverändert“. */
    private static function delta(?float $a, ?float $b, string $unit = '', bool $lowerIsBetter = false): string
    {
        if (null === $b) {
            return 'noch nicht ermittelt';
        }
        if (null === $a) {
            return 'Vergleichswert fehlt';
        }
        if (abs($a - $b) < 0.05) {
            return 'unverändert';
        }
        $f = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
        $d = $b - $a;
        $better = $lowerIsBetter ? $d < 0 : $d > 0;
        return ($d > 0 ? '+' : '−') . $f(abs($d)) . $unit . ', ' . ($better ? 'besser' : 'schlechter');
    }

    /**
     * Fertiges Berichtsblatt als HTML.
     *
     * @param array<string,mixed> $d Ergebnis von data()
     * @param string $mode customer (verständlich, ohne Technik) oder internal (mit Einzelheiten)
     * @param bool $mail true: Diagramme ohne Bild (für E-Mail)
     */
    public static function html(array $d, string $mode = 'customer', bool $mail = false): string
    {
        $e = static fn (?string $v): string => rex_escape((string) $v);
        $internal = 'internal' === $mode;
        $r = $d['range'];
        $c = $d['counts'];
        $s = $d['start'];
        $en = $d['end'];
        $site = $e(rex::getServerName() ?: 'Website');
        $lang = self::langName((int) ($d['clang'] ?? 0));
        $box = static fn (string $big, string $label, string $note = ''): string => '<td style="width:25%;padding:12px 10px;border:1px solid #d9dde1;text-align:center;vertical-align:top"><div style="font-size:24px;font-weight:600;line-height:1.2">' . $big . '</div><div style="font-size:12px;color:#52606d;margin-top:2px">' . $label . '</div>' . ('' !== $note ? '<div style="font-size:12px;margin-top:4px">' . $note . '</div>' : '') . '</td>';
        $pct = static fn (?float $v): string => null === $v ? '–' : rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',') . ' %';
        $num = static fn (?float $v): string => null === $v ? '–' : (string) (int) $v;
        $h2 = static fn (string $t): string => '<h2 style="font-size:18px;font-weight:600;margin:26px 0 8px;padding-bottom:6px;border-bottom:1px solid #d9dde1">' . $t . '</h2>';

        $o = '<div class="bitv-sheet" style="max-width:880px;margin:0 auto;padding:32px 36px;background:#fff;color:#1f2933;font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.55;border:1px solid #d9dde1;border-radius:4px">';
        $o .= '<div style="font-size:12px;color:#52606d">' . ('month' === $r['kind'] ? 'Monatsbericht' : 'Wochenbericht') . ' Barrierefreiheit' . ($internal ? ' (intern)' : '') . ('' !== $lang ? ' – ' . $e($lang) : '') . '</div>'
            . '<div style="font-size:26px;font-weight:600;line-height:1.2;margin:4px 0 4px">' . $site . '</div>'
            . '<div style="color:#52606d">' . $e($r['label']) . '</div>'
            . (!empty($d['truncated']) ? '<div style="color:#8a5a00;font-size:12px;margin-top:4px">Hinweis: In diesem Zeitraum gab es mehr als 5000 Ereignisse; ausgewertet sind die neuesten 5000.</div>' : '');

        // Auf einen Blick
        $o .= $h2('Auf einen Blick') . '<table role="presentation" style="width:100%;border-collapse:collapse"><tr>'
            . $box($pct($en['quota']), 'Erfüllungsgrad', $e(self::delta($s['quota'], $en['quota'], ' %')))
            . $box($num($en['errors']), 'Fehler', $e(self::delta($s['errors'], $en['errors'], '', true)))
            . $box($num($en['warnings']), 'Hinweise', $e(self::delta($s['warnings'], $en['warnings'], '', true)))
            . $box((string) $d['fixed'], 'Befunde behoben', $d['new'] > 0 ? $d['new'] . ' neu hinzugekommen' : 'keine neuen')
            . '</tr></table>';

        // Das wurde erreicht
        $lines = [];
        if ($c['scan'] > 0) {
            $lines[] = $c['scan'] . ($c['scan'] > 1 ? ' automatische Prüfläufe' : ' automatischer Prüflauf') . ($d['urls'] > 0 ? ' über zuletzt ' . $d['urls'] . ' Seiten' : '');
        }
        if ($c['check'] > 0) {
            $lines[] = 1 === (int) $c['check'] ? '1 Seite einzeln geprüft' : $c['check'] . ' Seiten einzeln geprüft';
        }
        if ($d['fixed'] > 0) {
            $lines[] = $d['fixed'] . ($d['fixed'] > 1 ? ' Befunde wurden behoben' : ' Befund wurde behoben');
        }
        if ($d['pages']) {
            $lines[] = count($d['pages']) . (count($d['pages']) > 1 ? ' Seiten wurden überarbeitet' : ' Seite wurde überarbeitet') . ', davon ' . $d['pagesRechecked'] . ' danach neu geprüft';
        }
        if ($c['rating'] > 0) {
            $lines[] = $c['rating'] . ' Prüfschritte bewertet' . ($d['ratingsImproved'] > 0 ? ', bei ' . $d['ratingsImproved'] . ' davon verbessert sich die Bewertung' : '');
        }
        $o .= $h2('Das wurde erreicht');
        $o .= $lines ? '<ul style="margin:0;padding-left:20px"><li>' . implode('</li><li>', array_map($e, $lines)) . '</li></ul>' : '<p style="margin:0;color:#52606d">In diesem Zeitraum gab es keine Prüfungen und keine Änderungen.</p>';

        // Entwicklung
        $o .= $h2('Entwicklung');
        $ser = $d['series'];
        if (count($ser['labels']) < 2 && null !== $s['errors'] && null !== $en['errors']) {
            // zu wenige Tageswerte: Beginn und Ende des Zeitraums vergleichen
            $ser = ['labels' => ['Beginn', 'Ende'], 'errors' => [$s['errors'], $en['errors']], 'warnings' => [$s['warnings'], $en['warnings']], 'quota' => [$s['quota'], $en['quota']]];
        }
        if (count($ser['labels']) >= 2) {
            if ($mail) {
                $o .= BitvCharts::mailBars('Fehler und Hinweise', $ser['labels'], ['Fehler' => ['color' => '#d9534f', 'values' => $ser['errors']], 'Hinweise' => ['color' => '#d9a400', 'values' => $ser['warnings']]])
                    . '<div style="height:12px"></div>'
                    . BitvCharts::mailBars('Erfüllungsgrad', $ser['labels'], ['Erfüllungsgrad' => ['color' => '#2f7fd0', 'values' => $ser['quota']]], ' %');
            } else {
                $o .= '<div style="color:#1f2933">' . BitvCharts::lines('Fehler und Hinweise', $ser['labels'], ['Fehler' => ['color' => '#d9534f', 'values' => $ser['errors']], 'Hinweise' => ['color' => '#d9a400', 'values' => $ser['warnings']]], null, '', 640, false)
                    . '<div style="height:12px"></div>'
                    . BitvCharts::lines('Erfüllungsgrad in Prozent', $ser['labels'], ['Erfüllungsgrad' => ['color' => '#2f7fd0', 'values' => $ser['quota']]], 100, ' %', 640, false) . '</div>';
            }
        } else {
            $o .= '<p style="margin:0;color:#52606d">Für diesen Zeitraum liegen zu wenige Tageswerte für ein Diagramm vor.</p>';
        }

        // Nächste Schritte
        $next = [];
        if ((int) ($en['errors'] ?? 0) > 0) {
            $next[] = 'Die ' . (int) $en['errors'] . ' offenen Fehler beheben.';
        }
        $open = count(array_filter($d['pages'], static fn (array $p): bool => !$p['rechecked']));
        if ($open > 0) {
            $next[] = $open . ($open > 1 ? ' geänderte Seiten' : ' geänderte Seite') . ' neu prüfen.';
        }
        if (null !== $d['openSteps'] && $d['openSteps'] > 0) {
            $next[] = 'Die ' . $d['openSteps'] . ' noch nicht bewerteten Prüfschritte durchgehen (was kein Programm erkennt, bewertet ein Mensch).';
        }
        if ($next) {
            $o .= $h2('Nächste Schritte') . '<ul style="margin:0;padding-left:20px"><li>' . implode('</li><li>', array_map($e, $next)) . '</li></ul>';
        }

        // Einzelheiten (nur intern)
        if ($internal) {
            if ($d['pages']) {
                $o .= $h2('Geänderte Seiten') . '<table style="width:100%;border-collapse:collapse;font-size:13px"><tr><th align="left" style="padding:6px 8px;border-bottom:1px solid #d9dde1">Seite</th><th align="left" style="padding:6px 8px;border-bottom:1px solid #d9dde1">Zuletzt geändert</th><th align="left" style="padding:6px 8px;border-bottom:1px solid #d9dde1">von</th><th align="left" style="padding:6px 8px;border-bottom:1px solid #d9dde1">Neu geprüft</th></tr>';
                foreach (array_slice($d['pages'], 0, 40) as $p) {
                    $o .= '<tr><td style="padding:6px 8px;border-bottom:1px solid #eceff1">' . $e($p['name']) . '</td><td style="padding:6px 8px;border-bottom:1px solid #eceff1">' . $e(date('d.m.Y H:i', $p['ts'])) . '</td><td style="padding:6px 8px;border-bottom:1px solid #eceff1">' . $e($p['user'] ?: '–') . '</td><td style="padding:6px 8px;border-bottom:1px solid #eceff1">' . ($p['rechecked'] ? 'ja' : '<strong>nein</strong>') . '</td></tr>';
                }
                $o .= '</table>';
            }
            if ($d['ratings']) {
                $rl = BitvService::RATINGS;
                $o .= $h2('Bewertungen im Zeitraum') . '<ul style="margin:0;padding-left:20px;font-size:13px">';
                foreach (array_slice($d['ratings'], 0, 40) as $x) {
                    $old = '' !== (string) ($x['old'] ?? '') ? ($rl[$x['old']][0] ?? $x['old']) : 'nicht geprüft';
                    $new = '' !== (string) ($x['new'] ?? '') ? ($rl[$x['new']][0] ?? $x['new']) : 'nicht geprüft';
                    $o .= '<li>' . $e((string) ($x['number'] ?? '')) . ' ' . $e((string) ($x['title'] ?? '')) . ': ' . $e($old) . ' → ' . $e($new) . ' (' . $e($x['user'] ?: 'automatisch') . ')</li>';
                }
                $o .= '</ul>';
            }
            if ($d['users']) {
                arsort($d['users']);
                $o .= $h2('Aktivität nach Benutzer') . '<p style="margin:0">' . implode(' · ', array_map(static fn ($u, $n): string => rex_escape((string) $u) . ': ' . (int) $n, array_keys($d['users']), $d['users'])) . '</p>';
            }
        }

        $o .= '<p style="margin:28px 0 0;font-size:12px;color:#52606d">Der Erfüllungsgrad zeigt, wie weit die Prüfung vorangekommen ist. Er ist keine Aussage, dass die Website BITV-, WCAG- oder EN-301-549-konform ist. Automatische Prüfungen ersetzen die manuelle Prüfung nicht.</p></div>';
        return $o;
    }

    /** Nur-Text-Fassung für E-Mail. */
    public static function text(array $d, string $mode = 'customer'): string
    {
        $r = $d['range'];
        $en = $d['end'];
        $lang = self::langName((int) ($d['clang'] ?? 0));
        $t = ('month' === $r['kind'] ? 'Monatsbericht' : 'Wochenbericht') . ' Barrierefreiheit' . ('' !== $lang ? ' – ' . $lang : '') . ', ' . (rex::getServerName() ?: 'Website') . ', ' . $r['label'] . "\n\n";
        $t .= 'Erfüllungsgrad: ' . (null === $en['quota'] ? '–' : (int) $en['quota'] . ' %') . ', Fehler: ' . (null === $en['errors'] ? '–' : (int) $en['errors']) . ', Hinweise: ' . (null === $en['warnings'] ? '–' : (int) $en['warnings']) . "\n";
        $t .= 'Behoben: ' . $d['fixed'] . ', neu: ' . $d['new'] . "\n";
        $t .= 'Seiten geändert: ' . count($d['pages']) . ' (davon neu geprüft: ' . $d['pagesRechecked'] . ")\n";
        $t .= 'Prüfläufe: ' . $d['counts']['scan'] . ', Einzelprüfungen: ' . $d['counts']['check'] . ', Bewertungen: ' . $d['counts']['rating'] . "\n";
        return $t;
    }

    /** Anzeigename der Sprache, nur bei mehrsprachigen Websites (sonst leer). */
    private static function langName(int $clang): string
    {
        return $clang > 0 && BitvService::isMultilingual() ? (string) (rex_clang::get($clang)?->getName() ?? '') : '';
    }

    /** Grund des letzten Versandfehlers. */
    public static string $lastError = '';

    /**
     * Bericht per E-Mail senden (je Empfänger eine eigene Mail, Diagramme ohne Bild) und in der Chronik vermerken.
     *
     * @param list<string> $emails
     * @param int|null $clang Sprache (ohne Angabe BitvService::clang())
     */
    public static function send(array $emails, string $kind, string $which, string $mode, ?int $clang = null): bool
    {
        return self::sendFor($emails, $kind, $which, $mode, [$clang ?? BitvService::clang()], false);
    }

    /**
     * Ein Bericht über mehrere Sprachen in einer E-Mail (je Empfänger eine Mail, ein Abschnitt je Sprache), für den Cronjob.
     * Sprachen: $clangs, sonst Einstellung „cron_clangs“ (leer = alle); einsprachig wie send().
     *
     * @param list<string> $emails
     * @param list<int>|null $clangs
     */
    public static function sendAllLanguages(array $emails, string $kind, string $which, string $mode, ?array $clangs = null): bool
    {
        if (!BitvService::isMultilingual()) {
            return self::sendFor($emails, $kind, $which, $mode, [BitvService::mainClang()], false);
        }
        $all = array_map('intval', rex_clang::getAllIds());
        $sel = null !== $clangs ? array_map('intval', $clangs) : array_map('intval', BitvSettings::list('cron_clangs'));
        $list = array_values(array_intersect($all, $sel)) ?: $all;
        return self::sendFor($emails, $kind, $which, $mode, $list, true);
    }

    /**
     * @param list<string> $emails
     * @param list<int> $clangs
     */
    private static function sendFor(array $emails, string $kind, string $which, string $mode, array $clangs, bool $sections): bool
    {
        if (!$emails || !\rex_addon::get('phpmailer')->isAvailable()) {
            self::$lastError = $emails ? 'Das AddOn phpmailer ist nicht verfügbar.' : 'Kein Empfänger.';
            return false;
        }
        $r = self::range($kind, $which);
        $html = '';
        $text = '';
        foreach ($clangs as $c) {
            $d = self::data($r, $c);
            if ($sections) {
                $html .= '<div style="margin:0 0 20px">' . self::html($d, $mode, true) . '</div>';
                $text .= '=== ' . (string) (rex_clang::get($c)?->getName() ?? '#' . $c) . " ===\n" . self::text($d, $mode) . "\n";
            } else {
                $html = self::html($d, $mode, true);
                $text = self::text($d, $mode);
            }
        }
        $html = '<div style="background:#f3f5f7;padding:16px">' . $html . '</div>';
        $subject = ('month' === $r['kind'] ? 'Monatsbericht' : 'Wochenbericht') . ' Barrierefreiheit: ' . (rex::getServerName() ?: 'Website') . ', ' . $r['short'];
        if (!$sections && BitvService::isMultilingual()) {
            $subject .= ' (' . (string) (rex_clang::get($clangs[0])?->getName() ?? '') . ')';
        }
        self::$lastError = '';
        $ok = true;
        $sent = 0;
        foreach ($emails as $to) {
            $mail = new \rex_mailer();
            $mail->CharSet = 'utf-8';
            $mail->isHTML(true);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $html;
            $mail->AltBody = $text;
            if ($mail->send()) {
                ++$sent;
            } else {
                $ok = false;
                self::$lastError .= ('' !== self::$lastError ? ' ' : '') . $to . ': ' . $mail->ErrorInfo;
                \rex_logger::logError(E_WARNING, 'BITV-Test: Bericht an ' . $to . ' nicht gesendet: ' . $mail->ErrorInfo, __FILE__, __LINE__);
            }
        }
        // je Sprache ein Vermerk, damit er in der Chronik jeder betroffenen Sprache steht
        foreach ($clangs as $c) {
            BitvEvents::record('report', ['text' => $subject . ' an ' . implode(', ', $emails) . ($ok ? ' gesendet' : ($sent ? ' nur teilweise gesendet' : ' nicht gesendet')), 'kind' => $r['kind'], 'mode' => $mode, 'ok' => $ok], null, null, null, null, null, $c);
        }
        // true, sobald mindestens ein Empfänger den Bericht bekommen hat: ein einzelner fehlerhafter Empfänger darf keinen zweiten Versand an alle auslösen (Fehler stehen in $lastError)
        return $sent > 0;
    }
}
