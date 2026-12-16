<?php

/**
 * BITV-Test: Einstellungen – gemeinsamer Teil aller Unterseiten (Berechtigung, CSRF, Verarbeitung der Formulare, Hilfsfunktionen).
 * Jede Unterseite speichert nur ihre eigenen Felder; sonst würden beim Speichern die Häkchen der anderen Unterseiten zurückgesetzt.
 */

use FriendsOfRedaxo\BitvTest\BitvBrowser;
use FriendsOfRedaxo\BitvTest\BitvCron;
use FriendsOfRedaxo\BitvTest\BitvDeclaration;
use FriendsOfRedaxo\BitvTest\BitvEvents;
use FriendsOfRedaxo\BitvTest\BitvExport;
use FriendsOfRedaxo\BitvTest\BitvReport;
use FriendsOfRedaxo\BitvTest\BitvService;
use FriendsOfRedaxo\BitvTest\BitvSettings;
use FriendsOfRedaxo\BitvTest\BitvTools;

$e = static fn (?string $s): string => rex_escape((string) $s);
$csrf = rex_csrf_token::factory('bitv_test_settings');
$canEdit = rex::getUser()?->isAdmin() || rex::getUser()?->hasPerm('bitv_test[settings]');
$dis = $canEdit ? '' : ' disabled';
$messages = [];
$flag = static fn (string $k): int => rex_post($k, 'int', 0) ? 1 : 0;

