# Konzept: BITV-2.0-Test-Addon für REDAXO

## Ziel

Ein REDAXO-Addon zur automatisierten und manuellen Prüfung, Überwachung und Dokumentation der Barrierefreiheit von Websites. Es richtet sich an Entwickler, Agenturen und Websitebetreiber.

> **Wichtig:** Automatisierte Tests können keine vollständige Konformität mit BITV 2.0, WCAG oder EN 301 549 nachweisen. Der Bericht muss Prüfgrenzen und noch erforderliche manuelle Tests klar benennen.

## 1. Prüfungen starten

- Einzelne Frontend-URL prüfen
- Ganze Website crawlen und prüfen
- Prüfungen per Cronjob planen
- Prüfungen über eine authentifizierte REST-API starten
- Prüfung direkt aus einem REDAXO-Artikel heraus
- Optional nach Veröffentlichung oder Artikeländerung prüfen
- URLs aus XML-Sitemaps importieren
- URLs manuell hinzufügen
- Sprachversionen und mehrere Domains getrennt behandeln
- Nur geänderte Seiten erneut prüfen, soweit zuverlässig erkennbar
- Umfangreiche Prüfungen als Hintergrundjobs mit Fortschrittsanzeige ausführen

## 2. Konfiguration und Ausschlüsse

### Inhalte und Dateitypen

Für folgende Inhalte separate Schalter vorsehen:

- HTML-Seiten / REDAXO-Artikel
- YForm-Detailseiten
- PDFs
- Bilder
- SVG-Dateien
- Formulare
- Videos
- Externe URLs und Links

### Ausschlüsse

- Einzelne Artikel
- Kategorien inklusive Unterkategorien
- URL-Muster und Pfade
- Domains und Sprachversionen
- Dateitypen
- Geschützte Bereiche
- Bestimmte CSS-Selektoren (mit Dokumentation im Bericht)

### Einstellungen

- Maximale Anzahl URLs und Crawling-Tiefe
- Anzahl paralleler Prüfungen und Rate-Limit
- Zeitlimits, Wiederholungsversuche und Fehlerbehandlung
- JavaScript-Rendering an/aus
- Viewport-Größen und Geräteprofile
- Prüfintervalle: täglich, wöchentlich, monatlich
- Prüfprofile und Standards
- Berichtsaufbewahrung und Datenbereinigung
- Optional authentifizierte Prüfungen mit sicher hinterlegten Zugangsdaten

## 3. Automatische Barrierefreiheitsprüfungen

Als Grundlage für HTML-Tests **axe-core** mit einem echten Browser (z. B. Playwright) einsetzen. Zusätzliche Regeln sind möglich; Ergebnisse müssen nach Regelquelle und Prüfstandard gekennzeichnet werden.

### HTML und Struktur

- Dokumentensprache
- Aussagekräftige Seitentitel
- Überschriften und Überschriftenhierarchie
- Landmarken und Seitenregionen
- Zugängliche Namen für Links und Bedienelemente
- Fehlerhafte ARIA-Rollen, -Attribute und -Referenzen
- Relevante semantische HTML-Probleme

### Bilder und SVG

- Fehlende oder ungeeignete Alternativtext-Kennzeichnung
- Bilder als Links ohne zugänglichen Namen
- SVG-Elemente mit fehlender oder fehlerhafter Beschriftung
- Optional KI-Vorschläge für Alternativtexte; redaktionelle Prüfung erforderlich

### Formulare

- Fehlende oder falsch zugeordnete Labels
- Pflichtfeldkennzeichnung
- Fehlermeldungen und deren Zuordnung
- Hilfetexte und ARIA-Verknüpfungen
- Prüfung verschiedener Formularzustände

### Kontraste und Bedienung

- Automatisch erkennbare Text- und UI-Kontraste
- Zugängliche Namen von Buttons
- Fokus- und Tastaturprobleme, soweit automatisierbar
- Modale Dialoge, Menüs und Akkordeons in verschiedenen Zuständen
- Weitere Aspekte als manuelle Prüfpunkte kennzeichnen

### PDF-Prüfung (separates Modul)

- Tags und Strukturinformationen
- Dokumentensprache und Titel
- Überschriftenstruktur
- Lesezeichen, sofern relevant
- Alternativtexte
- Hinweise zur Lesereihenfolge
- Nicht automatisch prüfbare Aspekte gesondert ausweisen

Die PDF-Prüfung benötigt eigene Werkzeuge; axe-core allein reicht dafür nicht aus.

## 4. Fehlerübersicht und Detailansicht

Dashboard mit:

- Anzahl geprüfter Seiten
- Fehlern nach Schweregrad und Regel
- Betroffenen Seiten und Komponenten
- Neuen, behobenen und wieder aufgetretenen Fehlern
- Prüfstatus, letztem Prüftermin und fehlgeschlagenen Tests
- Filtern nach Domain, Sprache, Kategorie, Artikel, WCAG-Kriterium und Status

### Fehlerdetails

Jeder Befund enthält möglichst:

