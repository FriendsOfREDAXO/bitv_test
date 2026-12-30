# Anleitung für die Administration

Diese Seite erklärt, wie Sie den BITV-Test **einrichten und betreiben**. Wie Redakteurinnen und Redakteure eine Website prüfen, steht verständlich unter **So prüfen Sie** (Tab links neben „Einstellungen“).

## 1. Installation und Update

1. AddOn in `addons/bitv_test` ablegen und mit `composer require friendsofredaxo/bitv_test:@dev` einbinden.
2. Nach der Installation und nach jedem Update `php bin/console migrate` ausführen. Bewertungen, Verlauf und Einstellungen bleiben erhalten.
3. Optional: ein Systemcron für die regelmäßige Prüfung und den Bericht (Abschnitt 4) und **FOR Sa11y** (zusätzliche Hinweise in der Genauen Prüfung, keine Voraussetzung).
4. Das Recht `bitv_test[structure]` (Spalte „Barrierefreiheit“ in der Strukturverwaltung) müssen Sie den gewünschten Rollen selbst zuweisen; Admins sehen die Spalte immer. Für den Cronjob muss ein Systemcron laufen (Abschnitt 4).

Fehlende Tabellen und Spalten ergänzt `php bin/console migrate`. Der Befehl lässt sich gefahrlos mehrmals ausführen.

## 2. Rechte

Jeder Menüpunkt hat ein eigenes Recht, damit Sie Rollen fein abstufen können:

| Recht | Erlaubt |
|---|---|
| `bitv_test[]` | Menüpunkt „BITV-Test“ sehen |
| `bitv_test[dashboard]` | Dashboard ansehen |
| `bitv_test[test]` | Prüfschritte bewerten |
| `bitv_test[report]` | Prüfbericht, Prüfliste, Chronik, Wochen- und Monatsbericht |
| `bitv_test[declaration]` | Erklärung zur Barrierefreiheit |
| `bitv_test[frontend]` | Website: Prüfen, Befunde, Sitemap, Genaue Prüfung. Nur Benutzer mit diesem Recht senden Ergebnisse der Genauen Prüfung. |
| `bitv_test[settings]` | Einstellungen ändern, Sicherung einspielen, zurücksetzen |
| `bitv_test[structure]` | Spalte „Barrierefreiheit“ in der Strukturverwaltung (Artikel- und Kategorienliste) sehen. Ohne dieses Recht bleibt die Strukturverwaltung unverändert; Admins sehen die Spalte immer. |

Administratoren dürfen alles. Fehlt Redakteuren ein Menüpunkt, liegt es hier.

## 3. Einstellungen

Die Einstellungen sind auf fünf Tabs verteilt. **Jeder Tab speichert nur seine eigenen Felder.** Änderungen auf einem Tab greifen also nie in einen anderen ein.

| Tab | Inhalt |
|---|---|
| **Prüfumfang** | Prüfprofil (WCAG 2.2, WCAG 2.1, EN 301 549, BITV 2.0), Stufen A / AA / AAA, was geprüft wird (HTML, YForm-Detailseiten, Formulare, Bilder, SVG, Videos), Anzahl Seiten, Zeitlimit, SSL-Prüfung, Alt-Feld im Medienpool |
| **Ausschlüsse und Befunde** | Kategorien (mit Unterkategorien), Artikel, URL-Muster, CSS-Bereiche, wiederkehrende Befunde zusammenfassen, Liste unspezifischer Linktexte |
| **Automatik** | Cronjob, Rhythmus, E-Mail-Empfänger, „nur bei neuen Befunden senden“, Aufbewahrung alter Läufe, Testbericht; Wochen- und Monatsbericht per E-Mail; Chronik automatisch aufräumen; Hinweise zur API |
| **Genaue Prüfung** | Sa11y-Ergebnisse einsammeln, auch beim normalen Seitenaufruf |
| **Daten** | Sicherung und Übernahme, Chronik aufräumen, Zurücksetzen |

Alles, was ausgeschlossen ist, nennt der Prüfbericht.

## 4. Automatische Prüfung per Cronjob

1. Tab **Automatik** öffnen.
2. Rhythmus und Empfänger eintragen (eine Adresse pro Zeile).
3. **Speichern und einschalten** wählen. **Speichern** allein schaltet die Automatik nicht ein.
4. Mit **Testbericht senden** prüfen Sie den Versand. Zum Abschalten **Automatische Prüfung ausschalten** wählen.

**Der Cronjob läuft nur über einen Systemcron.** Besuche im Frontend oder Backend starten ihn nicht; ohne Systemcron läuft nie ein automatischer Lauf. Richten Sie auf dem Server einen Cron ein, der die Datei mindestens stündlich startet, zum Beispiel:

```
*/5 * * * * php /pfad/zur/website/bin/console cronjob:run
```

Der BITV-Test ruft nur die eigene Website ab und muss deshalb ihre Adresse kennen. Tragen Sie eine Domain in YRewrite ein oder setzen Sie in der `.env` die Variable `REX_BASE_URL` (zum Beispiel `https://www.example.org/`). Ohne beides bricht jeder Prüflauf mit einem Hinweis ab. Ausnahme: Im Dev-Modus (`REX_MODE=dev`) gilt im Backend die Adresse aus dem Browser. Absender und Versandweg der Mails legen `REX_MAILER_FROM` und `MAILER_DSN` fest.

Ungültige E-Mail-Adressen werden nicht verwendet und beim Speichern gemeldet.

Ist der Cronjob eingerichtet, aber seit dem Intervall plus einem Tag kein Lauf gestartet, warnen **Dashboard** und der Tab **Automatik**. Meist fehlt dann der Systemcron.

Ein unterbrochener Lauf wird beim nächsten Start weitergeführt (innerhalb eines Prüfintervalls, mindestens 36 Stunden). Ein laufender Gesamtlauf wird nie doppelt gestartet, auch nicht, wenn Cronjob, Backend und API gleichzeitig anstoßen.

