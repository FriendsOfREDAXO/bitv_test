<?php

/**
 * Erklärung zur Barrierefreiheit (Aufbau nach dem Muster des Durchführungsbeschlusses (EU) 2018/1523:
 * Stand der Vereinbarkeit, nicht barrierefreie Inhalte, Erstellung, Rückmeldung und Kontakt, Durchsetzungsverfahren).
 *
 * Die Erklärung ist eine Vorlage. Das AddOn behauptet keine rechtliche Konformität; Inhalt und Veröffentlichung
 * verantwortet die Stelle, die die Website betreibt.
 */
namespace FriendsOfRedaxo\BitvTest;

use rex;
use rex_config;
use rex_yrewrite;

final class BitvDeclaration
{
    public const STATUS = [
        'partial' => ['teilweise vereinbar', 'ist mit den Anforderungen der BITV 2.0 teilweise vereinbar'],
        'full' => ['vollständig vereinbar', 'ist mit den Anforderungen der BITV 2.0 vollständig vereinbar'],
        'none' => ['nicht vereinbar', 'ist mit den Anforderungen der BITV 2.0 nicht vereinbar'],
    ];

    /** Vorlagen: öffentliche Stellen (BITV 2.0, EU-Muster) oder private Anbieter (Barrierefreiheitsstärkungsgesetz). */
    public const TEMPLATES = [
        'bitv' => 'Öffentliche Stelle (BITV 2.0, EU-Muster)',
        'bfsg' => 'Privates Unternehmen (BFSG)',
    ];

    public const STATUS_BFSG = [
        'partial' => ['teilweise vereinbar', 'erfüllt die Anforderungen des Barrierefreiheitsstärkungsgesetzes (BFSG) teilweise'],
        'full' => ['vollständig vereinbar', 'erfüllt die Anforderungen des Barrierefreiheitsstärkungsgesetzes (BFSG)'],
        'none' => ['nicht vereinbar', 'erfüllt die Anforderungen des Barrierefreiheitsstärkungsgesetzes (BFSG) derzeit nicht'],
    ];

    public const METHODS = [
        'self' => 'eine Selbstbewertung (automatische und manuelle Prüfung)',
        'external' => 'eine Prüfung durch eine externe Stelle',
        'both' => 'eine Selbstbewertung und eine Prüfung durch eine externe Stelle',
    ];

    private const ARBITRATION_BFSG_DEFAULT = "Wenn Sie der Ansicht sind, dass wir die Anforderungen an die Barrierefreiheit nicht erfüllen, und Sie auf Ihre Rückmeldung keine zufriedenstellende Antwort erhalten haben, können Sie sich an die zuständige Marktüberwachungsbehörde wenden. Die Überwachung der Barrierefreiheit von Produkten und Dienstleistungen liegt bei den Ländern. [Bitte Name, Anschrift und Internetadresse der zuständigen Behörde ergänzen.]";

    private const ARBITRATION_DEFAULT = "Wenn Sie auf Ihre Rückmeldung keine zufriedenstellende Antwort erhalten haben, können Sie sich an die Schlichtungsstelle nach dem Behindertengleichstellungsgesetz (BGG) wenden: Mauerstraße 53, 10117 Berlin, E-Mail: info@schlichtungsstelle-bgg.de, Internet: www.schlichtungsstelle-bgg.de.";

