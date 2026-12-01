# Design: Anmeldung mit Passwort, Einladung und Zurücksetzen

Stand 2026-11-30. Status: freigegeben am 2026-11-30, mit zweitem Schritt für Vorstand und Admin. Schritt 2 der Reihenfolge vom 30.11.

## Ziel

Der Verein importiert später die E-Mail-Adressen seiner Mitglieder und schreibt sie an. Jedes Mitglied legt über den Link in dieser Einladung selbst sein Passwort fest. Wer es vergisst, setzt es ohne Hilfe des Vorstands selbst zurück.

Die Anmeldung per Link und Zahlencode ohne Passwort entfällt ganz. Es gibt keinen Ausweichweg (Entscheidung vom 30.11.).

**Nicht-Ziele:** CSV-Import (gehört zu Schritt 3, Backend), Echtbetrieb mit echten Adressen, Passkeys, Anmeldung über Google oder Apple, Anzeige zum Aufdecken des Passworts (bräuchte JavaScript), Option „angemeldet bleiben“.

**Gescheitert wäre es, wenn** ein Passwort lesbar gespeichert oder verschickt wird, jemand ohne Zugriff auf das Postfach ein fremdes Konto übernimmt, sich herausfinden lässt, welche Adressen Mitglieder sind, oder ein Mitglied ohne den Vorstand nicht mehr hineinkommt, obwohl es sein Postfach noch hat.

**Rahmen:** Prototyp mit erfundenen Daten, kein JavaScript, PHP 8.0 lauffähig, WCAG 2.1 AA, Zielgruppe ab 60, harte Regeln aus `CLAUDE.md` und `.planning/PLAN-PHASE2.md`.

## Ansätze

| Weg | Abwägung | Ergebnis |
|---|---|---|
| Bestehende PHP-Anmeldung erweitern | Passt zu Router, Rechteprüfung, Ratenbegrenzung und Testpostfach, die es schon gibt. Keine neue Abhängigkeit | **Gewählt** |
| Fertige Bibliothek (z. B. per Composer) | Neue Abhängigkeit, eigener Aufbau, offen ob mit PHP 8.0 und Alfahosting lauffähig | Verworfen |
| Zugang über den Webserver (Basic Auth je Mitglied) | Kein Zurücksetzen ohne Admin, keine Einladung | Verworfen |

## Abläufe

**Einladen.** Vorstand und Admin sehen bei jedem Mitglied den Stand: „Kein Passwort, nicht eingeladen“, „Eingeladen am …, Link gültig bis …“ oder „Passwort festgelegt am …“. Ein Knopf schickt die Einladung, eine zweite ersetzt die erste. In der Mitgliederliste schickt ein Knopf die Einladung an alle, die aktiv oder ruhend sind, noch kein Passwort haben und keine gültige Einladung. Vorher zeigt eine Bestätigungsseite die Zahl der Empfänger. Ausgetretene bekommen nie eine. Der Link gilt 14 Tage.

**Passwort festlegen.** Der Link führt auf eine Seite, die das Konto (die Adresse) zeigt, damit ein untergeschobener fremder Link auffällt. Das Mitglied gibt das neue Passwort zweimal ein. Erst das Absenden verbraucht den Link, das bloße Öffnen nicht (Mail-Scanner). Danach ist das Mitglied angemeldet.

**Passwort vergessen.** Auf der Anmeldeseite führt „Passwort vergessen?“ zu einem Feld für die E-Mail-Adresse. Jede Adresse bekommt dieselbe Antwort, ob bekannt, unbekannt oder ausgetreten. Nur ein bekanntes, nicht ausgetretenes Konto bekommt eine Mail. Der Link gilt 60 Minuten und führt auf dieselbe Seite wie die Einladung. Das funktioniert auch für Mitglieder, die noch nie ein Passwort hatten. Eine abgelaufene Einladung ist dadurch kein Fall für den Vorstand.

