<?php

/**
 * BIK BITV-Test Katalog: Alle 98 Prüfschritte der EN 301 549
 * 
 * Struktur: 4 WCAG-Prinzipien + allgemeine Anforderungen (5, 6, 7, 11, 12)
 * Quellen:
 *   - https://bitvtest.de/pruefverfahren/bitv-20-web
 *   - EN 301 549 V3.2.1
 */

namespace FriendsOfRedaxo\BitvTest;

class BitvCatalog
{
    /**
     * Besuchertaugliche Beschreibung eines Mangels je Prüfschritt (für „Nicht barrierefreie Inhalte“ in der Erklärung zur Barrierefreiheit).
     * Schritte ohne Eintrag (EN-Kapitel 5–7, 11, 12 und AAA-Kriterien) erscheinen mit ihrem Titel.
     */
    public const DECLARATION_TEXTS = [
        '9.1.1.1a' => 'Einige Symbole und Bildschaltflächen haben keinen Text, der ihre Funktion beschreibt. Screenreader können sie dann nicht vorlesen.',
        '9.1.1.1b' => 'Einige Bilder, die Informationen vermitteln, haben keine Textbeschreibung (Alternativtext). Blinde Nutzerinnen und Nutzer erfahren so nicht, was sie zeigen.',
        '9.1.1.1c' => 'Einige rein dekorative Bilder werden von Screenreadern angesagt, obwohl sie keine Information enthalten.',
        '9.1.1.1d' => 'Bei einer Sicherheitsabfrage (CAPTCHA) fehlt eine Alternative für Menschen, die sie nicht sehen oder lösen können.',
        '9.1.2.1' => 'Für einige Audio- oder stumme Videoinhalte gibt es keine Textalternative (zum Beispiel ein Transkript).',
        '9.1.2.2' => 'Einige Videos haben keine Untertitel. Gehörlose und schwerhörige Menschen können den gesprochenen Inhalt nicht verfolgen.',
        '9.1.2.3' => 'Für einige Videos fehlt eine Beschreibung der Bilder (Audiodeskription) oder ein Text zum Nachlesen.',
        '9.1.2.4' => 'Live-Videos haben keine Untertitel.',
        '9.1.2.5' => 'Einigen Videos fehlt eine Audiodeskription, die Bildinhalte für blinde Menschen beschreibt.',
        '9.1.3.1a' => 'Einige Überschriften sind nur optisch hervorgehoben und nicht als Überschriften ausgezeichnet. Menschen, die mit Screenreadern navigieren, finden Abschnitte dadurch schwerer.',
        '9.1.3.1b' => 'Einige Aufzählungen sind nicht als Listen ausgezeichnet.',
        '9.1.3.1c' => 'Einige Zitate sind nicht als Zitate ausgezeichnet.',
        '9.1.3.1d' => 'Die Inhalte einiger Seiten sind nicht klar gegliedert.',
        '9.1.3.1e' => 'Einige Tabellen haben keine Kopfzellen. Screenreader können die Zellen dann nicht den Spalten und Zeilen zuordnen.',
        '9.1.3.1f' => 'In einigen Tabellen sind die Zellen den Kopfzellen nicht eindeutig zugeordnet.',
        '9.1.3.1g' => 'Einige Tabellen, die nur dem Layout dienen, sind so aufgebaut, dass Screenreader sie als Datentabellen vorlesen.',
        '9.1.3.1h' => 'Bei einigen Formularfeldern ist die Beschriftung nicht eindeutig mit dem Feld verbunden.',
        '9.1.3.2' => 'Auf einigen Seiten stimmt die Reihenfolge der Inhalte im Quelltext nicht mit der sichtbaren Reihenfolge überein.',
        '9.1.3.3' => 'Einige Hinweise beziehen sich nur auf Form, Farbe oder Position („der runde Knopf rechts“) und sind ohne Sehen nicht verständlich.',
        '9.1.3.4' => 'Einige Inhalte lassen sich nur in einer Bildschirmausrichtung (hoch oder quer) benutzen.',
        '9.1.3.5' => 'Bei einigen Formularfeldern fehlt die technische Angabe, welche persönlichen Daten erwartet werden. Das erschwert das automatische Ausfüllen.',
        '9.1.4.1' => 'Einige Informationen werden nur durch Farbe vermittelt.',
        '9.1.4.2' => 'Audio, das automatisch startet, lässt sich nicht anhalten oder leiser stellen.',
        '9.1.4.3' => 'Einige Texte haben zu wenig Kontrast zum Hintergrund und sind für Menschen mit eingeschränktem Sehvermögen schwer lesbar.',
        '9.1.4.4' => 'Auf einigen Seiten lässt sich die Schrift nicht auf 200 Prozent vergrößern, ohne dass Inhalte verloren gehen.',
        '9.1.4.5' => 'Einige Texte sind als Bild eingebunden und lassen sich nicht anpassen.',
        '9.1.4.10' => 'Bei starker Vergrößerung oder auf kleinen Bildschirmen muss man auf einigen Seiten waagerecht scrollen.',
        '9.1.4.11' => 'Einige Bedienelemente und Grafiken haben zu wenig Kontrast.',
        '9.1.4.12' => 'Auf einigen Seiten gehen Inhalte verloren, wenn Zeilen-, Wort- oder Buchstabenabstände vergrößert werden.',
        '9.1.4.13' => 'Einblendungen bei Mausberührung oder Fokus (zum Beispiel Tooltips) lassen sich nicht immer schließen oder erreichen.',
        '9.2.1.1' => 'Einige Funktionen lassen sich nicht allein mit der Tastatur bedienen.',
        '9.2.1.2' => 'An einigen Stellen bleibt der Tastaturfokus hängen („Tastaturfalle“).',
        '9.2.1.4' => 'Einzeltasten-Kürzel lassen sich nicht abschalten oder ändern.',
        '9.2.2.1' => 'Für einige zeitlich begrenzte Vorgänge lässt sich die Zeit nicht verlängern oder abschalten.',
        '9.2.2.2' => 'Einige bewegte oder automatisch aktualisierte Inhalte lassen sich nicht anhalten oder ausblenden.',
        '9.2.3.1' => 'Einige Inhalte blitzen häufiger als dreimal pro Sekunde.',
        '9.2.4.1' => 'Auf einigen Seiten fehlt eine Möglichkeit, wiederkehrende Bereiche wie die Navigation zu überspringen.',
        '9.2.4.2' => 'Einige Seiten haben keinen oder keinen aussagekräftigen Seitentitel.',
        '9.2.4.3' => 'Auf einigen Seiten ist die Reihenfolge, in der die Tastatur durch die Bedienelemente springt, nicht logisch.',
        '9.2.4.4' => 'Einige Links sind aus ihrem Text allein nicht verständlich (zum Beispiel „hier“ oder „mehr“).',
        '9.2.4.5' => 'Einige Seiten lassen sich nur auf einem Weg finden.',
        '9.2.4.6' => 'Einige Überschriften und Beschriftungen beschreiben ihren Inhalt nicht aussagekräftig.',
        '9.2.4.7' => 'An einigen Stellen ist der Tastaturfokus nicht oder kaum sichtbar.',
        '9.2.4.11' => 'Der Tastaturfokus wird an einigen Stellen von anderen Elementen verdeckt (zum Beispiel von fest stehenden Leisten).',
        '9.2.5.1' => 'Einige Funktionen lassen sich nur mit Wischgesten bedienen, nicht mit einfachem Tippen.',
        '9.2.5.2' => 'Einige Aktionen lassen sich nicht abbrechen, wenn man den Finger oder den Zeiger wieder abhebt.',
        '9.2.5.3' => 'Bei einigen Bedienelementen steht der sichtbare Text nicht im zugänglichen Namen. Das erschwert die Sprachsteuerung.',
        '9.2.5.4' => 'Einige Funktionen lassen sich nur durch Schütteln oder Neigen des Geräts auslösen.',
        '9.2.5.7' => 'Einige Funktionen lassen sich nur durch Ziehen bedienen, ohne einfache Alternative.',
        '9.2.5.8' => 'Einige Bedienelemente sind für Fingertipps zu klein.',
        '9.3.1.1' => 'Bei einigen Seiten ist die Sprache der Seite nicht angegeben. Screenreader lesen dann mit der falschen Aussprache vor.',
        '9.3.1.2' => 'Fremdsprachige Textstellen sind nicht als solche gekennzeichnet.',
        '9.3.2.1' => 'Beim Erreichen einzelner Elemente ändert sich unerwartet der Inhalt oder die Seite.',
        '9.3.2.2' => 'Bei der Eingabe in einzelne Felder ändert sich unerwartet der Inhalt oder die Seite.',
        '9.3.2.3' => 'Die Navigation ist nicht auf allen Seiten gleich aufgebaut.',
        '9.3.2.4' => 'Gleiche Funktionen sind nicht überall gleich bezeichnet.',
        '9.3.2.6' => 'Hilfe und Kontaktmöglichkeiten stehen nicht auf allen Seiten an derselben Stelle.',
        '9.3.3.1' => 'Bei einigen Formularen werden Eingabefehler nicht verständlich beschrieben.',
        '9.3.3.2' => 'Bei einigen Formularfeldern fehlen Beschriftungen oder Hinweise zur Eingabe.',
        '9.3.3.3' => 'Bei Eingabefehlern fehlen Vorschläge zur Korrektur.',
        '9.3.3.4' => 'Bei einigen Formularen mit rechtlichen oder finanziellen Folgen gibt es keine Möglichkeit zum Prüfen oder Rückgängigmachen.',
        '9.3.3.7' => 'Bereits eingegebene Angaben müssen in einigen Vorgängen erneut eingegeben werden.',
        '9.3.3.8' => 'Die Anmeldung ist nicht für alle zugänglich (zum Beispiel Rätsel oder Abtippen von Zeichen ohne Alternative).',
        '9.4.1.1' => 'Einige Seiten enthalten Fehler im HTML-Code, zum Beispiel doppelte Kennungen (IDs).',
        '9.4.1.2' => 'Einige Bedienelemente sind für Hilfsmittel nicht richtig ausgezeichnet (Name, Rolle oder Zustand fehlen).',
        '9.4.1.3' => 'Statusmeldungen (zum Beispiel „In den Warenkorb gelegt“) werden von Screenreadern nicht automatisch vorgelesen.',
        'B.1' => 'Die Erklärung zur Barrierefreiheit ist noch nicht veröffentlicht oder nicht von jeder Seite aus erreichbar.',
        'B.2' => 'Es gibt noch keine einfache Möglichkeit, Barrieren zu melden.',
        'B.3' => 'Wesentliche Informationen stehen noch nicht in Leichter Sprache bereit.',
        'B.4' => 'Wesentliche Informationen stehen noch nicht in Deutscher Gebärdensprache bereit.',
    ];

