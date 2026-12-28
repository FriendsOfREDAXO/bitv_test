<?php

/**
 * BITV-Test im AddOn „api“: abgesicherter Abruf von Stand, Prüfbericht, Prüfschritten und Befunden (JSON, HTML, CSV).
 * Anmeldung wie bei allen Endpunkten dieses AddOns: Bearer-Token (Backend → API → Token), Berechtigung über Scopes
 * Sprache: Jede Sprache ist ein eigener Prüfstand. Parameter clang (ID oder Kürzel, z. B. 2 oder en); ohne Angabe gilt die Hauptsprache,
 * bei findings, urls und events zusätzlich clang=all (Ausgabe mit Sprache je Eintrag). Unbekannte Sprache: HTTP 400.
 * Scopes: bitv/status, bitv/report, bitv/steps, bitv/findings, bitv/events (Prüfchronik), bitv/reports (Wochen- und Monatsbericht), bitv/scan (Prüflauf starten), bitv/export und bitv/import (Sicherung lesen bzw. übernehmen).
 */
namespace FriendsOfRedaxo\BitvTest;

use FriendsOfRedaxo\Api\Auth\BearerAuth;
use FriendsOfRedaxo\Api\RouteCollection;
use FriendsOfRedaxo\Api\RoutePackage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;
use Throwable;
use rex;
use rex_addon;
use rex_clang;
use rex_logger;
use rex_sql;

