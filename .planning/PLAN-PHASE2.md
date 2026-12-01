# Plan: Phase 2 als Prototyp (ohne Matchplay-Auslosung)

Stand 2026-11-30. **Etappe 1 und 2 umgesetzt und lokal geprüft** (PHP WebAssembly 8.0 und 8.5).
Etappe 0 (Servertest) ist noch offen und wurde auf Anweisung übersprungen. Etappe 3 offen.
Die Zählung kommt aus `src/pages/vorschau/index.astro`. `PLAN-BACKEND.md` zählt anders (dort ist Phase 2 = Bilder).

## 1. Ziel

Anmeldung, Mitgliederprofil, Mitgliederverwaltung und Turnierplanung funktionieren wirklich, **nur mit erfundenen Daten**. Der Vorstand probiert sie aus und entscheidet. Vorlage sind die Attrappen unter `src/pages/vorschau/`.

**Nicht-Ziele:** Echtbetrieb, echte Mitgliederdaten, Mails an Mitglieder, Matchplay-Auslosung, Flight-Einteilung in der Verwaltung.

**Gescheitert wäre es, wenn** echte Daten hineingeraten, jemand ohne Dev-Passwort an das Testpostfach kommt oder der Prototyp ungeprüft zum Echtsystem wird.

**Rahmen:** Die öffentliche Seite bleibt statisch. Die App kommt ebenfalls ohne JavaScript aus. Das Repo ist öffentlich. Die harten Regeln aus `CLAUDE.md` gelten.

## 2. Ansätze

| Frage | Gewählt | Verworfen und warum |
|---|---|---|
| Technik | PHP bei Alfahosting, SQLite | Supabase: zweiter Anbieter, wahrscheinlich JavaScript-App, Kosten ungeprüft. Klick-Simulation: Login und Mail nur vorgetäuscht. Node-Server: läuft nicht bei Alfahosting |
| Flights | Starterlisten-Tool, die Verwaltung exportiert CSV | Nachbau in der Verwaltung: zweite Einteilungslogik zu pflegen. Folge: Spalte „Begegnungen“ entfällt, die Historie bleibt im Tool |

## 3. Brauche ich von dir

1. Vor dem ersten Upload die offenen Punkte aus der privaten Aufgabenliste (Vault) erledigen.
2. Homebrew selbst im Terminal installieren (fragt nach dem Mac-Passwort). PHP installiere ich danach.
3. Probe-Datei auf dev26 hochladen, aufrufen, wieder löschen.

## 4. Aufbau

Projekt:

```
app/public/          index.php (Routen über ?r=, ohne mod_rewrite), .htaccess
app/{src,templates,migrations,seed}/
app/{tests,tools}/   nie im Paket; dazu app/config.example.php
app-rahmen.mjs, app-package.mjs, src/pages/app-rahmen/, src/styles/app.css
build/, var/         nicht in Git (Rahmen, lokaler Webroot, Konfiguration, DB)
```

Server:

```
<außerhalb aller Webroots>/edg-privat/    config.php, .ht-edg.sqlite, Logs
/html/dev26/mitglieder/                   index.php, .htaccess, assets/, intern/ (gesperrt, Include-Schutz)
/html/dev26/mitglieder/private-path.php   nur auf dem Server; fehlt sie: 503
```

- Die App landet nie in `dist/` oder `docs/`. Nur das Entwurfspaket bekommt `mitglieder/`. Kein Paket enthält Tests, Probe, Konfiguration, DB oder Pfaddatei.
- Der private Pfad wird nicht aus `DOCUMENT_ROOT` abgeleitet, weil der Ordner über dev26 selbst im Web liegen kann. Ist außerhalb nichts beschreibbar: Ordner mit Zufallsnamen in `mitglieder/`, komplett gesperrt. Per Aufruf prüfen.
- Keine `.htaccess` der App darf `Require all granted` oder `Satisfy Any` enthalten. Das würde den Dev-Passwortschutz aufheben.
- Gleiches Aussehen: Astro rendert eine Rahmenseite mit Platzhaltern. `app-rahmen.mjs` (vor der Sitemap-Integration) nimmt sie aus `dist/` heraus, kopiert CSS und Schriften in die App und setzt Seitenlinks auf `../`.

