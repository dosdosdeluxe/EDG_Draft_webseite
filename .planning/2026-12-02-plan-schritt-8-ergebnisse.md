# Plan: Matchplay-Ergebnisse melden und freigeben (Schritt 8)

Stand 2026-12-02. Status: **Teil 1 (Daten, Logik, Seiten, Korrektur nach Freigabe) und Teil 2 (Mails, Freigabe nach 24 Stunden, Erinnerung, öffentlicher Turnierbaum) gebaut.**

**Entschieden am 2026-12-02:**
- **A2:** Ohne Einwilligung „Name in Ergebnislisten“ zeigt der öffentliche Turnierbaum nur Initialen („A. B.“). Gegner und Spielführer sehen immer den Namen. Risiko, vor der Entscheidung genannt: In einem Verein mit etwa 50 Mitgliedern sind Initialen fast so identifizierend wie der Name, und der Einwilligungstext verspricht, dass der Name nur mit Einwilligung öffentlich steht. Das Risiko ist bewusst eingegangen, der Einwilligungstext muss deshalb Initialen erwähnen (juristisch zu prüfen).
- **B1:** Mails an die beiden Spieler und den nächsten Gegner gehören zum Spielbetrieb und gehen immer raus.
- **C:** später. Bis dahin gilt reines K.-o.-System (C1).
- Gemeint ist das **Matchplay 2027** (K.-o.-Turnierbaum auf `/matchplay/`), nicht die Winter-Matchplay-Serie in `public/matchplay-winter/`. Die bleibt unberührt.
Grundlage: `2026-12-01-design-schritt-8-ergebnisse.md` (Ablauf), Attrappe `src/pages/vorschau/matchplay-freigabe.astro` (Mailtexte, Freigabe-Ansicht), Entscheidungen 11 und 12 aus `2026-12-01-entscheidungen.md` (automatische Freigabe nach 24 Stunden, Paarungen von Hand).
Ausgangslage: Zweig `feat/beitraege` (5bc946c), 280 Tests grün auf PHP 8.5 und 8.0, nächste freie Migration ist `008.sql`.

## Ziel

Ein Matchplay-Ergebnis geht vom Spieler über seinen Gegner zum Spielführer und erscheint dann im Turnierbaum, ohne dass ein Spieler zu Unrecht öffentlich dasteht oder das Turnier wegen eines Urlaubs des Spielführers stillsteht.

**Nicht-Ziele:** Scorekarte (gestrichen), Trostrunde (die Platzhalterdaten kennen „Viertelfinale Trostrunde“, siehe Entscheidung C), Wertungen der Eagle Tour, die Winter-Matchplay-Serie (`public/matchplay-winter/` bleibt zuständig), automatische Auslosung.
**Gescheitert wäre es, wenn** ein Ergebnis gegen den Willen eines Spielers öffentlich wird, ein Name ohne Einwilligung öffentlich steht oder eine Freigabe ohne Spielführer nie erfolgt.

## Zwei Punkte, die der Entwurf nicht behandelt

1. **Namen im öffentlichen Turnierbaum.** Die Einwilligung `name_ergebnisliste` („Ihr Name erscheint öffentlich in den Wertungen“) ist laut `MemberRepo` eine Handarbeit: „Der Verein sieht Ihre Wahl und muss sie bei Veröffentlichungen beachten.“ Der Turnierbaum ist so eine Veröffentlichung. Ohne Regel stünden alle Spieler öffentlich, auch ohne Einwilligung. Siehe Entscheidung A.
2. **Die automatische Freigabe braucht einen Auslöser.** Es gibt keinen Cron. Erinnerungen laufen heute beim Absenden eines beliebigen Formulars (`Router`, `sendDueReminders`), ein Seitenaufruf darf nichts schreiben. In einer ruhigen Nacht kommt vielleicht über Stunden kein Formular. Siehe „Automatische Freigabe“ unten.

## Entscheidungen für dich

**A. Namen im öffentlichen Turnierbaum, wenn die Einwilligung fehlt.**
- A1 (Empfehlung): Es erscheint „Spieler 3“ (Setzplatz). Der Gegner und der Spielführer sehen immer den Namen, nur die Öffentlichkeit nicht.
- A2: Nur Initialen („A. B.“). Bei etwa 50 Mitgliedern ist das fast so gut wie der Name, deshalb nicht empfohlen.
- A3: Gar nicht anzeigen, solange die Einwilligung fehlt (Partie steht als „wartet auf Freigabe“).
- Mit Einwilligung: Vorname und Initial des Nachnamens („Andreas B.“), wie bei den Beiträgen.