**Anmelden.** E-Mail-Adresse und Passwort. Bei jedem Fehler erscheint derselbe Satz: „E-Mail-Adresse oder Passwort stimmt nicht.“ Darunter steht immer der Hinweis auf „Passwort vergessen?“, auch für Konten ohne Passwort.

**Passwort ändern** auf „Meine Daten“: bisheriges Passwort, neues Passwort zweimal.

**E-Mail-Adresse ändern** auf „Meine Daten“ verlangt zusätzlich das aktuelle Passwort. Sonst bleibt der Ablauf aus Etappe 2.

**Nach jedem neuen Passwort** (Einladung, Zurücksetzen, Ändern) enden alle anderen Anmeldungen, offene Links werden ungültig, und eine Mail meldet „Ihr Passwort wurde geändert“.

**Postfach verloren:** Vorstand oder Admin ändern die Adresse (wie heute) und schicken eine Einladung an die neue.

## Zweiter Schritt für Vorstand und Admin (entschieden am 30.11.: ja)

Wer Vorstand oder Admin ist, bekommt nach dem richtigen Passwort einen sechsstelligen Code per Mail, gültig 10 Minuten, nur in diesem Browser. Diese Rollen sehen alle Mitgliederdaten. Der Code schützt vor erratenen oder anderswo gestohlenen Passwörtern, nicht vor einem übernommenen Postfach. Weil eine Anmeldung 90 Tage hält, fällt der Code selten an. Die Technik dafür gibt es schon (Codes, Versuchszähler, Bindung an den Browser).

## Passwortregeln

- Mindestens 12 Zeichen, höchstens 64. Keine Pflicht zu Ziffern oder Sonderzeichen. Hinweis am Feld: „Tipp: ein kurzer Satz, zum Beispiel drei Wörter.“
- Abgelehnt werden häufige Passwörter aus einer kurzen eigenen Liste, Vereinsbegriffe (Eagle, Golfers, Dribbdebach) und Passwörter, die die eigene Adresse oder den eigenen Namen enthalten.
- Beide Eingaben müssen gleich sein.
- Hinweis am Feld, solange es der Prototyp ist: „Bitte kein Passwort verwenden, das Sie woanders nutzen.“
- Die Felder tragen `autocomplete` (`username`, `current-password`, `new-password`), damit Passwort-Manager und gespeicherte Passwörter funktionieren.

## Sicherheit

- Gespeichert wird nur `password_hash` mit dem Standardverfahren (bcrypt, geprüft mit PHP 8.0.30 und 8.5.12 in WebAssembly, Argon2 fehlt dort). Bei der Anmeldung wird ein veralteter Hash erneuert. Bcrypt liest nur 72 Byte: Längere Eingaben werden abgelehnt.
- Bei unbekannter Adresse rechnet der Server trotzdem einen Hash, damit die Antwortzeit nichts verrät.
- Fehlversuche: je Adresse 10 pro Stunde, je IP 30 pro Stunde. Gezählt wird auch für unbekannte Adressen, sonst verrät die Sperre, welche Adressen es gibt. Ein neues Passwort setzt den Zähler der Adresse zurück. So kann ein Angreifer ein Mitglied nicht dauerhaft aussperren.
- Links wie heute: 32 zufällige Bytes, nur als SHA-256 gespeichert, Verbrauch atomar per POST. Versandgrenzen für „Passwort vergessen“ wie heute für Anmeldelinks. Einladungen zählen nicht gegen diese öffentlichen Grenzen.
- Wer austritt, verliert neben den Anmeldungen auch den Passwort-Hash.
- Weder Passwort noch Hash erscheinen in Mails, Protokoll oder Datenexport. Der Export nennt nur, wann das Passwort festgelegt wurde.

## Testkonten

Im Repository steht kein Passwort. Testkonten bekommen ihres über „Passwort vergessen“ und das Testpostfach, die automatischen Tests genauso. Damit gilt weiter: Wer das Dev-Passwort hat, kommt über das Testpostfach in jedes Testkonto (bekanntes Risiko 2 im Plan).