## 5. Datenbank

Spaltennamen englisch, Fachwerte deutsch. Migration über `PRAGMA user_version`. Kein `RETURNING`, kein `STRICT`, solange die SQLite-Version des Servers unbekannt ist.

```
Etappe 1
members(id, first_name, last_name, email UNIQUE, phone?, joined_on, status, role, version)
handicap_entries(id, member_id, valid_from, hcpi_tenths, occasion, recorded_by, recorded_at)   -- neuester = aktuell
consent_events(id, member_id, kind: rundmail|turnierergebnisse|fotos|name_ergebnisliste,
  action: erteilt|widerrufen, at, source, recorded_by, text_version)   -- nur anhängen; keine Zeile = keine Einwilligung
login_requests(id, member_id? /*NULL = unbekannt*/, email_key, purpose: login|email_change, new_email?,
  token_hash UNIQUE, code_mac, browser_hash, created_at, expires_at, failed_tries, used_at?)
sessions(id, member_id CASCADE, token_hash UNIQUE, created_at, last_seen_at, expires_at, device)
rate_events(bucket, at)
outbox(id, kind, member_id?, recipient, subject, body, dedupe_key UNIQUE?, created_at, sent_at?, channel?)
audit_log(id, at, actor_id?, action, subject_member_id?, details)

Etappe 2: keine neuen Tabellen

Etappe 3
tournaments(id, name, play_date, venue, format, capacity>0, deadline_on, remind, reminded_at?,
  status: entwurf|offen|abgesagt, next_seq, version)
entries(tournament_id, member_id, state: eingeladen|platz|warteliste|abgesagt, invited_at?, seq?,
  registered_at?, promoted_at?, reminded_at?, PK(tournament_id, member_id), UNIQUE(tournament_id, seq))
```

## 6. Rechte (ersetzen Row Level Security)

| Recht | Mitglied, Redakteur | Spielführer | Vorstand | Admin |
|---|---|---|---|---|
| Eigene Daten, Einwilligungen, Datenexport, eigene Anmeldung | ja | ja | ja | ja |
| Turniere verwalten, Starter-CSV | nein | ja | ja | ja |
| Mitglieder sehen, ändern, exportieren; Vorgabe eintragen | nein | nein | ja | ja |
| Rollen vergeben | nein | nein | nein | ja |

- Die E-Mail-Adresse ist der Zugang. Adresse oder Status anderer darf nur ändern, wer **strikt höher** steht (Mitglied = Redakteur < Spielführer < Vorstand), Admins alle. Sonst könnte der Vorstand ein Admin-Konto übernehmen. Eine Adressänderung beendet Sitzungen und Links, informiert die alte Adresse und wird protokolliert.
- Mindestens ein Admin bleibt, unter zwei gibt es eine Warnung. Vorstand und Admin dürfen Widerrufe eintragen, nie Zustimmungen. Abfragen für den Spielführer holen keine Kontaktdaten. `ausgetreten` kann sich nicht anmelden, `ruhend` nicht für Turniere.
- **Eine Stelle prüft:** `routes.php` nennt je Route Methode, Recht und Funktion. `Router::handle()` prüft der Reihe nach Prototyp-Sperre, Route, Sitzung (Rolle neu gelesen), `Permissions::allows()` und CSRF; bei GET gilt `PRAGMA query_only`. Eine Route ohne Recht wirft einen Fehler. Routen für eigene Daten nehmen **keine Mitglieds-ID** an. SQL bleibt in Repositories, Exporte laufen per POST.
- **Tests:** jede Route für anonym und alle fünf Rollen gegen eine getrennt geschriebene Tabelle (nicht gelistete Routen fallen durch). Dazu fremde IDs, Rang, letzter Admin, GET ändert nichts.