    /** Nur https?://-Adressen und relative Pfade (kein javascript:, data: …, nicht „//host“ und nicht „/\host“, das Browser zu „//host“ machen); sonst leer. */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('~^(https?://[^\s"<>]+|/(?![/\\\\])[^\s"<>]*)$~i', $url) ? $url : '';
    }

    /**
     * Sprache der Erklärung, wenn keine angegeben ist: im Frontend die Frontend-Sprache, sonst der Sprachkontext des Prüfstands (BitvService::clang()).
     */
    private static function resolve(?int $clang): int
    {
        return $clang ?? BitvSettings::currentClang();
    }

    /**
     * Einstellungsschlüssel eines Felds: die Hauptsprache behält 'decl_<key>', weitere Sprachen bekommen 'decl_<key>_<clang>'.
     */
    private static function key(string $key, int $c): string
    {
        return BitvSettings::langKey('decl_' . $key, $c);
    }

    /** Hat eine weitere Sprache eigene Felder (irgendein Feld außer „veröffentlicht“ und den Auswahlfeldern mit Vorgabe)? Die Hauptsprache gilt immer als befüllt. */
    public static function hasContent(?int $clang = null): bool
    {
        $c = self::resolve($clang);
        if ($c === BitvService::mainClang()) {
            return true;
        }
        foreach (['org', 'url', 'noncontent', 'reasons', 'alternatives', 'service', 'method_note', 'created', 'checked', 'email', 'phone', 'form_url', 'response', 'arbitration'] as $k) {
            if ('' !== trim((string) rex_config::get(BitvSettings::NS, self::key($k, $c), ''))) {
                return true;
            }
        }
        return false;
    }

    /** @param int|null $clang Sprache (Standard: BitvService::clang(), im Frontend die Frontend-Sprache) */
    public static function get(string $key, ?int $clang = null): string
    {
        $c = self::resolve($clang);
        $main = $c === BitvService::mainClang();
        $bfsg = 'bfsg' === (string) rex_config::get(BitvSettings::NS, self::key('template', $c), 'bitv');
        // Vorgaben nur für die Hauptsprache; weitere Sprachen erben nichts (der Standardtext der Hauptsprache ist deutsch) und beginnen leer
        $defaults = $main ? [
            'org' => (string) rex::getServerName(),
            'status' => 'partial',
            'method' => 'self',
            'response' => 'Wir beantworten Ihre Rückmeldung in der Regel innerhalb von zwei Wochen.',
            'arbitration' => $bfsg ? self::ARBITRATION_BFSG_DEFAULT : self::ARBITRATION_DEFAULT,
            'template' => 'bitv',
            'published' => '0',
        ] : [
            'status' => 'partial',
            'method' => 'self',
            'template' => 'bitv',
            'published' => '0',
        ];
        return (string) rex_config::get(BitvSettings::NS, self::key($key, $c), $defaults[$key] ?? '');
    }

    /** Gewählte Vorlage: bitv (öffentliche Stelle) oder bfsg (privates Unternehmen). */
    public static function template(?int $clang = null): string
    {
        return isset(self::TEMPLATES[self::get('template', $clang)]) ? self::get('template', $clang) : 'bitv';
    }

    /** Überschrift der Seite je Vorlage. */
    public static function title(?int $clang = null): string
    {
        return 'bfsg' === self::template($clang) ? 'Informationen zur Barrierefreiheit' : 'Erklärung zur Barrierefreiheit';
    }

    public static function set(string $key, string $value, ?int $clang = null): void
    {
        rex_config::set(BitvSettings::NS, self::key($key, self::resolve($clang)), $value);
    }

    /**
     * Freigegeben? Weitere Sprachen zusätzlich nur mit eigenen Feldern (sonst bleibt der Platzhalter dort leer; nichts wird von der Hauptsprache übernommen).
     */
    public static function published(?int $clang = null): bool
    {
        return '1' === self::get('published', $clang) && self::hasContent($clang);
    }

    public static function siteUrl(?int $clang = null): string
    {
        $c = self::resolve($clang);
        $url = self::get('url', $c);
        if ('' !== $url) {
            return $url;
        }
        $domain = null;
        if (class_exists('rex_yrewrite')) {
            $domain = $c !== BitvService::mainClang() ? rex_yrewrite::getDomainByArticleId(\rex_article::getSiteStartArticleId(), $c) : null;
            $domain ??= rex_yrewrite::getDefaultDomain();
        }
        return $domain ? rtrim($domain->getUrl(), '/') : rtrim(rex::getServer(), '/');
    }

    /** Vorschlag für „Nicht barrierefreie Inhalte“ aus den offenen Prüfschritten. */
    public static function suggestNonAccessible(?int $clang = null): string
    {
        return BitvService::withClang(self::resolve($clang), static fn (): string => self::suggestNonAccessibleNow());
    }

    private static function suggestNonAccessibleNow(): string
    {
        $lines = [];
        $texts = [];
        foreach (\rex_sql::factory()->getArray('SELECT bitv_number, wcag_reference, declaration_text FROM ' . \rex::getTable('bitv_test_catalog')) as $c) {
            $texts[$c['bitv_number']] = $c;
        }
        foreach (BitvReport::data()['open'] as $o) {
            // Nur manuell bestätigte Mängel: automatische Bewertungen und Fehlalarme gehören nicht in eine Erklärung an Besucher
            if ('auto' === ($o['source'] ?? 'manual')) {
                continue;
            }
            // Besuchertauglicher Text je Prüfschritt (Katalogfeld declaration_text); ohne Text der Titel des Schritts
            $c = $texts[$o['number']] ?? null;
            $text = trim((string) ($c['declaration_text'] ?? ''));
            $ref = trim((string) ($c['wcag_reference'] ?? ''));
            $lines[] = ('' !== $text ? $text : $o['title']) . ('' !== $ref ? ' (WCAG ' . $ref . ')' : ' (Prüfschritt ' . $o['number'] . ')');
        }
        return implode("\n", $lines);
    }

    /** @return list<string> */
    private static function lines(string $key, int $c): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~\R~', self::get($key, $c)) ?: []), static fn (string $l): bool => '' !== $l));
    }

    private static function date(string $iso): string
    {
        $t = strtotime($iso);
        return $t ? date('d.m.Y', $t) : '';
    }

    /** Erklärung als HTML (ohne Seitenüberschrift; für Vorschau, Download und Modul) in der Sprache $clang (Standard siehe resolve()). */
    public static function html(?int $clang = null): string
    {
        $c = self::resolve($clang);
        $e = static fn (string $s): string => rex_escape($s);
        $org = '' !== self::get('org', $c) ? self::get('org', $c) : 'Die Stelle, die diese Website betreibt';
        $url = self::siteUrl($c);
        $bfsg = 'bfsg' === self::template($c);
        $status = ($bfsg ? self::STATUS_BFSG : self::STATUS)[self::get('status', $c)] ?? ($bfsg ? self::STATUS_BFSG : self::STATUS)['partial'];
        if ($bfsg) {
            $h = '<p>' . $e($org) . ' möchte, dass die Website <strong>' . $e($url) . '</strong> von möglichst allen Menschen genutzt werden kann, und setzt dafür die Anforderungen des Barrierefreiheitsstärkungsgesetzes (BFSG) um. Diese Informationen gelten für ' . $e($url) . '.</p>';
            if ('' !== self::get('service', $c)) {
                $h .= '<h2>Unser Angebot</h2><p>' . nl2br($e(self::get('service', $c))) . '</p>';
            }
        } else {
            $h = '<p>' . $e($org) . ' ist bemüht, die Website <strong>' . $e($url) . '</strong> im Einklang mit der Barrierefreie-Informationstechnik-Verordnung (BITV 2.0) und der Richtlinie (EU) 2016/2102 barrierefrei zugänglich zu machen. Diese Erklärung gilt für ' . $e($url) . '.</p>';
        }

        $h .= $bfsg ? '<h2>Stand der Barrierefreiheit</h2>' : '<h2>Stand der Vereinbarkeit mit den Anforderungen</h2>';
        $h .= '<p>Die Website ' . $e($status[1]) . '. Grundlage ist ' . ($bfsg ? 'die harmonisierte Norm EN 301 549 (Web) mit den Erfolgskriterien der WCAG.' : 'die Anforderungen der EN 301 549 (Web) und die Erfolgskriterien der WCAG.') . '</p>';

        $h .= '<h2>Nicht barrierefreie Inhalte</h2>';
        $non = self::lines('noncontent', $c);
        if ($non) {
            $h .= '<p>Folgende Inhalte sind nicht oder nur teilweise barrierefrei:</p><ul>';
            foreach ($non as $l) {
                $h .= '<li>' . $e(ltrim($l, "-•* \t")) . '</li>';
            }
            $h .= '</ul>';
            if ('' !== self::get('reasons', $c)) {
                $h .= '<p><strong>Gründe:</strong> ' . nl2br($e(self::get('reasons', $c))) . '</p>';
            }
            if ('' !== self::get('alternatives', $c)) {
                $h .= '<p><strong>Barrierefreie Alternativen:</strong> ' . nl2br($e(self::get('alternatives', $c))) . '</p>';
            }
        } else {
            $h .= '<p>Zurzeit sind uns keine nicht barrierefreien Inhalte bekannt.</p>';
        }

        $h .= '<h2>Erstellung dieser Erklärung</h2><p>';
        $created = self::date(self::get('created', $c));
        $checked = self::date(self::get('checked', $c));
        $h .= 'Diese Erklärung wurde' . ('' !== $created ? ' am ' . $e($created) : '') . ' erstellt. Die Bewertung erfolgte durch ' . $e(self::METHODS[self::get('method', $c)] ?? self::METHODS['self']) . '.';
        if ('' !== self::get('method_note', $c)) {
            $h .= ' ' . $e(self::get('method_note', $c));
        }
        if ('' !== $checked) {
            $h .= ' Die letzte Überprüfung fand am ' . $e($checked) . ' statt.';
        }
        $h .= '</p>';

        $h .= '<h2>Rückmeldung und Kontakt</h2><p>Sind Ihnen Mängel beim barrierefreien Zugang zu Inhalten oder Funktionen aufgefallen? Dann melden Sie uns diese bitte. Wir helfen Ihnen gern weiter und stellen die Informationen in einer barrierefreien Form bereit.</p>';
        $contacts = [];
        $formUrl = self::safeUrl(self::get('form_url', $c));
        if ('' !== $formUrl) {
            $contacts[] = '<li>Formular: <a href="' . $e($formUrl) . '">Barriere melden</a></li>';
        }
        if ('' !== self::get('email', $c)) {
            $contacts[] = '<li>E-Mail: <a href="mailto:' . $e(self::get('email', $c)) . '">' . $e(self::get('email', $c)) . '</a></li>';
        }
        if ('' !== self::get('phone', $c)) {
            $contacts[] = '<li>Telefon: <a href="tel:' . $e(preg_replace('~[^\d+]~', '', self::get('phone', $c)) ?? '') . '">' . $e(self::get('phone', $c)) . '</a></li>';
        }
        if ($contacts) {
            $h .= '<ul>' . implode('', $contacts) . '</ul>';
        }
        if ('' !== self::get('response', $c)) {
            $h .= '<p>' . $e(self::get('response', $c)) . '</p>';
        }

        if ('' !== self::get('arbitration', $c)) {
            $h .= ($bfsg ? '<h2>Beschwerde bei der Marktüberwachung</h2>' : '<h2>Durchsetzungsverfahren</h2>') . '<p>' . nl2br($e(self::get('arbitration', $c))) . '</p>';
        }
        return $h;
    }
}