### Chronik

Der Reiter **Prüfbericht → Chronik** hält fest, was wann passiert ist: abgeschlossene Gesamtläufe (mit der Zahl der behobenen und neuen Befunde), Einzelprüfungen, Änderungen an Seiten (Inhalt gespeichert, Block hinzugefügt, geändert, gelöscht, mit Benutzer), geänderte Bewertungen und gesendete Berichte. Oben stehen drei Wochendiagramme (Fehler und Hinweise, Erfüllungsgrad, Aktivität), darunter die Ereignisse, nach Kalenderwoche aufklappbar. Beim ersten Öffnen werden vorhandene Läufe und Bewertungen nachgetragen. Seitenänderungen aus früherer Zeit lassen sich nicht rekonstruieren.

**Chronik aufräumen.** Unter *Einstellungen → Daten → Chronik aufräumen* löschen Sie Einträge, die älter sind als die gewählte Zahl Monate (mit Bestätigung „LÖSCHEN“). Gelöscht wird nur die Chronik; die Wochenwerte der Diagramme und alle Bewertungen bleiben. Automatisch geht das unter *Einstellungen → Automatik → Chronik automatisch aufräumen*: Schalter einschalten, Monate wählen, **Speichern**. Aufgeräumt wird täglich um 4 Uhr (nur mit Systemcron). Standardmäßig ist er aus.

### Wochen- und Monatsbericht

Unter **Prüfbericht → Wochen- und Monatsbericht** sehen Sie, was in einer Woche oder einem Monat erreicht wurde: Erfüllungsgrad, Fehler und Hinweise mit Veränderung, behobene und neue Befunde, geprüfte und überarbeitete Seiten, bewertete Prüfschritte, ein Diagramm der Entwicklung und die nächsten Schritte. Wählen Sie den Zeitraum (letzte oder laufende Woche, letzter oder laufender Monat) und die Darstellung:

* **Für Kunden:** verständliche Sätze, keine Technik. Geeignet zum Weitergeben.
* **Intern:** zusätzlich die geänderten Seiten (wer, wann, danach neu geprüft?), die Bewertungen im Zeitraum und die Aktivität nach Benutzer.

Mit **Per E-Mail senden** geht der Bericht an die Empfänger der Einstellungen, mit **Drucken / als PDF speichern** erhalten Sie ein Dokument. Die E-Mail enthält die Diagramme ohne Bilder (als Balken), damit sie in jedem Mailprogramm erscheinen.

**Automatisch per E-Mail.** Unter *Einstellungen → Automatik → Wochen- und Monatsbericht per E-Mail* schalten Sie ein, ob montags der Wochenbericht und am 1. des Monats der Monatsbericht gesendet wird, in welcher Darstellung und an wen (leer = Empfänger des Prüfberichts). Gesendet wird um 6 Uhr (nur mit Systemcron, wie die automatische Prüfung). Jeder Versand steht danach in der Chronik. Standardmäßig ist das aus.

## 5. Genaue Prüfung (axe-core und Sa11y)

**axe-core** (Deque, MPL 2.0, Version 4.14, mitgeliefert unter `assets/axe.min.js`) ist die Standardquelle der Genauen Prüfung und braucht **nichts außer diesem AddOn**: Es läuft im Browser der prüfenden Person, sobald diese unter **Website → Prüfen → Genaue Prüfung** den Lauf startet. Die Seiten werden nacheinander unsichtbar im Backend-Fenster geladen, axe prüft sie im gerenderten Zustand (Kontraste, ARIA, Sichtbarkeit, Formulare, Überschriften, Tabellen u. a., Regeln WCAG 2.0 bis 2.2 A/AA und Best Practice, auf Deutsch) und schickt das Ergebnis an den BITV-Test. Jede Regel ist einem BITV-Prüfschritt zugeordnet; nicht zugeordnete Regeln erscheinen mit der Meldung von axe.

- Einschalten: **Einstellungen → Genaue Prüfung → „axe-core im Browser verwenden“** (Standard: an).
- Voraussetzungen: Sie sind im Backend **angemeldet**, haben das Recht `bitv_test[frontend]`, Frontend und Backend liegen auf **derselben Domain**.
- Grenzen: Die Prüfung läuft nur, solange das Fenster offen ist (nicht nachts per Cronjob). Automatische Prüfung findet nur einen Teil der Probleme; die manuelle Prüfung bleibt nötig. Externe Prüfwerkzeuge können ihre Ergebnisse über die API liefern (Abschnitt 9).
- axe-core und Sa11y können zusammen laufen: Die Ergebnisse beider Quellen stehen nebeneinander, ein neuer Lauf ersetzt je Quelle nur die eigenen Befunde.
- Meldet die Genaue Prüfung denselben Fehler am selben Element wie die Schnellprüfung, zählt er in Dashboard, Befunden, Sitemap und Artikel nur einmal. Unter **Befunde** mit der Quelle „Genaue Prüfung“, im Prüfbericht und in der API stehen weiterhin alle Ergebnisse je Quelle. Im Zweifel (zum Beispiel wenn JavaScript das Element verändert) bleiben beide Befunde stehen.
- Ausgeblendete Bereiche (**Ausschlüsse und Befunde → Ausgeblendete Bereiche (CSS)**, zum Beispiel `.sa11y-ignore`) gelten auch für axe.

### Sa11y (optional, zusätzlich)


Der Server-Lauf liest nur das HTML. Was erst der Browser sieht, erkennt axe-core (siehe oben); **Sa11y** liefert zusätzlich Hinweise wie optisch gestaltete Überschriften und Fake-Listen. **FOR Sa11y ist keine Voraussetzung.** Ohne Sa11y entfallen nur die Browser-Ergebnisse.

Einmalig:

