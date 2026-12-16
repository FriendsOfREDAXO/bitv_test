# Oberfläche: gemeinsame Regeln

Alle Seiten des AddOns bauen auf dem System `bitv-ui` (`assets/bitv_test.css`, ab `.bitv-ui {`) auf. Neue Seiten nutzen dieselben Bausteine und keine eigenen Stile.

- **Schriftstufen** (Tokens): `--u-fs-xs` 12,5 px (Hilfetext, Chips), `--u-fs-sm` 13,5 px (Beschriftungen), `--u-fs-md` 14 px (Text), `--u-fs-lg` 16 px (Titel), `--u-fs-xl` 18 px (Überschriften), `--u-fs-kpi` 28 px (Kennzahlen). Gewichte nur 400, 500 und 600. Beim Hovern, Fokussieren oder Aktivieren ändert sich nie die Schriftstärke.
- **Farben** nur über Tokens (`--u-card`, `--u-soft`, `--u-border`, `--u-text`, `--u-muted`, `--u-accent`, `--u-error`, `--u-warn`, `--u-ok`, `--u-new`, `--u-on-solid`), jeweils für hell und dunkel.
- **Rundungen:** 6 px Chips, 8 px Felder und Knöpfe, 10 px Karten und Tabellen. Linke Statusränder 3 px.
- **Knöpfe** sind normale REDAXO-Knöpfe: `btn btn-save` (Speichern), `btn btn-send` und `btn-primary` (Hauptaktion), `btn btn-default` (sonst), `btn-delete` (Löschen), in Listen `btn-xs`. Keine eigenen Knopfstile.
- **Aufbau einer Seite:** `ui-head` (ein Satz `ui-hint` links, `ui-actions` rechts), Filter als `ui-pills`, Suche `ui-search`, Inhalt als `ui-card`, `ui-fs` (Formularabschnitt), `ui-table`, `ui-fl` (Befundliste). Lange Erklärungen stehen einklappbar in `ui-help`, nie als Fließtext.
- **Formulare:** Felder im Raster `ui-fields` (zwei Spalten, `ui-field--wide` über die ganze Breite), Hilfe als `ui-field-help`, Speichern-Leiste `ui-savebar` unten.
- **Status** als `ui-chip` (`--error`, `--warning`, `--ok`, `--info`, `--new`).
- Klickbares zeigt den Zeiger-Cursor, Deaktiviertes `not-allowed`.
