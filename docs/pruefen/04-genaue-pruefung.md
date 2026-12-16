# 3 · Genaue Prüfung

Die Schnellprüfung (Schritt 1) sieht nur den Seitentext. Die **Genaue Prüfung** öffnet jede Seite in einem echten Browser und sieht deshalb mehr, vor allem:

- **Farbkontraste:** Ist die Schrift auf dem Hintergrund gut lesbar?
- Texte, die wie Überschriften aussehen, aber keine sind
- Tabellen, Listen und Buttons, die nicht richtig ausgezeichnet sind

Sie ist **freiwillig**, liefert aber viele zusätzliche Hinweise.

## Einmal einrichten (Administration)

Die Genaue Prüfung nutzt das Prüfwerkzeug **axe-core**. Es ist im BITV-Test enthalten und eingeschaltet, Sie müssen nichts installieren. Optional kommt das Werkzeug **Sa11y** dazu, wenn es im Frontend eingebunden ist. Unter **Website → Prüfen → Genaue Prüfung** sehen Sie im Kasten **„Voraussetzungen“** mit Häkchen, was schon passt und was noch fehlt. Fehlt etwas, geben Sie diese Seite an Ihre Administration weiter. Die Schritte dazu stehen unter **Info → Anleitung**.

## So starten Sie die Genaue Prüfung

1. Öffnen Sie **Website → Prüfen** und dort den Bereich **Genaue Prüfung**.
2. Schauen Sie unter **Voraussetzungen** nach, ob alles ein Häkchen hat. Der Bereich klappt von selbst auf, wenn etwas fehlt.
3. Klicken Sie auf **„Prüfung starten“**.
4. Lassen Sie dieses Fenster **offen**, bis die Prüfung fertig ist. Die Seiten werden nacheinander unsichtbar geladen und geprüft. Eine Zeile zeigt den Fortschritt.
5. Mit **„Abbrechen“** hören Sie vorzeitig auf. Bereits geprüfte Seiten bleiben gespeichert.

> **Wichtig:** Sie müssen dafür im Backend angemeldet sein und die Website im selben Browser öffnen können.

## Wenn die Prüfung abbricht

Kommt bei drei Seiten hintereinander kein Ergebnis, hält der BITV-Test an und nennt den Grund. Meist liegt es an einer der folgenden Ursachen (die Hinweise zu Sa11y gelten nur, wenn Sie Sa11y zusätzlich nutzen):

| Ursache | Was Sie tun |
|---|---|
| Sa11y ist im Frontend nicht eingebunden. | Administration: bei FOR Sa11y „Automatisch einbinden“ einschalten. |
| Das Developer-Plugin von Sa11y ist aus. | Administration: in FOR Sa11y „Developer-Plugin“ einschalten. |
| Website und Backend liegen auf verschiedenen Domains. | Administration fragen. |

## Die Ergebnisse ansehen

- Auf der Seite **Genaue Prüfung** steht eine Liste **„Häufigste Befunde aus dem Browser“**.
- Die einzelnen Befunde finden Sie wie gewohnt unter **Website → Befunde**. Dort wählen Sie die Quelle „Genaue Prüfung“.
- Auch im Tab **„Barrierefreiheit“** im Artikel erscheinen sie.

Beheben Sie sie genauso wie in Schritt 2: Stelle öffnen, ändern, speichern, neu prüfen.

## Zur Farbe

Kontrastfehler betreffen meistens die **Gestaltung** der Website, nicht einen einzelnen Artikel. Wenn dieselbe Farbe auf vielen Seiten bemängelt wird, geben Sie es an Ihre Webagentur weiter. Nennen Sie die Seite und die Stelle.

**Weiter mit:** 4 · Von Hand prüfen.