1. **FOR Sa11y** installieren und aktivieren.
2. In FOR Sa11y **„Automatisch einbinden“** einschalten (oder Sa11y im Template einbinden).
3. In FOR Sa11y das **Developer-Plugin** einschalten, sonst fehlen die Entwicklerprüfungen (Labels, Buttons, IDs, tabindex, Zoom).
4. Im BITV-Test unter **Einstellungen → Genaue Prüfung** das Einsammeln eingeschaltet lassen (Standard).
5. Prüfen Sie unter **Website → Prüfen → Genaue Prüfung** den Bereich **„Voraussetzungen“** (klappt auf, wenn etwas fehlt). Alle Zeilen sollten ein Häkchen haben.

Voraussetzungen im Betrieb: Frontend und Backend auf **derselben Domain**, der Prüfende ist **angemeldet** und hat das Recht `bitv_test[frontend]`.

**Wann werden Ergebnisse gespeichert?** Nur im Sammellauf (Website → Prüfen → Genaue Prüfung). Ein normaler Seitenaufruf überschreibt gespeicherte Ergebnisse nicht. Wer das alte Verhalten möchte, schaltet „Auch beim normalen Seitenaufruf einsammeln“ ein (nicht empfohlen). Das Ergebnis einer Seite ersetzt jeweils das vorherige.

### Gewollte Treffer ausblenden (`sa11y-ignore`)

Manche Sa11y-Hinweise sind Absicht. Beispiel: Ein Teaser ist als Ganzes ein Link, „Mehr erfahren“ ist darin nur ein optischer Hinweis (mit `aria-hidden`) und bewusst unterstrichen. Sa11y meldet das als „Unterstrichener Text (wirkt wie ein Link)“.

1. Geben Sie dem Element im **Template oder Baustein** (nicht auf der einzelnen Seite) die Klasse `sa11y-ignore`, zum Beispiel `<span class="sa11y-ignore underline …">Mehr erfahren</span>`.
2. Die Klasse steht standardmäßig in der Ausschlussliste (**Ausschlüsse und Befunde → Ausgeblendete Bereiche (CSS)** und in der Konfiguration von FOR Sa11y).
3. Setzen Sie sie nur im gemeinsamen Baustein, damit sie für alle gleichen Elemente gilt.
4. Der nächste Lauf zeigt den Treffer nicht mehr.

`sa11y-ignore` blendet **alle** Sa11y-Prüfungen für das Element aus, nicht nur eine. Verwenden Sie es nur für Elemente, die Sie bewusst geprüft haben (rein dekorative, vor Screenreadern verborgene Textteile), nicht für echte Inhalte oder Bedienelemente. Die Bereiche werden im Prüfbericht genannt.

## 6. Sicherung und Übernahme

Unter **Einstellungen → Daten** laden Sie Bewertungen (mit Bearbeiter, Datum, Quelle, Notiz), Verlauf, Medienbewertungen, Erklärung und Einstellungen als **JSON-Datei** herunter. Die Datei lässt sich auf einer anderen Website (zum Beispiel von DEV auf LIVE) oder nach einer Neuinstallation wieder einspielen.

- Prüfschritte werden über ihre **Nummer** zugeordnet, nicht über Datenbank-IDs. Unbekannte Schritte werden übersprungen.
- Beim Übernehmen werden vorhandene Bewertungen, Verlauf und Medienbewertungen **ersetzt**. Zur Bestätigung ist „ÜBERNEHMEN“ einzutippen. Erklärung und Einstellungen lassen sich abwählen.
- Die Datei wird vor dem Ersetzen vollständig geprüft. Enthält sie keine gültige Bewertung (leere oder falsche Datei), bricht die Übernahme ab und **es wird nichts gelöscht**. Das Ersetzen läuft in einer Transaktion; bei einem Fehler bleibt der alte Stand erhalten. Übernommene Einstellungen gelten nur innerhalb der Grenzen des Formulars (zum Beispiel höchstens 2000 Seiten, Zeitlimit 3 bis 60 Sekunden).
- Befunde und Prüfläufe gehören nicht zur Sicherung, ein neuer Lauf erzeugt sie wieder.
- Bearbeiter werden über den Benutzernamen zugeordnet. Gibt es ihn auf der Zielwebsite nicht, steht der übernehmende Benutzer.
- **Zurücksetzen** löscht alle Bewertungen, Befunde und den Verlauf und verlangt die Eingabe „ZURÜCKSETZEN“. Vorher eine Sicherung ziehen.

**API:** `GET bitv/export` liefert dieselbe Datei, `POST bitv/import` nimmt sie im Request-Body entgegen (Parameter `config=1` übernimmt zusätzlich Erklärung und Einstellungen). Beide Routen haben einen eigenen Scope (`bitv/export`, `bitv/import`). `bitv/steps` enthält auch `reviewer` und `review_date`.

## 7. So wird gerechnet

**Erfüllungsgrad (Prozentwert).** Eine interne Fortschrittsanzeige: erreichte Punkte geteilt durch **alle anwendbaren Prüfschritte**. Punkte: erfüllt 100, eher erfüllt 75, teilweise 50, eher nicht 25, nicht erfüllt 0. Noch nicht geprüfte Schritte zählen 0, „nicht anwendbar“ zählt nicht mit. Beispiel: 4 von 108 Schritten mit „erfüllt“ ergeben 4 %, nicht 100 %.

**Konformität (BIK-Logik).** Ein Schritt ist erfüllt, wenn er „erfüllt“ oder „eher erfüllt“ ist. Alle anwendbaren Schritte müssen erfüllt sein. Das Dashboard zeigt „x nicht erfüllt, y offen, z erfüllt“. Für eine reine Website kennzeichnet der Knopf **„Reine Website: Kapitel 5–7, 11, 12 als nicht anwendbar“** die noch unbewerteten Schritte aus diesen EN-Kapiteln.

**Automatische Vorbewertung.** Sie wertet nie auf: Ohne Befund bleibt ein Schritt ungeprüft (Ausnahme: formal vollständig prüfbare Schritte wie die Sprachangabe). Ein Fehler führt höchstens zu „teilweise erfüllt“, bei vielen betroffenen Seiten zu „eher nicht“ oder „nicht erfüllt“. Abgebrochene Läufe bewerten nicht. **Eine eigene Bewertung hat immer Vorrang.**