final class BitvApiRoutes extends RoutePackage
{
    public function loadRoutes(): void
    {
        $get = static function (string $scope, string $path, string $method, string $description, array $query = [], ?string $sharedScope = null): void {
            RouteCollection::registerRoute(
                $scope,
                new Route($path, ['_controller' => self::class . '::' . $method, 'query' => $query], [], [], '', [], ['GET']),
                $description,
                null,
                new BearerAuth(true, $sharedScope),
                ['bitv'],
            );
        };
        $clang = static fn (bool $all = false): array => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Sprache: ID oder Kürzel (z. B. 2 oder en); leer = Hauptsprache' . ($all ? '; all = alle Sprachen (je Eintrag mit Sprache)' : '')];
        $format = static fn (string $default, string $values): array => ['type' => 'string', 'required' => false, 'default' => $default, 'description' => $values];

        $get('bitv/status', 'bitv/status', 'status', 'Kurzstand: Erfüllungsgrad, Prüffortschritt, letzter automatischer Lauf (je Sprache; ohne clang die Hauptsprache)', ['clang' => $clang()]);
        $get('bitv/report', 'bitv/report', 'report', 'Prüfbericht als JSON (format=json) oder fertiges HTML-Blatt (format=html), je Sprache', ['format' => $format('json', 'json oder html'), 'clang' => $clang()]);
        $get('bitv/steps', 'bitv/steps', 'steps', 'Alle Prüfschritte mit Bewertung, Quelle und Notiz (format=json oder csv), je Sprache', ['format' => $format('json', 'json oder csv'), 'clang' => $clang()]);
        $get('bitv/findings', 'bitv/findings', 'findings', 'Befunde des letzten Gesamtlaufs (format=json oder csv; Filter severity, step, url; clang auch all)', [
            'format' => $format('json', 'json oder csv'),
            'clang' => $clang(true),
            'source' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'leer = Schnellprüfung (Server), browser = Ergebnisse der Genaue Prüfung (Browser, Sa11y)'],
            'severity' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'error, warning oder info'],
            'step' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Prüfschritt, z. B. 9.1.1.1b'],
            'url' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'genaue Seitenadresse'],
            'page' => ['type' => 'int', 'required' => false, 'default' => 1],
            'per_page' => ['type' => 'int', 'required' => false, 'default' => 100],
        ]);
        $get('bitv/events', 'bitv/events', 'events', 'Prüfchronik: Läufe, Einzelprüfungen, Seitenänderungen und Bewertungen, neueste zuerst (format=json oder csv; Filter type, article, from, to, q; clang auch all)', [
            'format' => $format('json', 'json oder csv'),
            'clang' => $clang(true),
            'type' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'scan, check, changed, rating oder report'],
            'article' => ['type' => 'int', 'required' => false, 'default' => 0, 'description' => 'Artikel-ID'],
            'from' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'ab Datum (JJJJ-MM-TT)'],
            'to' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'bis Datum (JJJJ-MM-TT)'],
            'q' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Suchtext in Adresse, Benutzer und Angaben'],
            'page' => ['type' => 'int', 'required' => false, 'default' => 1],
            'per_page' => ['type' => 'int', 'required' => false, 'default' => 100],
        ]);
        $get('bitv/events/weekly', 'bitv/events/weekly', 'eventsWeekly', 'Wochenwerte der Chronik: Fehler, Hinweise und Erfüllungsgrad am Ende jeder Woche sowie Zahl der Ereignisse je Art', [
            'weeks' => ['type' => 'int', 'required' => false, 'default' => 12, 'description' => 'Zahl der Wochen (2 bis 52)'],
            'clang' => $clang(),
        ], 'bitv/events');
        $get('bitv/reports', 'bitv/reports', 'periodReport', 'Wochen- oder Monatsbericht als JSON (Zahlen) oder fertiges HTML-Blatt (format=html; mode=customer für Kunden, internal mit Einzelheiten)', [
            'period' => ['type' => 'string', 'required' => false, 'default' => 'week', 'description' => 'week oder month'],
            'which' => ['type' => 'string', 'required' => false, 'default' => 'last', 'description' => 'last (vollständiger Zeitraum davor) oder this (laufender Zeitraum)'],
            'mode' => ['type' => 'string', 'required' => false, 'default' => 'customer', 'description' => 'customer oder internal'],
            'format' => $format('json', 'json oder html'),
            'clang' => $clang(),
        ]);
        $get('bitv/urls', 'bitv/urls', 'urls', 'Seitenliste, die das AddOn selbst prüfen würde (mit Ausschlüssen, Offline-Regel und Sprache), je Seite Zeitpunkt der letzten Genauen Prüfung und ob die Seite seitdem geändert wurde. Für externe Prüfer.', [
            'only_changed' => ['type' => 'int', 'required' => false, 'default' => 0, 'description' => '1 = nur Seiten ohne Ergebnis der Genauen Prüfung oder seitdem geändert'],
            'clang' => $clang(true),
        ], 'bitv/status');
        $get('bitv/export', 'bitv/export', 'export', 'Sicherung der Bewertungen, des Verlaufs, der Medienbewertungen, der Erklärung und der Einstellungen als JSON (für DEV → LIVE oder als Backup), je Sprache', ['clang' => $clang()]);
        RouteCollection::registerRoute(
            'bitv/import',
            new Route('bitv/import', ['_controller' => self::class . '::import', 'query' => [
                'clang' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Zielsprache: ID oder Kürzel; leer = Sprache der Sicherung (clang_code), sonst Hauptsprache'],
                'config' => ['type' => 'int', 'required' => false, 'default' => 0, 'description' => '1 = Erklärung und Einstellungen mit übernehmen (Standard: nur Bewertungen, Verlauf, Medien)'],
            ]], [], [], '', [], ['POST']),
            'Sicherung übernehmen (JSON im Request-Body, Format von bitv/export). Ersetzt die vorhandenen Bewertungen, den Verlauf und die Medienbewertungen.',
            null,
            new BearerAuth(),
            ['bitv'],
        );
        RouteCollection::registerRoute(
            'bitv/browser',
            new Route('bitv/browser', ['_controller' => self::class . '::browserImport', 'query' => [
                'clang' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Sprache der Seite: ID oder Kürzel; leer = Sprache der Seite laut Seitenliste'],
            ]], [], [], '', [], ['POST']),
            'Ergebnisse der Genauen Prüfung von außen übergeben (JSON: url, source = axe oder sa11y, items mit test, type, message, selector, snippet). Optional, für externe Prüfer.',
            null,
            new BearerAuth(),
            ['bitv'],
        );
        RouteCollection::registerRoute(
            'bitv/scan',
            new Route('bitv/scan', ['_controller' => self::class . '::scan', 'query' => [
                'clang' => ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Sprache des Prüflaufs: ID oder Kürzel; leer = Hauptsprache'],
            ]], [], [], '', [], ['POST']),
            'Automatischen Prüflauf für eine Sprache starten (bis zu 100 Sekunden; größere Läufe übernimmt der Cronjob)',
            null,
            new BearerAuth(),
            ['bitv'],
        );
    }

    // ------------------------------------------------------------------ Handler

    private static function json(array $data, int $status = 200): JsonResponse
    {
        $r = new JsonResponse($data, $status, [], false);
        $r->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $r->headers->set('Cache-Control', 'no-store');
        return $r;
    }

    private static function csv(string $filename, array $header, array $rows): Response
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header, ';', '"', '');
        // CSV-Injection: Zellen, die mit = + - @ (oder Tab/CR) beginnen, werden in Excel zu Formeln – mit ' entschärfen
        $safe = static fn ($v) => is_string($v) && '' !== $v && str_contains("=+-@\t\r", $v[0]) ? "'" . $v : $v;
        foreach ($rows as $r) {
            fputcsv($out, array_map($safe, $r), ';', '"', '');
        }
        rewind($out);
        $body = (string) stream_get_contents($out);
        fclose($out);
        \rex_response::setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"'); // das api-AddOn übernimmt Kopfzeilen der Response nicht
        return new Response($body, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="' . $filename . '"', 'Cache-Control' => 'no-store']);
    }

    /**
     * Löst den Parameter clang auf (ID, Kürzel, all; leer = Hauptsprache) und führt $fn im Kontext dieser Sprache aus.
     * $fn erhält die Sprache (null = alle Sprachen, nur mit $allowAll). Unbekannter Wert: HTTP 400.
     *
     * @param callable(?int):Response $fn
     */
    private static function inClang(callable $fn, bool $allowAll = false): Response
    {
        $raw = trim((string) rex_get('clang', 'string', ''));
        $all = false;
        $c = null;
        if ('' === $raw) {
            $c = BitvService::mainClang();
        } elseif ('all' === strtolower($raw)) {
            $all = true;
            $c = BitvService::mainClang();
        } elseif (ctype_digit($raw)) {
            $c = rex_clang::exists((int) $raw) ? (int) $raw : null;
        } else {
            foreach (rex_clang::getAll() as $cl) {
                if (strtolower((string) $cl->getCode()) === strtolower($raw)) {
                    $c = (int) $cl->getId();
                    break;
                }
            }
        }
        if (null === $c || ($all && !$allowAll)) {
            $allowed = [];
            foreach (rex_clang::getAll() as $cl) {
                $allowed[] = ['id' => (int) $cl->getId(), 'code' => (string) $cl->getCode()];
            }
            return self::json(['error' => $all ? 'clang=all ist bei dieser Route nicht möglich' : 'invalid clang (ID oder Kürzel der Sprache)', 'allowed' => $allowAll ? array_merge(['all'], array_column($allowed, 'code')) : array_column($allowed, 'code'), 'languages' => $allowed], 400);
        }
        return BitvService::withClang($c, static fn (): Response => $fn($all ? null : $c));
    }

    /** Sprachangabe für meta: nur bei mehrsprachigen Websites und ausdrücklich gesetztem Parameter (einsprachige Antworten bleiben unverändert). */
    private static function langMeta(?int $clang): array
    {
        if (!BitvService::isMultilingual() || '' === trim((string) rex_get('clang', 'string', ''))) {
            return [];
        }
        return ['clang' => null === $clang ? 'all' : (string) rex_clang::get($clang)?->getCode()];
    }

    /** @return array<string,mixed> */
    private static function summary(int $clang): array
    {
        $d = BitvReport::data($clang);
        $principles = [];
        foreach (BitvService::principles() as $key => $label) {
            $principles[] = ['key' => $key, 'label' => $label] + BitvService::progress($key);
        }
        $scan = $d['scan'];
        $languages = [];
        if (BitvService::isMultilingual()) {
            foreach (rex_clang::getAll() as $cl) {
                $languages[] = ['id' => (int) $cl->getId(), 'code' => (string) $cl->getCode(), 'name' => (string) $cl->getName()];
            }
        }
        return [
            'generated_at' => date('c'),
            'addon_version' => rex_addon::get('bitv_test')->getVersion(),
            'site' => rex::getServerName(),
            'profile' => BitvSettings::get('profile'),
            'levels' => BitvSettings::list('levels'),
            'overall' => $d['overall'],
            'principles' => $principles,
            'open_points' => count($d['open']),
            'scan' => $scan ? [
                'id' => (int) $scan['id'],
                'started_at' => $scan['started_at'],
                'finished_at' => $scan['finished_at'],
                'trigger' => $scan['trigger_by'],
                'urls_total' => (int) $scan['urls_total'],
                'urls_done' => (int) $scan['urls_done'],
                'findings' => $d['severity'] + ['new' => (int) $scan['findings_new']],
                'note' => $scan['note'],
            ] : null,
            'browser' => BitvBrowser::summary($clang),
            'limits' => 'Der Erfüllungsgrad bildet nur die erfassten Prüfschritte ab. Automatische Prüfungen erkennen Teilaspekte und ersetzen die manuelle Prüfung nicht. Keine Aussage zur Konformität mit BITV 2.0, WCAG oder EN 301 549.',
        ] + ($languages ? ['clang' => ['id' => $clang, 'code' => (string) rex_clang::get($clang)?->getCode()], 'languages' => $languages] : []);
    }

    public static function status(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::json(self::summary((int) $c)));
    }

    public static function report(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::reportFor((int) $c));
    }

    private static function reportFor(int $c): Response
    {
        $format = rex_get('format', 'string', 'json');
        if ('html' === $format) {
            // Das AddOn api übernimmt aus der Symfony-Response nur Status, Content-Type und Inhalt; Sicherheitskopfzeilen deshalb über rex_response setzen
            \rex_response::setHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
            \rex_response::setHeader('X-Content-Type-Options', 'nosniff');
            \rex_response::setHeader('Cache-Control', 'no-store');
            return new Response(BitvReport::html(true, null, $c), 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:", 'X-Content-Type-Options' => 'nosniff']);
        }
        $d = BitvReport::data($c);
        $rules = array_map(static fn (array $r): array => [
            'rule' => $r['rule'], 'title' => BitvScanner::RULES[$r['rule']][0] ?? $r['rule'], 'fix' => BitvScanner::RULES[$r['rule']][1] ?? '',
            'severity' => $r['severity'], 'step' => $r['step_number'], 'findings' => (int) $r['n'], 'pages' => (int) $r['pages'],
        ], $d['rules']);
        $open = array_map(static fn (array $o): array => ['number' => $o['number'], 'title' => $o['title'], 'rating' => $o['rating'], 'source' => $o['source'], 'notes' => $o['notes']], $d['open']);
        return self::json(self::summary($c) + ['rules' => $rules, 'open' => $open, 'scope' => BitvReport::config()]);
    }

    public static function steps(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::stepsFor((int) $c));
    }

    private static function stepsFor(int $c): Response
    {
        $results = BitvService::results();
        $users = [];
        foreach (rex_sql::factory()->getArray('SELECT id, login FROM ' . rex::getTable('user')) as $u) {
            $users[(int) $u['id']] = (string) $u['login'];
        }
        $rows = [];
        foreach (BitvService::steps() as $s) {
            $r = $results[(int) $s['id']] ?? null;
            $rows[] = [
                'number' => $s['bitv_number'], 'wcag' => $s['wcag_reference'], 'level' => $s['wcag_level'], 'principle' => $s['principle'], 'title' => $s['title'],
                'checked' => null !== $r, 'rating' => $r['rating'] ?? null, 'rating_label' => $r ? BitvService::RATINGS[$r['rating']][0] : null,
                'score' => $r ? BitvService::RATINGS[$r['rating']][1] : null, 'source' => $r['source'] ?? null, 'notes' => $r['notes'] ?? null,
                'reviewer' => $r ? ($users[(int) $r['reviewer_id']] ?? null) : null, 'review_date' => $r['review_date'] ?? null,
            ];
        }
        if ('csv' === rex_get('format', 'string', 'json')) {
            return self::csv('bitv-pruefschritte-' . date('Y-m-d') . '.csv', ['Nr.', 'WCAG', 'Stufe', 'Prinzip', 'Prüfschritt', 'geprüft', 'Bewertung', 'Punkte', 'Quelle', 'Notiz'],
                array_map(static fn (array $r): array => [$r['number'], $r['wcag'], $r['level'], $r['principle'], $r['title'], $r['checked'] ? 'ja' : 'nein', $r['rating_label'], $r['score'], $r['source'], $r['notes']], $rows));
        }
        return self::json(['data' => $rows, 'meta' => ['total' => count($rows)]]);
    }

    public static function events(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::eventsFor($c), true);
    }

    private static function eventsFor(?int $c): Response
    {
        $f = ['type' => rex_get('type', 'string', ''), 'article' => rex_get('article', 'int', 0), 'from' => rex_get('from', 'string', ''), 'to' => rex_get('to', 'string', ''), 'q' => rex_get('q', 'string', '')];
        $f['after_id'] = rex_get('after_id', 'int', 0); // nur Ereignisse mit größerer ID (Abfrage in Abständen)
        // Ungültige Filter nicht still ignorieren (sonst käme „alles“ zurück)
        if ('' !== $f['type'] && !isset(BitvEvents::TYPES[$f['type']])) {
            return self::json(['error' => 'invalid type', 'allowed' => array_keys(BitvEvents::TYPES)], 400);
        }
        foreach (['from', 'to'] as $k) {
            if ('' !== $f[$k] && (!preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $f[$k]) || false === strtotime((string) $f[$k]))) {
                return self::json(['error' => 'invalid ' . $k . ' (YYYY-MM-DD)'], 400);
            }
        }
        $format = rex_get('format', 'string', 'json');
        $per = 'csv' === $format ? 5000 : max(1, min(500, rex_get('per_page', 'int', 100)));
        $page = max(1, min(100000, rex_get('page', 'int', 1)));
        $cl = $c ?? 0; // 0 = alle Sprachen
        $total = BitvEvents::count($f, $cl);
        $rows = BitvEvents::list($f, $per, ($page - 1) * $per, $cl);
        $names = [];
        $out = [];
        foreach ($rows as $r) {
            $aid = (int) $r['article_id'];
            if ($aid && !isset($names[$aid])) {
                $names[$aid] = (string) (\rex_article::get($aid)?->getName() ?? '');
            }
            $out[] = [
                'id' => (int) $r['id'],
                'occurred_at' => date('c', (int) strtotime((string) $r['occurred_at'])),
                'type' => $r['type'],
                'type_label' => BitvEvents::TYPES[$r['type']] ?? $r['type'],
                'article_id' => $aid ?: null,
                'article_name' => $aid ? ('' !== $names[$aid] ? $names[$aid] : (string) ($r['data']['article_name'] ?? '')) : null,
                'url' => '' !== (string) $r['url'] ? (string) $r['url'] : null,
                'scan_id' => $r['scan_id'] ? (int) $r['scan_id'] : null,
                'user' => '' !== (string) $r['user_login'] ? (string) $r['user_login'] : null,
                'data' => $r['data'],
            ];
            if (null === $c && BitvService::isMultilingual()) { // clang=all: Sprache je Eintrag (Altbestand ohne Sprache = Hauptsprache)
                $ec = null !== ($r['clang_id'] ?? null) ? (int) $r['clang_id'] : BitvService::mainClang();
                $out[count($out) - 1]['clang'] = $ec;
                $out[count($out) - 1]['clang_code'] = (string) rex_clang::get($ec)?->getCode();
            }
        }
        if ('csv' === $format) {
            $withLang = null === $c && BitvService::isMultilingual();
            return self::csv('bitv-chronik-' . date('Y-m-d') . '.csv', array_merge(['Zeit', 'Art', 'Artikel-ID', 'Artikel', 'Adresse', 'Benutzer', 'Angaben'], $withLang ? ['Sprache'] : []),
                array_map(static fn (array $r): array => array_merge([$r['occurred_at'], $r['type_label'], $r['article_id'], $r['article_name'], $r['url'], $r['user'], $r['data'] ? json_encode($r['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''], $withLang ? [$r['clang_code'] ?? ''] : []), $out));
        }
        return self::json(['data' => $out, 'meta' => ['total' => $total, 'page' => $page, 'per_page' => $per] + self::langMeta($c)]);
    }

    public static function periodReport(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::periodReportFor((int) $c));
    }

    private static function periodReportFor(int $c): Response
    {
        foreach (['period' => ['week', 'month'], 'which' => ['last', 'this'], 'mode' => ['customer', 'internal'], 'format' => ['json', 'html']] as $name => $allowed) {
            if ('' !== rex_get($name, 'string', '') && !in_array(rex_get($name, 'string', ''), $allowed, true)) {
                return self::json(['error' => 'invalid ' . $name, 'allowed' => $allowed], 400);
            }
        }
        $kind = 'month' === rex_get('period', 'string', 'week') ? 'month' : 'week';
        $which = 'this' === rex_get('which', 'string', 'last') ? 'this' : 'last';
        $mode = 'internal' === rex_get('mode', 'string', 'customer') ? 'internal' : 'customer';
        $d = BitvPeriodReport::data(BitvPeriodReport::range($kind, $which), $c);
        if ('html' === rex_get('format', 'string', 'json')) {
            \rex_response::setHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
            \rex_response::setHeader('X-Content-Type-Options', 'nosniff');
            return new Response(BitvPeriodReport::html($d, $mode), 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        $r = $d['range'];
        $d['range'] = ['kind' => $r['kind'], 'label' => $r['label'], 'from' => date('c', $r['from']), 'to' => date('c', $r['to'])];
        foreach ($d['pages'] as &$p) {
            $p['changed_at'] = date('c', $p['ts']);
            unset($p['ts']);
        }
        unset($p);
        foreach ($d['ratings'] as &$x) {
            $x['at'] = date('c', $x['ts']);
            unset($x['ts']);
        }
        unset($x);
        if ('customer' === $mode) { // Kundenfassung: keine Benutzernamen und keine internen Angaben
            unset($d['users'], $d['pages']); // Seitennamen und Zeiten stehen auch in der Kunden-HTML nicht
            foreach ($d['ratings'] as &$xx) {
                unset($xx['user']);
            }
            unset($xx);
        }
        return self::json(['data' => $d, 'meta' => ['mode' => $mode] + self::langMeta($c)]);
    }

    public static function eventsWeekly(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::eventsWeeklyFor((int) $c));
    }

    private static function eventsWeeklyFor(int $c): Response
    {
        $weeks = max(2, min(52, rex_get('weeks', 'int', 12)));
        $w = BitvEvents::weekly($weeks, $c);
        $starts = BitvEvents::weekStarts($weeks);
        $rows = [];
        foreach ($w['labels'] as $i => $label) {
            $start = $starts[$i];
            $rows[] = [
                'week' => $label, 'start' => date('Y-m-d', $start), 'end' => date('Y-m-d', (int) strtotime('+6 days', $start)),
                'quota' => $w['quota'][$i], 'errors' => $w['errors'][$i], 'warnings' => $w['warnings'][$i],
                'events' => array_map(static fn (array $v): int => (int) $v[$i], $w['activity']),
            ];
        }
        return self::json(['data' => $rows, 'meta' => ['weeks' => $weeks] + self::langMeta($c)]);
    }

    public static function findings(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::findingsFor($c), true);
    }

    private static function findingsFor(?int $c): Response
    {
        $langs = null === $c ? array_map('intval', rex_clang::getAllIds()) : [$c];
        $sev = rex_get('severity', 'string', '');
        if ('' !== $sev && !in_array($sev, ['error', 'warning', 'info'], true)) {
            return self::json(['error' => 'invalid severity', 'allowed' => ['error', 'warning', 'info']], 400);
        }
        if (1 !== preg_match('~^[0-9A-Za-z.]*$~', rex_get('step', 'string', ''))) {
            return self::json(['error' => 'invalid step (z. B. 9.1.1.1b)'], 400);
        }
        if ('browser' === rex_get('source', 'string', '')) {
            $rows = [];
            foreach ($langs as $l) {
                foreach (BitvBrowser::findingRows(rex_get('severity', 'string', ''), rex_get('step', 'string', ''), 2000, $l) as $r) {
                    unset($r['test']); // nur intern (Abgleich mit der Schnellprüfung)
                    if (null === $c && BitvService::isMultilingual()) {
                        $r['clang'] = $r['clang'] ?? $l;
                        $r['clang_code'] = (string) rex_clang::get((int) $r['clang'])?->getCode();
                    } else {
                        unset($r['clang']); // Antwort wie bisher (die Sprache steht im Parameter)
                    }
                    $rows[] = $r;
                }
            }
            $rows = array_slice($rows, 0, 2000);
            $url = rex_get('url', 'string', '');
            if ('' !== $url) {
                $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['url'] === $url));
            }
            if ('csv' === rex_get('format', 'string', 'json')) {
                return self::csv('bitv-browser-befunde-' . date('Y-m-d') . '.csv', ['Schweregrad', 'Befund', 'Prüfschritt', 'URL', 'Selektor', 'Meldung'],
                    array_map(static fn (array $r): array => [$r['severity'], $r['title'], $r['step'], $r['url'], $r['selector'], $r['message']], $rows));
            }
            return self::json(['data' => $rows, 'meta' => ['total' => count($rows), 'source' => 'browser'] + self::langMeta($c)]);
        }
        $scans = []; // clang_id => Scan-ID des letzten Gesamtlaufs
        foreach ($langs as $l) {
            if (null !== ($sid = BitvService::lastScanId($l))) {
                $scans[$l] = $sid;
            }
        }
        if (!$scans) {
            return self::json(['data' => [], 'meta' => ['total' => 0, 'page' => 1, 'per_page' => 0, 'scan_id' => null] + self::langMeta($c)]);
        }
        $scan = null === $c ? null : reset($scans);
        $where = 'scan_id IN (' . implode(',', array_map('intval', $scans)) . ') AND recurring_of IS NULL';
        $params = [];
        foreach (['severity' => 'severity', 'step' => 'step_number', 'url' => 'url'] as $q => $col) {
            $v = rex_get($q, 'string', '');
            if ('' !== $v) {
                $where .= ' AND ' . $col . ' = :' . $q;
                $params[$q] = $v;
            }
        }
        $format = rex_get('format', 'string', 'json');
        $per = 'csv' === $format ? 5000 : max(1, min(500, rex_get('per_page', 'int', 100)));
        $page = max(1, min(100000, rex_get('page', 'int', 1)));
        $total = (int) (rex_sql::factory()->getArray('SELECT COUNT(*) c FROM ' . rex::getTable('bitv_test_findings') . ' WHERE ' . $where, $params)[0]['c'] ?? 0);
        $rows = rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_findings') . ' WHERE ' . $where . ' ORDER BY (severity = \'error\') DESC, (severity = \'warning\') DESC, url, id LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
        $scanLang = array_flip($scans);
        $data = array_map(static fn (array $f): array => (null === $c && BitvService::isMultilingual() ? ['clang' => (int) ($scanLang[(int) $f['scan_id']] ?? BitvService::mainClang()), 'clang_code' => (string) rex_clang::get((int) ($scanLang[(int) $f['scan_id']] ?? BitvService::mainClang()))?->getCode()] : []) + [
            'severity' => $f['severity'], 'rule' => $f['rule'], 'title' => BitvScanner::RULES[$f['rule']][0] ?? $f['rule'], 'step' => $f['step_number'],
            'url' => $f['url'], 'article_id' => $f['article_id'] ? (int) $f['article_id'] : null, 'selector' => $f['selector'], 'snippet' => $f['snippet'],
            'message' => $f['message'], 'new' => (bool) $f['is_new'],
        ], $rows);
        if ('csv' === $format) {
            $withLang = null === $c && BitvService::isMultilingual();
            return self::csv('bitv-befunde-' . date('Y-m-d') . '.csv', array_merge(['Schweregrad', 'Regel', 'Prüfschritt', 'URL', 'Selektor', 'Befund', 'neu'], $withLang ? ['Sprache'] : []),
                array_map(static fn (array $f): array => array_merge([$f['severity'], $f['rule'], $f['step'], $f['url'], $f['selector'], $f['message'], $f['new'] ? 'ja' : ''], $withLang ? [$f['clang_code'] ?? ''] : []), $data));
        }
        $meta = ['total' => $total, 'page' => $page, 'per_page' => $per, 'scan_id' => null === $c ? null : (int) $scan];
        if (null === $c) {
            $meta['scan_ids'] = array_combine(array_map(static fn (int $l): string => (string) rex_clang::get($l)?->getCode(), array_keys($scans)), array_values($scans));
        }
        return self::json(['data' => $data, 'meta' => $meta + self::langMeta($c)]);
    }

    public static function scan(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::scanFor((int) $c));
    }

    private static function scanFor(int $c): Response
    {
        $id = BitvScanner::run('api', 100, $c);
        $row = rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('bitv_test_scans') . ' WHERE id = :i', ['i' => $id])[0] ?? [];
        return self::json(['scan_id' => $id, 'status' => $row['status'] ?? null, 'urls_done' => (int) ($row['urls_done'] ?? 0), 'urls_total' => (int) ($row['urls_total'] ?? 0), 'findings' => (int) ($row['findings_total'] ?? 0), 'note' => $row['note'] ?? null], 202);
    }

    public static function export(array $Parameter): Response
    {
        return self::inClang(static function (?int $c): Response {
            $r = self::json(BitvExport::export($c));
            $suffix = BitvService::isMultilingual() ? '-' . strtolower((string) rex_clang::get((int) $c)?->getCode()) : '';
            $r->headers->set('Content-Disposition', 'attachment; filename="bitv-sicherung-' . date('Y-m-d') . $suffix . '.json"');
            return $r;
        });
    }

    public static function import(array $Parameter): Response
    {
        // Ausdrücklicher Parameter clang gilt als Zielsprache; ohne ihn entscheidet BitvExport::import (clang_code der Datei, sonst Hauptsprache)
        if ('' === trim((string) rex_get('clang', 'string', ''))) {
            return self::importFor(null);
        }
        return self::inClang(static fn (?int $c): Response => self::importFor((int) $c));
    }

    private static function importFor(?int $c): Response
    {
        $body = (string) file_get_contents('php://input', false, null, 0, BitvExport::MAX_BYTES + 1);
        if (strlen($body) > BitvExport::MAX_BYTES) {
            return self::json(['error' => 'Die Sicherung ist größer als 5 MB.'], 413);
        }
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $n = BitvExport::import(is_array($data) ? $data : [], 1 === rex_get('config', 'int', 0), $c);
        } catch (\JsonException) {
            return self::json(['error' => 'Die Datei ist kein gültiges JSON.'], 400);
        } catch (\InvalidArgumentException $e) {
            return self::json(['error' => $e->getMessage()], 400); // Meldung der Sicherung (z. B. unbekanntes Format, keine Bewertungen)
        } catch (Throwable $e) {
            rex_logger::logException($e);
            return self::json(['error' => 'Die Sicherung konnte nicht übernommen werden (Näheres im Systemlog).'], 500);
        }
        return self::json(['imported' => $n]);
    }

    /** Seitenliste für externe Prüfer: dieselben Seiten wie die eigene Prüfung, mit Stand der Genauen Prüfung. */
    public static function urls(array $Parameter): Response
    {
        return self::inClang(static fn (?int $c): Response => self::urlsFor($c), true);
    }

    private static function urlsFor(?int $c): Response
    {
        $onlyChanged = 1 === rex_get('only_changed', 'int', 0);
        $checked = [];
        foreach (rex_sql::factory()->getArray('SELECT url, MAX(checked_at) t FROM ' . rex::getTable('bitv_test_browser') . ' GROUP BY url') as $r) {
            $checked[(string) $r['url']] = (int) strtotime((string) $r['t']);
        }
        $rows = [];
        foreach (BitvScanner::collectUrls($c) as $u) {
            $ts = $checked[$u['url']] ?? 0;
            $changed = $u['article_id'] ? BitvService::articleChanged((int) $u['article_id'], isset($u['clang']) ? (int) $u['clang'] : null) : 0;
            $stale = 0 === $ts || ($changed > 0 && $changed > $ts); // nie im Browser geprüft oder seitdem geändert (Fragezeichen)
            if ($onlyChanged && !$stale) {
                continue;
            }
            $rows[] = [
                'url' => $u['url'], 'article_id' => $u['article_id'] ?: null, 'clang' => $u['clang'] ?? null, 'type' => $u['type'],
                'browser_checked_at' => $ts ? date('c', $ts) : null,
                'changed_at' => $changed ? date('c', $changed) : null,
                'needs_check' => $stale,
            ];
        }
        return self::json(['data' => $rows, 'meta' => ['total' => count($rows), 'only_changed' => $onlyChanged] + self::langMeta($c)]);
    }

    /** Ergebnisse der Genauen Prüfung von einem externen Prüfer annehmen (gleiche Prüfungen wie beim Sammelskript im Browser). */
    public static function browserImport(array $Parameter): Response
    {
        $given = '' !== trim((string) rex_get('clang', 'string', ''));
        return self::inClang(static fn (?int $c): Response => self::browserImportFor($given ? $c : null));
    }

    private static function browserImportFor(?int $clang): Response
    {
        $body = (string) file_get_contents('php://input', false, null, 0, 1048577);
        if (strlen($body) > 1048576) {
            return self::json(['error' => 'Die Anfrage ist größer als 1 MB.'], 413);
        }
        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['url']) || !is_array($data['items'] ?? null)) {
            return self::json(['error' => 'Erwartet wird JSON mit url, source (axe oder sa11y) und items.'], 400);
        }
        $source = 'axe' === ($data['source'] ?? 'sa11y') ? 'axe' : 'sa11y';
        [$error, $items] = BitvBrowser::validate((string) $data['url'], $data['items'], $source);
        if (null !== $error) {
            return self::json(['error' => 'scheme' === $error ? 'Nur http- und https-Adressen sind erlaubt.' : 'Die Adresse gehört nicht zu dieser Website.'], 400);
        }
        // nur Seiten der eigenen Seitenliste (Artikel und URL-Adressen), keine beliebigen Pfade
        $known = [];
        foreach (BitvScanner::collectUrls($clang) as $u) {
            $known[$u['url']] ??= isset($u['clang']) ? (int) $u['clang'] : null;
        }
        if (!array_key_exists((string) $data['url'], $known)) {
            return self::json(['error' => 'Die Adresse gehört nicht zur Seitenliste dieser Website (GET /api/bitv/urls).'], 400);
        }
        $stored = BitvBrowser::store((string) $data['url'], $items, $source, $clang ?? $known[(string) $data['url']] ?? null);
        return self::json(['ok' => true, 'url' => (string) $data['url'], 'source' => $source, 'stored' => $stored]);
    }
}
