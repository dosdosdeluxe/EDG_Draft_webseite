# Design: Turniere mit Veranstalterrechten (Schritt 5)

Stand 2026-12-01. Status: Entwurf, wartet auf die Entscheidungen 6, 7 und 13 in `.planning/2026-12-01-entscheidungen.md`.

## Grundlage

Abschnitt 8 und Etappe 3 in `.planning/PLAN-PHASE2.md` gelten weiter: Einladung nur mit Rundmail-Einwilligung, Anmeldung mit Plätzen und Warteliste, automatisches Nachrücken, Erinnerung ohne Cron, Starter-CSV für das Starterlisten-Tool, Flights im Tool. Dieser Entwurf ergänzt nur, was seit dem 30.11. neu ist.

**Überschneidung geprüft:** Das Projekt „Golf Starterlisten Tool“ bleibt für Flights und Startlisten zuständig. Die App liefert ihm nur die CSV, sie baut die Einteilung nicht nach (erweitern statt neu bauen).

## Neu: Turnierveranstalter

- Spielführer, Vorstand oder Admin tragen bei einem Turnier ein oder mehrere Mitglieder als Veranstalter ein.
- Der Veranstalter darf Beiträge schreiben (Schritt 6), und zwar vom 7. Tag vor dem ersten Spieltag 0:00 Uhr bis zum 7. Tag nach dem letzten Spieltag 23:59 Uhr, deutsche Zeit. Danach erlischt das Recht von selbst, weil die Prüfung bei jedem Aufruf rechnet.
- Seine Beiträge sind dem Turnier zugeordnet.
- **Entscheidung 6:** Darf er auch Anmeldungen und Warteliste seines Turniers verwalten? Empfehlung: nein, nur Beiträge. Das hält die Rechte klein und die Turnierleitung bei Spielführer, Vorstand und Admin.

## Seiten

- Verwaltung: Turnierliste, Turnier anlegen und ändern, Veranstalter eintragen, Anmeldungen samt Warteliste, Starter-CSV.
- Mitglieder: „Turniere“ mit Anmelden und Absagen, eigener Status (Platz, Warteliste mit Position).

## Daten

Migration mit der nächsten freien Nummer: `tournaments` und `entries` wie in `PLAN-PHASE2.md`, dazu `tournament_organizers(tournament_id, member_id)`. Ein mehrtägiges Turnier bekommt einen ersten und letzten Spieltag.

## Prüfen

Wie Etappe 3 in `PLAN-PHASE2.md` (12 parallele Anmeldungen auf 3 Plätze, Einwilligung, Erinnerung mit gestellter Uhr, CSV byte-genau, Import ins echte Tool per Playwright). Dazu das Zeitfenster des Veranstalters mit gestellter Uhr: Tag minus 8 nein, minus 7 ja, plus 7 ja, plus 8 nein, auch über eine Zeitumstellung hinweg.

## Entscheidung 7: Korrektur des Starterlisten-Tools

`PLAN-PHASE2.md` hatte als streichbaren Teil vorgesehen, Fehler im Tool zu beheben (Warnung zu Wiederholungspaarungen fehlt im Druck und in der CSV, falsche feste Sätze, Kommawerte im Bearbeiten-Dialog). Empfehlung: als letzten Teil dieses Schritts machen, weil die gedruckten Listen sonst falsch sein können (Risiko 5 im Plan). Das Tool liegt in einem eigenen Projekt mit echten Namen: dort `git init` ohne Remote und nur mit erfundenen Namen testen.