**Grenzen.** Der Erfüllungsgrad bildet nur die erfassten Prüfschritte ab. Er ist keine Aussage, dass die Website BITV 2.0, WCAG oder EN 301 549 erfüllt, und ersetzt weder manuelle Prüfung noch rechtliche Einordnung.

## 8. Erklärung zur Barrierefreiheit im Frontend

Die Erklärung wird unter **Erklärung** erstellt (BITV-Vorlage für öffentliche Stellen, BFSG-Vorlage für private Anbieter). Fünf Reiter (Website, Inhalte, Erstellung, Rückmeldung, Freigabe) führen durch die Angaben, rechts steht die Vorschau. Nach der Freigabe geben Sie sie im Frontend mit dem Modul **„Barrierefreiheitserklärung“** aus oder ohne Modul über Platzhalter in jedem Editor: `{{bitv_erklaerung}}` fügt den Text ein, `{{bitv_erklaerung_titel}}` die Überschrift. Ohne Freigabe bleiben beide leer.

**Mehrere Sprachen:** Die Erklärung gibt es je Sprache, und die Platzhalter (`{{bitv_erklaerung}}`, `{{bitv_erklaerung_titel}}`) liefern in jeder Seite die Erklärung der Sprache dieser Seite. Aus der Hauptsprache wird nichts übernommen: Eine weitere Sprache bleibt leer, bis sie dort eigene Angaben hat und freigegeben ist. Schreiben Sie die Texte in der jeweiligen Sprache (zum Beispiel den deutschen Text kopieren und übersetzen). Die festen Sätze und Überschriften der Vorlage sind bisher nur deutsch. „Aus Prüfergebnissen vorbelegen“ und „Als HTML-Datei laden“ gelten ebenfalls nur für die gewählte Sprache.

„Aus Prüfergebnissen vorbelegen“ übernimmt nur **manuell bestätigte** Mängel und schreibt sie für Besucher verständlich auf. Die Texte stehen im Prüfkatalog (Feld `declaration_text`, Konstante `BitvCatalog::DECLARATION_TEXTS`) für alle WCAG-Schritte der Stufen A und AA und die vier Pflichtangaben. Schritte ohne Text erscheinen mit ihrem Titel.

## 9. Schnittstelle (API)

Über die Schnittstelle lässt sich alles abholen, was Sie im Backend sehen: den Stand, den Prüfbericht, die Prüfschritte, die Befunde und die **Chronik**. Sie können damit zum Beispiel ein Dashboard füttern, die Werte in ein Berichtswerkzeug übernehmen, einen Prüflauf von einem anderen System aus starten oder die Daten in einem Skript auswerten. Alle Abrufe sind **abgesichert**: Ohne gültigen Token geht nichts.

### 9.1 Voraussetzungen und Token anlegen

1. Das AddOn **API** (FriendsOfREDAXO) muss installiert und aktiv sein. Ohne dieses AddOn gibt es keine Schnittstelle; unter *Einstellungen → Automatik → Externer Abruf* steht dann ein entsprechender Hinweis.
2. Gehen Sie im Backend zu **API → Token** und legen Sie ein neues Token an. Geben Sie ihm einen Namen, der zeigt, wofür es gedacht ist (zum Beispiel „Kundenportal“ oder „Wochenwerte Dashboard“).
3. Wählen Sie unter **Rechte (Scopes)** nur die Abrufe aus, die das Token braucht (Liste unten). Ein Token für ein Diagramm braucht zum Beispiel nur `bitv/events`.
4. Kopieren Sie das Token und bewahren Sie es wie ein Passwort auf. Wer das Token hat, darf alles, was seine Rechte erlauben. Geben Sie es nie weiter und tragen Sie es nie in öffentlichen Code oder in Chats ein.
5. Verwenden Sie die Schnittstelle nur über **https**, damit das Token nicht im Klartext durch das Netz geht.

### 9.2 So rufen Sie die Schnittstelle auf

Jeder Abruf besteht aus der Adresse Ihrer Website, dem Pfad `/api/bitv/…` und dem Token im Kopf der Anfrage:

```
Adresse:   https://IHRE-DOMAIN/api/bitv/status
Kopfzeile: Authorization: Bearer IHR_TOKEN
```

Beispiel mit `curl` (Terminal):

```
curl -H "Authorization: Bearer IHR_TOKEN" "https://IHRE-DOMAIN/api/bitv/status"
```

Beispiel in JavaScript:

```
const antwort = await fetch('https://IHRE-DOMAIN/api/bitv/events/weekly?weeks=12', {
  headers: { Authorization: 'Bearer IHR_TOKEN' }
});
const wochen = (await antwort.json()).data;
```

Parameter hängen Sie an die Adresse an, getrennt durch `&`: `…/events?type=scan&from=2026-11-01&per_page=50`. Zeichen wie Leerzeichen oder Umlaute in Suchtexten müssen in der Adresse kodiert werden (`curl` erledigt das mit `--get --data-urlencode "q=Ihr Text"`).

### 9.3 Übersicht: Abrufe und Rechte

