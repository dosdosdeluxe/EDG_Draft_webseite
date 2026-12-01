# Verwaltung, Rollen, Mitglieder-Import und Nachricht: Umsetzungsplan (Schritt 3)

> **Für die Umsetzung:** superpowers:executing-plans, in einer Sitzung. Schritte als Checkboxen.

**Ziel:** Ein Verwaltungsbereich mit Startseite, mehrere Rollen je Mitglied, CSV-Import der Mitgliederliste, Rundmail mit Abmeldelink, Scorekarte aus der Vorschau gestrichen.

**Aufbau:** Wie Schritt 2: Routen in `routes.php`, Rechte nur in `Permissions`, Datenzugriff in eigenen Klassen, Tests über `Router::handle()`. Rollen liegen künftig in `member_roles`; `members.role` bleibt als höchste Rolle (für Rang, Anzeige, Zählung der Admins) und wird beim Speichern der Rollen mitgeführt.

**Design:** `.planning/2026-12-01-design-schritt-3-verwaltung.md` (freigegeben). Baut auf Zweig `feat/passwort-anmeldung` auf.

## Globale Vorgaben

Wie im Plan zu Schritt 2 (PHP 8.0, kein JavaScript, keine Abhängigkeit, `defined('EDG_APP') || exit;`, SQL nur in Datenklassen, `e()` überall, neue Routen in `routes.php`, `accessTest.php` und bei GET in `skripte/app-pages.mjs`, neue Tabellen in `DataExport`, Umlaute, keine Gedankenstriche, Commits mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`, kein Push). Dazu:

- Migration `003.sql` für diesen Schritt (Rollen und Import-Zwischenspeicher in derselben Datei).
- `mitglied` ist die Grundrolle jedes Mitglieds und steht nicht in `member_roles`. Zusatzrollen: `redakteur`, `spielfuehrer`, `vorstand`, `admin`.
- Rang einer Person = höchster Rang ihrer Rollen (Mitglied = Redakteur 1, Spielführer 2, Vorstand 3, Admin 4). Rechte = Vereinigung der Rechte aller Rollen.
- Neue Rechte: `admin.area`, `members.import`, `members.message`, jeweils Vorstand und Admin.
- Import: höchstens 1 MB und 2000 Zeilen, Zwischenspeicher 1 Stunde, nur der Hochladende sieht und übernimmt ihn. Rollen werden nie importiert.
- Rundmail nur an aktive Mitglieder (wahlweise auch ruhende) mit gültiger Rundmail-Einwilligung zum Zeitpunkt des Versands. Abmeldelink ohne Anmeldung: HMAC über Mitglied und Art, GET zeigt nur eine Bestätigungsseite, erst POST trägt den Widerruf ein (Quelle `abmeldelink`).

## Texte

| Stelle | Text |
|---|---|
| Verwaltung, Überschrift | Verwaltung |
| Rollenfeld | Rollen (Mitglied ist jeder) |
| Letzter Admin | Mindestens ein Admin muss bleiben. |
| Import, Einleitung | Laden Sie die Mitgliederliste als CSV-Datei hoch. In Excel: „Speichern unter“ und „CSV UTF-8“ wählen. Pflichtspalten: Vorname, Nachname, E-Mail. Rollen werden nicht übernommen. |
| Import, Datei fehlt oder leer | Bitte eine CSV-Datei auswählen. |
| Import, zu groß | Die Datei ist zu groß (höchstens 1 MB und 2000 Zeilen). |
| Import, Spalte fehlt | Die Spalte „`Name`“ fehlt in der ersten Zeile. |
| Import, Knopf | `N` Mitglieder anlegen |
| Import, erledigt | `N` Mitglieder angelegt. |
| Import, abgelaufen (410) | Diese Vorschau ist abgelaufen. Bitte laden Sie die Datei noch einmal hoch. |
| Rundmail, Fußzeile | `Sie bekommen diese E-Mail, weil Sie Rundmails des Vereins zugestimmt haben. Abmelden: {link}` |
| Abmeldung, Seite | Keine Rundmails mehr? / Knopf „Rundmails abbestellen“ / danach „Sie bekommen keine Rundmails mehr. Zustimmen können Sie jederzeit wieder unter „Meine Daten“.“ |
| Rundmail, erledigt | Die Nachricht ging an `N` Mitglieder. |

## Tasks

### Task 1: Mehrere Rollen

**Dateien:** `app/migrations/003.sql`, `app/src/Permissions.php`, `app/src/MemberRepo.php`, `app/src/Session.php`, `app/src/Http.php` (`Request::inputList`), `app/src/Auth.php`, `app/src/Pages/MemberPages.php`, `app/src/DataExport.php`, `app/seed/seed.php`, `app/templates/member.php`, `members.php`, `home.php`; Tests `rolesTest.php` (neu), `membersTest.php`, `seedTest.php`, `migrationTest.php`.

**Schnittstellen:**
- `member_roles(member_id REFERENCES members ON DELETE CASCADE, role CHECK IN ('redakteur','spielfuehrer','vorstand','admin'), PRIMARY KEY(member_id, role))`; `003.sql` übernimmt `members.role`, wo sie nicht `mitglied` ist.
- `MemberRepo::roles(int $id): array` (sortiert nach Rang), `MemberRepo::setRoles(int $id, int $version, array $roles): bool` (setzt auch `members.role` auf die höchste und erhöht `version`), `adminCount()` zählt über `member_roles`.
- `find()`, `all()` und `Session::member()` liefern zusätzlich `roles` (Liste, ohne `mitglied`).
- `Permissions::allows()` prüft alle Rollen; `Permissions::rank(array $member): int`; `mayChangeIdentity` nutzt den Rang; `Permissions::label(array $member): string` („Vorstand, Redakteur“, sonst „Mitglied“).
- `Request::inputList(string $name): array` (nur Zeichenketten).
- Route `POST member-role` erwartet `roles[]`; Audit-Einzelheit `alt > neu` mit Komma-Listen.
- Zweiter Schritt bei der Anmeldung, wenn eine der Rollen in `Auth::SECOND_FACTOR_ROLES` ist.

**Tests (zuerst):** Rechte sind die Vereinigung (Vorstand und Redakteur sieht Mitglieder, ein Redakteur nicht); Rang aus der höchsten Rolle (Vorstand kann Adresse eines Spielführer-Redakteurs ändern, nicht die eines Vorstand-Redakteurs); Admin vergibt mehrere Rollen per Ankreuzfeldern, `members.role` wird die höchste; der letzte Admin kann sich die Rolle nicht nehmen; unbekannte Rolle 422; Code-Pflicht für eine Person mit Redakteur und Vorstand; Migration übernimmt alte Rollen; Export zeigt Rollen in Worten.

### Task 2: Verwaltung

**Dateien:** `app/src/Pages/AdminPages.php` (neu), `routes.php`, `Permissions.php`, `templates/admin.php` (neu), `templates/layout.php`, `templates/home.php`, `bootstrap.php`; Tests `adminTest.php` (neu), `accessTest.php`.

**Schnittstellen:** Route `GET admin` (`admin.area`). Kacheln je Recht: Mitglieder, Mitglieder importieren, Einladungen verschicken, Nachricht an Mitglieder. „Was wartet“: Zahl der Mitglieder ohne Zugang und der offenen Einladungen. Navigation zeigt „Verwaltung“ statt „Mitglieder“, sobald `admin.area` erlaubt ist.

**Tests:** Seite nur für Vorstand und Admin; zeigt die Zahlen richtig; Navigation enthält den Link nur mit Recht.

### Task 3: Mitglieder-Import

**Dateien:** `003.sql` (Tabellen `import_batches`, `import_rows`), `app/src/MemberImport.php` (neu, Lesen und Prüfen der CSV), `app/src/Http.php` (`Request::$files`), `app/public/index.php` (nur echte Uploads über `is_uploaded_file`), `MemberRepo` (anlegen), `Pages/AdminPages.php`, `routes.php`, `templates/import.php` (neu), `DataExport` (beide Tabellen mit Grund ausgeschlossen); Tests `importTest.php` (neu), `accessTest.php`.

**Schnittstellen:**
- `MemberImport::parse(string $bytes): array` → `['error' => ?string, 'rows' => list]`. Erkennt BOM, Windows-1252 (wandelt um), `;` oder `,`, Kopfzeile ohne Rücksicht auf Groß- und Kleinschreibung: Vorname, Nachname, E-Mail (auch „Email“, „E-Mail-Adresse“), Telefon, Eintrittsjahr oder Eintrittsdatum (auch „Eintritt“), Status, Handicap (auch „Vorgabe“, „HCP“, „HCPI“). Andere Spalten (ID, Rolle, Turniere) werden übergangen.
- Jede Zeile: `line`, Felder, `state` (`neu`, `vorhanden`, `fehler`), `problem` (Text), `differences` (bei vorhanden). Eintritt: Jahr → 1. Januar, `TT.MM.JJJJ` oder ISO, leer → heute. Status leer → `aktiv`. Handicap mit Komma oder Punkt, -10 bis 54. Doppelte Adresse in der Datei: Fehler ab dem zweiten Auftreten. Adresse nicht erlaubt (Prototyp): Fehler.
- Routen (`members.import`): `GET members-import` (Formular oder, mit `?batch=`, Vorschau), `POST members-import` (Datei, Formular `enctype="multipart/form-data"`), `POST members-import-apply` (`batch`). Erfolg: `?r=members-import&angelegt=N` mit Link „Jetzt einladen“ auf `members-invite`.
- Protokoll `members_import` mit Einzelheit „`N` angelegt“.

**Tests:** Beispieldatei mit allen Spaltenvarianten; Windows-1252 mit Umlauten; BOM; Komma statt Semikolon; fehlende Pflichtspalte; zu große Datei; ungültige Zeilen mit Zeilennummer; vorhandene Adresse bleibt unverändert und zeigt Abweichungen; Übernehmen legt genau die neuen an (Status, Eintritt, Vorgabe mit Anlass „Import“), Rolle `mitglied`; fremder oder abgelaufener Zwischenspeicher 410 bzw. 404; GET schreibt nichts; Zwischenspeicher nach dem Übernehmen gelöscht. Dazu einmal eine CSV, die aus `material/EDG-Beispieldaten-Mitglieder-Rollen.xlsx` erzeugt wird (UTF-8 und Windows-1252), nur lokal und nicht ins Repository.

### Task 4: Nachricht an Mitglieder

**Dateien:** `app/src/Mailer.php` oder `app/src/Newsletter.php` (neu), `MemberRepo` (Empfänger, Widerruf mit Quelle), `Pages/AdminPages.php`, `Pages/AuthPages.php` (Abmeldeseite), `routes.php`, `templates/message.php` (Verwaltung), `templates/unsubscribe.php` (neu), `DataExport` (Quelle `abmeldelink` in Worten, Mailart `rundmail`, Vorgang `message_sent`); Tests `messageTest.php` (neu), `accessTest.php`.

**Schnittstellen:** Routen `GET message-new`, `POST message-new` (Vorschau mit Zahl der Empfänger), `POST message-send` (`members.message`); `GET unsubscribe`, `POST unsubscribe` (`public`, Parameter `m` und `k`). Betreff höchstens 150 Zeichen, Text höchstens 10 000 Zeichen, beide Pflicht, keine Steuerzeichen im Betreff.

**Tests:** nur Einwilligende bekommen die Mail; ruhende nur mit Haken; Widerruf nach der Vorschau wird beim Versand beachtet; Abmeldelink: GET ändert nichts, POST trägt Widerruf ein, falscher Schlüssel 410, doppelt POST trägt nur einmal ein; Fußzeile mit Link in jeder Mail; Protokoll ohne Text; Export nennt „Abmeldelink in einer E-Mail“.

### Task 5: Scorekarte streichen und Vorschau ordnen

**Dateien:** `src/pages/vorschau/matchplay-erfassen.astro` (löschen), `src/pages/vorschau/index.astro` (Karte raus, Phasen durch „Schritt N“ nach Fahrplan ersetzen, „nicht eingeplant“ für Benachrichtigungen und Auslosung), `src/pages/vorschau/matchplay-freigabe.astro` (Scorekarten-Foto ersetzen: Ergebnis von einem Spieler gemeldet, vom Gegner bestätigt), weitere Verweise laut `grep -rn "matchplay-erfassen\|Scorekarte" src`.

**Prüfen:** `npm run build`, axe und 320 px ohne Fund, kein toter Link (Suche nach `matchplay-erfassen`).

### Task 6: Browser, Doku, Abschluss

**Dateien:** `skripte/app-pages.mjs` (alle neuen GET-Routen und Zustände), `skripte/e2e/anmeldung.test.mjs` (Import einer Datei, Rundmail mit Abmeldung), `README.md`, `CLAUDE.md`, `.planning/2026-12-01-entscheidungen.md` (Stand), `jetzt.md`, `Agentic OS Tasks.md`, `log.md`.

**Prüfen:** PHP-Tests mit 8.5 und 8.0, `npm run app:e2e`, `npm run pruefen:app`, `npm run build` mit axe und 320 px, Bildschirmfotos der neuen Seiten in 390 px Breite ansehen.
