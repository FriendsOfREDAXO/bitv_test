# BITV-Test für REDAXO 6

> Dieser Branch (`redaxo-6`, Version 2.x) läuft nur mit REDAXO 6 und ist noch eine Beta. Für REDAXO 5 gilt der Branch `main` mit Version 1.x.

## Installation

Voraussetzungen: REDAXO 6, PHP 8.5 und YRewrite 3. Solange das AddOn nicht als Composer-Paket veröffentlicht ist, kommt der Ordner nach `addons/bitv_test` (im Projekt als Path-Repository eingetragen):

```
composer require friendsofredaxo/bitv_test:@dev
php bin/console migrate
```

`migrate` legt Tabellen, Prüfschritte und das Medienfeld „Dekoratives Bild“ an und ist auch nach jedem Update nötig. Für Prüfläufe braucht der BITV-Test die Adresse der Website: eine Domain in YRewrite oder `REX_BASE_URL` in der `.env`.

Prüfschritte zur **BITV 2.0 / WCAG 2.1 & 2.2 / EN 301 549** im REDAXO-Backend bewerten, den **Erfüllungsgrad** ermitteln und später einen Bericht erstellen. Aufbau wie das AddOn *Base Quality Check*: Prozent-Abzeichen im Hauptmenü und in den Tabs.

> **Wichtig:** Der Erfüllungsgrad bildet nur die erfassten Prüfschritte ab. Er ist **keine** Aussage, dass eine Website BITV-, WCAG- oder EN-301-549-konform ist. Automatische Tests ersetzen die manuelle Prüfung nicht.

## So arbeiten Sie damit

1. **Dashboard:** Gesamtstand, Stand je Prinzip, nächste Schritte.
2. **Website → Prüfen:** Schnellprüfung (Server) über alle Seiten und Genaue Prüfung (Browser, mit dem mitgelieferten axe-core). Was beide finden, zählt nur einmal. Ergebnisse unter **Befunde**, je Seite in der **Sitemap**, Bilder und Dokumente unter **Medien**.
3. **Tests:** bis zu sechs Gruppen (*Wahrnehmbar*, *Bedienbar*, *Verständlich*, *Robust*, *Weitere Anforderungen*, *Weitere Pflichtangaben*). Welche Gruppen erscheinen, hängt vom Prüfprofil ab: WCAG zeigt nur die ersten vier, EN 301 549 zusätzlich *Weitere Anforderungen*, BITV 2.0 alle sechs. Jeder Prüfschritt hat Ziel und Prüfanleitung (aufklappbar), eine Bewertung und eine Notiz. Änderungen werden **sofort gespeichert**, der Verlauf zeigt wer wann was geändert hat.
4. **Prüfbericht** mit drei Reitern: **Bericht** (Bildschirm, Druck/PDF, CSV, E-Mail; Bereiche wählbar), **Prüfliste** aller Prüfschritte (druckbar), **Chronik** (was ist wann passiert: Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen, mit Wochendiagrammen) und **Wochen- und Monatsbericht** (für Kunden oder intern, mit Diagramm, per E-Mail oder automatisch).
5. **Erklärung:** Erklärung zur Barrierefreiheit erstellen; im Frontend über das Modul oder den Platzhalter `{{bitv_erklaerung}}` (Text) und `{{bitv_erklaerung_titel}}` (Überschrift) in jedem Editor.
6. **Einstellungen** (fünf Tabs: Prüfumfang, Ausschlüsse und Befunde, Automatik, Genaue Prüfung, Daten): Jeder Tab speichert nur seine eigenen Felder.
7. **So prüfen Sie:** leicht verständliche Anleitung für Redakteure in sieben Seiten. **Info → Anleitung:** Einrichtung und Betrieb für die Administration, einschließlich der Schnittstelle (API).

**Mehrere Sprachen:** Hat die Website mehr als eine Sprache, ist jede Sprache ein eigener Prüfstand (Bewertungen, Verlauf, Tagesstand, Läufe, Befunde, Berichte, Erklärung). Oben im AddOn steht derselbe Sprachwähler wie in der Strukturverwaltung. Ohne Angabe liefert die API die Hauptsprache (`clang=en` oder `clang=all` wählen mehr). Details: Anleitung, Kapitel „Mehrsprachige Websites“. Bei einer Sprache ändert sich nichts.