| Recht (Scope) | Abruf | Was er liefert |
|---|---|---|
| `bitv/status` | `GET /api/bitv/status` | Kurzstand: Erfüllungsgrad, Prüffortschritt je Prinzip, letzter automatischer Lauf |
| `bitv/report` | `GET /api/bitv/report` | Prüfbericht als JSON, mit `?format=html` als fertiges Berichtsblatt |
| `bitv/steps` | `GET /api/bitv/steps` | Alle Prüfschritte mit Bewertung, Quelle, Notiz und Prüfer (JSON oder CSV) |
| `bitv/findings` | `GET /api/bitv/findings` | Befunde des letzten Gesamtlaufs (JSON oder CSV), auch die der Genauen Prüfung |
| `bitv/events` | `GET /api/bitv/events` | **Chronik**: Läufe, Einzelprüfungen, Seitenänderungen, Bewertungen (JSON oder CSV) |
| `bitv/events` | `GET /api/bitv/events/weekly` | **Wochenwerte** für Diagramme (gleiches Recht wie die Chronik) |
| `bitv/reports` | `GET /api/bitv/reports` | **Wochen- oder Monatsbericht** (JSON oder fertiges HTML-Blatt) |
| `bitv/scan` | `POST /api/bitv/scan` | Startet einen Prüflauf |
| `bitv/urls` (auch mit `bitv/status`) | `GET /api/bitv/urls` | Seitenliste für **externe Prüfer** (optional) |
| `bitv/browser` | `POST /api/bitv/browser` | Nimmt Ergebnisse der Genauen Prüfung **von außen** an (optional) |
| `bitv/export` | `GET /api/bitv/export` | Sicherung der Bewertungen, der Erklärung und der Einstellungen (JSON) |
| `bitv/import` | `POST /api/bitv/import` | Spielt eine Sicherung ein (ersetzt vorhandene Bewertungen!) |

### 9.4 Die Abrufe im Einzelnen

#### Kurzstand: `GET /api/bitv/status`

Keine Parameter. Antwort (gekürzt):

```
{
  "generated_at": "2026-11-24T13:34:55+01:00",
  "addon_version": "0.57.0",
  "site": "Beispiel-Website",
  "overall":   { "total": 65, "checked": 5, "rated": 4, "applicable": 64, "met": 2, "notMet": 2, "open": 60, "quota": 5 },
  "principles": [ { "key": "1_perceivable", "label": "Wahrnehmbar", "total": 30, "checked": 3, "quota": 5, … } ],
  "scan": { "id": 75, "started_at": "2026-11-24 13:15:13", "urls_done": 100, "urls_total": 429,
            "findings": { "error": 6, "warning": 33, "info": 22, "new": 1 } },
  "browser": { "pages": 136, "errors": 109, "warnings": 524 }
}
```

`quota` ist der **Erfüllungsgrad in Prozent** (Fortschrittswert, keine Konformitätsaussage). `scan` beschreibt den letzten Gesamtlauf (Schnellprüfung), `browser` die gespeicherten Ergebnisse der Genauen Prüfung. Das Feld `limits` erinnert daran, dass automatische Prüfungen die manuelle Prüfung nicht ersetzen.

#### Prüfbericht: `GET /api/bitv/report`

| Parameter | Bedeutung |
|---|---|
| `format` | `json` (Standard) oder `html`. `html` liefert das fertige Berichtsblatt, wie es auch per E-Mail verschickt wird. |

Das JSON enthält dieselben Felder wie der Kurzstand und zusätzlich `rules` (häufigste Befunde mit Lösungsvorschlag), `open` (offene Punkte) und `scope` (was geprüft wurde).

#### Prüfschritte: `GET /api/bitv/steps`

| Parameter | Bedeutung |
|---|---|
| `format` | `json` (Standard) oder `csv` |

Je Prüfschritt: `number` (zum Beispiel `9.1.1.1b`), `wcag`, `level`, `principle`, `title`, `checked`, `rating` (`passed`, `mostly_passed`, `partially_passed`, `mostly_failed`, `failed`, `not_applicable`), `rating_label`, `score`, `source` (`manual` oder `auto`), `notes`, `reviewer`, `review_date`.

#### Befunde: `GET /api/bitv/findings`

| Parameter | Bedeutung |
|---|---|
| `source` | leer = Schnellprüfung (Server); `browser` = Ergebnisse der Genauen Prüfung |
| `severity` | `error`, `warning` oder `info` |
| `step` | Prüfschritt, zum Beispiel `9.1.3.1a` |
| `url` | genaue Seitenadresse |
| `format` | `json` (Standard) oder `csv` |
| `page`, `per_page` | Seite und Zahl der Einträge je Seite (Standard 100, höchstens 500) |

Je Befund: `severity`, `rule`, `title`, `step`, `url`, `article_id`, `selector` (Stelle im HTML), `snippet` (HTML-Ausschnitt), `message`, `new` (neu seit dem Lauf davor). Die Antwort enthält zusätzlich `meta` mit `total`, `page`, `per_page` und `scan_id`.

#### Chronik: `GET /api/bitv/events`

Die Chronik hält fest, **was wann passiert ist**: abgeschlossene Gesamtläufe, Einzelprüfungen, Änderungen an Seiten (Inhalt gespeichert, Block hinzugefügt, geändert oder gelöscht) und geänderte Bewertungen. Neueste Einträge zuerst.

| Parameter | Bedeutung |
|---|---|
| `type` | `scan` (Gesamtlauf), `check` (Einzelprüfung), `changed` (Seite geändert), `rating` (Bewertung), `report` (Bericht) |
| `article` | nur Ereignisse zu diesem Artikel (Artikel-ID) |
| `from`, `to` | Zeitraum, Datum im Format `JJJJ-MM-TT` (beide Tage eingeschlossen) |
| `after_id` | nur Ereignisse mit größerer ID als diese Zahl: So holt ein anderes System in Abständen nur das Neue ab (die höchste bisher bekannte ID merken) |
| `q` | Suchtext in Adresse, Benutzer und Angaben |
| `format` | `json` (Standard) oder `csv` |
| `page`, `per_page` | Seite und Zahl der Einträge je Seite (Standard 100, höchstens 500; bei CSV bis 5000 auf einmal) |

Ungültige Angaben bei `type`, `from` oder `to` beantwortet die Schnittstelle mit **400** und nennt den Grund, statt den Filter still zu ignorieren. Zu jedem Ereignis gehören `article_name` (bleibt auch nach dem Löschen des Artikels lesbar, sofern er beim Ereignis schon gespeichert wurde) und bei Seitenänderungen die Sprache. Der Bericht im Modus `customer` enthält keine Benutzernamen.