**Abgleich mit dem Blatt „Rollen und Rechte“** (`material/EDG-Beispieldaten-Mitglieder-Rollen.xlsx`): Laut Fußzeile sind es Annahmen aus `PLAN-BACKEND.md`, nicht entschieden. Gleich: Mitgliederliste nur Vorstand und Admin, Rollen nur Admin. Anders:
- Das Blatt nennt Passwörter. Hier gibt es keine, wie in der Attrappe.
- Das Blatt nennt CSV-Import der Mitglieder. Hier weggelassen.
- „Termine anlegen“ hat der Spielführer dort nicht, Turnierverwaltung führt das Blatt nicht eigens auf. Hier bekommt er sie, weil die Attrappe ihm die letzte Entscheidung bei der Einteilung gibt.
- „Ergebnisse und Wertungen pflegen“ darf er laut Blatt. Vorgaben trägt er hier trotzdem nicht ein.
- Redakteur-Rechte (Termine, Bilder, Veröffentlichen) gehören nicht zu Phase 2.

## 7. Anmeldung und Sicherheit

**Seit 2026-12-01 mit Passwort** (Design: `2026-11-30-anmeldung-passwort-design.md`). Die Anmeldung per Link und Zahlencode ohne Passwort ist entfallen.

- Anmeldung mit E-Mail-Adresse und Passwort. Jeder Fehler bekommt dieselbe Antwort, auch für unbekannte, ausgetretene und passwortlose Adressen (der Server rechnet dann trotzdem einen Hash). Fehlversuche: 10 je Adresse und Stunde, 30 je IP und Stunde, gezählt auch für unbekannte Adressen; ein neues Passwort hebt die Sperre der Adresse auf.
- Vorstand und Admin geben zusätzlich einen 6-stelligen Code aus einer Mail ein: 10 Minuten gültig, nur im selben Browser, 5 Versuche, 10 Fehlversuche je Adresse und Tag, 30 je IP und Stunde.
- Passwörter: mindestens 12 Zeichen, höchstens 64 und 72 Byte, keine Pflicht zu Sonderzeichen, Sperrliste und kein eigener Name. Gespeichert nur mit `password_hash` (bcrypt), bei der Anmeldung erneuert, wenn veraltet.
- Einladung durch Vorstand und Admin (einzeln oder alle ohne Passwort), Link 14 Tage gültig. „Passwort vergessen?“ für jede Adresse mit derselben Antwort, Link 60 Minuten gültig. Beide führen auf dieselbe Seite; GET zeigt nur die Kontoadresse, erst POST verbraucht den Link atomar. Nach jedem neuen Passwort enden alle anderen Anmeldungen, offene Links werden ungültig, eine Mail meldet die Änderung.
- Adresswechsel und Passwortwechsel im Profil nur mit dem aktuellen Passwort. Wer austritt, verliert den Passwort-Hash.
- 32-Byte-Token nur als SHA-256 gespeichert, Codes nur als HMAC mit Geheimnis aus der Konfiguration.
- Versandlimits für „Passwort vergessen“: je Adresse 3 pro 15 Minuten und 10 pro Tag, je IP 20 pro Stunde, gesamt 200 pro Stunde. Schlüssel als HMAC, IP aus `REMOTE_ADDR`.
- Sitzung: neuer gehashter Token, fest 90 Tage. Cookie mit `__Secure-`, `Secure`, `HttpOnly`, `SameSite=Lax`, Pfad der App (nur unter `php -S` ohne Präfix und `Secure`). Abmelden per POST, „überall abmelden“, Widerruf durch Admin, automatisch bei Austritt oder Adressänderung.
- CSRF-Token an Sitzung oder Vor-Login-Cookie, dazu Origin-Prüfung. Links in Mails aus `base_url` der Konfiguration, nie aus dem Host-Header.
- Header: CSP `default-src 'none'` (erlaubt eigene Bilder, Schriften, Formulare und Styles, auch inline wegen Astro), `frame-ancestors 'none'`, no-store, noindex, `Referrer-Policy: same-origin` (bei `no-referrer` senden Formulare `Origin: null`).
- Mail: nur an die gespeicherte, erneut geprüfte Adresse, Steuerzeichen abweisen, fester Absender, Betreff kodiert, reiner Text.
- **Im Zweifel gesperrt:**
  - Die ganze App braucht `environment=prototype` **und** Apaches `REMOTE_USER` bzw. `REDIRECT_REMOTE_USER` (lokal: `php -S` über Loopback). `PHP_AUTH_USER` zählt nie, den kann der Aufrufer selbst setzen. Fällt der Dev-Passwortschutz weg, sind App und Testpostfach zu. Gibt der Server `REMOTE_USER` nicht weiter: eigene Passphrase.
  - `mail.mode` steht ohne Angabe oder bei unbekanntem Wert auf `off`. `mailbox` fängt Mails im Testpostfach der App ab (7 Tage). Das Testpostfach braucht keine App-Anmeldung, liegt aber hinter dem Dev-Schutz.
  - Echter Versand nur an genau `mail.real_only_to` (deine Adresse, steht nur in der Server-Konfiguration), geprüft in einer einzigen Funktion.
  - Mitgliederadressen nur `@example.org` oder diese eine Adresse.
  - Mit dem Platzhalter-Geheimnis startet die App nicht.