- URL und Prüftermin
- Schweregrad und Prüfregel
- Betroffenes WCAG-Erfolgskriterium / Regelwerk
- DOM-Selektor und HTML-Ausschnitt
- Verständliche Problembeschreibung
- Konkreten Lösungsvorschlag
- Betroffenen REDAXO-Artikel und ggf. Slice/Modul
- Link zur Bearbeitung im REDAXO-Backend
- Optional Screenshot des betroffenen Elements
- Status, Kommentar und verantwortliche Person

### Fehler zusammenfassen

Gleiche Probleme auf vielen Seiten gruppieren, z. B. ein Fehler in der globalen Navigation auf 200 URLs. Trotzdem alle betroffenen URLs nachvollziehbar anzeigen.

## 5. REDAXO-Integration

- Zuordnung zu Artikeln, Kategorien und Sprachversionen
- Zuordnung zu Templates, Modulen und Slices, soweit technisch möglich
- Direkter Link zum betroffenen Artikel oder Slice
- Fehlerindikatoren in der Artikel- und Slice-Verwaltung
- Erkennung wiederverwendeter Komponenten wie Navigation, Footer, Teaser oder Formulare
- Optional Prüfmodus mit zusätzlichen HTML-Markierungen zur zuverlässigeren Zuordnung
- YForm-Inhalte und dynamische Detailseiten berücksichtigen

Die Zuordnung eines DOM-Elements zu einem REDAXO-Slice ist nicht immer eindeutig; unklare Zuordnungen müssen entsprechend markiert werden.

## 6. Lösungsvorschläge und optionale KI

### Ohne KI

- Regelbasierte Erklärungen
- Konkrete HTML- und ARIA-Beispiele
- Hinweise zu CSS, Fokus, Kontrasten und Formularen
- Links auf relevante Standards und Dokumentation

### Mit KI

- Fehler in verständlicher Sprache erklären
- HTML-, CSS-, Tailwind- und Alpine.js-Korrekturen vorschlagen
- Passende Alternativtexte vorschlagen
- Ähnliche Fehler gruppieren und mögliche Ursachen benennen
- Relevanten HTML-Kontext berücksichtigen

KI ist optional, konfigurierbar und darf nicht automatisch unkontrolliert Änderungen übernehmen. Datenschutz, Übermittlung von Inhalten und Kosten müssen transparent sein.

## 7. Berichte und Exporte

### PDF-Bericht

- Titelblatt mit Domain, Projekt und optional Agenturlogo
- Datum, Umfang und Methodik der Prüfung
- Verwendete Tools und Prüfprofile
- Zusammenfassung der Ergebnisse
- Fehlerverteilung nach Schweregrad und WCAG-Kriterium
- Liste betroffener URLs
- Detaillierte Befunde und Lösungsvorschläge
- Priorisierte Maßnahmen
- Ergebnisse manueller Prüfungen
- Vergleich zu früheren Prüfungen
- Explizite Grenzen der automatisierten Prüfung

### Berichtsvarianten

- **Technischer Bericht:** DOM-Selektoren, HTML, Regel-IDs, konkrete Korrekturen
- **Kundenbericht:** Verständliche Zusammenfassung, Prioritäten und Fortschritt

Weitere Exporte: CSV und JSON. Optional White-Label-Berichte mit eigenem Branding.

## 8. Monitoring und Historie

- Prüfläufe und Befunde dauerhaft speichern
- Neue, bestehende, behobene und erneut aufgetretene Fehler unterscheiden
- Zwei Prüfläufe vergleichen
- Zeitliche Entwicklung grafisch darstellen
- Fehler mit möglichst stabilen IDs wiedererkennen
- E-Mail-Benachrichtigung bei neuen kritischen Problemen
- Regelmäßige Zusammenfassungen
- Warnschwellwerte definieren
- Bewusst akzeptierte Befunde mit Begründung und Wiedervorlage dokumentieren

## 9. Manuelle Prüfungen

Manuelle Checklisten ergänzen automatisierte Ergebnisse, beispielsweise:

- Vollständige Tastaturbedienbarkeit
- Sichtbarkeit und sinnvolle Reihenfolge des Fokus
- Screenreader-Bedienung
- Zoom bei 200 % und Reflow bei 400 %
- Sinnvolle Linktexte und verständliche Inhalte
- Untertitel und Audiodeskription, soweit erforderlich
- Lesereihenfolge
- Verhalten dynamischer Bedienelemente

Status je Prüfpunkt:

- Bestanden
- Nicht bestanden
- Nicht anwendbar
- Nicht geprüft

Zusätzlich Prüfer, Datum, Kommentar, Screenshot und Nachprüfung erfassen.

## 10. Erweiterte Funktionen

- Verschiedene Viewports und responsive Zustände
- Prüfungen geschützter Seiten
- Prüfungen dynamischer Zustände (Menü offen, Dialog geöffnet, Formularfehler)
- Rollen und Rechte für Entwickler, Prüfer und Administratoren
- Webhooks für externe Systeme
- Projekt- und Domainvergleich
- Unterstützung bei Erstellung und Pflege einer Barrierefreiheitserklärung, ohne automatische Rechtskonformität zu behaupten
- Priorisierung nach Schwere, Anzahl betroffener Seiten und Bedeutung der Komponente
- Optional Verbindung zu Ticketsystemen

