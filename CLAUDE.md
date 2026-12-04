# CLAUDE.md — Eagle Golfers Dribbdebach e.V.

Static website for a golf club in Frankfurt Niederrad. Astro 5, zero JavaScript
in the output, WCAG 2.1 AA. Target audience: members aged 60 and up, mobile first.

Antworte auf Deutsch, Code und Commits auf Englisch.

## Befehle

```bash
npm install
npm run dev            # localhost:4321
npm run build          # -> dist/ (prebuild erzeugt public/termine.ics neu, danach
                       #    schreibt sitemap-und-robots.mjs sitemap.xml bzw. die Sperr-robots.txt)
node fassungen-bauen.mjs   # erzeugt docs/ (GitHub Pages) + EGD-Website-Vorschau/ (file://)
npm run app            # Mitglieder-Prototyp: http://127.0.0.1:8081/mitglieder/index.php
npm run app:test       # PHP-Tests (app/tests/run.php, Filter als Argument)
npm run app:e2e        # Prototyp im echten Browser
node bilder-erzeugen.mjs   # Vorschaubild og-bild.jpg + App-Symbole neu rendern
npm run alfahosting    # ausgabe/: Upload-Pakete live + entwurf (Ordner und ZIP) + UPLOAD-ANLEITUNG.txt
```

Ohne installiertes PHP laufen die `app`-Befehle mit PHP WebAssembly (siehe README,
`PHP_WASM_DIR`, Version über `PHP=8.0`). Die mitgelieferte CLI dieses Pakets meldet
immer Exit-Code 0, deshalb gibt es `skripte/php-wasm-cli.mjs`.

## Wo was liegt

| Was | Datei |
|---|---|
| Vereinsname, Zahlen, **Impressum** | `src/data/verein.json` |
| Turniere und Veranstaltungen | `src/data/termine.json` |
| Eagle Tour, Holy Mountain, Hall of Fame | `src/data/ergebnisse.json` |
| Matchplay-Turnierbaum | `src/data/matchplay.json` |
| Beschreibung der Wettbewerbe | `src/data/wettbewerbe.json` |
| Checklisten Turnier + Mitgliederversammlung | `src/data/organisatorisches.json` |
| Menüpunkte | `src/data/navigation.js` |
| Farben, Typografie, Komponenten | `src/styles/design-system.css` |

`src/data/mitglieder.json` enthält **ausschliesslich Platzhalter**. Echte
Mitgliederdaten gehören nie ins Repository, sondern in eine Datenbank hinter
einer Anmeldung. Die Rechte prüft PHP an genau einer Stelle (siehe unten).

`src/pages/vorschau/` sind Layout-Attrappen für noch nicht gebaute Funktionen.
Jede dieser Seiten trägt `<VorschauHinweis>`, Formularfelder sind `disabled`.
Das ist nicht optional: sonst tippt jemand ein echtes Passwort in ein totes
Formular. In der echten Fassung stehen sie nicht in der Sitemap, und
`public/robots.txt` sperrt `/vorschau/` für Crawler (Crawl-Sperre, kein
`noindex`).

## Harte Regeln

Jede davon steht hier, weil sie schon einmal gebrochen wurde.

1. **Umlaute ausschreiben.** In jedem Anzeigetext: `nächsten`, nicht `naechsten`.
   JSON-Schlüssel und JS-Bezeichner bleiben ASCII.
2. **Interne Links nur über `pfad()`** aus `src/utils/url.js`, aktiver Zustand
   über `istAktiv()`. Die Seite läuft unter `/` und unter `/EDG_Draft_webseite/`.
   In `.astro`-Dateien nie eine lokale Variable `pfad` anlegen, die kollidiert
   mit dem Import.
3. **Asset-Ordner heisst `assets`, nicht `_astro`.** GitHub Pages schickt im
   Branch-Modus alles durch Jekyll, und Jekyll überspringt Ordner mit führendem
   Unterstrich. Zusätzlich liegt `.nojekyll` in `docs/`.
4. **Jede Tabelle in einem scrollbaren Bereich mit Tastaturzugang:**
   `<div class="table-scroll" role="region" tabindex="0" aria-label="...">`.
   Ohne `tabindex` ist der Bereich nur mit der Maus scrollbar (WCAG 2.1.1).
5. **Überschriftenebenen nicht überspringen.** Der Kasten `.note` nimmt `h2`,
   `h3` oder `h4`, je nachdem was davor steht; alle drei sehen gleich aus.