if ($canEdit && 'POST' === rex_request::server('REQUEST_METHOD', 'string') && '' !== rex_post('bitv_settings', 'string', '')) {
    if (!$csrf->isValid()) {
        $messages[] = rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } else {
        $action = rex_post('bitv_settings', 'string');
        if ('export' === $action) {
            rex_response::cleanOutputBuffers();
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="bitv-sicherung-' . date('Y-m-d') . '.json"');
            echo json_encode(BitvExport::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ('import' === $action) {
            $file = $_FILES['bitv_import'] ?? null;
            if (!$file || UPLOAD_ERR_OK !== (int) $file['error'] || !is_uploaded_file((string) $file['tmp_name'])) {
                $messages[] = rex_view::warning('Bitte eine Sicherungsdatei (JSON) auswählen.');
            } elseif ((int) $file['size'] > BitvExport::MAX_BYTES) {
                $messages[] = rex_view::error('Die Datei ist größer als 5 MB.');
            } elseif ('ÜBERNEHMEN' !== trim(rex_post('import_confirm', 'string'))) {
                $messages[] = rex_view::warning('Nicht übernommen: Bitte „ÜBERNEHMEN“ zur Bestätigung eintippen. Die vorhandenen Bewertungen werden ersetzt.');
            } else {
                try {
                    $data = json_decode((string) file_get_contents((string) $file['tmp_name']), true, 512, JSON_THROW_ON_ERROR);
                    $data = is_array($data) ? $data : [];
                    if (BitvService::isMultilingual() && BitvExport::targetClang($data) !== BitvService::clang()) {
                        throw new InvalidArgumentException('Die Sicherung gehört zu einer anderen Sprache als der gewählten (' . BitvTools::langName(BitvExport::targetClang($data)) . '). Bitte oben die passende Sprache wählen und erneut importieren. Es wurde nichts verändert.');
                    }
                    $n = BitvExport::import($data, 1 === rex_post('import_config', 'int', 0), BitvService::clang());
                    $messages[] = rex_view::success('Sicherung übernommen: ' . $n['results'] . ' Bewertungen, ' . $n['history'] . ' Verlaufseinträge, ' . $n['media'] . ' Medienbewertungen, ' . $n['config'] . ' Einstellungen' . ($n['skipped'] ? ' (' . $n['skipped'] . ' unbekannte Prüfschritte übersprungen)' : '') . '.');
                } catch (JsonException) {
                    $messages[] = rex_view::error('Übernahme fehlgeschlagen: Die Datei ist kein gültiges JSON.');
                } catch (Throwable $ex) {
                    $messages[] = rex_view::error('Übernahme fehlgeschlagen: ' . rex_escape($ex->getMessage()));
                }
            }
        } elseif ('reset' === $action) {
            // Mehrsprachig: nur die gewählte Sprache; die Medienbewertung ist sprachunabhängig und bleibt dabei erhalten
            $multiReset = BitvService::isMultilingual();
            if ('ZURÜCKSETZEN' !== trim(rex_post('reset_confirm', 'string'))) {
                $messages[] = rex_view::warning('Nicht zurückgesetzt: Bitte „ZURÜCKSETZEN“ zur Bestätigung eintippen.');
            } else {
                if ($multiReset) {
                    $n = BitvService::resetAll(BitvService::clang());
                    $messages[] = rex_view::success('Prüfungen der Sprache „' . $e((string) rex_clang::get(BitvService::clang())?->getName()) . '“ zurückgesetzt (' . $n . ' Einträge gelöscht, auch Chronik und Tagesstände dieser Sprache). Andere Sprachen, Einstellungen, Erklärung, Medienbewertungen und Cronjob bleiben erhalten.');
                } else {
                    $n = BitvService::resetAll();
                    $messages[] = rex_view::success('Alle Prüfungen zurückgesetzt (' . $n . ' Einträge gelöscht, auch Chronik und Tagesstände). Einstellungen, Erklärung und Cronjob bleiben erhalten.');
                }
            }
        } elseif ('reset_all' === $action) {
            if (!BitvService::isMultilingual()) {
                $messages[] = rex_view::warning('Nicht zurückgesetzt: Die Website hat nur eine Sprache.');
            } elseif (count(BitvService::allowedClangs()) < count(rex_clang::getAllIds())) {
                $messages[] = rex_view::error('Nicht zurückgesetzt: Für „alle Sprachen“ sind die Rechte für alle Sprachen nötig.');
            } elseif ('ALLE SPRACHEN ZURÜCKSETZEN' !== trim(rex_post('reset_all_confirm', 'string'))) {
                $messages[] = rex_view::warning('Nicht zurückgesetzt: Bitte „ALLE SPRACHEN ZURÜCKSETZEN“ zur Bestätigung eintippen.');
            } else {
                $n = BitvService::resetAll();
                $messages[] = rex_view::success('Prüfungen aller Sprachen zurückgesetzt (' . $n . ' Einträge gelöscht, auch Chronik, Tagesstände und Medienbewertungen). Einstellungen, Erklärung und Cronjob bleiben erhalten.');
            }
        } elseif ('save_scan' === $action) {
            $profile = rex_post('profile', 'string');
            BitvSettings::set('profile', isset(BitvSettings::PROFILES[$profile]) ? $profile : 'wcag22');
            BitvSettings::set('levels', array_values(array_intersect(rex_post('levels', 'array', []), ['A', 'AA', 'AAA'])) ?: ['A', 'AA']);
            BitvSettings::set('content', array_values(array_intersect(rex_post('content', 'array', []), array_keys(BitvSettings::CONTENT))));
            BitvSettings::set('max_urls', max(1, min(2000, rex_post('max_urls', 'int', 100))));
            BitvSettings::set('timeout', max(3, min(60, rex_post('timeout', 'int', 15))));
            BitvSettings::set('ssl_verify', $flag('ssl_verify'));
            BitvSettings::set('scan_offline', $flag('scan_offline'));
            BitvSettings::set('scan_on_save', $flag('scan_on_save'));
            BitvSettings::setLang('media_alt_field', preg_replace('~[^a-z0-9_]~i', '', trim(rex_post('media_alt_field', 'string'))), BitvService::clang()); // je Sprache (Hauptsprache: media_alt_field)
            $messages[] = rex_view::success('Einstellungen gespeichert.');
        } elseif ('save_exclude' === $action) {
            BitvSettings::set('exclude_cats', array_map('strval', array_map('intval', rex_post('exclude_cats', 'array', []))));
            BitvSettings::set('exclude_articles', trim(rex_post('exclude_articles', 'string')));
            BitvSettings::set('exclude_urls', trim(rex_post('exclude_urls', 'string')));
            BitvSettings::set('exclude_selectors', trim(rex_post('exclude_selectors', 'string')));
            BitvSettings::set('collapse_recurring', $flag('collapse_recurring'));
            BitvSettings::set('generic_links', trim(rex_post('generic_links', 'string')));
            $messages[] = rex_view::success('Einstellungen gespeichert.');
        } elseif ('purge_events' === $action) {
            $months = max(1, min(120, rex_post('events_months', 'int', 12)));
            // die Monatszahl des Cronjobs bleibt unverändert: „Jetzt löschen“ ist eine einmalige Aktion
            if ('LÖSCHEN' !== trim(rex_post('purge_confirm', 'string'))) {
                $messages[] = rex_view::warning('Nicht gelöscht: Bitte „LÖSCHEN“ zur Bestätigung eintippen.');
            } else {
                $n = BitvEvents::purgeOlderThan($months);
                $messages[] = rex_view::success($n . ' Chronik-Einträge gelöscht (älter als ' . $months . ' Monate).');
            }
        } elseif ('save_auto' === $action || 'save_cron' === $action) {
            $pm = max(1, min(120, rex_post('events_purge_months', 'int', 12)));
            BitvSettings::set('events_purge_months', $pm);
            $purgeOn = $flag('events_purge_cron');
            BitvSettings::set('events_purge_cron', $purgeOn);
            if ($purgeOn) {
                BitvCron::installCleanup();
            } else {
                BitvCron::removeCleanup();
            }
            BitvSettings::set('period_mail_weekly', $flag('period_mail_weekly'));
            BitvSettings::set('period_mail_monthly', $flag('period_mail_monthly'));
            BitvSettings::set('period_mail_mode', 'internal' === rex_post('period_mail_mode', 'string') ? 'internal' : 'customer');
            BitvSettings::set('period_mail_emails', trim(rex_post('period_mail_emails', 'string')));
            if ($flag('period_mail_weekly') || $flag('period_mail_monthly')) {
                BitvCron::installPeriod();
            } else {
                BitvCron::removePeriod();
            }
            $interval = rex_post('cron_interval', 'string');
            BitvSettings::set('cron_interval', isset(BitvSettings::INTERVALS[$interval]) ? $interval : 'weekly');
            BitvSettings::set('cron_emails', trim(rex_post('cron_emails', 'string')));
            BitvSettings::set('cron_only_new', $flag('cron_only_new'));
            if (BitvService::isMultilingual() && 1 === rex_post('cron_clangs_form', 'int', 0)) {
                // Alle angehakt oder keine: leer = alle Sprachen (auch Sprachen, die später dazukommen)
                $sel = array_values(array_intersect(array_map('strval', rex_clang::getAllIds()), array_map('strval', rex_post('cron_clangs', 'array', []))));
                BitvSettings::set('cron_clangs', count($sel) === count(rex_clang::getAllIds()) ? [] : $sel);
            }
            BitvSettings::set('keep_scans', max(0, min(500, rex_post('keep_scans', 'int', 10))));
            $bad = array_filter(BitvSettings::lines('cron_emails'), static fn (string $m): bool => false === filter_var($m, FILTER_VALIDATE_EMAIL));
            $messages[] = rex_view::success('Einstellungen gespeichert.');
            if ($bad) {
                $messages[] = rex_view::warning('Ungültige E-Mail-Adresse (wird nicht verwendet): ' . $e(implode(', ', $bad)));
            }
            if ('save_cron' === $action) {
                $messages[] = BitvCron::install()
                    ? rex_view::success('Cronjob eingerichtet: ' . $e(BitvSettings::INTERVALS[(string) BitvSettings::get('cron_interval')]) . '.')
                    : rex_view::error('Das AddOn „cronjob“ ist nicht aktiv. Bitte zuerst aktivieren.');
            } elseif (BitvCron::row()) {
                BitvCron::install(); // Zeitplan nachziehen
            }
        } elseif ('save_browser' === $action) {
            BitvSettings::set('browser_collect', $flag('browser_collect'));
            BitvSettings::set('axe_collect', $flag('axe_collect'));
            BitvSettings::set('collect_passive', $flag('collect_passive'));
            $messages[] = rex_view::success('Einstellungen gespeichert.');
        } elseif ('remove_cron' === $action) {
            BitvCron::remove();
            $messages[] = rex_view::success('Cronjob entfernt.');
        } elseif ('test_mail' === $action) {
            $emails = BitvSettings::emails();
            $messages[] = !$emails
                ? rex_view::warning('Bitte zuerst mindestens eine gültige E-Mail-Adresse speichern.')
                : (BitvReport::send($emails, 'BITV-Test: Testbericht') ? rex_view::success('Bericht gesendet an ' . $e(implode(', ', $emails)) . '.') : rex_view::error('Der Versand ist fehlgeschlagen' . ('' !== BitvReport::$lastError ? ': ' . $e(BitvReport::$lastError) : ' (phpmailer prüfen).')));
        }
    }
}
echo implode('', $messages);

$check = static function (string $name, array $options, array $selected) use ($e): string {
    $o = '';
    foreach ($options as $k => $label) {
        $o .= '<div class="checkbox"><label><input type="checkbox" name="' . $name . '[]" value="' . $e((string) $k) . '"' . (in_array((string) $k, $selected, true) ? ' checked' : '') . '> ' . $e($label) . '</label></div>';
    }
    return $o;
};
$cron = BitvCron::row();

// Bausteine der Einstellungs-Seiten (bitv-ui): Kartenabschnitt, Feld, Häkchen
$sCheck = static fn (string $name, string $label, bool $on, string $hint = '', string $value = '1'): string =>
    '<div class="ui-field ui-field--wide"><label class="ui-check"><input type="checkbox" name="' . $name . '" value="' . $value . '"' . ($on ? ' checked' : '') . '> ' . $label . '</label>'
    . ('' !== $hint ? '<p class="ui-field-help">' . $hint . '</p>' : '') . '</div>';
$sSave = static function (array $buttons) use ($canEdit): string {
    if (!$canEdit) {
        return '';
    }
    $o = '<div class="ui-savebar"><span class="bitv-autohint">Änderungen gelten erst nach „Speichern“.</span>';
    foreach ($buttons as [$value, $label, $cls, $icon]) {
        $o .= '<button class="btn ' . $cls . '" type="submit" name="bitv_settings" value="' . $value . '">' . ('' !== $icon ? '<i class="rex-icon ' . $icon . '" aria-hidden="true"></i> ' : '') . $label . '</button> ';
    }
    return $o . '</div>';
};
