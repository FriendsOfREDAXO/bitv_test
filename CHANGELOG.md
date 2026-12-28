# Changelog

## 1.0.1 – 25.12.2026

- **Doppelte Befunde behoben:** Finden Schnellprüfung und Genaue Prüfung denselben Fehler am selben Element, zählt er in Dashboard, Befunden, Sitemap und Artikel nur noch einmal. Die Karte unter „Befunde“ zeigt dann „auch Genaue Prüfung“. Mit dem Filter „Quelle: Genaue Prüfung“ sehen Sie weiterhin alle Ergebnisse aus dem Browser.
- **Anleitung korrigiert:** Die Genaue Prüfung läuft mit dem mitgelieferten axe-core. Sa11y ist freiwillig und keine Voraussetzung.

## 1.0.0 – 16.12.2026

Erste Veröffentlichung bei FriendsOfREDAXO, unter der MIT-Lizenz.

- **Schnellprüfung** aller Seiten auf dem Server, auf Wunsch regelmäßig per Cronjob mit Bericht per E-Mail
- **Genaue Prüfung** im Browser mit axe-core, wahlweise zusätzlich mit Sa11y
- **Prüfschritte** nach BITV 2.0, WCAG 2.1/2.2 und EN 301 549 von Hand bewerten, mit Notiz und Verlauf
- **Befunde, Sitemap und Medien** mit Stand je Seite, Alt-Texte direkt in der Liste bearbeiten
- **Prüfbericht, Chronik, Wochen- und Monatsbericht** zum Drucken, als CSV oder per E-Mail
- **Erklärung zur Barrierefreiheit** erstellen und im Frontend ausgeben
- **Mehrsprachige Websites:** jede Sprache ist ein eigener Prüfstand
- **API** für externe Werkzeuge (optional, mit dem AddOn `api`)

### Update von einer früheren Version (bis 0.63.2)

- **Neuer Namespace:** Alle Klassen liegen jetzt in `FriendsOfRedaxo\BitvTest` (vorher `Getaweb\BitvTest`). Eigener Code mit den alten Namen läuft für eine Übergangszeit weiter; neu bitte `\FriendsOfRedaxo\BitvTest\BitvDeclaration` schreiben.
- **Daten bleiben erhalten:** Tabellen, Einstellungen, Rechte, Cronjobs und API-Rechte heißen wie bisher.
- **YRewrite** ist Voraussetzung.