## Daten

Neue Migration `002.sql`:
- `members`: Passwort-Hash und Zeitpunkt der letzten Festlegung.
- `login_requests` wird neu aufgebaut (SQLite kann die erlaubten Zwecke nicht nachträglich ändern), Zwecke `invite`, `reset`, `email_change` und `second_factor`. Code, Versuchszähler und Bindung an den Browser bleiben für den zweiten Schritt.

Spätere Migrationen (Avatar, Turniere und weitere) nehmen die nächste freie Nummer in der Reihenfolge der Umsetzung. Die betroffenen Dokumente werden angepasst.

## Was sonst mitgeändert wird

- Seiten und Routen für Anmelde-Link und Code entfallen (der Code bleibt als zweiter Schritt für Vorstand und Admin).
- Testpostfach: macht die neuen Links anklickbar.
- Datenexport, Rechte-Tabelle in `app/tests/accessTest.php`, Seitenliste in `skripte/app-pages.mjs`.
- Vorschau-Attrappen: `vorschau/anmeldung.astro` zeigt Passwort und „Passwort vergessen“ statt „Warum kein Passwort?“, die Karte in `vorschau/index.astro` bekommt einen neuen Text.
- `README.md`, `CLAUDE.md` und Abschnitt 7 von `.planning/PLAN-PHASE2.md`.

## Prüfen

- Zuerst Tests (rot), dann Code. Abgedeckt: gleiche Antwort für bekannte, unbekannte und ausgetretene Adressen beim Anmelden und bei „Passwort vergessen“; Link zweimal öffnen verbraucht nichts, Absenden klappt einmal; Ablauf nach 60 Minuten und 14 Tagen; Passwortregeln; Grenzen für Fehlversuche; Ende der anderen Sitzungen; Hinweismails; Adressänderung nur mit Passwort; Einladen nur durch Vorstand und Admin; Sammeleinladung überspringt die Richtigen; kein Passwort und kein Hash in Mails, Protokoll und Export; Austritt löscht den Hash; Ablauf mit PHP 8.0 und 8.5.
- `npm run app:e2e` und `npm run pruefen:app` (axe hell und dunkel, 320 px, kein `<script>`), dazu einmal der ganze Ablauf von Einladung bis Anmeldung im echten Browser.

## Offen und Risiken

- Ein Passwort, dessen Zurücksetzen über die Mail läuft, ist kaum sicherer als der bisherige Anmeldelink. Wer das Postfach hat, hat das Konto. Für die Zielgruppe ist das Passwort eine zusätzliche Hürde.
- Massenversand an echte Adressen über `mail()` bei Alfahosting ist ungeprüft (Grenzen, Spam-Einstufung). Für den Echtbetrieb ist ohnehin SMTP nötig.
- Die Mailtexte (Einladung, Zurücksetzen, Hinweis) sind Entwürfe.

## Nachträge aus der Prüfung (2026-12-01)

- Grenzen für „Passwort vergessen“ zählen je Adresse und IP (3 in 15 Minuten, 10 am Tag), dazu höchstens 30 Mails je Adresse und Tag. So kann ein Fremder von einer IP aus die Links eines Mitglieds nicht aufbrauchen.
- Anmeldecodes haben eigene Zähler und werden von „Passwort vergessen“ nicht blockiert.
- Ändert die Verwaltung die Adresse, wird auch das Passwort gelöscht. Danach ist eine Einladung an die neue Adresse möglich.
- Bleibendes Risiko: Wer 10 falsche Passwörter je Stunde schickt, sperrt die Anmeldung einer Adresse. Das Mitglied kommt über „Passwort vergessen“ wieder hinein, die neue Sitzung hält 90 Tage. Zehn falsche aktuelle Passwörter im Profil sperren ebenso, das ist gewollt.

## Entscheidet beim Bauen Claude

Namen von Routen, Klassen und Spalten, Aufteilung der Dateien, die genaue Sperrliste, Wortlaut der Seiten.
