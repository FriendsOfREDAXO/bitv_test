<?php

/**
 * BITV-Test: Einstellungen – gemeinsamer Teil aller Unterseiten (Berechtigung, CSRF, Verarbeitung der Formulare, Hilfsfunktionen).
 * Jede Unterseite speichert nur ihre eigenen Felder; sonst würden beim Speichern die Häkchen der anderen Unterseiten zurückgesetzt.
 */

use Redaxo\Core\Core;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use function Redaxo\Core\View\escape;
use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvExport;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => escape((string) $s);
$csrf = CsrfToken::factory('bitv_test_settings');
$canEdit = Core::getUser()?->admin || Core::getUser()?->hasPerm('bitv_test[settings]');
$dis = $canEdit ? '' : ' disabled';
$messages = [];
$flag = static fn (string $k): int => Request::post($k, 'int', 0) ? 1 : 0;

if ($canEdit && 'POST' === Request::server('REQUEST_METHOD', 'string') && '' !== Request::post('bitv_settings', 'string', '')) {
    if (!$csrf->isValid()) {
        $messages[] = Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $action = Request::post('bitv_settings', 'string');
        if ('export' === $action) {
            Response::cleanOutputBuffers();
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="bitv-sicherung-' . date('Y-m-d') . '.json"');
            echo json_encode(BitvExport::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ('import' === $action) {
            $file = $_FILES['bitv_import'] ?? null;
            if (!$file || UPLOAD_ERR_OK !== (int) $file['error'] || !is_uploaded_file((string) $file['tmp_name'])) {
                $messages[] = Message::warning('Bitte eine Sicherungsdatei (JSON) auswählen.');
            } elseif ((int) $file['size'] > BitvExport::MAX_BYTES) {
                $messages[] = Message::error('Die Datei ist größer als 5 MB.');
            } elseif ('ÜBERNEHMEN' !== trim(Request::post('import_confirm', 'string'))) {
                $messages[] = Message::warning('Nicht übernommen: Bitte „ÜBERNEHMEN“ zur Bestätigung eintippen. Die vorhandenen Bewertungen werden ersetzt.');
            } else {
                try {
                    $data = json_decode((string) file_get_contents((string) $file['tmp_name']), true, 512, JSON_THROW_ON_ERROR);
                    $data = is_array($data) ? $data : [];
                    if (BitvService::isMultilingual() && BitvExport::targetClang($data) !== BitvService::clang()) {
                        throw new InvalidArgumentException('Die Sicherung gehört zu einer anderen Sprache als der gewählten (' . BitvTools::langName(BitvExport::targetClang($data)) . '). Bitte oben die passende Sprache wählen und erneut importieren. Es wurde nichts verändert.');
                    }
                    $n = BitvExport::import($data, 1 === Request::post('import_config', 'int', 0), BitvService::clang());
                    $messages[] = Message::success('Sicherung übernommen: ' . $n['results'] . ' Bewertungen, ' . $n['history'] . ' Verlaufseinträge, ' . $n['media'] . ' Medienbewertungen, ' . $n['config'] . ' Einstellungen' . ($n['skipped'] ? ' (' . $n['skipped'] . ' unbekannte Prüfschritte übersprungen)' : '') . '.');
                } catch (JsonException) {
                    $messages[] = Message::error('Übernahme fehlgeschlagen: Die Datei ist kein gültiges JSON.');
                } catch (Throwable $ex) {
                    $messages[] = Message::error('Übernahme fehlgeschlagen: ' . escape($ex->getMessage()));
                }
            }
        } elseif ('reset' === $action) {
            // Mehrsprachig: nur die gewählte Sprache; die Medienbewertung ist sprachunabhängig und bleibt dabei erhalten
            $multiReset = BitvService::isMultilingual();
            if ('ZURÜCKSETZEN' !== trim(Request::post('reset_confirm', 'string'))) {
                $messages[] = Message::warning('Nicht zurückgesetzt: Bitte „ZURÜCKSETZEN“ zur Bestätigung eintippen.');
            } else {
                if ($multiReset) {
                    $n = BitvService::resetAll(BitvService::clang());
                    $messages[] = Message::success('Prüfungen der Sprache „' . $e((string) Language::get(BitvService::clang())?->name) . '“ zurückgesetzt (' . $n . ' Einträge gelöscht, auch Chronik und Tagesstände dieser Sprache). Andere Sprachen, Einstellungen, Erklärung, Medienbewertungen und Automatik bleiben erhalten.');
                } else {
                    $n = BitvService::resetAll();
                    $messages[] = Message::success('Alle Prüfungen zurückgesetzt (' . $n . ' Einträge gelöscht, auch Chronik und Tagesstände). Einstellungen, Erklärung und Automatik bleiben erhalten.');
                }
            }
        } elseif ('reset_all' === $action) {
            if (!BitvService::isMultilingual()) {
                $messages[] = Message::warning('Nicht zurückgesetzt: Die Website hat nur eine Sprache.');
            } elseif (count(BitvService::allowedClangs()) < count(Language::getAllIds())) {
                $messages[] = Message::error('Nicht zurückgesetzt: Für „alle Sprachen“ sind die Rechte für alle Sprachen nötig.');
            } elseif ('ALLE SPRACHEN ZURÜCKSETZEN' !== trim(Request::post('reset_all_confirm', 'string'))) {
                $messages[] = Message::warning('Nicht zurückgesetzt: Bitte „ALLE SPRACHEN ZURÜCKSETZEN“ zur Bestätigung eintippen.');
            } else {
                $n = BitvService::resetAll();
                $messages[] = Message::success('Prüfungen aller Sprachen zurückgesetzt (' . $n . ' Einträge gelöscht, auch Chronik, Tagesstände und Medienbewertungen). Einstellungen, Erklärung und Automatik bleiben erhalten.');
            }
        } elseif ('save_scan' === $action) {
            $profile = Request::post('profile', 'string');
            BitvSettings::set('profile', isset(BitvSettings::PROFILES[$profile]) ? $profile : 'wcag22');
            BitvSettings::set('levels', array_values(array_intersect(Request::post('levels', 'array', []), ['A', 'AA', 'AAA'])) ?: ['A', 'AA']);
            BitvSettings::set('content', array_values(array_intersect(Request::post('content', 'array', []), array_keys(BitvSettings::CONTENT))));
            BitvSettings::set('max_urls', max(1, min(2000, Request::post('max_urls', 'int', 100))));
            BitvSettings::set('timeout', max(3, min(60, Request::post('timeout', 'int', 15))));
            BitvSettings::set('ssl_verify', $flag('ssl_verify'));
            BitvSettings::set('scan_offline', $flag('scan_offline'));
            BitvSettings::set('scan_on_save', $flag('scan_on_save'));
            BitvSettings::setLang('media_alt_field', preg_replace('~[^a-z0-9_]~i', '', trim(Request::post('media_alt_field', 'string'))), BitvService::clang()); // je Sprache (Hauptsprache: media_alt_field)
            $messages[] = Message::success('Einstellungen gespeichert.');
        } elseif ('save_exclude' === $action) {
            BitvSettings::set('exclude_cats', array_map('strval', array_map('intval', Request::post('exclude_cats', 'array', []))));
            BitvSettings::set('exclude_articles', trim(Request::post('exclude_articles', 'string')));
            BitvSettings::set('exclude_urls', trim(Request::post('exclude_urls', 'string')));
            BitvSettings::set('exclude_selectors', trim(Request::post('exclude_selectors', 'string')));
            BitvSettings::set('collapse_recurring', $flag('collapse_recurring'));
            BitvSettings::set('generic_links', trim(Request::post('generic_links', 'string')));
            $messages[] = Message::success('Einstellungen gespeichert.');
        } elseif ('purge_events' === $action) {
            $months = max(1, min(120, Request::post('events_months', 'int', 12)));
            // die Monatszahl des Cronjobs bleibt unverändert: „Jetzt löschen“ ist eine einmalige Aktion
            if ('LÖSCHEN' !== trim(Request::post('purge_confirm', 'string'))) {
                $messages[] = Message::warning('Nicht gelöscht: Bitte „LÖSCHEN“ zur Bestätigung eintippen.');
            } else {
                $n = BitvEvents::purgeOlderThan($months);
                $messages[] = Message::success($n . ' Chronik-Einträge gelöscht (älter als ' . $months . ' Monate).');
            }
        } elseif ('save_auto' === $action || 'save_cron' === $action) {
            $pm = max(1, min(120, Request::post('events_purge_months', 'int', 12)));
            BitvSettings::set('events_purge_months', $pm);
            $purgeOn = $flag('events_purge_cron');
            BitvSettings::set('events_purge_cron', $purgeOn);
            BitvSettings::set('period_mail_weekly', $flag('period_mail_weekly'));
            BitvSettings::set('period_mail_monthly', $flag('period_mail_monthly'));
            BitvSettings::set('period_mail_mode', 'internal' === Request::post('period_mail_mode', 'string') ? 'internal' : 'customer');
            BitvSettings::set('period_mail_emails', trim(Request::post('period_mail_emails', 'string')));
            $interval = Request::post('cron_interval', 'string');
            BitvSettings::set('cron_interval', isset(BitvSettings::INTERVALS[$interval]) ? $interval : 'weekly');
            BitvSettings::set('cron_emails', trim(Request::post('cron_emails', 'string')));
            BitvSettings::set('cron_only_new', $flag('cron_only_new'));
            if (BitvService::isMultilingual() && 1 === Request::post('cron_clangs_form', 'int', 0)) {
                // Alle angehakt oder keine: leer = alle Sprachen (auch Sprachen, die später dazukommen)
                $sel = array_values(array_intersect(array_map('strval', Language::getAllIds()), array_map('strval', Request::post('cron_clangs', 'array', []))));
                BitvSettings::set('cron_clangs', count($sel) === count(Language::getAllIds()) ? [] : $sel);
            }
            BitvSettings::set('keep_scans', max(0, min(500, Request::post('keep_scans', 'int', 10))));
            $bad = array_filter(BitvSettings::lines('cron_emails'), static fn (string $m): bool => false === filter_var($m, FILTER_VALIDATE_EMAIL));
            $messages[] = Message::success('Einstellungen gespeichert.');
            if ($bad) {
                $messages[] = Message::warning('Ungültige E-Mail-Adresse (wird nicht verwendet): ' . $e(implode(', ', $bad)));
            }
            if ('save_cron' === $action) {
                BitvCron::activate();
                $messages[] = Message::success('Automatische Prüfung eingeschaltet: ' . $e(BitvSettings::INTERVALS[(string) BitvSettings::get('cron_interval')]) . '. Sie läuft nur mit einem Systemcron (php bin/console cronjob:run).');
            }
        } elseif ('save_browser' === $action) {
            BitvSettings::set('browser_collect', $flag('browser_collect'));
            BitvSettings::set('axe_collect', $flag('axe_collect'));
            BitvSettings::set('collect_passive', $flag('collect_passive'));
            $messages[] = Message::success('Einstellungen gespeichert.');
        } elseif ('remove_cron' === $action) {
            BitvCron::deactivate();
            $messages[] = Message::success('Automatische Prüfung ausgeschaltet.');
        } elseif ('test_mail' === $action) {
            $emails = BitvSettings::emails();
            $messages[] = !$emails
                ? Message::warning('Bitte zuerst mindestens eine gültige E-Mail-Adresse speichern.')
                : (BitvReport::send($emails, 'BITV-Test: Testbericht') ? Message::success('Bericht gesendet an ' . $e(implode(', ', $emails)) . '.') : Message::error('Der Versand ist fehlgeschlagen' . ('' !== BitvReport::$lastError ? ': ' . $e(BitvReport::$lastError) : '. Bitte REX_MAILER_FROM (Absender) und MAILER_DSN (Versandweg) in der Konfiguration prüfen.')));
        }
    }
}
echo implode('', $messages);

$check = static function (string $name, array $options, array $selected) use ($e): string {
    $o = '';
    foreach ($options as $k => $label) {
        $o .= '<div class="rex-check"><label><input type="checkbox" name="' . $name . '[]" value="' . $e((string) $k) . '"' . (in_array((string) $k, $selected, true) ? ' checked' : '') . '> ' . $e($label) . '</label></div>';
    }
    return $o;
};

// Bausteine der Einstellungs-Seiten (bitv-ui): Kartenabschnitt, Feld, Häkchen
$sCheck = static fn (string $name, string $label, bool $on, string $hint = '', string $value = '1'): string =>
    '<div class="ui-field ui-field--wide"><label class="ui-check"><input type="checkbox" name="' . $name . '" value="' . $value . '"' . ($on ? ' checked' : '') . '> ' . $label . '</label>'
    . ('' !== $hint ? '<p class="ui-field-help">' . $hint . '</p>' : '') . '</div>';
$sSave = static function (array $buttons) use ($canEdit): string {
    if (!$canEdit) {
        return '';
    }
    $o = '<div class="ui-savebar"><span class="bitv-autohint">Änderungen gelten erst nach „Speichern“.</span>';
    // Speichern steht immer rechts. Der versteckte erste Knopf hält dafür die Eingabetaste auf „Speichern“.
    $primary = array_values(array_filter($buttons, static fn (array $b): bool => 'primary' === $b[2]));
    $others = array_values(array_filter($buttons, static fn (array $b): bool => 'primary' !== $b[2]));
    if ($primary && $others) {
        $o .= '<button class="rex-u-visually-hidden" type="submit" name="bitv_settings" value="' . $primary[0][0] . '" tabindex="-1" aria-hidden="true">' . $primary[0][1] . '</button>';
    }
    foreach ([...$others, ...$primary] as [$value, $label, $cls, $icon]) {
        $o .= '<button class="rex-button' . ('primary' === $cls ? ' bitv-save' : '') . '" data-variant="' . $cls . '" type="submit" name="bitv_settings" value="' . $value . '">' . ('' !== $icon ? '<i class="rex-icon ' . $icon . '" aria-hidden="true"></i> ' : '') . $label . '</button> ';
    }
    return $o . '</div>';
};