    protected static array $catalog = [];
    
    public static function getCatalog(): array
    {
        if (empty(self::$catalog)) {
            self::initCatalog();
        }
        return self::$catalog;
    }
    
    protected static function initCatalog(): void
    {
        // 1. WAHRNEHMBAR (Perceivable) - Kapitel 9.1
        
        // 1.1 Textalternativen
        self::addStep([
            'bitv_number' => '9.1.1.1a',
            'wcag_reference' => '1.1.1',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Icons und Bildschaltflächen mit Textalternative',
            'goal' => 'Alle Bedienelemente, die nur über ein Bild oder Icon dargestellt sind, haben einen Text, der das Bedienelement beschreibt.',
            'instructions' => 'Prüfen Sie alle Symbole/Icons und Schaltflächen ohne erkennbaren Text. Diese müssen alt-Text, aria-label oder ähnliches haben.',
            'test_type' => 'manual',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.1.1b',
            'wcag_reference' => '1.1.1',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Informative Bilder mit Alternativtext',
            'goal' => 'Alle bedeutungstragenden Grafiken und Objekte haben einen beschreibenden Alternativtext.',
            'instructions' => 'Prüfen Sie alle Grafiken, die Informationen vermitteln (nicht nur Dekoration). Diese müssen alt-Text oder aria-label haben.',
            'test_type' => 'semi_automatic',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.1.1c',
            'wcag_reference' => '1.1.1',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Dekorative Bilder ohne Alternativtext (alt="")',
            'goal' => 'Rein dekorative Grafiken müssen mit leerem alt-Text gekennzeichnet sein, damit Screenreader sie ignorieren.',
            'instructions' => 'Prüfen Sie, dass Layoutgrafiken und reine Dekoration alt="" oder role="presentation" haben.',
            'test_type' => 'manual',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.1.1d',
            'wcag_reference' => '1.1.1',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'CAPTCHA mit Alternative',
            'goal' => 'CAPTCHAs müssen mehrere Eingabevarianten (nicht nur visuell) anbieten.',
            'instructions' => 'Prüfen Sie, ob vorhanden, dass CAPTCHAs nicht nur auf visueller Erkennung basieren (z.B. auch Audio-Option).',
            'test_type' => 'manual',
        ]);
        
        // 1.2 Zeitbasierte Medien
        self::addStep([
            'bitv_number' => '9.1.2.1',
            'wcag_reference' => '1.2.1',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Audio und stumme Videos mit Alternative',
            'goal' => 'Videos ohne Audio und reine Audiodateien haben eine Texttranskription.',
            'instructions' => 'Prüfen Sie, dass Audiodateien und stumme Videos eine Transkription oder Volltext-Alternative haben.',
            'test_type' => 'manual',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.2.2',
            'wcag_reference' => '1.2.2',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Videos mit Untertiteln',
            'goal' => 'Alle Videos mit Audio haben vollständige und synchrone Untertitel für gehörlose Zuschauer.',
            'instructions' => 'Prüfen Sie aufgezeichnete Videos: Untertitel müssen vollständig und zeitlich korrekt sein.',
            'test_type' => 'manual',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.2.3',
            'wcag_reference' => '1.2.3',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Videos mit Audiodeskription oder Transkript',
            'goal' => 'Videos haben entweder Audiodeskription oder eine Volltext-Alternative (Transkript).',
            'instructions' => 'Prüfen Sie, dass Videos entweder Audiodeskription oder ein Transkript haben.',
            'test_type' => 'manual',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.2.4',
            'wcag_reference' => '1.2.4',
            'wcag_level' => 'AA',
            'principle' => '1_perceivable',
            'title' => 'Live-Videos mit Untertiteln',
            'goal' => 'Live-Videos haben Echtzeit-Untertitel.',
            'instructions' => 'Prüfen Sie bei Live-Videos: sind Echtzeit-Untertitel verfügbar?',
            'test_type' => 'manual',
        ]);
        
        self::addStep([
            'bitv_number' => '9.1.2.5',
            'wcag_reference' => '1.2.5',
            'wcag_level' => 'AA',
            'principle' => '1_perceivable',
            'title' => 'Videos mit Audiodeskription',
            'goal' => 'Aufgezeichnete Videos mit visuellen Informationen haben Audiodeskription.',
            'instructions' => 'Prüfen Sie, dass Videos eine Audiodeskription der visuellen Inhalte haben.',
            'test_type' => 'manual',
        ]);
        
        // 1.3 Anpassbar
        self::addStep([
            'bitv_number' => '9.1.3.1a',
            'wcag_reference' => '1.3.1',
            'wcag_level' => 'A',
            'principle' => '1_perceivable',
            'title' => 'Überschriften als Überschrift ausgezeichnet',
            'goal' => 'Überschriften sind mit H1–H6-Tags gekennzeichnet, nicht mit CSS-Styling fett gemachter Text.',
            'instructions' => 'Prüfen Sie, dass alle visuellen Überschriften mit <h1>–<h6> gekennzeichnet sind.',
            'test_type' => 'semi_automatic',
        ]);
        
        // Übrige Erfolgskriterien der WCAG 2.1 / 2.2 (A und AA), eigene knappe Formulierung
        foreach ([
            ['1_perceivable', '1.3.2', 'A', 'Sinnvolle Reihenfolge', 'Die Reihenfolge im Quelltext entspricht der Reihenfolge, in der Inhalte sinnvoll gelesen werden.', 'Seite ohne CSS oder mit Screenreader durchgehen: Ergibt die Lesereihenfolge Sinn?', 'manual'],
            ['1_perceivable', '1.3.3', 'A', 'Sensorische Merkmale', 'Hinweise stützen sich nicht allein auf Form, Farbe, Größe oder Position („der runde Knopf rechts“).', 'Anleitungen und Hinweise lesen: Sind Elemente auch ohne Sehen und ohne Layout eindeutig benannt?', 'manual'],
            ['1_perceivable', '1.3.4', 'AA', 'Ausrichtung', 'Inhalte lassen sich im Hoch- und Querformat nutzen.', 'Gerät oder Fenster drehen: Bleibt alles bedienbar, ohne dass eine Ausrichtung erzwungen wird?', 'manual'],
            ['1_perceivable', '1.3.5', 'AA', 'Zweck von Eingabefeldern', 'Felder zu persönlichen Angaben tragen das passende autocomplete-Attribut.', 'Formularfelder (Name, E-Mail, Adresse …) prüfen: autocomplete gesetzt und passend?', 'semi_automatic'],
            ['1_perceivable', '1.4.1', 'A', 'Farbe nicht allein als Information', 'Bedeutung wird nie nur über Farbe vermittelt.', 'Links, Fehler, Diagramme prüfen: Gibt es zusätzlich Text, Symbol oder Muster?', 'manual'],
            ['1_perceivable', '1.4.2', 'A', 'Audiosteuerung', 'Automatisch startender Ton lässt sich anhalten oder leiser stellen.', 'Seite laden: Startet Ton länger als drei Sekunden? Gibt es eine Steuerung?', 'manual'],
            ['1_perceivable', '1.4.3', 'AA', 'Kontrast (Text)', 'Text hat mindestens 4,5:1 Kontrast (großer Text 3:1).', 'Textfarben gegen Hintergründe messen, auch Zustände wie Hover und Fokus.', 'semi_automatic'],
            ['1_perceivable', '1.4.4', 'AA', 'Textgröße änderbar', 'Text lässt sich auf 200 % vergrößern, ohne dass Inhalt oder Funktion verloren gehen.', 'Im Browser auf 200 % zoomen: Alles lesbar und bedienbar?', 'manual'],
            ['1_perceivable', '1.4.5', 'AA', 'Text als Bild', 'Text wird als Text ausgegeben, nicht als Bild (Ausnahme: Logos).', 'Bilder mit Schrift suchen und prüfen, ob echter Text möglich wäre.', 'manual'],
            ['1_perceivable', '1.4.10', 'AA', 'Umbruch (Reflow)', 'Bei 320 px Breite (400 % Zoom) ist kein horizontales Scrollen nötig.', 'Fenster auf 320 px verkleinern oder auf 400 % zoomen: Inhalt umbrochen, nichts abgeschnitten?', 'manual'],
            ['1_perceivable', '1.4.11', 'AA', 'Kontrast (Bedienelemente und Grafiken)', 'Rahmen, Symbole und Fokus von Bedienelementen sowie wichtige Grafiken haben mindestens 3:1.', 'Eingabefelder, Buttons, Icons und Diagramme messen.', 'semi_automatic'],
            ['1_perceivable', '1.4.12', 'AA', 'Textabstände', 'Mit erhöhten Zeilen-, Wort- und Zeichenabständen geht nichts verloren.', 'Textabstände per Lesezeichen oder Erweiterung erhöhen: Überlappungen oder Abschneiden?', 'manual'],
            ['1_perceivable', '1.4.13', 'AA', 'Inhalt bei Hover und Fokus', 'Eingeblendete Zusatzinhalte lassen sich schließen, überfahren und bleiben bestehen.', 'Tooltips und Menüs prüfen: Esc schließt, Zeiger darf darauf, Inhalt verschwindet nicht von selbst.', 'manual'],
            ['2_operable', '2.1.1', 'A', 'Tastaturbedienung', 'Alle Funktionen sind per Tastatur erreichbar und bedienbar.', 'Mit Tab, Umschalt+Tab, Enter, Leertaste und Pfeilen die ganze Seite bedienen.', 'manual'],
            ['2_operable', '2.1.2', 'A', 'Keine Tastaturfalle', 'Der Fokus lässt sich aus jedem Element wieder herausbewegen.', 'Durch Dialoge, Karten, Videos und Menüs tabben: Kommt man überall heraus?', 'manual'],
            ['2_operable', '2.1.4', 'A', 'Tastenkürzel', 'Einzeltasten-Kürzel lassen sich abschalten, ändern oder gelten nur im Fokus.', 'Seite auf Kürzel mit einzelnen Zeichen prüfen.', 'manual'],
            ['2_operable', '2.2.1', 'A', 'Zeitbegrenzung einstellbar', 'Zeitlimits lassen sich ausschalten, verlängern oder anpassen.', 'Sitzungsende, Warnungen und automatische Weiterleitungen prüfen.', 'manual'],
            ['2_operable', '2.2.2', 'A', 'Pausieren, beenden, ausblenden', 'Bewegte oder blinkende Inhalte (länger als 5 s) lassen sich anhalten.', 'Karussells, Videos im Hintergrund und Animationen auf eine Steuerung prüfen.', 'manual'],
            ['2_operable', '2.3.1', 'A', 'Keine Blitze', 'Nichts blitzt mehr als dreimal pro Sekunde.', 'Animationen und Videos prüfen.', 'manual'],
            ['2_operable', '2.4.1', 'A', 'Bereiche überspringen', 'Ein Sprunglink führt direkt zum Hauptinhalt.', 'Beim ersten Tab: Erscheint „Zum Inhalt springen“ und funktioniert es?', 'semi_automatic'],
            ['2_operable', '2.4.2', 'A', 'Seitentitel', 'Jede Seite hat einen aussagekräftigen, eindeutigen Titel.', 'Titel im Tab lesen: Beschreibt er Inhalt und Seite?', 'semi_automatic'],
            ['2_operable', '2.4.3', 'A', 'Fokusreihenfolge', 'Die Fokusreihenfolge folgt dem Sinn und der Optik.', 'Per Tab durch die Seite: Springt der Fokus unlogisch?', 'manual'],
            ['2_operable', '2.4.4', 'A', 'Linkzweck', 'Der Zweck eines Links ergibt sich aus dem Linktext (mit Kontext).', 'Linktexte wie „hier“ oder „mehr“ suchen und prüfen.', 'semi_automatic'],
            ['2_operable', '2.4.5', 'AA', 'Mehrere Wege', 'Seiten sind über mehr als einen Weg erreichbar (Navigation, Suche, Sitemap).', 'Prüfen, welche Wege es gibt.', 'manual'],
            ['2_operable', '2.4.6', 'AA', 'Überschriften und Beschriftungen', 'Überschriften und Labels beschreiben Thema und Zweck.', 'Überschriftenliste und Formularlabels lesen.', 'manual'],
            ['2_operable', '2.4.7', 'AA', 'Sichtbarer Fokus', 'Der Tastaturfokus ist immer deutlich sichtbar.', 'Per Tab durch die Seite: Ist der Fokus überall erkennbar?', 'manual'],
            ['2_operable', '2.4.11', 'AA', 'Fokus nicht verdeckt (WCAG 2.2)', 'Das fokussierte Element wird nicht vollständig von festen Elementen (Kopf, Cookie-Hinweis) verdeckt.', 'Mit Tab durch die Seite, besonders bei klebenden Leisten.', 'manual'],
            ['2_operable', '2.5.1', 'A', 'Zeigergesten', 'Mehrfinger- und Pfadgesten haben eine einfache Alternative.', 'Karten, Slider und Gesten prüfen: Gibt es Knöpfe als Alternative?', 'manual'],
            ['2_operable', '2.5.2', 'A', 'Abbruch von Zeigeraktionen', 'Aktionen lösen erst beim Loslassen aus und lassen sich abbrechen.', 'Klicks auf Buttons und Elemente prüfen.', 'manual'],
            ['2_operable', '2.5.3', 'A', 'Beschriftung im Namen', 'Der zugängliche Name enthält den sichtbaren Text.', 'Sichtbare Beschriftung mit aria-label und Name vergleichen.', 'semi_automatic'],
            ['2_operable', '2.5.4', 'A', 'Bewegungssteuerung', 'Funktionen per Schütteln oder Neigen haben eine Alternative.', 'Prüfen, ob Bewegungssensoren genutzt werden.', 'manual'],
            ['2_operable', '2.5.7', 'AA', 'Ziehbewegungen (WCAG 2.2)', 'Ziehen und Ablegen hat eine einfache Alternative per Klick.', 'Sortierungen, Slider und Drag-and-drop prüfen.', 'manual'],
            ['2_operable', '2.5.8', 'AA', 'Zielgröße (WCAG 2.2)', 'Klickziele sind mindestens 24 × 24 px groß oder haben ausreichend Abstand.', 'Kleine Links, Icons und Schalter messen.', 'semi_automatic'],
            ['3_understandable', '3.1.1', 'A', 'Sprache der Seite', 'Die Hauptsprache ist im html-Element angegeben.', 'lang-Attribut im Quelltext prüfen.', 'semi_automatic'],
            ['3_understandable', '3.1.2', 'AA', 'Sprache von Teilen', 'Fremdsprachige Passagen sind mit lang gekennzeichnet.', 'Englische Begriffe und Zitate suchen.', 'manual'],
            ['3_understandable', '3.2.1', 'A', 'Kein Kontextwechsel bei Fokus', 'Das Fokussieren löst keine unerwartete Änderung aus.', 'Per Tab durch Formulare und Menüs.', 'manual'],
            ['3_understandable', '3.2.2', 'A', 'Kein Kontextwechsel bei Eingabe', 'Eingaben lösen keine unerwartete Änderung aus (z. B. Absenden beim Auswählen).', 'Auswahlfelder und Formulare testen.', 'manual'],
            ['3_understandable', '3.2.3', 'AA', 'Einheitliche Navigation', 'Wiederkehrende Navigation steht auf allen Seiten an derselben Stelle.', 'Mehrere Seiten vergleichen.', 'manual'],
            ['3_understandable', '3.2.4', 'AA', 'Einheitliche Bezeichnung', 'Gleiche Funktionen heißen und sehen überall gleich aus.', 'Suche, Kontakt, Login auf verschiedenen Seiten vergleichen.', 'manual'],
            ['3_understandable', '3.2.6', 'A', 'Einheitliche Hilfe (WCAG 2.2)', 'Hilfe und Kontaktwege stehen auf allen Seiten an der gleichen Stelle.', 'Kontakt- und Hilfeelemente auf mehreren Seiten vergleichen.', 'manual'],
            ['3_understandable', '3.3.1', 'A', 'Fehler erkennen', 'Fehler werden als Text benannt und das Feld genannt.', 'Formular absichtlich falsch absenden.', 'manual'],
            ['3_understandable', '3.3.2', 'A', 'Beschriftungen und Anleitungen', 'Felder haben Labels und nötige Hinweise (Format, Pflicht).', 'Formulare auf sichtbare Labels und Hinweise prüfen.', 'semi_automatic'],
            ['3_understandable', '3.3.3', 'AA', 'Fehlerhinweis mit Vorschlag', 'Fehlermeldungen nennen, wie der Fehler behoben wird.', 'Fehlermeldungen lesen.', 'manual'],
            ['3_understandable', '3.3.4', 'AA', 'Fehlervermeidung (rechtlich, finanziell, Daten)', 'Bei wichtigen Eingaben gibt es Prüfen, Korrigieren oder Rückgängigmachen.', 'Anträge, Bestellungen und Löschfunktionen prüfen.', 'manual'],
            ['3_understandable', '3.3.7', 'A', 'Doppelte Eingabe vermeiden (WCAG 2.2)', 'Bereits eingegebene Angaben müssen nicht erneut eingegeben werden.', 'Mehrstufige Formulare prüfen.', 'manual'],
            ['3_understandable', '3.3.8', 'AA', 'Zugängliche Anmeldung (WCAG 2.2)', 'Anmeldung verlangt keinen kognitiven Test; Einfügen und Passwortmanager sind erlaubt.', 'Login und Captcha prüfen.', 'manual'],
            ['4_robust', '4.1.2', 'A', 'Name, Rolle, Wert', 'Bedienelemente haben Name und Rolle; Zustände sind auslesbar.', 'Eigene Widgets (Menüs, Akkordeons, Dialoge) mit Screenreader und Entwicklerwerkzeugen prüfen.', 'semi_automatic'],
            ['4_robust', '4.1.3', 'AA', 'Statusmeldungen', 'Statusmeldungen werden Screenreadern ohne Fokuswechsel mitgeteilt.', 'Erfolgs-, Fehler- und Ladehinweise prüfen (role=status, role=alert).', 'manual'],
        ] as [$principle, $sc, $level, $title, $goal, $instructions, $type]) {
            self::addStep([
                'bitv_number' => '9.' . $sc,
                'wcag_reference' => $sc,
                'wcag_level' => $level,
                'principle' => $principle,
                'title' => $title,
                'goal' => $goal,
                'instructions' => $instructions,
                'test_type' => $type,
            ]);
        }

        // Ergänzung: Prüfschritte der BIK-Liste, die oben noch fehlen (Kapitel 9, Web)
        foreach ([
            ['9.1.3.1b', '1.3.1', 'A', 'Listen als Liste ausgezeichnet', 'Aufzählungen und Nummerierungen sind mit ul, ol und li ausgezeichnet.', 'Listen im Seitenquelltext oder per Bookmarklet prüfen: Keine Listen aus Strichen, Sternen oder br-Umbrüchen.', 'manual'],
            ['9.1.3.1c', '1.3.1', 'A', 'Zitate als Zitat ausgezeichnet', 'Zitate sind mit blockquote oder q ausgezeichnet, nicht nur optisch abgesetzt.', 'Zitate suchen und im Quelltext prüfen.', 'manual'],
            ['9.1.3.1d', '1.3.1', 'A', 'Inhalt sinnvoll gegliedert', 'Inhalte sind sinnvoll in Abschnitte gegliedert (Überschriften, Landmarks wie header, nav, main, footer).', 'Überschriftenliste und Landmarks mit Screenreader oder Erweiterung ansehen.', 'semi_automatic'],
            ['9.1.3.1e', '1.3.1', 'A', 'Datentabellen mit Kopfzellen aufgebaut', 'Datentabellen haben Kopfzellen (th) und eine Beschriftung (caption).', 'Tabellen im Quelltext prüfen: th, scope, caption vorhanden?', 'semi_automatic'],
            ['9.1.3.1f', '1.3.1', 'A', 'Tabellenzellen den Kopfzellen zugeordnet', 'Bei komplexen Tabellen sind Datenzellen den Kopfzellen eindeutig zugeordnet (scope, headers, id).', 'Komplexe Tabellen mit Screenreader durchlesen.', 'manual'],
            ['9.1.3.1g', '1.3.1', 'A', 'Layouttabellen ohne Strukturmarkup', 'Tabellen zur reinen Gestaltung enthalten kein th, caption oder summary.', 'Layouttabellen suchen (sollten vermieden werden) und Markup prüfen.', 'manual'],
            ['9.1.3.1h', '1.3.1', 'A', 'Formularfelder programmatisch beschriftet', 'Jedes Formularfeld ist über label for, aria-label oder aria-labelledby beschriftet.', 'Formularfelder im Quelltext oder Barrierefreiheitsbaum prüfen.', 'semi_automatic'],
            ['9.4.1.1', '4.1.1', 'A', 'HTML ohne Syntaxfehler', 'Das HTML ist gültig: keine doppelten IDs, korrekt verschachtelte und geschlossene Elemente.', 'Seite mit dem W3C-Validator prüfen. Hinweis: Das Kriterium gilt in WCAG 2.2 als überholt, bleibt aber Teil des BITV-Tests.', 'semi_automatic'],
        ] as [$nr, $sc, $level, $title, $goal, $instructions, $type]) {
            self::addStep(['bitv_number' => $nr, 'wcag_reference' => $sc, 'wcag_level' => $level, 'principle' => $nr[2] === '4' ? '4_robust' : '1_perceivable', 'title' => $title, 'goal' => $goal, 'instructions' => $instructions, 'test_type' => $type]);
        }

        // Weitere Anforderungen der EN 301 549 (Kapitel 5, 6, 7, 11, 12). Für reine Websites meist „nicht anwendbar“; die Bewertung bleibt bewusst manuell.
        foreach ([
            ['5.2', 'Aktivierung von Barrierefreiheitsfunktionen'],
            ['5.3', 'Biometrie'],
            ['5.4', 'Erhaltung von Barrierefreiheitsinformationen bei Konvertierung'],
            ['6.1', 'Audiobandbreite für Sprache'],
            ['6.2.1.1', 'Textkommunikation in Echtzeit'],
            ['6.2.1.2', 'Gleichzeitige Sprache und Text'],
            ['6.2.2.1', 'Visuell unterscheidbare Anzeige von Textnachrichten'],
            ['6.2.2.2', 'Programmatisch unterscheidbare Anzeige von Textnachrichten'],
            ['6.2.2.3', 'Sprecheridentifizierung'],
            ['6.2.2.4', 'Echtzeitindikation von Sprachkommunikation'],
            ['6.2.3', 'Interoperabilität von Echtzeit-Textkommunikation'],
            ['6.2.4', 'Reaktionsgeschwindigkeit der Echtzeit-Textkommunikation'],
            ['6.3', 'Anrufer-Identifizierung'],
            ['6.4', 'Alternativen zu sprachbasierten Diensten'],
            ['6.5.2', 'Auflösung bei Videotelefonie'],
            ['6.5.3', 'Bildwiederholfrequenz bei Videotelefonie'],
            ['6.5.4', 'Synchronität bei Videotelefonie'],
            ['6.5.5', 'Visuelle Anzeige von Audio-Aktivität'],
            ['6.5.6', 'Sprecher-Anzeige für Gebärdensprachen-Kommunikation'],
            ['7.1.1', 'Wiedergabe von Untertiteln'],
            ['7.1.2', 'Synchrone Untertitel'],
            ['7.1.3', 'Erhaltung von Untertiteln'],
            ['7.1.4', 'Untertitel-Anpassungen'],
            ['7.1.5', 'Gesprochene Untertitel'],
            ['7.2.1', 'Wiedergabe von Audiodeskription'],
            ['7.2.2', 'Synchrone Audiodeskription'],
            ['7.2.3', 'Erhaltung von Audiodeskription'],
            ['7.3', 'Bedienelemente für Untertitel und Audiodeskription'],
            ['11.7', 'Benutzerdefinierte Einstellungen'],
            ['11.8.2', 'Barrierefreie Erstellung von Inhalten'],
            ['11.8.3', 'Erhaltung von Barrierefreiheitsinformationen bei Transformation'],
            ['11.8.4', 'Reparaturassistenz'],
            ['11.8.5', 'Vorlagen'],
            ['12.1.1', 'Dokumentation von Kompatibilität und Barrierefreiheit'],
            ['12.1.2', 'Barrierefreie Dokumentation'],
            ['12.2.2', 'Technischer Support'],
            ['12.2.3', 'Effektive Kommunikation'],
            ['12.2.4', 'Vom Support bereitgestellte Dokumentation'],
        ] as [$nr, $title]) {
            self::addStep([
                'bitv_number' => $nr, 'wcag_reference' => null, 'wcag_level' => 'A', 'principle' => '5_general', 'title' => $title,
                'goal' => 'Anforderung der EN 301 549, Kapitel ' . $nr . '. Gilt für Software, Kommunikation, Medienwiedergabe oder Dokumentation.',
                'instructions' => 'Prüfen, ob die Anforderung für diese Website gilt (z. B. Echtzeit-Kommunikation, eigene Videoplayer, Redaktionswerkzeuge). Wenn nicht: „Nicht anwendbar“ wählen und kurz begründen.',
                'test_type' => 'manual',
            ]);
        }

        // Freiwillige Zusatzprüfung: Kriterien der Stufe AAA (nicht Teil der BITV; erscheinen erst, wenn in den Einstellungen die Stufe AAA gewählt ist)
        foreach ([
            ['1.4.6', 'Kontrast erweitert (AAA)', 'Text hat einen Kontrast von mindestens 7:1 (große Schrift 4,5:1).', 'Mit einem Kontrastprüfer Fließtext, Links und Beschriftungen messen.', 'semi_automatic'],
            ['1.4.8', 'Visuelle Darstellung (AAA)', 'Textblöcke sind nutzbar: Farben wählbar, höchstens 80 Zeichen je Zeile, kein Blocksatz, Zeilenabstand mindestens 1,5, Absatzabstand mindestens 1,5-fach.', 'Längere Textabschnitte prüfen: Zeilenlänge, Blocksatz, Zeilen- und Absatzabstand.', 'manual'],
            ['1.4.9', 'Schriftgrafiken ohne Ausnahme (AAA)', 'Text wird nur als Text dargestellt, nur Logos sind als Bild erlaubt.', 'Bilder mit Schrift suchen.', 'manual'],
            ['2.1.3', 'Tastatur ohne Ausnahme (AAA)', 'Alle Funktionen sind per Tastatur bedienbar, auch solche, die vom Bewegungsverlauf abhängen (Zeichnen, Ziehen).', 'Alle Funktionen ohne Maus ausprobieren.', 'manual'],
            ['2.2.3', 'Keine Zeitbegrenzung (AAA)', 'Zeitlimits spielen nur bei Echtzeit-Ereignissen (Auktion, Livestream) eine Rolle.', 'Sitzungsende und Zeitlimits suchen.', 'manual'],
            ['2.4.8', 'Orientierung (AAA)', 'Besucher erkennen, wo sie sich in der Website befinden (Brotkrumen, aktueller Menüpunkt).', 'Auf mehreren Ebenen prüfen, ob die Position erkennbar ist.', 'manual'],
            ['2.4.9', 'Linkzweck nur aus dem Linktext (AAA)', 'Der Zweck jedes Links ergibt sich allein aus dem Linktext.', 'Links wie „mehr“ oder „hier“ suchen, auch mit Kontext.', 'semi_automatic'],
            ['2.4.10', 'Abschnittsüberschriften (AAA)', 'Inhalte sind durch Abschnittsüberschriften gegliedert.', 'Längere Seiten auf fehlende Zwischenüberschriften prüfen.', 'manual'],
            ['2.4.12', 'Fokus nicht verdeckt, erweitert (AAA, WCAG 2.2)', 'Das fokussierte Element wird von festen Elementen gar nicht verdeckt.', 'Per Tab durch die Seite, auf feste Kopf- und Fußbereiche achten.', 'manual'],
            ['2.5.5', 'Zielgröße erweitert (AAA)', 'Klickziele sind mindestens 44 × 44 px groß.', 'Schalter, Icons und Links ausmessen.', 'manual'],
            ['3.1.3', 'Ungewöhnliche Wörter (AAA)', 'Fachbegriffe und Redewendungen werden erklärt (Glossar, Erklärung im Text).', 'Texte auf Fachwörter prüfen, Erklärungen suchen.', 'manual'],
            ['3.1.5', 'Leseniveau (AAA)', 'Texte, die über Grundschulniveau hinausgehen, haben eine einfachere Fassung oder Zusammenfassung.', 'Lesbarkeitswert prüfen (z. B. mit Sa11y) und einfache Fassungen suchen.', 'manual'],
            ['3.3.5', 'Kontexthilfe (AAA)', 'Zu Formularen gibt es kontextbezogene Hilfe.', 'Formulare auf Hilfetexte prüfen.', 'manual'],
            ['3.3.9', 'Zugängliche Anmeldung erweitert (AAA, WCAG 2.2)', 'Die Anmeldung verlangt gar keinen kognitiven Test, auch keine Objekterkennung.', 'Login und Captcha prüfen.', 'manual'],
        ] as [$sc, $title, $goal, $instructions, $type]) {
            $principle = ['1' => '1_perceivable', '2' => '2_operable', '3' => '3_understandable', '4' => '4_robust'][$sc[0]];
            self::addStep(['bitv_number' => '9.' . $sc, 'wcag_reference' => $sc, 'wcag_level' => 'AAA', 'principle' => $principle, 'title' => $title, 'goal' => $goal, 'instructions' => $instructions, 'test_type' => $type]);
        }

        // Weitere Pflichtangaben nach BITV 2.0 (§ 4 Leichte Sprache und Gebärdensprache, § 12 Erklärung und Feedback), gehören nicht zu den 98 Prüfschritten der BIK-Liste
        foreach ([
            ['B.1', 'Erklärung zur Barrierefreiheit veröffentlicht und verlinkt', 'Eine aktuelle Erklärung zur Barrierefreiheit ist veröffentlicht und von jeder Seite aus erreichbar (üblich: Link im Footer).', 'Footer auf mehreren Seiten prüfen, Link öffnen. Inhalt: Stand der Vereinbarkeit, nicht barrierefreie Teile mit Begründung, Datum der Erstellung, Kontakt zum Feedback, Hinweis auf das Durchsetzungsverfahren.', 'manual'],
            ['B.2', 'Feedback-Möglichkeit zur Barrierefreiheit', 'Besucher können Barrieren melden (E-Mail, Formular oder Telefon). Die Möglichkeit ist über die Erklärung und von jeder Seite aus auffindbar, und Anfragen werden beantwortet.', 'Kontaktweg in Erklärung und Footer prüfen, Testanfrage stellen und Antwortzeit festhalten.', 'manual'],
            ['B.3', 'Informationen in Leichter Sprache', 'Wesentliche Informationen zu Inhalten, Navigation und Kontakt stehen in Leichter Sprache bereit (bei Stellen des Bundes Pflicht).', 'Prüfen, ob es eine Seite in Leichter Sprache gibt, ob sie von der Startseite aus zu finden ist und ob sie die Regeln der Leichten Sprache einhält. Trifft die Pflicht nicht zu, „Nicht anwendbar“ wählen und begründen.', 'manual'],
            ['B.4', 'Informationen in Deutscher Gebärdensprache', 'Wesentliche Informationen stehen als Video in Deutscher Gebärdensprache bereit (bei Stellen des Bundes Pflicht).', 'Prüfen, ob es ein Gebärdensprach-Video gibt, ob es von der Startseite aus zu finden ist und ob es Untertitel hat. Trifft die Pflicht nicht zu, „Nicht anwendbar“ wählen und begründen.', 'manual'],
        ] as [$nr, $title, $goal, $instructions, $type]) {
            self::addStep(['bitv_number' => $nr, 'wcag_reference' => null, 'wcag_level' => 'A', 'principle' => '6_duties', 'title' => $title, 'goal' => $goal, 'instructions' => $instructions, 'test_type' => $type]);
        }
    }
    
    protected static function addStep(array $data): void
    {
        $data['id'] = count(self::$catalog) + 1;
        $data['declaration_text'] = self::DECLARATION_TEXTS[$data['bitv_number']] ?? '';
        self::$catalog[] = $data;
    }
    
    public static function getByPrinciple(string $principle): array
    {
        return array_filter(self::getCatalog(), fn($step) => $step['principle'] === $principle);
    }
    
    public static function getByWcagLevel(string $level): array
    {
        return array_filter(self::getCatalog(), fn($step) => $step['wcag_level'] === $level);
    }
}
