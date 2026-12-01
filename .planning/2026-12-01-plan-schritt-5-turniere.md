# Turniere mit Veranstalterrechten: Umsetzungsplan (Schritt 5)

> **Für die Umsetzung:** superpowers:executing-plans, in einer Sitzung.

**Ziel:** Spielführer, Vorstand und Admin legen Turniere an und laden ein, aktive Mitglieder melden sich an (Plätze, Warteliste, Nachrücken), Erinnerung ohne Cron, Starter-CSV für das Starterlisten-Tool, Veranstalter je Turnier mit Zeitfenster.

**Grundlage:** `.planning/PLAN-PHASE2.md` Abschnitt 8 und Etappe 3, `.planning/2026-12-01-design-schritt-5-turniere.md` (Entscheidungen 6 und 7 wie empfohlen: Veranstalter nur Beiträge; Korrektur des Starterlisten-Tools als letzter Teil). Zweig `feat/turniere` auf `feat/avatar`.

## Globale Vorgaben

Wie in den Plänen zu Schritt 2 bis 4. Dazu:

- Migration `005.sql`: `tournaments(id, name, play_date, end_date?, venue, format, capacity > 0, deadline_on, remind 0/1, reminded_at?, status entwurf|offen|abgesagt, next_seq, version)`, `entries(tournament_id, member_id, state eingeladen|platz|warteliste|abgesagt, invited_at?, seq?, registered_at?, promoted_at?, PRIMARY KEY(tournament_id, member_id), UNIQUE(tournament_id, seq))`, `tournament_organizers(tournament_id, member_id, PRIMARY KEY)`.
- Recht `tournaments.manage`: Spielführer, Vorstand, Admin. Mitglieder-Routen `self`.
- Jede Änderung an Anmeldungen in einer Transaktion (`BEGIN IMMEDIATE`). Ein Platz wird nur vergeben, wenn einer frei ist und niemand wartet, sonst Warteliste nach `seq`. Doppelt absenden ändert nichts.
- Anmelden: nur Status `aktiv`, nur Turniere mit Status `offen`, bis einschließlich `deadline_on` (deutsche Zeit). Absagen durch das Mitglied bis zum Vortag des Spieltags. Die Turnierleitung entfernt Anmeldungen und ändert Plätze bis zum Spieltag.
- Nachrücken nach Absage, Entfernen, mehr Plätzen und Austritt: kleinste `seq` der Warteliste, Nachricht in derselben Transaktion, Versand nach der Antwort. Niemand wird zurückgestuft (weniger Plätze als Belegte: es bleibt).
- Einladung nur an aktive Mitglieder mit Rundmail-Einwilligung zum Sendezeitpunkt, mit Abmeldelink; ohne Login-Token. Anmelden darf jedes aktive Mitglied, auch ohne Einladung.
- Erinnerung ohne Cron: fällig ab 2 Tage vor Fristende bis zur Frist; an Eingeladene ohne Antwort, die mindestens einen Tag vorher eingeladen wurden, mit Einwilligung zum Sendezeitpunkt. Jeder Aufruf der App prüft; `UPDATE … WHERE reminded_at IS NULL` lässt genau einen gewinnen. Knopf „Erinnerung jetzt senden“. Status: offen, gesendet am …, verpasst.
- Nachrück- und Absage-Mails gehen immer (Turnierbetrieb), ohne Abmeldelink.
- Veranstalter: Zeitfenster vom 7. Tag vor dem ersten Spieltag 0:00 bis zum 7. Tag nach dem letzten Spieltag 23:59, Europe/Berlin, bei jedem Aufruf neu berechnet. In diesem Schritt nur Daten, Verwaltung und die Prüffunktion; das Recht „Beiträge schreiben“ nutzt sie in Schritt 6.
- Starter-CSV exakt nach `PLAN-PHASE2.md`: nur Spieler mit Platz, UTF-8 ohne BOM, `;`, 10 Felder, keine Kopfzeile, keine Anführungszeichen, `Nachname, Vorname`, HCPI mit Punkt, sonst leer, sortiert nach HCPI; Tab, `;`, Zeilenumbrüche aus Werten entfernt; Zeilenende `\n`.
- Mitgliederliste: Spalte „Turniere `Jahr`“ (gespielte, also Platz bei vergangenen Turnieren des Jahres) und Filter „noch nicht gespielt“.
- Testdaten im Seed: zwei vergangene Turniere mit Plätzen und ein offenes mit Frist relativ zum Tag des Anlegens.

## Mails

| Art | Betreff |
|---|---|
| `tournament_invite` | Einladung: `Name` am `TT.MM.JJJJ` |
| `tournament_reminder` | Erinnerung: Anmeldung für `Name` bis `TT.MM.JJJJ` |
| `tournament_promoted` | Sie haben einen Platz: `Name` am `TT.MM.JJJJ` |
| `tournament_cancelled` | Abgesagt: `Name` am `TT.MM.JJJJ` |

## Tasks

1. **Turniere anlegen und verwalten:** Migration, `Tournaments`-Klasse, Routen `GET tournaments`, `GET tournament`, `GET tournament-edit`, `POST tournament-save`, `POST tournament-cancel`, Kachel in der Verwaltung, Veranstalter eintragen und entfernen (`POST tournament-organizers`), `Tournaments::organizerWindowOpen(int $memberId, int $now): bool`. Tests: Rechte, Prüfung der Felder, Version gegen Überschreiben, Absage mit Mail, Zeitfenster mit gestellter Uhr (minus 8 nein, minus 7 ja, plus 7 ja, plus 8 nein, über die Zeitumstellung), Export.
2. **Anmelden, Warteliste, Nachrücken:** Routen `GET my-tournaments`, `POST tournament-join`, `POST tournament-leave`, `POST tournament-entry-remove`, Plätze ändern rückt nach, Austritt rückt nach. Tests der Regeln aus den globalen Vorgaben.
3. **Einladung und Erinnerung:** `POST tournament-invite`, `POST tournament-remind`, Prüfung bei jedem Aufruf. Tests mit gestellter Uhr.
4. **Starter-CSV und Mitgliederliste:** `POST tournament-csv`, Spalte und Filter. Tests byte-genau; Playwright-Test importiert die Datei ins echte Tool, Pfad aus `STARTERLISTEN_TOOL`, ohne Pfad übersprungen.
5. **Browser und Doku:** `app-pages.mjs`, E2E, Bildschirmfotos, README, CLAUDE.md, Agentic OS.
6. **Starterlisten-Tool korrigieren** (eigenes Projekt, `git init` ohne Remote, nur erfundene Namen): Liste in `PLAN-PHASE2.md` Etappe 3 und Nebenbefund Komma.

Nicht möglich ohne echtes PHP: der Test mit 12 parallelen Prozessen auf 3 Plätze. Die Sperre per `BEGIN IMMEDIATE` ist in Schritt 2 vom Servertest abgedeckt (`probe.php`, „Sperre greift“); der parallele Test folgt, sobald natives PHP läuft.