**B. Mails an Spieler und die Einwilligung `turnierergebnisse`.**
Der Entwurf sagt, Freigabemails gehören zum Turnierbetrieb und brauchen keine Einwilligung. Dieselbe Einwilligung heißt aber „Turnierergebnisse per Mail“ („Nachricht, sobald eine Wertung fertig ist“) und ist laut Text sofort wirksam. Zwei Lesarten:
- B1 (Empfehlung): Mails an die **beiden Spieler der Partie** und den **nächsten Gegner** gehören zum Spielbetrieb (sie müssen sich verabreden) und gehen immer raus. Die Einwilligung gilt nur für Rundmails an alle über Ergebnisse. Das muss in den Einwilligungstext und die Datenschutzerklärung aufgenommen werden (juristisch zu prüfen).
- B2: Mails nur an Spieler mit Einwilligung. Wer nicht eingewilligt hat, erfährt vom Spielführer.

**C. Trostrunde.** Die Platzhalterdaten zeigen eine „Trostrunde“. C1 (Empfehlung): erst nur reines K.-o.-System (Viertelfinale, Halbfinale, Finale, wahlweise 4, 8 oder 16 Spieler), Trostrunde später. C2: gleich mit Trostrunde, größerer Umfang.

## Ablauf (wie im Entwurf, mit meinen Festlegungen)

1. **Saison anlegen:** Spielführer, Vorstand oder Admin (`tournaments.manage`) wählen Jahr und Größe (4, 8 oder 16 Spieler). Die App erzeugt alle Runden und leeren Partien.
2. **Paarungen von Hand:** Der Spielführer trägt die Spieler der ersten Runde ein (Auswahl aus aktiven Mitgliedern). Spätere Runden füllen sich durch Freigaben.
3. **Melden:** Einer der beiden Spieler wählt Sieger und Ergebnis (Auswahlfelder, keine freie Eingabe). Status `gemeldet`.
4. **Bestätigen:** Der Gegner bekommt eine Mail und bestätigt oder widerspricht mit kurzer Begründung. Status `bestaetigt` oder `strittig`.
5. **Freigeben:** Spielführer, Vorstand oder Admin geben frei oder weisen zurück (zurück auf `offen`, mit Grund per Mail an beide). Ein strittiges Ergebnis entscheidet nur diese Gruppe.
6. **Folgen:** Sieger rückt in die nächste Partie vor. Mails an Sieger, nächsten Gegner und Unterlegenen (Texte aus der Attrappe).

**Ergebnisformat:** `N&M` (N größer als M, M mindestens 1, N höchstens 10, N plus M höchstens 18), `1 auf` oder `2 auf` nach 18 Löchern, Sieg am 19. bis 36. Loch. Eingabe über Auswahl, die App speichert nur eine geprüfte Form.

**Wer darf was:** Melden und bestätigen nur die beiden Spieler der Partie (alle anderen bekommen 404). Freigeben nur `tournaments.manage`. Kein Spieler bestätigt sein eigenes Ergebnis.

## Automatische Freigabe nach 24 Stunden

Voraussetzung: beide haben bestätigt, niemand hat widersprochen, 24 Stunden seit der Bestätigung.
- **Anzeige:** Die öffentliche Seite wertet die Regel beim Lesen aus, ohne zu schreiben. Eine Partie, die nach der Regel freizugeben ist, erscheint im Turnierbaum, auch wenn noch kein Formular abgeschickt wurde.
- **Schreiben:** Beim nächsten abgesendeten Formular (wie bei den Turnier-Erinnerungen) wird sie als „automatisch freigegeben“ gespeichert, der Sieger rückt vor, die Mails gehen raus. Bis dahin steht nach außen schon alles richtig, nur die Mails kommen später.
- **Erinnerung an den Spielführer** nach 12 Stunden, einmal je Partie, auf demselben Weg. Ohne Spielführer gehen sie an Vorstand und Admin.
- **Grenze:** Hat das Turnier keinen Spielführer und kein Formular wird abgeschickt, kommen die Mails verspätet. Wenn Alfahosting einen Cron erlaubt, wird das sauber, das klärt der Servertest.

