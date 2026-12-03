# Plan: Starterlisten-Tool im Mitgliederbereich (Variante A)

## Context
Die Vorschaukarte „Turnier zusammenstellen“ verspricht Flights und die Prüfung früherer Paarungen. Die App liefert heute nur eine Starter-CSV, die man von Hand ins „Golf Starterlisten Tool V1.4“ lädt. Ziel: Ein Knopf „Flights einteilen“ am Turnier öffnet das Tool hinter der Anmeldung, mit den Anmeldungen schon geladen.

Varianten: **A** Tool einbetten (von dir gewählt, klein). B zusätzlich Startliste veröffentlichen. C in PHP neu bauen. Es bleibt bei einer Einteilungslogik (Entscheidung aus Phase 2).

## Beim Prüfen aufgefallen
- Im Tool sind 8 Turnierfelder vorausgefüllt, darunter bei „Spielleitung“ ein echter Name. Das Repo ist öffentlich.
- Doppelte erkennt das Tool an Name **und** Verein. Wer im Tool den Verein ändert, bekäme denselben Spieler beim nächsten Öffnen doppelt.
- Die Paarungshistorie füllt sich nur durch Import. Gebildete Flights wandern nicht von selbst hinein.
- Das Feld „Platz“ enthält Platzdaten (Par, Slope, CR), nicht den Austragungsort.

## Umsetzung
1. **Kopie des Tools** nach `app/starterliste/starterliste.html` (nicht `app/tools/`, das wird nie ausgeliefert). Quelle: `~/Claude/Projects/Golf Starterlisten Tool/Golf_Starterlisten_Tool_Eintracht V1.4.html`.
   - Entfernen: Demo-Datensatz samt Knopf, alle vorausgefüllten Werte außer der Startzeit, Eintracht-Texte durch neutrale ersetzen. Vor dem Commit den Rest auf Namen, Adressen und Logos prüfen.
2. **Start-Haken** am Skriptende der Kopie. Er liest `<script type="application/json" id="edg-start">`:
   - legt je Turnier einen Datensatz „Name (Datum) #ID“ an oder wechselt dorthin, füllt Titel (mit Ort) und Datum,
   - filtert nach **Name mit Anzahl** und gibt nur Neue an das vorhandene `importPlayersFromText`,
   - zieht die Vorgabe (HCPI) vorhandener Spieler aus der App nach, alles andere bleibt wie im Tool bearbeitet,
   - nennt Spieler, die im Tool stehen, aber nicht angemeldet sind, und löscht niemanden,
   - übernimmt in einen neuen Datensatz Historie und Logo vom zuletzt benutzten.
3. **Route** `POST tournament-flights` in `app/src/routes.php`, Recht `tournaments.manage`, mit Formular-Token wie `tournament-csv`. Methode in `app/src/Pages/TournamentPages.php`, nutzt `self::target()` und `Entries::starterCsv()`.
   - Daten als JSON mit `JSON_HEX_TAG | JSON_HEX_AMP`. Namen ändern Mitglieder selbst, deshalb zusätzlich `<` und `>` entfernen.
   - Eigene CSP nur für diese Antwort (der `Router` überschreibt sie nicht): `default-src 'none'`, `script-src` mit SHA-256-Hashes des Tool-Skripts und des Druck-Skripts, **kein** `unsafe-inline` für Skripte, `style-src 'unsafe-inline'`, `img-src data: blob:`, `frame-ancestors 'none'`.
   - Link „Zurück zum Turnier“. Audit-Eintrag `starter_flights`, Bezeichnung in `app/src/DataExport.php`.
4. **Knopf** „Flights einteilen“ in `app/templates/tournament.php` mit dem Satz: „Die Einteilung wird nur in diesem Browser gespeichert.“
5. **Paket:** `app-package.mjs` kopiert zusätzlich `app/starterliste` nach `intern/starterliste` (per `.htaccess` gesperrt).
6. **Vorschau und Doku:** Karten in `src/pages/vorschau` an den echten Stand anpassen (Prüfung nur gegen importierte Historie, Schritt 7 Browser-Rechtschreibprüfung statt KI). Regel in der Projekt-`CLAUDE.md`: Die Kopie ist abgeleitet, Fehler zuerst im Original beheben.

## Nicht enthalten
- Startliste für Mitglieder veröffentlichen, Speicherung auf dem Server, gemeinsames Arbeiten mehrerer Spielführer.
- Automatische Übernahme gebildeter Flights in die Historie (kann das Original auch nicht, lässt sich später ergänzen).
- Umbau des Tools für Handy und Barrierefreiheit. Es ist für den Computer gedacht und läuft nicht durch `pruefen:app`.

## Risiken
- Daten liegen im Browser: Auf einem anderen Rechner ist der Stand leer, und sie bleiben nach dem Abmelden liegen (gemeinsam genutzte Rechner).
- Die Historie aus deinem lokalen Tool muss einmal je Browser importiert werden.
- Erste Seite im Mitgliederbereich mit JavaScript. Schutz sind die CSP mit Hashes und das Escaping im Tool.
- Zwei Stände des Tools. Der Tool-Code wird mit dem Repo öffentlich.

## Verifikation
- PHP-Tests (`node skripte/php.mjs app/tests/run.php`, 8.5 und 8.0), zuerst rot: Mitglied bekommt 403, Spielführer 200, falsches Token 403, CSP-Hashes passen zum ausgelieferten Skript, Name mit `</script>` und `<img onerror>` bricht nicht aus, vorausgefüllte Felder sind leer.
- Playwright in `skripte/e2e`: Knopf öffnet das Tool mit den Angemeldeten, zweites Öffnen verdoppelt nichts (auch nach geändertem Verein), Flights bilden, importierte Historie ist im nächsten Turnier da und warnt, Druckfenster und Downloads gehen, **keine CSP-Meldungen**.
- Historien-Import zusätzlich mit deiner echten Datei, nur lokal (nicht dev26, nicht ins Repo), wenn du mir eine nennst.
- `npm run app:e2e`, `npm run pruefen:app`, Bildschirmfoto für dich.
- Erst nach deiner Freigabe: Commit auf `feat/beitraege`, Upload nach dev26 (nur geänderte Dateien, nie `private-path.php`, `api.php`, `data.json`, Wurzel-`.htaccess`), Flight-Test in `Testbericht_Paket_C.docx` ergänzen.