6. **Grid-Spalten als `minmax(min(320px, 100%), 1fr)`**, sonst läuft die Seite
   auf schmalen Geräten über den Rand. Flex-Kinder mit langem Text brauchen
   `min-width: 0`.
7. **Farbe trägt nie allein die Bedeutung.** Jedes Status-Kennzeichen hat
   zusätzlich Zeichen und Text.
8. **`--gold` (#d4a820) ist Dekoration, kein Textton** (2,23:1). Für Text auf
   Hell `--gold-text` (#8A6D25, 4,89:1), auf Dunkel `--gold-lt`.
9. **Schriften werden mitgeliefert** (`@fontsource-variable/inter`), nie von
   Google geladen (LG München I, 3 O 17493/20).
10. **Die Entwurfsfassung ist `noindex`.** Jeder Build mit `NOINDEX=1` setzt das
    Metatag (`Base.astro`) und schreibt eine sperrende `robots.txt` ohne
    Sitemap (`sitemap-und-robots.mjs`, eingebunden in `astro.config.mjs`).
    `NOINDEX=1` setzen `fassungen-bauen.mjs` (docs/), `alfahosting-bauen.mjs`
    (Entwurfspaket) und `github-pages.yml`.
    Jeder neue Weg, die Entwurfsseite zu bauen, muss es ebenfalls setzen.
    Platzhalterdaten dürfen nicht in die Google-Suche.

## Mitglieder-Prototyp (`app/`, PHP + SQLite, ohne JavaScript bis auf das Starterlisten-Tool)

Plan: `.planning/PLAN-PHASE2.md`, Fahrplan in `.planning/2026-12-01-entscheidungen.md`.
Fertig sind Etappe 1 (Testpostfach, Mitgliederverwaltung), Etappe 2 (Profil,
Adressänderung, Einwilligungen, Datenexport) und die Anmeldung mit Passwort
(Einladung, „Passwort vergessen?“, Code per Mail für Vorstand und Admin, Design in
`.planning/2026-11-30-anmeldung-passwort-design.md`) und Schritt 3 (Verwaltung, mehrere
Rollen, CSV-Import, Rundmail mit Abmeldelink; `.planning/2026-12-01-design-schritt-3-verwaltung.md`) und Schritt 4
(Avatar und Farbprofile; `.planning/2026-11-30-avatar-farbprofile-design.md`) und Schritt 5
(Turniere: Anmeldung mit Warteliste, Einladung und Erinnerung ohne Cron, Starter-CSV,
Veranstalter; `.planning/2026-12-01-design-schritt-5-turniere.md`) und Schritt 6
(Beiträge mit Fotos, Freigabe, „Aktuelles“, Medienbibliothek;
`.planning/2026-12-01-design-schritt-6-beitraege.md`). **Nur erfundene Daten, nie Echtbetrieb** ohne
die Punkte unter "Risiken" im Plan.

- Rechte stehen je Route in `app/src/routes.php`, geprüft wird nur in
  `Router`/`Permissions`. Eine neue Route gehört zusätzlich in die von Hand geführte
  Tabelle in `app/tests/accessTest.php` und, bei GET, in `skripte/app-pages.mjs`.
- Routen für eigene Daten nehmen keine Mitglieds-ID an. SQL nur in den Klassen mit
  Datenzugriff, nicht in Vorlagen. In Vorlagen jede Ausgabe durch `e()`.
- Neue Tabelle oder Spalte: in `app/src/DataExport.php` aufnehmen oder mit Grund
  ausschließen, sonst wird `exportTest.php` rot. Neue Migrationen als `002.sql` usw.,
  `001.sql` nicht mehr ändern, sobald die App auf dem Server lief.
- Jede PHP-Datei außer `public/index.php` beginnt mit `defined('EDG_APP') || exit;`.
- PHP bleibt mit 8.0 lauffähig, bis die Server-Version bekannt ist.
- In keine `.htaccess` der App gehört `Require all granted` oder `Satisfy Any`.
- Die App landet nur im Entwurfspaket, nie in `dist/`, `docs/` oder im Livepaket.
  `PROTOTYP=1` setzt nur `alfahosting-bauen.mjs` (Entwurf) und der lokale Start.
- `app/tools/probe.php` ist der Servertest: hochladen, einmal aufrufen, löschen.
- Kein Passwort in Seed, Testdaten oder Paket. `TEST_PASSWORD` und `password_cost => 4`
  gibt es nur in den Tests (Wegwerf-Datenbanken). Passwörter werden nie getrimmt.
- Ein Foto ist nur öffentlich, wenn sein Beitrag veröffentlicht ist **und** Beschreibung und
  Einverständnis da sind (`Media::visibleTo`, `Media::publicPhotos`). Bilder liegen in
  `.ht-edg-media` neben der Datenbank und gehen nur über die Route `media` raus. Öffentliche
  Seiten nutzen `Context::publicPage` (kein Cookie).
- Wer welchen Beitrag sehen und ändern darf, steht in `Posts::maySee`/`mayEdit`. Das Recht
  `posts.write` haben auch Veranstalter im Zeitfenster (`member['organizes']`, setzt der Router).
- Adresse und Status anderer ändert nur ein Admin oder wer alle Rechte der Person hat und
  mindestens eines mehr (`Permissions::mayChangeIdentity`). Ein neues Recht ändert damit auch,
  wer wen bearbeiten darf.
- SQL: PDO bindet alles als Text, `'1' = 1` ist in SQLite falsch. Ja/Nein in PHP entscheiden.
- Rollen stehen in `member_roles` (ohne `mitglied`, das ist jeder). `members.role` ist
  nur die höchste Rolle; Rechte immer über `Permissions::allows()`, nie über `role` prüfen.
- Farbprofile setzen nur CSS-Variablen in `src/styles/app.css` über `data-profil` am `<html>`
  der App. Jede neue Farbe im Mitgliederbereich in allen drei Profilen hell und dunkel prüfen
  (`npm run pruefen:app` besucht sie). Fotos brauchen GD und EXIF, sonst ist der Upload aus.
- Fällige Turnier-Erinnerungen schickt jedes abgesendete Formular (`Router`), nie ein
  reiner Seitenaufruf: GET darf nichts schreiben. Nach einem Zeitsprung in Tests neu anmelden
  (Sitzungen halten 90 Tage), sonst ist ein Test durch die Weiterleitung scheinbar grün.
- Matchplay (`app/src/Matchplay.php`): Ein Ergebnis geht offen, gemeldet, bestätigt (oder strittig), freigegeben. Jede Änderung ist ein UPDATE auf die gesehene Version.
  Der Sieger rückt beim Freigeben vor; ein anderer Sieger oder Zurücknehmen geht nur, solange die nächste Partie offen ist (von hinten nach vorn).
  Ohne Cron: Jedes abgesendete Formular gibt bestätigte Ergebnisse nach 24 Stunden frei und erinnert den Spielführer nach 12 Stunden (ohne Formular in diesem
  Fenster keine Erinnerung). Die öffentliche Seite rechnet die 24 Stunden beim Lesen aus und schreibt nie. Ohne Einwilligung `name_ergebnisliste`, und nach dem
  Austritt, stehen dort nur Initialen. Mails zum Spielbetrieb brauchen keine Rundmail-Einwilligung (Entscheidung B1), der Einwilligungstext muss das und die Initialen
  nennen (juristisch prüfen).
- Avatar-Motive stehen in `Avatars::MOTIFS` (Namen) und `Avatars::GROUPS` (Gruppen im Auswahlfeld). Die Trikots folgen Mustern alter und neuer Fußballtrikots
  (Streifen, Nadelstreifen, Kragen, Schärpen), **ohne Wappen, Sponsoren, Herstellerzeichen und Schriftzüge**, und ihre Namen nennen weder Verein, Marke noch Jahr
  (`avatarTest.php` prüft das). Neues Motiv: Eintrag in `MOTIFS` und `GROUPS`, Zeichnung in `DRAWINGS` oder `JERSEYS`, dann Sichtprüfung. Die Datenbank prüft die
  Motivnamen nicht mehr (Migration 009), das macht die App.
- Vorlagen nur mit dem Write-Werkzeug neu anlegen, nicht per Shell: `message.php` ist die
  allgemeine Meldungsvorlage und wurde einmal versehentlich überschrieben.
- Starterlisten-Tool (`app/starterliste/starterliste.html`, Route `tournament-flights`, Plan
  `.planning/2026-12-03-plan-starterliste.md`): abgeleitete Kopie von
  `~/Claude/Projects/Golf Starterlisten Tool` V1.4. Fehler zuerst dort beheben, dann hier. Ergänzt sind
  nur der Start-Haken am Skriptende und die Platzhalter `<!--EDG-...-->`. **Nie Namen, Demodaten oder
  Vereinstexte** hinein (`starterToolTest.php`). Es ist die einzige Seite mit JavaScript: `StarterTool`
  erlaubt genau ihre Skripte per Hash (aus der Datei berechnet), nie `unsafe-inline` oder externe
  Quellen. Daten liegen nur im `localStorage` des Browsers. Nicht für Handy und Barrierefreiheit
  geprüft.
- Mitgliedsnummer (`members.member_no`, Migration `011.sql`): optional, eindeutig wenn gesetzt, nur Vorstand und Admin
  pflegen sie, der Import liest die Spalte „Mitgliedsnummer“. Die interne `id` heißt im Export „Interne Nummer“.
  Die Liste der Mitglieder (CSV) enthält sie noch nicht.
- Archiv (`app/src/Archive.php`, `ArchivePages`, Migration `010.sql`, Entwurf `.planning/2026-12-03-design-archiv.md`):
  Hall of Fame und Ehrenträger, nur angemeldet sichtbar, gepflegt mit dem Recht `posts.publish`. Namen sind freier
  Text ohne Konto (die Datenauskunft findet sie nicht). Ein Foto je Eintrag über `Media::process`/`insert`, sichtbar
  für Mitglieder nur mit Beschreibung und Einverständnis. Ein Foto gilt als benutzt, solange ein Beitrag **oder** ein
  Archiveintrag darauf zeigt (`Media::deleteIfUnused`). Links nur verlinken, nie einbetten.
- Browser-Tests teilen sich eine Datenbank: Keine Konten wiederverwenden, deren Adresse oder
  Passwort ein früherer Test ändert, und Vorstandskonten nicht zu oft anmelden (Anmeldungen sind
  je Konto begrenzt). Einzeln grün heißt nicht in der Suite grün.
  Bilder mit `loading="lazy"` erst prüfen, wenn sie geladen sind (`waitForFunction` auf `complete`),
  nicht sofort nach dem Sichtbarwerden.

## Prüfen vor dem Abhaken

Nach jedem Push den Teststatus auf GitHub mit `gh run list` prüfen. Lokal grün reicht
nicht: `app/src/Config.php` fehlte durch `.gitignore` in jedem Zweig.

```bash
npx playwright install chromium     # einmalig
node skripte/axe-pruefung.mjs       # alle Seiten, erwartet 0 Verstösse
node skripte/breite-pruefen.mjs     # erwartet: keine Überbreite ab 320px
```

Beide Skripte bauen vorher nicht selbst. Erst `npm run build`, dann prüfen.

Für den Prototyp: `npm run app:test`, `npm run app:e2e`, `npm run pruefen:app`
(axe hell und dunkel, Breite bei 320 und 390 px; baut selbst). Der Import der Starter-CSV
ins echte Tool läuft mit `STARTERLISTEN_TOOL="…/Golf_Starterlisten_Tool_Eintracht V1.4.html"
npm run app:e2e`, ohne die Variable wird er übersprungen.

Bekannt offen: Im Dunkelmodus hat die öffentliche Seite auf mehreren Seiten zu
schwache Überschriften (axe, Stand 2026-11-30: 15 Seiten). Das Prüfskript testet
statisch nur das helle Schema.

## Veröffentlichen

**GitHub Pages (Entwurf):** `node fassungen-bauen.mjs` erzeugt `docs/`. Der
Ordner muss per Drag and Drop ins Upload-Feld von GitHub gezogen werden, nicht
über die Dateiauswahl: sonst verliert GitHub die Unterordner. Danach
Settings → Pages → Deploy from a branch → `main` / `/docs`.

**Alfahosting (Ziel):** `.github/workflows/deploy.yml` lädt `dist/` per lftp
hoch. Er läuft **nur von Hand** (Actions → Run workflow), weil der Upload mit
`--delete` spiegelt und im Zielordner alles löscht, was nicht in `dist/` liegt
(auch das alte Joomla). Einen Push-Trigger erst ergänzen, wenn Impressum und
Datenschutz echt sind. Von Hand: `npm run alfahosting` baut `ausgabe/` (Anleitung
und Go-Live-Prüfung in `UPLOAD-ANLEITUNG.txt`). Das Livepaket ist die echte
Fassung, das Entwurfspaket läuft mit relativen Adressen in jedem Unterordner und
ist `noindex`. Alfahosting kann PHP und MariaDB, aber **kein Node.js und kein
PostgreSQL**. Astro braucht Node nur zum Bauen, das Ergebnis sind statische
Dateien. Ein Backend muss dort deshalb in PHP laufen.

## Winter-Matchplay (PHP-Tool in `public/matchplay-winter/`)

Übernommen aus der Live-Version auf hammaecker.de/Eaglesmatchplay (Stand 2026-11-24).
Anders als die Astro-Seiten braucht es PHP und JavaScript: Spielplan, Tabellen,
Ergebnis melden, Fotos, Editor mit Login und Verlauf. Nicht im Menü der
Entwurfsfassung testbar, auf GitHub Pages läuft kein PHP.

- `api.php` trägt nur Platzhalter-Passwörter (`BITTE-AENDERN`). Echte Startpasswörter
  gehören nie ins Repository. `data.json` ist eine leere Vorlage.
- **Nie ins Repo:** `data.json` mit Inhalt, `users.php`, `verlauf.php`, `meldungen.php`,
  `fotos.php`, `terminspieler.php`, `fotos/`. Sie enthalten Namen und Passwort-Hashes.
- `deploy.yml` nimmt diese Dateien samt `api.php` vom `--delete` aus. Sonst würde ein
  Deploy die Live-Daten und die Passwörter überschreiben.
- Nicht in der Sitemap, `noindex`. Kontrastfarbe `--accent` auf `#7FCB86` angehoben (axe).
- Offen: nicht auf Alfahosting getestet (PHP-Version, Schreibrechte, `mail()`).

## Dev-Server (Alfahosting, /html/dev26)

Passwortschutz per Basic Auth: `.htpasswd` und ein erweiterter `.htaccess` liegen nur
auf dem Server. Beim Upload des Pakets nur die `.htaccess` in der Paketwurzel, `.htpasswd`,
`matchplay-winter/api.php` und `matchplay-winter/data.json` überspringen, sonst fällt der
Schutz weg. Die `.htaccess` in `matchplay-winter/`, `mitglieder/` und `mitglieder/intern/`
müssen mit hoch. Zugangsdaten
lokal in `~/.matchplay-dev-zugang.txt`, nie ins Repo.

## Stand und offene Punkte

Fertig: 11 öffentliche Seiten, 13 Vorschauseiten, Organisatorisches,
Kalender-Abo (`termine.ics`, mit deutschen Zeitzonenregeln), Vorschaubild fürs
Teilen, App-Manifest, Sitemap, robots.txt. 23 Seiten, 0 axe-Verstösse, kein
Querscrollen ab 320px.

Offen:
- **Impressum:** Angaben aus dem Archiv der alten Seite übernommen, vom Vorstand noch
  nicht bestätigt; die Go-Live-Prüfung meldet weiter offene Angaben (§ 5 DDG).
- **Datenschutzerklärung** ist ein Entwurf und braucht juristische Prüfung.
- **Satzung** steht als Entwurf auf der Seite (Wortlaut Stand 2021), gültige Fassung
  vom Vorstand bestätigen lassen. Fristen in `organisatorisches.json` dagegen prüfen.
- **`public/bilder/` ist leer**, die Galerie zeigt nichts.
- **Mitgliederbereich:** Prototyp mit Fahrplan-Schritt 1 bis 8 (Anmeldung, Verwaltung, Avatar,
  Turniere, Beiträge, Matchplay-Ergebnisse), Flights im Starterlisten-Tool und Archiv (lokal, 2026-12-03). Seit 2026-12-02 auf
  dev26 in der Testphase (Flights seit 2026-12-03). Schritt 7 ist die
  Browser-Rechtschreibprüfung in den Beitragsfeldern (keine KI, Entwurf
  `.planning/2026-12-01-design-schritt-7-ki-korrektur.md` zurückgestellt). Nicht gebaut:
  Benachrichtigungen, Matchplay-Auslosung, Trostrunde. Offen: echte Mails, Cron, juristische Prüfung.
  Die Vorschauseiten bleiben Attrappen. Die echten Daten werden
  derzeit in einer Eingabemaske ausserhalb des Repositories gepflegt und von
  Hand in die JSON-Dateien übernommen.
- **Golf-Starterlisten-Tool** liegt in `~/Claude/Projects/Golf Starterlisten Tool` und
  importiert die Starter-CSV. Offen: Das Handout nennt noch „letzte 10 Jahre“.