**Fragezeichen:** Wird eine Seite nach ihrer letzten Prüfung geändert (Inhalt, Block online oder offline), stimmt der Stand nicht mehr. Statt eines alten Symbols zeigt das AddOn ein **Fragezeichen** („seit der Prüfung geändert, bitte neu prüfen“): im Reiter „Barrierefreiheit“ des Artikels, in der Strukturverwaltung, in der Sitemap, auf dem Dashboard als Aufgabe und im Prüfbericht als Hinweis. Alte Ergebnisse der Genauen Prüfung zählen dann nicht mehr mit.

**Medien:** Alt-Text und Titel lassen sich direkt in der Liste bearbeiten (speichert automatisch, mit den Rechten des Medienpools), ebenso „Dekoratives Bild“. Ein Klick auf den Dateinamen öffnet den Medienpool im Fenster, die Liste lädt nach dem Schließen neu.

**Oberfläche:** Alle Seiten nutzen dasselbe Oberflächen-System (`bitv-ui`, Dark- und Hell-Modus), mit einheitlicher Leiste (Suche, Filter als Auswahlfelder) und Speichern-Leiste am Seitenende. Die Regeln dazu stehen in `docs/oberflaeche.md`.

Die Prozentwerte in Menü und Tabs aktualisieren sich nach jeder Änderung.

## Automatik

- **Website → Prüfen → Schnellprüfung:** ruft die Seiten schrittweise ab (REDAXO-Artikel, YForm-Detailseiten des URL-AddOns, auf Wunsch Offline-Seiten), prüft das HTML und listet die Befunde. Fortschritt und Abbrechen im Backend; sehr große Läufe übernimmt der Cronjob.
- **Auto-Bewertung:** Schritte, die sich teilweise automatisch prüfen lassen, werden mit „automatisch“ vorbelegt. Eine eigene Bewertung ersetzt sie dauerhaft. Fehlende Befunde bedeuten nie „vollständig erfüllt“ (Ausnahme: reine Formalia wie die Sprachangabe). Ein Schritt zählt als geprüft, solange mindestens eine Seite ihn auslöst; fällt der letzte Auslöser weg, wird die automatische Bewertung zurückgenommen.
- **Cronjob:** Einstellungen → Automatik einschalten. Der Zeitplan steht fest im AddOn (Prüfung 3 Uhr, Aufräumen 4 Uhr, Berichte 6 Uhr); ob und an welchen Tagen geprüft wird, bestimmen die Einstellungen. Der Bericht kommt per E-Mail an die eingetragenen Adressen. **Der Cronjob läuft nur mit einem Systemcron** (`php bin/console cronjob:run`, mindestens stündlich); Besuche im Frontend oder Backend starten ihn nicht. Dashboard und Automatik-Tab warnen, wenn er eingerichtet ist, aber seit dem Intervall plus einem Tag kein Lauf gestartet wurde. Ein unterbrochener Lauf wird innerhalb eines Prüfintervalls (mindestens 36 Stunden) weitergeführt; ein laufender Gesamtlauf wird nie doppelt gestartet.
- **Nach dem Speichern prüfen** (optional): prüft nur die geänderte Seite (nach der Antwort, ohne den Editor aufzuhalten; ohne die Einstellung bleibt nach einer Änderung ein Fragezeichen).
- **Wochen- und Monatsbericht per E-Mail** (optional, standardmäßig aus): eigener Cronjob (täglich 6 Uhr) sendet montags den Wochen- und am 1. den Monatsbericht. **Chronik automatisch aufräumen** (optional, aus): eigener Cronjob (täglich 4 Uhr) löscht Chronik-Einträge, die älter sind als N Monate.
- **Strukturverwaltung:** Die Artikelliste und die Kategorienliste haben eine Spalte „Barrierefreiheit“ mit dem Stand der automatischen Prüfung (Symbol und Text; bei Kategorien zusammengefasst über alle online stehenden Seiten, mit Link zur Sitemap). Sichtbar für Admins und das eigene Recht `bitv_test[structure]` (ohne Recht bleibt die Strukturverwaltung unverändert). Die Spalte wird nachträglich in die Strukturseite eingefügt (REDAXO hat dafür keinen Einhängepunkt).
- **Wiederkehrende Befunde** (gleicher Befund an derselben Stelle auf mindestens fünf Seiten, typisch Kopf und Fuß) stehen in Listen, Summen, Bericht und API einmal; die betroffenen Seiten sind beim Befund aufklappbar, die Seitenansichten zählen alle.