Beispiel: alle Gesamtläufe im November.

```
curl -H "Authorization: Bearer IHR_TOKEN" \
  "https://IHRE-DOMAIN/api/bitv/events?type=scan&from=2026-11-01&to=2026-11-30"
```

Antwort (gekürzt):

```
{
  "data": [
    { "id": 49,
      "occurred_at": "2026-11-24T13:15:25+01:00",
      "type": "scan", "type_label": "Gesamtlauf",
      "article_id": null, "article_name": null, "url": null,
      "scan_id": 75, "user": null,
      "data": { "trigger": "manuell", "urls": 100, "findings": 61, "new": 1, "fixed": 12 } }
  ],
  "meta": { "total": 126, "page": 1, "per_page": 100 }
}
```

Was in `data` steht, hängt von der Art ab:

| `type` | Angaben in `data` |
|---|---|
| `scan` | `trigger` (`manuell`, `cron`, `api`), `urls` (geprüfte Seiten), `findings` (Befunde), `new` (neu im Vergleich zum Lauf davor), `fixed` (behoben im Vergleich zum Lauf davor) |
| `check` | `errors`, `warnings`, `findings` der Einzelprüfung; `article_id` und `url` nennen die Seite |
| `changed` | `how`: `ART_UPDATED` (Seite gespeichert), `SLICE_ADDED`, `SLICE_UPDATED`, `SLICE_DELETED` (Block hinzugefügt, geändert, gelöscht); `user` nennt, wer geändert hat |
| `rating` | `number` und `title` des Prüfschritts, `old` und `new` (Bewertung davor und danach), `note` (Notiz geändert), `source` (`manual` oder `auto`) |

Die Chronik enthält zusätzlich Einträge, die beim Einspielen dieser Version aus vorhandenen Läufen und Bewertungen nachgetragen wurden. Seitenänderungen aus früherer Zeit gibt es nicht.

#### Wochenwerte: `GET /api/bitv/events/weekly`

Liefert die Werte, aus denen die Diagramme der Chronik gezeichnet werden: je Kalenderwoche den Stand am Ende der Woche und die Zahl der Ereignisse je Art. Es gilt dasselbe Recht wie für die Chronik (`bitv/events`).

| Parameter | Bedeutung |
|---|---|
| `weeks` | Zahl der Wochen, 2 bis 52 (Standard 12) |

```
{
  "data": [
    { "week": "KW 47", "start": "2026-11-16", "end": "2026-11-22",
      "quota": 4, "errors": 4, "warnings": 30,
      "events": { "scan": 1, "check": 3, "changed": 12, "rating": 8, "report": 0 } }
  ],
  "meta": { "weeks": 12 }
}
```

`quota`, `errors` und `warnings` sind der letzte bekannte Tagesstand der Woche. Wochen vor dem ersten gespeicherten Stand haben dort `null`. Tagesstände werden seit der Einführung dieser Funktion gespeichert, ältere Wochen sind daher oft leer.

#### Wochen- und Monatsbericht: `GET /api/bitv/reports`

Liefert denselben Bericht wie die Seite *Prüfbericht → Wochen- und Monatsbericht*.

| Parameter | Bedeutung |
|---|---|
| `period` | `week` (Standard) oder `month` |
| `which` | `last` (Standard: der vollständige Zeitraum davor) oder `this` (der laufende Zeitraum) |
| `mode` | `customer` (Standard, für Kunden) oder `internal` (mit Einzelheiten) |
| `format` | `json` (Standard) oder `html` (fertiges Berichtsblatt zum Einbetten oder Drucken) |

Das JSON enthält unter `data`: `range` (Zeitraum), `start` und `end` (Erfüllungsgrad, Fehler, Hinweise am Anfang und Ende), `series` (Tageswerte für ein Diagramm), `counts` (Zahl der Ereignisse je Art), `fixed` und `new` (behobene und neue Befunde), `urls` (Seiten des letzten Laufs), `pages` (geänderte Seiten mit `rechecked`: danach neu geprüft?), `ratings` (Bewertungen im Zeitraum), `users` (Aktivität je Benutzer) und `openSteps` (noch nicht bewertete Prüfschritte).

```
curl -H "Authorization: Bearer IHR_TOKEN" \
  "https://IHRE-DOMAIN/api/bitv/reports?period=month&which=last&format=html" > monatsbericht.html
```

#### Prüflauf starten: `POST /api/bitv/scan`

Startet einen Gesamtlauf über die Schnellprüfung (bis zu 100 Sekunden; größere Läufe übernimmt der Cronjob). Keine Parameter. Antwort: `scan_id`, `status`, `urls_done`, `urls_total`, `findings`. Der Lauf erscheint danach in der Chronik als Gesamtlauf mit `trigger: api`.

```
curl -X POST -H "Authorization: Bearer IHR_TOKEN" "https://IHRE-DOMAIN/api/bitv/scan"
```

#### Externe Prüfer (optional): `GET /api/bitv/urls` und `POST /api/bitv/browser`

Für Werkzeuge, die die Seiten **außerhalb** von REDAXO prüfen, zum Beispiel ein Skript in einer Testumgebung oder ein anderes Prüfwerkzeug. Das AddOn selbst braucht sie nicht und arbeitet ohne sie wie bisher; es gibt keine Abhängigkeit von einem bestimmten Dienst.