- Erster Admin: keine Setup-Seite. Fehlt die DB, wird sie beim ersten Aufruf angelegt und mit Testdaten gefüllt (darin zwei Test-Admins). `bootstrap_admin_email` ergänzt deine Adresse. Ändern geht nur über die Konfiguration per FTPS.

## 8. Turniere: Anmeldung, Warteliste, Erinnerung, CSV

- Alle Schreibzugriffe mit `exec('BEGIN IMMEDIATE')`, `busy_timeout=5000`, kein WAL (der Speicher kann ein Netzlaufwerk sein). `PDO::beginTransaction()` reicht nicht: Es sperrt erst beim Schreiben, zwei Anmeldungen könnten denselben Platz bekommen.
- Anmelden nur als `aktiv`, bei offenem Turnier und bis Fristende. Doppelt absenden ändert nichts. Ein Platz wird nur vergeben, wenn er frei ist und niemand wartet, sonst Warteliste nach `seq`. Mitglieder sagen bis zum Vortag ab, die Turnierleitung ändert bis zum Spieltag.
- `fillFromWaitlist()` läuft nach Absage, Entfernen, mehr Plätzen oder Austritt. Sie rückt die kleinste `seq` nach, legt die Nachricht in derselben Transaktion ab und sendet nach dem Commit. Niemand wird zurückgestuft.
- Einladung und Erinnerung nur mit gültiger Rundmail-Einwilligung zum Sendezeitpunkt. Nachrück-Nachrichten gehen immer raus. Diese Mails enthalten keine Login-Token.
- Erinnerung ohne Cron: fällig ab 2 Tage vor Fristende bis zur Frist, an alle ohne Antwort, die mindestens einen Tag vorher eingeladen wurden. Jeder Aufruf der App prüft, `WHERE reminded_at IS NULL` lässt nur einen gewinnen. Dazu Knopf „jetzt senden“ und Status gesendet oder verpasst. **Ohne Aufrufe wird nichts automatisch verschickt.** Eine geheime Cron-Adresse nur, wenn der Tarif Cron hat.
- Starter-CSV passend zum Parser des Tools:
  - nur Spieler mit Platz, UTF-8, `;`, 10 Felder: `Name;Verein;HCP;HCPI;Tee;Vorgabe;Klasse;Team;Kontakt;Startgeld`
  - **keine Kopfzeile** (würde als Spieler importiert), **keine Anführungszeichen** (bleiben stehen), Trennzeichen aus Werten entfernen
  - Name als `Nachname, Vorname` (der Historienabgleich vergleicht exakt)
  - HCPI **mit Dezimalpunkt**. HCP ist im Tool das Spielhandicap und bleibt leer. Der Auto-Vorschlag sortiert nach HCP, bei leeren Werten zählt die Dateireihenfolge: Zeilen nach HCPI sortieren
  - übrige Felder leer (im Tool dann Gelb und Herren). Der Import hängt an und überspringt Doppelte: neuen Datensatz verwenden