Nicht automatisch prüfbar sind unter anderem Kontraste, Tastaturbedienung, Fokusreihenfolge, Screenreader-Verhalten, Verständlichkeit und Untertitel eingebetteter Videos. Dafür bleibt die manuelle Prüfung nötig.

## Bewertung

| Bewertung | Punkte |
|---|---|
| Erfüllt | 100 |
| Eher erfüllt | 75 |
| Teilweise erfüllt | 50 |
| Eher nicht erfüllt | 25 |
| Nicht erfüllt | 0 |
| Nicht anwendbar | zählt nicht |
| nicht geprüft | zählt nicht, gilt als offen |

**Erfüllungsgrad** = erreichte Punkte geteilt durch alle anwendbaren Schritte; ungeprüfte Schritte zählen 0, „nicht anwendbar“ zählt nicht mit. **Geprüft** heißt: eine Bewertung ist gespeichert. Solange nichts bewertet ist, zeigen die Abzeichen „–“. Der Prozentwert ist eine **interne Fortschrittsanzeige**. Für die Konformität gilt die **BIK-Logik**: Alle anwendbaren Schritte müssen mindestens „eher erfüllt“ sein; Dashboard und Bericht zeigen dazu „x nicht erfüllt, y offen“.

Abzeichenfarben: rot unter 25 %, gelb 25–49 %, blau 50–74 %, hellgrün 75–99 %, grün 100 %.

## Rechte

Admins dürfen alles. Für andere Benutzer gibt es die Rechte `bitv_test[]` (Menüpunkt), `dashboard`, `test` (Bewerten), `frontend`, `report` (auch Chronik und Wochen-/Monatsbericht), `declaration`, `settings` und `structure` (Spalte in der Strukturverwaltung).

## Daten

Zwölf Tabellen mit Präfix `rex_bitv_test_`: `catalog` (Prüfschritte), `results` und `history` (Bewertungen und Verlauf), `runs`, `scans` und `findings` (Prüfläufe, Befunde; `findings.recurring_of` verweist bei wiederkehrenden Befunden auf den aufgeführten), `pages`, `media` und `browser` (Seiten, Medien, Browser-Ergebnisse), `rescan` (Prüfung nach dem Speichern), `snapshots` (Tagesstände von Erfüllungsgrad, Fehlern und Hinweisen) und `events` (Prüfchronik: Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen, Berichte; aufräumbar unter Einstellungen → Daten). Zwischenstände laufender Läufe liegen als `run_*.json` im Datenordner des AddOns. Nach dem Entfernen per Composer **löscht `php bin/console migrate:cleanup` alle Tabellen samt Bewertungen**.

## API

Mit dem AddOn `api`: `bitv/status`, `bitv/report`, `bitv/steps`, `bitv/findings` (auch `source=browser`), `bitv/events` (Chronik und Wochenwerte), `bitv/reports` (Wochen- und Monatsbericht), `bitv/scan`, `bitv/export` und `bitv/import`. **Vollständige Beschreibung mit Parametern, Beispielen und Fehlermeldungen: Info → Anleitung, Abschnitt 9.**

**Wichtig für Integratoren:**

