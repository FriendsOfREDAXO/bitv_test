# 1 · Automatisch prüfen

Im ersten Schritt prüft der Computer Ihre Website. Sie müssen nur einen Knopf drücken.

## Die ganze Website prüfen

1. Öffnen Sie im Menü **Website** und dann **Prüfen**.
2. Suchen Sie die Karte **„Schnellprüfung (Server) – ganze Website“**.
3. Klicken Sie auf **„Prüflauf starten“**.
4. Ein Fortschrittsbalken zeigt, wie viele Seiten schon geprüft sind. Sie können das Fenster offen lassen und warten. Mit **„Abbrechen“** hören Sie vorzeitig auf. Alles, was bis dahin geprüft wurde, bleibt gespeichert.
5. Am Ende zeigt der BITV-Test die Zahl der **Fehler** und **Hinweise** an.

Das war schon alles. Die Ergebnisse sehen Sie im nächsten Schritt unter **Website → Befunde**.

> **Gut zu wissen:** Der Computer ruft Ihre Seiten so ab, wie sie auch Besucherinnen und Besucher sehen. Dabei verändert er nichts an Ihrer Website.

> **Mehrere Sprachen:** Der Prüflauf gilt immer für die Sprache, die oben rechts gewählt ist. Wollen Sie auch die anderen Sprachen prüfen, wechseln Sie die Sprache und starten Sie den Prüflauf noch einmal. Bei der automatischen Prüfung (Cronjob) legt die Administration fest, welche Sprachen geprüft werden.

## Nur eine Seite oder wenige Seiten prüfen

Wenn Sie gerade eine Seite überarbeitet haben, müssen Sie nicht die ganze Website prüfen.

1. Öffnen Sie **Website → Prüfen**.
2. Gehen Sie zur Karte **„Einzelne Seiten prüfen“**.
3. Tragen Sie die Adresse der Seite ein, zum Beispiel `/kontakt/`.
4. Klicken Sie auf **„Seiten prüfen“**. Das Ergebnis erscheint sofort.

Noch bequemer geht es im Artikel selbst: Dort gibt es den Tab **„Barrierefreiheit“** mit dem Knopf **„Diese Seite jetzt prüfen“**. Mehr dazu im nächsten Schritt.

## Was der Computer prüft (und was nicht)

**Das findet er:**

- Seiten ohne Titel oder ohne Sprachangabe
- Bilder ohne Beschreibung (Alternativtext)
- Überschriften, die fehlen oder in falscher Reihenfolge stehen
- Links ohne verständlichen Text, etwa „hier“ oder „mehr“
- Formularfelder ohne Beschriftung
- Tabellen ohne Kopfzeile
- Videos ohne Untertitel
- Seiten, bei denen das Vergrößern gesperrt ist
- Technische Fehler in der Auszeichnung: ungültige oder falsch geschriebene ARIA-Angaben, Verweise auf Elemente, die es nicht gibt, Links und Buttons ineinander, bedienbare Elemente in versteckten Bereichen, mehrere Hauptbereiche, gleich heißende Navigationen

**Das kann er nicht beurteilen:**

- ob Farben genug Kontrast haben (dafür gibt es die **Genaue Prüfung**, Schritt 3)
- ob alles mit der Tastatur bedienbar ist
- ob Texte verständlich geschrieben sind
- ob eine Bildbeschreibung auch **sinnvoll** ist (er sieht nur, dass eine da ist)

Diese Dinge prüfen Sie in Schritt 3 und 4.

## Was bedeuten „Fehler“ und „Hinweis“?

- **Fehler:** Hier ist etwas sicher nicht in Ordnung, zum Beispiel ein Bild ohne Beschreibung. Das sollten Sie beheben.
- **Hinweis:** Hier könnte etwas nicht stimmen. Schauen Sie hin und entscheiden Sie selbst.

## Den Stand in der Strukturverwaltung sehen

Auch in der **Strukturverwaltung** (Struktur) sehen Sie den Stand: Die Artikelliste und die Kategorienliste haben eine Spalte **Barrierefreiheit**. Bei einem Artikel steht dort „keine Befunde“, „Hinweise“, „Fehler“ oder „nicht geprüft“, bei einer Kategorie die Zusammenfassung aller Seiten darin, zum Beispiel „Fehler auf 3 von 14 Seiten“. Ein Klick führt beim Artikel zum Tab **Barrierefreiheit**, bei der Kategorie zur **Sitemap**. Die Angaben stammen aus dem letzten Lauf. Die Spalte sehen nur Benutzer mit dem Recht „Barrierefreiheit in der Strukturverwaltung“ (`bitv_test[structure]`), die Administration vergibt es.

## Wie oft sollten Sie prüfen?

Am besten nach größeren Änderungen und regelmäßig, etwa einmal im Monat. Die Administration kann einen **automatischen Lauf** einrichten, der die Website zum Beispiel jede Woche prüft und Ihnen einen Bericht per E-Mail schickt.

**Weiter mit:** 2 · Befunde beheben.
