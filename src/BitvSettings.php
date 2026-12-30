<?php

/** Einstellungen des BITV-Tests (rex_config, Namespace „bitv_test“) mit Standardwerten. */
namespace FriendsOfRedaxo\BitvTest;

use Redaxo\Core\Config;
use Redaxo\Core\Core;
use Redaxo\Core\Language\Language;

final class BitvSettings
{
    public const NS = 'bitv_test';

    /**
     * Prüfprofil => [Beschriftung, schließt Kriterien aus, die erst mit WCAG 2.2 neu sind, Umfang]
     * Umfang: wcag = nur WCAG-Kriterien (Kapitel 9), en = zusätzlich EN-Kapitel 5–7, 11, 12 ohne die BITV-Pflichtangaben B.1–B.4, all = alles (BITV 2.0).
     */
    public const PROFILES = [
        'wcag22' => ['WCAG 2.2 (alle Kriterien)', false, 'wcag'],
        'wcag21' => ['WCAG 2.1', true, 'wcag'],
        'en301549' => ['EN 301 549 (Web, auf Basis WCAG 2.1)', true, 'en'],
        'bitv20' => ['BITV 2.0 (Web, auf Basis WCAG 2.1)', true, 'all'],
    ];

    /** Kriterien, die erst mit WCAG 2.2 hinzugekommen sind. */
    public const WCAG22_ONLY = ['2.4.11', '2.5.7', '2.5.8', '3.2.6', '3.3.7', '3.3.8', '2.4.12', '3.3.9'];

    public const CONTENT = [
        'html' => 'HTML-Seiten (REDAXO-Artikel)',
        'yform' => 'Detailseiten aus YForm / URL-AddOn',
        'forms' => 'Formulare',
        'images' => 'Bilder',
        'svg' => 'SVG-Grafiken',
        'video' => 'Videos und Audio',
        'pdf' => 'PDF-Dokumente (nur auflisten, manuell prüfen)',
        'external' => 'Externe Links (nur auflisten)',
    ];

    public const INTERVALS = [
        'daily' => 'täglich um 3 Uhr',
        'weekly' => 'wöchentlich, montags um 3 Uhr',
        'monthly' => 'monatlich, am 1. um 3 Uhr',
    ];

    private const DEFAULTS = [
        'profile' => 'wcag22',
        'levels' => '|A|AA|',
        'content' => '|html|yform|forms|images|svg|video|pdf|',
        'exclude_cats' => '',
        'exclude_articles' => '',
        'exclude_urls' => '',
        'exclude_selectors' => '.rex-minibar,.sa11y-ignore',
        'max_urls' => 100,
        'timeout' => 15,
        'ssl_verify' => 1,
        'scan_on_save' => 0,
        'browser_collect' => 1,
        'axe_collect' => 1,
        'collect_passive' => 0,
        'scan_offline' => 0,
        'media_alt_field' => '',
        'keep_scans' => 10,
        'collapse_recurring' => 1,
        'generic_links' => '',
        'cron_interval' => 'weekly',
        'cron_emails' => '',
        'cron_only_new' => 0,
        'cron_clangs' => '',
        'cron_active' => 0,
        'cron_since' => 0,
        'events_purge_months' => 12,
        'events_purge_cron' => 0,
        'period_mail_weekly' => 0,
        'period_mail_monthly' => 0,
        'period_mail_mode' => 'customer',
        'period_mail_emails' => '',
    ];

    /** @return array<string,mixed> Standardwerte aller Einstellungen */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /** @return mixed */
    public static function get(string $key)
    {
        return Config::get(self::NS, $key, self::DEFAULTS[$key] ?? null);
    }

    /** Mehrfachauswahl (gespeichert als |a|b|) als Liste. @return list<string> */
    public static function list(string $key): array
    {
        return array_values(array_filter(explode('|', (string) self::get($key)), static fn (string $v): bool => '' !== $v));
    }

    /** @param list<string>|string $value */
    public static function set(string $key, $value): void
    {
        if (is_array($value)) {
            $value = $value ? '|' . implode('|', $value) . '|' : '';
        }
        Config::set(self::NS, $key, $value);
        BitvService::flushCache(); // Profil und Stufen bestimmen, welche Schritte zählen
    }