## 9. Etappen

### Etappe 0: Servertest (Stopp-Punkt)
1. PHP lokal installieren (nach dem Homebrew-Schritt), `app/tools/probe.php` schreiben und lokal prüfen.
2. Upload auf dev26, aufrufen, löschen. Sie meldet PHP- und SQLite-Version, Erweiterungen (u. a. `pdo_sqlite`), `REMOTE_USER` (gesetzt hinter dem Schutz, sonst leer), Pfade, beschreibbaren Ordner außerhalb des Webroots, Locking-Test, `fastcgi_finish_request`, `mail`. Cron im Kundenmenü nachsehen.
3. Lokales PHP auf die Server-Version bringen (`brew install php@<Version>`).
4. **Stopp, wenn `pdo_sqlite` fehlt.** Dann entscheiden wir über MariaDB.

### Etappe 1: Anmeldung und Mitgliederverwaltung
1. `.gitignore`, `app/config.example.php`, Testläufer ohne Abhängigkeiten `app/tests/run.php`
2. Zuerst Tests (rot): Rechte, Anmeldung, Rang, HTML-Escaping, über `Router::handle(Request): Response` mit stellbarer Uhr
3. `app/src/{Db,Config,Router,routes,Permissions,Auth,Session,RateLimit,Mailer,MemberRepo,Audit,View}.php`, `app/migrations/001.sql`, `app/seed/seed.php` nach `src/data/mitglieder.json` (Namen trennen, Einwilligungen und Vorgaben-Verlauf ergänzen, Adressen auf `@example.org`; die Testdaten kommen mit ins Paket)
4. Rahmenseite mit dauerhaftem Banner „Prototyp: nur erfundene Daten“
5. Vorlagen: Anmeldung, Testpostfach, Mitgliederliste (Filterknopf; bis 18,0 / 18,1 bis 26,0 / über 26,0), Detail, Mitglieder-CSV (mit BOM, formelsicher)
6. `app-package.mjs` (derselbe Zusammenbau lokal und für den Upload), `skripte/app-local.mjs` (`php -S 127.0.0.1:8081`), zugehörige Änderungen aus Abschnitt 11. Vorschautexte folgen je Etappe

### Etappe 2: Profil
- Zuerst Tests: Zugriff nur auf eigene Daten; Adressänderung wird per POST über die neue Adresse bestätigt; der Test zur Export-Vollständigkeit liest das DB-Schema, damit Tabellen aus Etappe 3 nicht fehlen können
- `Profile.php`, `DataExport.php`, Vorlagen: eigene Daten, Vorgaben-Verlauf, ein Knopf je Einwilligung, lesbarer HTML-Export (Rechtstext als Entwurf markiert), „überall abmelden“, Export durch Admin
- „Wirkt sofort“ nur bei Mail-Einwilligungen behaupten. Fotos und Ergebnislisten passieren nicht automatisch

### Etappe 3: Turnier
- Zuerst Tests: Regeln, 12 parallele Prozesse auf 3 Plätze, Einwilligung, Erinnerung mit gestellter Uhr, CSV byte-genau, Playwright-Import in das echte Tool (`#player-import`, Pfad aus Umgebungsvariable, das Tool nie ins Repo kopieren)
- Migration mit der nächsten freien Nummer, `Tournament.php`, `Reminder.php`, `StarterCsv.php`, Seiten für Turnierleitung und Mitglieder
- Testdaten: vergangene Turniere und ein offenes mit relativen Daten. Danach Spalte „Turniere {Jahr}“ und Auswahl „noch nicht gespielt“

