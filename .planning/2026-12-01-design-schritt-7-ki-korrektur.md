# Design: Textkorrektur durch die KI (Schritt 7)

Stand 2026-12-01. **Status: nicht umgesetzt, zurückgestellt.** Entschieden wurde die einfache Variante: nur die Rechtschreibprüfung des Browsers (`lang="de" spellcheck="true"` an Überschrift, Text und Bildbeschreibung der Beiträge, Video-Link ausgenommen). Keine KI, keine Kosten, kein Text verlässt den Server. Dieser Entwurf bleibt als spätere Option. Ergänzungen dafür, falls er wieder aufgenommen wird: Modell Haiku 5.5 einstellbar, nur für Beiträge, Monatslimit in der App zusätzlich zum Tageslimit je Person, `curl` statt Composer-SDK.

## Ziel

Beim Schreiben eines Beitrags (Schritt 6) und einer Nachricht an Mitglieder (Schritt 3) prüft Claude auf Wunsch Rechtschreibung und Zeichensetzung. Der eigene Text bleibt voreingestellt, der Vorschlag steht daneben. Vorlage ist die Attrappe „Textkorrektur“.

**Nicht-Ziele:** Umformulieren, Kürzen, Werbesprache, Übersetzen, automatische Korrektur ohne Knopfdruck.

**Gescheitert wäre es, wenn** die Korrektur Namen, Zahlen oder Ergebnisse verändert, Mitgliederdaten ohne Grundlage an Dritte gehen oder die Kosten unbemerkt steigen.

## Ablauf ohne JavaScript

Knopf „Rechtschreibung prüfen lassen“. Die Seite lädt einige Sekunden und zeigt dann eigenen Text und Vorschlag nebeneinander, Änderungen markiert (nicht nur farbig) und als Liste. Wahl: „Meinen Text behalten“ (voreingestellt), „Vorschlag übernehmen“, „Selbst ändern“. Den Unterschied berechnet der Server Wort für Wort.

## Schutz des Inhalts

- Die Anweisung an das Modell erlaubt nur Rechtschreibung und Zeichensetzung.
- Der Server vergleicht danach: Stimmen Zahlen oder Namen nicht mehr mit dem Original überein, verwirft er den Vorschlag und meldet das.

## Datenschutz

- Vor dem Senden ersetzt der Server Vor- und Nachnamen aller Mitglieder aus der Datenbank durch Platzhalter und setzt sie danach wieder ein. Namen von Gästen erkennt er nicht (Restrisiko).
- Hinweis am Knopf: „Der Text wird zur Prüfung an Anthropic in den USA übermittelt.“
- Vor dem Echtbetrieb: Vertrag zur Auftragsverarbeitung mit Anthropic, Speicherdauer der Anfragen klären, Datenschutzerklärung und Verarbeitungsverzeichnis ergänzen. Im Prototyp nur erfundene Texte.
- Protokolliert werden nur Anzahl und Kosten je Monat, keine Texte.

## Modell und Kosten (Entscheidung 10)

Annahme je Prüfung: rund 1.000 Token Eingabe (Anweisung plus 300 Wörter) und 2.000 Token Ausgabe einschließlich Denken; 60 Prüfungen im Monat. Preise laut Anthropic-Liste vom 03.11.2026.

| Modell | Preis je 1 Mio. Token (Eingabe / Ausgabe) | je Prüfung | je Monat |
|---|---|---|---|
| Claude Opus 5.5 (`claude-opus-5-5`, Anthropic-Standard) | 4 $ / 20 $ | ca. 0,044 $ | ca. 2,64 $ |
| Claude Sonnet 5.5 (`claude-sonnet-5-5`) | 2 $ / 10 $ | ca. 0,022 $ | ca. 1,32 $ |
| Claude Haiku 5.5 (`claude-haiku-5-5`) | 0,10 $ / 0,50 $ | ca. 0,001 $ | ca. 0,07 $ |

Alle drei sind für einen Verein günstig. Ob ein kleineres Modell für reine Rechtschreibung genügt, zeigt eine Messung an 10 echten Beispieltexten. Sie kostet Cent-Beträge, braucht aber deinen API-Schlüssel und läuft erst nach deinem Okay.

## Technik

- Offizielles PHP-SDK von Anthropic (Composer). Das ist die erste Abhängigkeit der App. Vorher klären: läuft es mit der PHP-Version von Alfahosting, und sind ausgehende HTTPS-Verbindungen erlaubt (`probe.php` ergänzen).
- API-Schlüssel nur in `config.php` auf dem Server, nie im Repository.
- Grenzen: höchstens 5.000 Zeichen je Prüfung, 20 Prüfungen je Person und Tag, Zeitlimit 30 Sekunden. Bei Fehler oder Zeitüberschreitung bleibt der eigene Text, Meldung „Die Prüfung ist gerade nicht möglich.“
- Ein monatliches Ausgabenlimit in der Anthropic-Konsole als zweite Bremse.

## Prüfen

Ohne echten API-Aufruf: Tests mit gestelltem Transport (Antwort, Fehler, Zeitüberschreitung, veränderte Zahl, veränderter Name). Ein echter Aufruf nur nach Freigabe.