    /**
     * Sprache, für die sprachbezogene Einstellungen gelten, wenn keine angegeben ist: im Frontend die Frontend-Sprache,
     * sonst der Sprachkontext des Prüfstands (BitvService::clang()).
     */
    public static function currentClang(): int
    {
        return Core::isFrontend() ? (int) Language::getCurrentId() : BitvService::clang();
    }

    /**
     * Schlüssel einer sprachbezogenen Einstellung: die Hauptsprache behält den Schlüssel unverändert, weitere Sprachen
     * bekommen das Suffix „_<clang>“ (zum Beispiel media_alt_field_2).
     */
    public static function langKey(string $key, ?int $clang = null): string
    {
        $c = $clang ?? self::currentClang();
        return $c === BitvService::mainClang() ? $key : $key . '_' . $c;
    }

    /**
     * Sprachbezogener Wert. Die Hauptsprache liefert wie get() (mit Standardwert), weitere Sprachen nur ihren eigenen
     * Wert (ohne Standard, keine Vererbung von der Hauptsprache: $default, meist leer).
     *
     * @return mixed
     */
    public static function getLang(string $key, ?int $clang = null, $default = '')
    {
        $c = $clang ?? self::currentClang();
        return $c === BitvService::mainClang() ? self::get($key) : Config::get(self::NS, self::langKey($key, $c), $default);
    }

    /** Speichert einen sprachbezogenen Wert (Hauptsprache: der Schlüssel selbst). @param list<string>|string $value */
    public static function setLang(string $key, $value, ?int $clang = null): void
    {
        $c = $clang ?? self::currentClang();
        if ($c === BitvService::mainClang()) {
            self::set($key, $value);
            return;
        }
        if (is_array($value)) {
            $value = $value ? '|' . implode('|', $value) . '|' : '';
        }
        Config::set(self::NS, self::langKey($key, $c), $value);
    }

    /** Sprachen, die Cronjob und Bericht prüfen (Einstellung cron_clangs; leer = alle vorhandenen Sprachen). @return list<int> */
    public static function cronClangs(): array
    {
        $all = array_map('intval', Language::getAllIds());
        $sel = array_values(array_intersect($all, array_map('intval', self::list('cron_clangs'))));
        return $sel ?: $all;
    }

    /** Zeilen oder Kommata als Liste. @return list<string> */
    public static function lines(string $key): array
    {
        return array_values(array_filter(array_map('trim', preg_split('~[\r\n,]+~', (string) self::get($key)) ?: []), static fn (string $v): bool => '' !== $v));
    }

    /** @return list<string> E-Mail-Adressen (geprüft) */
    public static function emails(): array
    {
        return array_values(array_filter(self::lines('cron_emails'), static fn (string $m): bool => false !== filter_var($m, FILTER_VALIDATE_EMAIL)));
    }

    /** Gilt ein Katalogschritt unter dem gewählten Profil und den gewählten Stufen? */
    public static function stepActive(array $step): bool
    {
        if (!in_array($step['wcag_level'], self::list('levels'), true)) {
            return false;
        }
        $profile = self::PROFILES[(string) self::get('profile')] ?? self::PROFILES['wcag22'];
        $number = (string) ($step['bitv_number'] ?? '');
        $scope = $profile[2] ?? 'all';
        if ('wcag' === $scope && !str_starts_with($number, '9.')) {
            return false; // WCAG-Profile kennen nur die WCAG-Kriterien, keine EN-Kapitel und keine Pflichtangaben
        }
        if ('en' === $scope && str_starts_with($number, 'B.')) {
            return false; // die Pflichtangaben B.1–B.4 gehören zur BITV 2.0, nicht zur EN 301 549
        }
        if ('wcag22' === (string) self::get('profile') && '4.1.1' === ($step['wcag_reference'] ?? '')) {
            return false; // 4.1.1 (Parsing) entfällt in WCAG 2.2
        }
        return !($profile[1] && in_array($step['wcag_reference'], self::WCAG22_ONLY, true));
    }

    /** Empfänger der Wochen- und Monatsberichte: eigene Liste, sonst die Empfänger des Prüfberichts. @return list<string> */
    public static function periodEmails(): array
    {
        $own = array_values(array_filter(self::lines('period_mail_emails'), static fn (string $m): bool => false !== filter_var($m, FILTER_VALIDATE_EMAIL)));
        return $own ?: self::emails();
    }
}