### Korrektur Starterlisten-Tool (Teil von Etappe 3, streichbar)
Datei `Golf_Starterlisten_Tool_Eintracht V1.4.html`:
- Vorher `git init`, nur diese Datei und die `CLAUDE.md`, **ohne Remote** (echte Namen)
- Fehler: Druck/PDF und CSV ignorieren die Warnung, der Bildschirm zeigt sie zusammen mit dem falschen Satz. Der Auto-Vorschlag behält je Flight nur das letzte Konfliktpaar (2030 bis 2038), `handleDrop` rechnet nie neu, die Tag-2-Kopie leert die Warnung (1005)
- Alle Paare beim Anzeigen aus den aktuellen Flights berechnen. Festen Satz entfernen (2121/2238, 2202, 2306, 2354). Am Bildschirm den richtigen Status zeigen, auch „nicht geprüft: keine Historie“
- 10-Jahres-Formulierungen entfernen (454, 475 bis 477, 2035). Es gibt keinen Datumsfilter (1932 bis 1934)
- Mit erfundenen Namen in Playwright testen. Handout mitprüfen (noch nicht geöffnet)
- Vorschlag: den Komma-Fehler mit beheben (Abschnitt 14)

## 10. Prüfen (jede Website-Etappe)

- `npm run build`, `php app/tests/run.php`, `node --test "skripte/e2e/*.test.mjs"` gegen `php -S` mit Wegwerfdaten. Abgedeckt: zweimal GET verbraucht nichts, dann klappt POST und die Wiederholung scheitert; Code-Login; 403-Fälle; Mail aus
- Beide Prüfskripte statisch und neu mit `--app`: je Rolle über das Testpostfach anmelden, Seiten aus `skripte/app-pages.mjs` samt Fehlerzuständen: axe hell und dunkel, 320 px, kein `<script>`. Nicht gelistete GET-Routen lassen den Test scheitern
- `php -S` ignoriert `.htaccess`. Nach dem Upload prüfen, dass `intern/` und eine mögliche Ausweich-DB auch **nach** dem Dev-Login nicht abrufbar sind

## 11. Änderungen an bestehenden Dateien

- `.github/workflows/deploy.yml`: vom Spiegeln ausnehmen `^mitglieder/`, `(^|/)edg-privat/`, `(^|/)dev26/`, `\.htpasswd$`; abbrechen, wenn `dist/` `mitglieder` oder `app-rahmen` enthält. Neu `test.yml`: PHP-Tests und Suche nach verbotenen Dateien
- `alfahosting-bauen.mjs`: App nur ins Entwurfspaket (nach Build und `relativeAdressen`); `PROTOTYP=1` nur dort, sonst löschen; prüfen, dass Live keine App und kein Paket Geheimnisse oder DB enthält; einmalige Einrichtung in die Upload-Anleitung
- `.gitignore`: `build/`, `var/`, `*.sqlite*`, `.ht-edg*`, `config.php`, `private-path.php`, `material/` (bisher nur lokal in `.git/info/exclude`)
- `astro.config.mjs`, `src/layouts/Base.astro` (Rahmen-Modus), `package.json`, beide Prüfskripte
- `src/styles/design-system.css`: Stile für tel, search, number und Fehler. Buttons im Dunkelmodus prüfen: laut Planungs-Agent aus dem CSS berechnet nur ca. 2,7:1 bzw. 1,5:1. Nicht nachgemessen, das jetzige axe-Skript testet den Dunkelmodus nicht
- `vorschau/index.astro`: „Nichts davon funktioniert“ ersetzen, Flights aus der Turnierkarte. Link zum Prototyp nur mit `PROTOTYP=1`, als `pfad('/mitglieder/index.php')`, weil Ordnerlinks `index.html` angehängt bekommen
- `components/VorschauHinweis.astro`: Variante für gebaute Funktionen
- `vorschau/verwaltung-mitglieder.astro`: Begegnungen entfernen, Satz zu Zugriffsregeln „in der Datenbank“ umformulieren, zwei Fehler beheben (`ausgetreten` erscheint als „Ruhend“; Redakteur und Admin ohne Beschriftung)
- `vorschau/verwaltung-turnier.astro`: Flights durch CSV-Export ersetzen; `begegnungen2026` bleibt für die Auslosungs-Attrappe
- `CLAUDE.md`: Row Level Security durch zentrale PHP-Rechteprüfung ersetzen, „ist der Hoster damit raus“ durch PHP bei Alfahosting; Prototyp-Befehle, Regeln, Upload-Ausschlüsse (nur die Wurzel-`.htaccess` überspringen, `matchplay-winter/.htaccess` mit hochladen); veraltete Zeilen zu Impressum und Satzung korrigieren
- `README.md`: „keine Datenbank, keine Cookies“ gilt nur für die öffentlichen Seiten. `datenschutz.astro` vor Echtbetrieb. In `PLAN-BACKEND.md` auf diesen Plan verweisen