* **`GET /api/bitv/urls`** liefert die Seiten, die das AddOn selbst prüfen würde (mit Ausschlüssen, Offline-Regel und Sprache). Je Seite: `url`, `article_id`, `clang`, `browser_checked_at` (letzte Genaue Prüfung), `changed_at` und `needs_check` (nie im Browser geprüft oder seitdem geändert, das Fragezeichen). `?only_changed=1` liefert nur diese Seiten. Recht `bitv/urls` oder `bitv/status`.
* **`POST /api/bitv/browser`** nimmt Ergebnisse an, im Body JSON: `url`, `source` (`axe` oder `sa11y`) und `items` (je Eintrag `test`, `type` = `error` oder `warning`, `message`, `selector`, optional `snippet`). Bei `axe` muss `test` mit `axe:` beginnen und die rohe axe-Regel-ID enthalten (zum Beispiel `axe:color-contrast`); die Zuordnung zu Prüfschritten übernimmt das AddOn. Es gelten dieselben Prüfungen wie im Browser: nur `http`/`https`, nur Adressen der eigenen Website, höchstens 200 Einträge, Anfrage höchstens 1 MB. Die Ergebnisse dieser Quelle für die Seite werden ersetzt, die der anderen Quelle bleiben. Recht `bitv/browser`.

Die Genaue Prüfung im Browser selbst (axe-core oder Sa11y) braucht diese Routen nicht. Auch das AddOn FOR Sa11y ist für die Routen **nicht** nötig: Sie nehmen fertige Ergebnisse an, egal womit sie erzeugt wurden. Nur das REDAXO-AddOn **API** muss aktiv sein.

#### Sicherung: `GET /api/bitv/export` und `POST /api/bitv/import`

`export` liefert dieselbe Datei wie *Einstellungen → Daten → Sicherung herunterladen*. `import` nimmt sie im Request-Body entgegen und **ersetzt** die vorhandenen Bewertungen, den Verlauf und die Medienbewertungen. Mit `?config=1` werden zusätzlich die Erklärung und die Einstellungen übernommen. Der Body darf höchstens 5 MB groß sein. Antwort bei Erfolg: `{ "imported": { … } }` mit den Zahlen der übernommenen Einträge.

```
curl -X POST -H "Authorization: Bearer IHR_TOKEN" --data-binary @bitv-sicherung.json \
  "https://IHRE-DOMAIN/api/bitv/import?config=1"
```

### 9.5 Formate

* **JSON** (Standard): UTF-8, gut lesbar eingerückt, Umlaute unverändert. Listen stehen unter `data`, Seitenangaben unter `meta`.
* **CSV** (`?format=csv`): UTF-8 mit Kennzeichnung (BOM), Trennzeichen **Semikolon**. Excel öffnet die Datei direkt.
* **HTML** (`?format=html` beim Prüfbericht): ein eigenständiges Berichtsblatt, geeignet zum Einbetten oder Drucken.

### 9.6 Fehler und Hinweise

| Antwort | Bedeutung |
|---|---|
| `401` mit `{"error":"Authorization failed"}` | Das Token fehlt, ist falsch oder abgelaufen, oder ihm fehlt das nötige Recht (zum Beispiel `bitv/steps`). Rechte ergänzen Sie im Backend unter **API → Token**. |
| `400` bei `import` | Die Datei ist kein gültiges JSON oder keine Sicherung dieses AddOns. |
| `413` bei `import` | Die Sicherung ist größer als 5 MB. |
| `500` | Etwas ist serverseitig schiefgegangen. Näheres steht im System-Log von REDAXO (Backend → System → Log). |

Die Abrufe antworten immer ohne Zwischenspeicherung (`Cache-Control: no-store`), Sie sehen also stets den aktuellen Stand.

### 9.7 Typische Aufgaben

* **Diagramm der letzten 12 Wochen in einem eigenen Dashboard:** `GET /api/bitv/events/weekly?weeks=12`, Recht `bitv/events`.
* **Alle offenen Fehler an ein Ticketsystem übergeben:** `GET /api/bitv/findings?severity=error&format=csv`, Recht `bitv/findings`.
* **Was hat sich diese Woche an der Seite getan?** `GET /api/bitv/events?from=2026-11-23&to=2026-11-29`, Recht `bitv/events`. Mit `type=changed` sehen Sie nur die Seitenänderungen, mit `article=33` nur die zu einem Artikel.
* **Jede Nacht automatisch prüfen lassen, ohne den Cronjob des AddOns:** Ein eigener Systemcron ruft `POST /api/bitv/scan` auf. Das Recht `bitv/scan` genügt.
* **Monatsbericht automatisch in ein eigenes Kundenportal übernehmen:** `GET /api/bitv/reports?period=month&format=html`, Recht `bitv/reports`.
* **Stand für eine Statusanzeige auf einer anderen Website:** `GET /api/bitv/status`, Recht `bitv/status`. Zeigen Sie nur die Zahlen, keine Befunde, wenn die Anzeige öffentlich ist.

### 9.8 Sicherheit

* Vergeben Sie je Zweck **ein eigenes Token mit möglichst wenigen Rechten**. Ein Token zum Lesen von Diagrammen braucht weder `bitv/scan` noch `bitv/import`.
* Tragen Sie Tokens nie in JavaScript ein, das im Frontend ausgeliefert wird: Jeder Besucher könnte sie lesen. Rufen Sie die Schnittstelle von einem Server oder aus einem geschützten Werkzeug auf.
* Die Befunde nennen Adressen, Stellen im HTML und Prüfergebnisse. Behandeln Sie sie vertraulich, wenn Ihre Website noch nicht öffentlich ist.
* Löschen Sie Tokens, die nicht mehr gebraucht werden.

### Fragezeichen: Seite nach der Prüfung geändert

Ändert jemand eine Seite (Inhalt speichern, Block hinzufügen, ändern, löschen, online oder offline schalten), stimmt ihr Prüfstand nicht mehr. Das AddOn vergleicht deshalb die Änderungszeit der Seite mit dem Zeitpunkt ihrer letzten Prüfung und zeigt ein **Fragezeichen**:

* im Reiter **Barrierefreiheit** im Artikel (mit Hinweis und dem Knopf „Diese Seite jetzt prüfen“),
* in der **Strukturverwaltung** (bei Kategorien: „1 von 3 Seiten seit der Prüfung geändert“),
* in der **Sitemap** („? geändert“),
* auf dem **Dashboard** als Aufgabe („3 Seiten wurden seit der Prüfung geändert“),
* im **Prüfbericht** als Hinweis im Kopf.