## 11. Technische Architektur

| Komponente | Aufgabe |
| --- | --- |
| REDAXO-Addon | Konfiguration, Backend-Oberfläche, Dashboard |
| URL-Crawler | URLs aus REDAXO, Sitemaps und Links ermitteln |
| Test-Engine | Browserbasierte Tests mit Playwright und axe-core |
| Job-Queue | Lange Prüfungen robust und zeitversetzt ausführen |
| Datenbank | Prüfläufe, Befunde, Status und Historie speichern |
| Reporting | PDF-, CSV- und JSON-Export |
| REST-API | Externe Steuerung und Ergebnisabruf |
| KI-Modul | Optionale Analyse und Lösungsvorschläge |

### Betriebsarten

1. **Lokaler Prüfmodus:** Browser-Engine auf dem Server, wenn die Hostingumgebung dies unterstützt.
2. **Externer Prüfmodus:** Separater Prüfservice führt Tests aus und liefert Ergebnisse über eine abgesicherte API an REDAXO zurück.

Wichtig für Shared Hosting: Node.js und Headless-Browser stehen nicht überall zur Verfügung. Deshalb die Prüf-Engine unabhängig vom REDAXO-Addon entwickeln.

### Sicherheitsanforderungen

- Authentifizierung und Berechtigungsprüfung für API-Endpunkte
- Sichere Verwaltung von API-Schlüsseln und Zugangsdaten
- Schutz vor SSRF bei frei eingebbaren URLs
- Domain-Allowlist, Netzwerk- und Rate-Limits
- Sichere Speicherung und begrenzte Aufbewahrung von Screenshots/HTML-Ausschnitten
- Protokollierung von Prüfaufträgen und Fehlern

## 12. Prüfprofile und Standards

Unterstützung für konfigurierbare Prüfprofile:

- WCAG 2.1 AA
- WCAG 2.2 AA
- EN 301 549
- BITV 2.0

Die Standards dürfen nicht gleichgesetzt werden. Ergebnisse müssen nachvollziehbar einem Prüfprofil und einer Regelversion zugeordnet sein.

## 13. Entwicklungsphasen

| Funktion | Version 1.0 | Version 1.5 | Version 2.0 |
| --- | :---: | :---: | :---: |
| Einzelne URLs prüfen | ✓ | ✓ | ✓ |
| Gesamte Website prüfen | ✓ | ✓ | ✓ |
| Artikel/Kategorien ausschließen | ✓ | ✓ | ✓ |
| axe-core / Browserprüfung | ✓ | ✓ | ✓ |
| Fehlerübersicht | ✓ | ✓ | ✓ |
| Regelbasierte Lösungsvorschläge | ✓ | ✓ | ✓ |
| REDAXO-Artikelzuordnung | ✓ | ✓ | ✓ |
| Cronjob | ✓ | ✓ | ✓ |
| REST-API | ✓ | ✓ | ✓ |
| PDF-Berichte | ✓ | ✓ | ✓ |
| Fehlerhistorie | | ✓ | ✓ |
| Manuelle Prüfungen | | ✓ | ✓ |
| E-Mail-Benachrichtigungen | | ✓ | ✓ |
| PDF-Barrierefreiheitsprüfung | | ✓ | ✓ |
| Screenshots | | ✓ | ✓ |
| Komponentenbezogene Fehler | | ✓ | ✓ |
| KI-Unterstützung | | | ✓ |
| Dynamische UI-Zustände | | | ✓ |
| White-Label-Berichte | | | ✓ |
| Automatische Änderungserkennung | | | ✓ |

## 14. Wichtige Alleinstellungsmerkmale

1. **Direkte REDAXO-Zuordnung:** Befunde möglichst bis zum Artikel, Modul und Slice zurückverfolgen.
2. **Komponentenbezogene Fehler:** Ein globales Problem einmal als Ursache darstellen und alle betroffenen Seiten zuordnen.
3. **Automatische und manuelle Prüfungen:** Aussagekräftige Dokumentation statt eines vermeintlichen Konformitätssiegels.
4. **Hostingunabhängige Prüf-Engine:** REDAXO als Verwaltungsebene, Browserprüfungen optional auf separatem Dienst.
5. **Auch für Nicht-REDAXO-Websites nutzbar:** URLs unabhängig vom CMS prüfen; REDAXO bietet zusätzliche Integrationsfunktionen.

## 15. Grundsätze

- Keine pauschale Aussage „Website ist BITV-konform“ allein aus automatisierten Tests.
- Prüfumfang, nicht geprüfte Seiten und technische Fehler offenlegen.
- Automatisch nicht prüfbare Kriterien klar kennzeichnen.
- Keine unkontrollierte automatische Änderung von Webseiteninhalten.
- Klare Trennung zwischen Befund, Empfehlung, manueller Bewertung und rechtlicher Einordnung.