## 12. Risiken

1. Was Alfahosting kann, ist ungetestet (Etappe 0).
2. Das Testpostfach ist ein Generalschlüssel für alle Testkonten, geschützt nur durch den Dev-Passwortschutz.
3. Der Prototyp rutscht in den Echtbetrieb. Dafür fehlen SMTP, Backups, Löschfristen, Mailablage ohne Token, AV-Vertrag, Datenschutztext und erneute Anmeldung vor Exporten.
4. Das Matchplay-Tool (JavaScript) liegt auf derselben Adresse. Eine Skript-Lücke dort könnte in angemeldeten Sitzungen handeln, der Cookie-Pfad schützt davor nicht. Echtbetrieb auf eigener Subdomain.
5. Gedruckte Listen mit falschem Abschlag oder falscher Klasse.
6. Geht das System in Betrieb, hängt die Pflege vermutlich an dir.

## 13. Bewusst weggelassen

Mitglieder anlegen und löschen, CSV-Import, Anzeige des Änderungsprotokolls, Push-Einwilligung, Einladungskreis „gültige Stammvorgabe“ (keine Daten), Rücksprung nach dem Login, Schichten für SMTP, Cron und MariaDB. Wird es zu viel, fällt als Nächstes die Adressänderung durch das Mitglied weg.

## 14. Festlegungen und offene Punkte

**Festlegungen von Claude (bitte prüfen):**
- Der Einladungskreis ist nur der Verteiler. Jedes aktive Mitglied darf sich anmelden.
- Starterlisten ohne Paarungssatz, der Prüfstatus steht nur am Bildschirm.
- Keine Felder für Abschlag und Klasse. Im Tool landen alle als Gelb und Herren, Korrektur dort.
- Testadressen mit `@example.org` statt `@beispiel.de`: example.org ist für Beispiele reserviert, beispiel.de nicht.
- PHP kommt vor dem Servertest, damit die Probe-Datei lokal geprüft werden kann.
- Das Testpostfach ist ohne App-Anmeldung erreichbar (sonst käme niemand hinein), nur hinter dem Dev-Schutz.

**Offen, deine Entscheidung:**
1. Passt die Rechte-Matrix (Abschnitt 6)?
2. Dürfen Vorstands-Tester das dev26-Passwort bekommen? Es öffnet den ganzen Dev-Bereich samt Matchplay-Tool und über das Testpostfach jedes Testkonto. Wenn nicht: eigene Subdomain mit eigenem Passwort.

**Nebenbefund Starterlisten-Tool:** Beim Bearbeiten eines Spielers stehen HCP und HCPI in Zahlenfeldern (1182, 1183). Ein importierter Wert mit Komma wie `12,4` wird dort laut Code leer angezeigt und beim Speichern gelöscht (1277 bis 1280). Nicht im Browser getestet.