## Öffentlicher Turnierbaum

Wie bei „Aktuelles“: eine öffentliche Seite der App (`?r=matchplay`, ohne Cookie über `publicPage`), gerendert aus der Datenbank. Sie zeigt freigegebene Ergebnisse, „wartet auf Freigabe“ für gemeldete Partien und „folgt“ für offene. Namen nach Entscheidung A.
**Ehrlicher Hinweis:** Die App liegt nur im Entwurfspaket (dev26), nicht im Livepaket. Die statische Seite `/matchplay/` mit den Platzhalterdaten bleibt, bis der Mitgliederbereich live geht. Das ist eine Go-Live-Frage, nicht Teil dieses Schritts.

## Daten (Migration `008.sql`)

- `matchplay_seasons` (Jahr, Name, Größe, Stand)
- `matchplay_rounds` (Saison, Position, Name)
- `matchplay_matches`: Runde, Position, Spieler A und B (Mitglied oder leer), nächste Partie und Platz (`a` oder `b`), Sieger, Ergebnis, Status (`offen`, `gemeldet`, `bestaetigt`, `strittig`, `freigegeben`), wer und wann gemeldet, bestätigt, widersprochen (Grund), freigegeben (oder automatisch), Zeitpunkt der Erinnerung, Version (wie bei Beiträgen, Änderungen nur auf der gesehenen Version).
- `DataExport`: Spielerverweise gehören dem Mitglied, Spalten mit Begründung klassifizieren, sonst wird `exportTest` rot. Die Mailarten kommen in `MAIL_KINDS`, Protokollvorgänge in die Liste in `DataExport`.

## Dateien und Reihenfolge

1. Migration `008.sql`, `DataExport`, Test für Schema und Export.
2. `app/src/Matchplay.php` (Saison, Paarungen, Statuswechsel auf Versionen, Vorrücken, Ergebnisprüfung). Tests zuerst: Ergebnisformat, Statuswechsel, Vorrücken, Rechte.
3. Seiten für Spieler (melden, bestätigen) und Spielführer (Saison, Paarungen, Freigabe): `app/src/Pages/MatchplayPages.php`, Vorlagen, Routen in `routes.php`, Tabelle in `accessTest.php`, GET-Seiten in `skripte/app-pages.mjs`.
4. Mails und Auslöser: `sendDueMatchplay()` im `Router` neben den Turnier-Erinnerungen, Mailarten und Texte.
5. Öffentliche Seite `?r=matchplay`, Namensregel nach A.
6. Prüfung: `npm run app:test` auf PHP 8.5 und 8.0, `npm run app:e2e`, `npm run pruefen:app` (axe hell und dunkel, 320 und 390 px), ECC-Review, Push, `gh run list`.

## Tests (zuerst, rot)

Nur die beiden Spieler melden und bestätigen; niemand bestätigt sein eigenes Ergebnis; Widerspruch blockiert die automatische Freigabe; automatische Freigabe mit gestellter Uhr genau nach 24 Stunden und nicht früher; Sieger rückt an den richtigen Platz; Mails an genau drei Personen mit den richtigen Texten, keine Mail an Ausgetretene; Wiederholung eines Formulars ändert nichts; Namensregel (mit und ohne Einwilligung); Ergebnisformate gültig und ungültig (10&8, 3&3, 19. Loch); Rechte aller fünf Rollen in der Zugriffstabelle; Turnierbaum barrierefrei bei 320 px.

## Risiken

- **Rechtlich:** Namen und Ergebnisse sind personenbezogen. Texte der Einwilligungen und Datenschutzerklärung sind Entwürfe und brauchen juristische Prüfung vor dem Echtbetrieb (steht schon so in `CLAUDE.md`).
- **Technik:** Mails und Freigabe hängen an einem Formular-Auslöser (siehe oben). Der Servertest klärt, ob `mail()` und eventuell Cron gehen.
- **Umfang:** Das ist größer als Schritt 6. Ich teile es in zwei Lieferungen: Teil 1 sind die Punkte 1 bis 3 (Daten, Logik, Seiten für Spieler und Spielführer), Teil 2 sind 4 und 5 (Mails, Auslöser, öffentliche Seite).