Alte Ergebnisse der Genauen Prüfung (Browser) zählen nicht mehr mit, sobald die Seite danach geändert wurde. Es wird nichts automatisch neu geprüft; wer das möchte, schaltet *Einstellungen → Prüfumfang → „Nach dem Speichern eines Artikels diese Seite automatisch prüfen“* ein (prüft mit dem Server nach der Antwort, ohne den Editor aufzuhalten; die Genaue Prüfung im Browser lässt sich nicht automatisch starten).

### Medien direkt in der Liste bearbeiten

Unter **Website → Medien** sind Titel und Alt-Text Eingabefelder. Änderungen werden automatisch in den Medienpool gespeichert (Alt-Feld wie in den Einstellungen gewählt, Standard `meta_alt`), ebenso „Dekoratives Bild“. Es gelten die Rechte des Medienpools: Admins oder Benutzer mit Recht für die Kategorie der Datei. Ein Klick auf den Dateinamen öffnet den Medienpool im Fenster; nach dem Schließen lädt die Liste neu. Der Befund einer Zeile wird nach dem Speichern nachgeführt.

## 10. Mehrsprachige Websites

Hat die Website mehr als eine Sprache, ist **jede Sprache ein eigener Prüfstand**. So kann Deutsch fertig und veröffentlicht sein, während Englisch noch geprüft wird. Bei Websites mit nur einer Sprache ändert sich nichts: Es gibt keinen Sprachwähler und keine Sprachangaben.

- **Sprachwähler:** Oben auf den Seiten des AddOns steht derselbe Sprachwähler wie in der Strukturverwaltung (der Parameter `clang`). Die gewählte Sprache gilt für Dashboard, Website prüfen, Befunde, Prüfschritte, Bericht, Chronik, Erklärung und die Einstellungen „Prüfumfang“ und „Daten“. Jeder Link behält die Sprache. Auf den Prüfschritt-Seiten steht ausdrücklich „Geprüft wird: …“.
- **Was je Sprache getrennt ist:** Bewertungen der Prüfschritte (auch die automatischen), Verlauf, Tagesstand, Prüfläufe, Befunde, Prüfberichte und die Erklärung zur Barrierefreiheit. Der Prüfschritt-Katalog und die Medienbewertung (PDF, Video) sind für alle Sprachen gleich.
- **Prüfläufe:** Ein Lauf prüft genau eine Sprache. Gleichzeitig läuft nur ein Lauf. Der Cronjob prüft nacheinander alle Sprachen oder nur die unter Einstellungen → Automatik gewählten („Sprachen im Cronjob und Bericht“; so lässt sich eine Sprache ausnehmen, solange sie nicht fertig ist).
- **Berichte:** Der Prüfbericht gilt für die gewählte Sprache. „Bericht aller Sprachen“ zeigt je Sprache ein Blatt. Die Cronjob-Mails und der Wochen- und Monatsbericht sind **eine Mail mit einem Abschnitt je Sprache**.
- **Dashboard:** Die Kennzahlen gelten für die gewählte Sprache. „Stand je Sprache“ zeigt alle Sprachen mit Link.
- **Befunde:** Jede Seite hat einen Sprach-Chip (zum Beispiel EN).
- **Erklärung zur Barrierefreiheit:** Jede Sprache pflegt und veröffentlicht ihre Erklärung selbst. Ist sie in einer weiteren Sprache nicht veröffentlicht oder ohne eigene Angaben, bleibt der Platzhalter im Frontend leer (es erscheint nie der deutsche Text). Die Hauptsprache behält ihre bisherigen Einstellungen.
- **Alt-Feld des Medienpools:** Unter Einstellungen → Prüfumfang gibt es je weiterer Sprache ein eigenes Alt-Feld (leer = wie das Hauptfeld). Die Medienliste meldet fehlende Alt-Texte je Sprache.
- **Zurücksetzen:** Unter Einstellungen → Daten gibt es „nur diese Sprache“ und „alle Sprachen“.
- **Update:** Beim ersten Aufruf nach dem Update gehören alle bisherigen Bewertungen, der Verlauf und die Tagesstände zur ersten Sprache der Website. Für jede weitere Sprache entsteht der Prüfstand beim ersten Zugriff. Nichts wird gelöscht.
- **API:** Ohne Angabe liefert die Schnittstelle die Hauptsprache, bestehende Auswertungen bleiben also gleich. Mit `clang` (ID oder Kürzel, zum Beispiel `clang=en`) wählt man eine andere Sprache. `clang=all` gibt es nur bei `findings`, `urls` und `events`. Ein unbekannter Wert liefert HTTP 400. `urls` und `findings?source=browser` liefern ohne Angabe nur noch die Hauptsprache (vorher alle Sprachen).

## 11. Technische Hinweise

- Der Stand der Einzelprüfung je Artikel steht in der Tabelle `bitv_test_rescan`.
- Läufe legen ihren Zwischenstand als `run_<id>.json` (und eine `.lock`-Datei) im Datenordner des AddOns ab; die Dateien beendeter Läufe werden aufgeräumt, die Deinstallation löscht den Ordner.
- Die Spalte in der Strukturverwaltung wird nachträglich in das HTML der Strukturseite eingefügt (`OUTPUT_FILTER`). Ändert sich diese Seite in einem größeren REDAXO-Update, muss die Spalte gegebenenfalls nachgezogen werden.
- Die alten Klassennamen (`BitvDeclaration` ohne Namensraum und `Getaweb\BitvTest`) gibt es nicht mehr. Eigener Code schreibt `\FriendsOfRedaxo\BitvTest\BitvDeclaration`.
- Tests ohne weitere Abhängigkeiten: `php tests/run.php` im Ordner des AddOns.
- Der Verlauf speichert je Tag einen Stand (Erfüllungsgrad und Fehlerzahl) für die Entwicklungsansicht im Prüfbericht.