- Alle Routen laufen über das AddOn `api` mit `BearerAuth` und den Scopes `bitv/status`, `bitv/report`, `bitv/steps`, `bitv/findings`, `bitv/events`, `bitv/reports`, `bitv/scan`, `bitv/export`, `bitv/import`. **Scope-Namen bleiben stabil** (Clients tragen sie als Token-Rechte ein) und **`BearerAuth` bleibt** – keine eigene Auth-Klasse, keine spätere Routen-Registrierung nötig.
- Der Server muss den `Authorization`-Header an PHP weitergeben, sonst antworten die Abrufe mit 401.

## Genaue Prüfung (optional)

Die Genaue Prüfung läuft mit **axe-core** (Deque, MPL 2.0, mitgeliefert, ohne Anforderungen an den Server) im Browser der prüfenden Person und wahlweise zusätzlich mit Sa11y im Frontend (z. B. über das AddOn FOR Sa11y, keine Voraussetzung). Der BITV-Test sammelt die Ergebnisse ein: Kontraste, ARIA, Überschriften, Tabellen, Buttons, Formulare. Jede axe-Regel ist einem BITV-Prüfschritt zugeordnet. Externe Prüfwerkzeuge können ihre Ergebnisse über die API liefern (`bitv/urls`, `bitv/browser`). Anzeige in Befunden, Sitemap, Artikel-Editor, Dashboard und Prüfbericht; „Website → Prüfen → Genaue Prüfung“ lädt die Seiten nacheinander im Backend-Fenster. Einstellung: Einstellungen → Genaue Prüfung.

## Aufbau und Namensräume

Alle Klassen in `src/` liegen im Namespace `FriendsOfRedaxo\BitvTest` (zum Beispiel `FriendsOfRedaxo\BitvTest\BitvService`). Einstieg ist `BitvTestAddon` (Seiten, Rechte, Erweiterungspunkte), die Tabellen stehen in `Schema`, die Cronjobs in `BitvCron`.

Die alten Namen aus 1.x (global `BitvDeclaration` und Namespace `Getaweb\BitvTest`) gibt es nicht mehr. Eigener Code schreibt `\FriendsOfRedaxo\BitvTest\BitvDeclaration`.

## Prüfregeln und Tests

Die Prüfregeln stehen in `src/BitvRules.php` und hängen nicht von REDAXO ab: `BitvRules::analyze($html, $options)` nimmt HTML entgegen und liefert Befunde (Regel, Prüfschritt, Schweregrad, Selektor, Ausschnitt). Abruf der Seiten, Einstellungen und Speichern übernimmt `BitvScanner`. So lässt sich dieselbe Klasse auch in anderen Werkzeugen einsetzen (zum Beispiel in einem Audit außerhalb von REDAXO).

Die Tests laufen ohne Abhängigkeiten:

```
php tests/run.php
```

Die Schnellprüfung arbeitet mit 57 Regeln auf dem HTML (ohne Browser, überall lauffähig, auch im Cronjob). Dazu gehören die statischen ARIA- und Strukturregeln: ungültige Rollen und Attribute, ARIA-Verweise ohne Ziel, `aria-hidden` mit bedienbaren Elementen, `label for` und `headers` ohne Ziel, ungültiger `scope`, Bedienelement in Bedienelement, mehrere `main`, nicht unterscheidbare `nav`, `object`/`area`/`role="img"` ohne Namen und widersprüchliches `lang`/`xml:lang`.

Sie prüfen die Regeln gegen eine Testseite mit absichtlich eingebauten Barrieren (`tests/fixtures/barrierentest.html`), eine saubere Seite und eine Seite mit typischen Fehlalarmen (Honeypot, Alpine.js, SVG in Buttons, stumme Hintergrundvideos). Neue Regeln bekommen einen Test in `tests/run.php`.

## Lizenz

MIT, siehe `LICENSE.md`.

Mitgeliefert wird axe-core (Deque Systems, `assets/axe.min.js` und `assets/axe-de.json`) unter der Mozilla Public License 2.0, siehe `assets/axe-LICENSE.txt`.

## Autor

[FriendsOfREDAXO](https://github.com/FriendsOfREDAXO)

## Projekt-Lead

* [Oliver Kreischer](https://github.com/olien)
