# Beiträge und Inhalte: Umsetzungsplan (Schritt 6)

> **Für die Umsetzung:** superpowers:executing-plans (in einer Sitzung) oder
> superpowers:subagent-driven-development. Schritte mit `- [ ]` abhaken.

**Ziel:** Berechtigte schreiben Beiträge mit Fotos; nach der Freigabe erscheinen sie unter „Aktuelles“.

**Aufbau:** `Posts` (Beiträge, Rechte am einzelnen Beitrag, Ablauf, Erinnerung) und `Media`
(Verarbeitung, Ablage, Sichtbarkeit) in der bestehenden PHP-App. Die Bilddekodierung
des Avatars wandert nach `Images` und wird von beiden genutzt. Bilder liegen neben der
Datenbank und gehen nur durch PHP raus.

**Technik:** PHP 8.0+, SQLite, GD, EXIF, ohne JavaScript.

**Vorgabe:** `.planning/2026-12-01-design-schritt-6-beitraege.md` (freigegeben 2026-12-01).
Zweig `feat/beitraege` auf `feat/turniere`.

## Globale Vorgaben

- Die Regeln im Abschnitt „Mitglieder-Prototyp“ der `CLAUDE.md` gelten (Rechte nur über
  `Router`/`Permissions`, SQL nicht in Vorlagen, Ausgaben durch `e()`, `defined('EDG_APP')`,
  PHP 8.0, GET schreibt nichts, Vorlagen nur mit dem Write-Werkzeug).
- Jede neue Route steht in `app/src/routes.php`, in `app/tests/accessTest.php` und bei GET
  in `skripte/app-pages.mjs`. Sie kommt in dem Task dazu, der sie baut.
- Neue Tabellen und Spalten stehen in `DataExport`, sonst ist `exportTest.php` rot.
- Anzeigetexte deutsch, Sie-Form, echte Umlaute, keine Gedankenstriche. Code und Commits englisch.
- Testdaten sind erfunden. Echte Handyfotos nur lokal, nie ins Repo.
- Grenzen: Titel 1 bis 120 Zeichen, eine Zeile; Text 1 bis 20.000; Bildbeschreibung bis 300;
  Ablehnungsgrund 1 bis 500; Video-Link bis 300, nur `https`, mit Host, ohne Benutzer und
  Passwort, ohne Leer- und Steuerzeichen; höchstens 10 Fotos je Beitrag; Foto höchstens
  15 MB und 25 Megapixel; lange Kante 1600 px, Vorschau 400 px, nie vergrößern, JPEG 85.
- Einwilligungstext: „Alle erkennbaren Personen sind mit der Veröffentlichung einverstanden“.
- PHP läuft über PHP-WASM: `export PHP_WASM_DIR=~/.php-wasm` (Einrichtung:
  `mkdir -p ~/.php-wasm && cd ~/.php-wasm && npm install --ignore-scripts @php-wasm/cli@3.1.66`).
- Testbefehl je Task: `npm run app:test`, erwartet `N/N passed`. Vor jedem Commit.

## Besonders prüfen

1. Neues Foto an einem **veröffentlichten** Beitrag, noch ohne Beschreibung und Haken:
   darf weder auf der Seite noch über seine Adresse sichtbar sein (Task 4).
2. Zweimal oder aus zwei Fenstern absenden: veraltete Version ändert nichts, auch nicht
   beim Freigeben; man darf nie etwas freigeben, das inzwischen geändert wurde (Task 2).
3. Ordner der Bilder liegt in einem Webordner (Ausweichweg der Upload-Anleitung): direkte
   Adresse muss gesperrt sein; `.htaccess`-Regel `^\.ht` gilt nur für Dateinamen (Task 3).
4. Upload über der Servergrenze oder defekte Datei: verständliche Meldung, getippter Text
   geht nicht verloren (Task 3).
5. Abgemeldeter Besucher auf „Aktuelles“: kein Cookie, kein Schreibzugriff, kein Name über
   „Vorname N.“ hinaus (Task 4).

## Dateien

| Datei | Aufgabe |
|---|---|
| `app/migrations/006.sql` | `posts`, `media`, `post_media` |
| `app/src/Posts.php` | Beiträge lesen, prüfen, Ablauf, Erinnerung |
| `app/src/Media.php` | Fotos verarbeiten, speichern, Sichtbarkeit, Löschen |
| `app/src/Images.php` | Geprüftes Dekodieren und Aufrichten (aus `Avatars`) |
| `app/src/Pages/PostPages.php` | Schreiben und Freigeben |
| `app/src/Pages/NewsPages.php` | „Aktuelles“ und Bildausgabe |
| `app/src/Pages/MediaPages.php` | Medienbibliothek |
| `app/templates/` | `posts`, `post-edit`, `post-preview`, `news`, `news-post`, `media-library` |
| `app/tests/` | `rightsTest`, `postsTest`, `mediaTest`, `newsTest`, `postMailTest` |

Neue PHP-Dateien auch in `app/src/bootstrap.php` eintragen.

---

### Task 0: Zweig und Unterlagen

- [ ] `git checkout -b feat/beitraege` (von `feat/turniere`)
- [ ] Design und diesen Plan committen: `docs: plan step 6 (posts and content)`
- [ ] `npm run app:test` läuft grün (Ausgangsstand 210/210)

### Task 1: Rechte statt Rang

**Dateien:** `app/src/Permissions.php`, `app/src/Router.php`, `app/templates/member.php`,
`app/tests/rightsTest.php` (neu), `app/tests/membersTest.php`

**Liefert:**
- Rechte `posts.write` und `posts.publish`, beide in `RIGHTS` mit `['redakteur', 'admin']`.
- `Permissions::allows()` erlaubt `posts.write` zusätzlich, wenn `$member['organizes'] === true`.
- `Router::dispatch` setzt nach dem Laden des Mitglieds
  `$c->member['organizes'] = $this->app->tournaments->organizerWindowOpen((int) $c->member['id'], $this->app->now())`.
- `Permissions::mayChangeIdentity(array $actor, array $target): bool`: Admin ja; sonst nur,
  wenn die Rollenrechte des Ziels eine echte Teilmenge der Rollenrechte des Handelnden sind.
  Gerechnet aus `RIGHTS` und `roles()`; `organizes` zählt nicht. `rank()` entfällt, wenn
  nichts mehr darauf zugreift; `RANK` bleibt für `sortRoles()`.

- [ ] **Tests schreiben** (`rightsTest.php`):

```php
test('identity changes need all rights of the target and at least one more', function () {
    $who = fn (string ...$roles) => ['roles' => $roles];
    $cases = [
        [['vorstand'], [], true], [['vorstand'], ['spielfuehrer'], true],
        [['vorstand'], ['redakteur'], false], [['vorstand'], ['vorstand'], false], [['vorstand'], ['admin'], false],
        [['vorstand', 'redakteur'], ['redakteur'], true], [['vorstand', 'redakteur'], ['vorstand'], true],
        [['vorstand', 'redakteur'], ['spielfuehrer'], true], [['vorstand', 'redakteur'], ['vorstand', 'redakteur'], false],
        [['redakteur'], ['spielfuehrer'], false], [['admin'], ['admin'], true],
    ];
    foreach ($cases as [$actor, $target, $expected]) {
        same($expected, Edg\Permissions::mayChangeIdentity($who(...$actor), $who(...$target)), implode('+', $actor) . ' on ' . implode('+', $target));
    }
    yes(Edg\Permissions::mayChangeIdentity($who('vorstand'), ['roles' => [], 'organizes' => true]), 'the temporary right does not count');
});

test('writing is allowed for editor, admin and an organizer, publishing never for the organizer', function () {
    foreach ([[['redakteur'], false, true, true], [['admin'], false, true, true], [['vorstand'], false, false, false],
              [[], true, true, false], [[], false, false, false]] as [$roles, $organizes, $write, $publish]) {
        $m = ['roles' => $roles, 'organizes' => $organizes];
        same([$write, $publish], [Edg\Permissions::allows($m, 'posts.write'), Edg\Permissions::allows($m, 'posts.publish')]);
    }
});
```

- [ ] In `membersTest.php` den Test „strictly above“ umbenennen und `EDITOR` von den
  erlaubten zu den verbotenen Zielen verschieben (403, Datensatz unverändert). Ergänzen:
  Nach `member_roles` + `redakteur` für `BOARD` ist die Änderung an `EDITOR` erlaubt (302).
- [ ] Tests laufen lassen: rot.
- [ ] Umsetzen. Hinweistext in `member.php` (und die ID `rang-hinweis` → `rechte-hinweis`):
  „E-Mail-Adresse und Status ändert hier nur, wer alle Rechte dieses Mitglieds hat und mehr, sonst ein Admin.“
- [ ] Tests grün. Commit: `feat: decide identity changes by rights instead of rank`

### Task 2: Beiträge schreiben und freigeben (ohne Fotos)

**Dateien:** `006.sql`, `Posts.php`, `Pages/PostPages.php`, Vorlagen `posts`, `post-edit`,
`post-preview`, `layout.php`, `home.php`, `App.php`, `routes.php`, `Router.php`,
`DataExport.php`, `tests/postsTest.php`, `accessTest.php`, `exportTest.php`,
`migrationTest.php` (Version 5 → 6)

**Migration `006.sql`** (vollständig in diesem Task, auch die Bildtabellen):

- `posts(id, author_id → members NOT NULL, tournament_id → tournaments NULL, title NOT NULL,
  body NOT NULL, video_url TEXT NULL, status NOT NULL CHECK IN ('entwurf','wartet','veroeffentlicht','abgelehnt'),
  version INTEGER NOT NULL DEFAULT 1, created_at, updated_at, submitted_at NULL, published_at NULL,
  reviewed_by → members NULL, reject_reason TEXT NULL, reminded_at NULL)`
- `media(id, uploaded_by → members NOT NULL, file TEXT NOT NULL UNIQUE, width, height, bytes,
  alt TEXT NOT NULL DEFAULT '', consent_by → members NULL, consent_at NULL, created_at)`
- `post_media(post_id → posts ON DELETE CASCADE, media_id → media, position, PRIMARY KEY(post_id, media_id))`

**Liefert** (`App::$posts`):
- `Posts::STATUS = ['entwurf'=>'Entwurf','wartet'=>'Wartet auf Freigabe','veroeffentlicht'=>'Veröffentlicht','abgelehnt'=>'Abgelehnt']`
- `find(int $id): ?array`
- `static maySee(array $member, array $post): bool`: eigener Beitrag, oder `posts.publish` und
  (Status nicht `entwurf` oder `published_at` gesetzt). So bleiben offline genommene Beiträge
  für Freigebende erreichbar, fremde Entwürfe nicht.
- `static mayEdit(array $member, array $post): bool`: `maySee` und (`posts.publish`, oder
  eigener Beitrag in `entwurf`/`abgelehnt` mit `posts.write`)
- `static errors(array $f): array` für `title`, `body`, `video_url`
- `tournamentChoices(array $member): array`: `posts.publish`: alle nicht abgesagten;
  sonst nur eigene Veranstaltungen mit offenem Zeitfenster (dafür in `Tournaments`
  `openForOrganizer(int $memberId, int $now): array`; `organizerWindowOpen()` nutzt sie).
  Veranstalter ohne Redakteursrolle **müssen** eines wählen; beim Speichern serverseitig geprüft.
  Ein unveränderter, schon gespeicherter Wert bleibt gültig.
- `save(?int $id, int $version, array $member, array $f)`: `int` (ID) oder `'stale'`
- `submit(int $id, int $version): bool`: `entwurf`/`abgelehnt` → `wartet`; setzt `submitted_at`,
  leert `reminded_at` und `reject_reason`
- `publish(int $id, int $version, int $by): bool`: aus jedem Status außer `veroeffentlicht`;
  setzt `reviewed_by`, `published_at` nur beim ersten Mal
- `reject(int $id, int $version, int $by, string $reason): bool`: nur aus `wartet`
- `takeOffline(int $id, int $version, int $by): bool`: `veroeffentlicht` → `entwurf`
- `waiting(): array`, `ofAuthor(int $id): array`, `reviewable(): array`

Jeder Statuswechsel ist **ein** `UPDATE … WHERE id = ? AND version = ? AND status …` und
erhöht `version`; `false` heißt: Seite mit „inzwischen geändert“ (409) neu zeigen.
Speichern und folgender Statuswechsel laufen in einer Transaktion.

**Routen:**

| Route | Recht | Inhalt |
|---|---|---|
| `GET posts` | `self` | eigene Beiträge; mit `posts.publish` zusätzlich „Wartet“ und alle erreichbaren |
| `GET post-edit` | `posts.write` | ohne `id` neu |
| `POST post-save` | `posts.write` | ein Formular, Knopf `aktion` = `speichern` \| `vorschau` \| `einreichen` \| `veroeffentlichen` |
| `GET post-preview` | `posts.write` | Anzeige des gespeicherten Stands |
| `POST post-review` | `posts.publish` | `aktion` = `freigeben` \| `ablehnen` \| `offline`, mit `version` |

- „Als Entwurf speichern“ ist der erste Knopf (Eingabetaste). Bei `wartet` und
  `veroeffentlicht` heißt er „Speichern“ und ändert den Status nicht; ein veröffentlichter
  Beitrag muss dabei gültig bleiben.
- `veroeffentlichen` ohne `posts.publish`: 403. Fremder oder nicht erlaubter Beitrag: 404.
- `accessTest`: `posts` wie `self`. `post-edit`, `post-save`, `post-preview`: redakteur und
  admin `404` (die Test-ID ist kein Beitrag), vorstand, spielfuehrer, mitglied `no`.
  `post-review` ebenso. `GET post-edit` bekommt im Test eine ID, daher dieselbe Zeile.
- Navigation: „Beiträge“, wenn `posts.write` oder eigene Beiträge vorhanden
  (`Router` setzt dafür `$c->member['has_posts']`). So sehen abgelaufene Veranstalter ihre
  Liste, ohne bearbeiten zu können.
- Hinweis am Textfeld: „Nichts wird automatisch gespeichert. Speichern Sie zwischendurch.“
- `audit_log`: `post_publish`, `post_reject`, `post_offline` mit Texten in `DataExport::ACTIONS`.
- Export: `posts` (Zeilen über `author_id`) und `media` (über `uploaded_by`) als Abschnitte,
  `reviewed_by` und `consent_by` ausgeblendet (andere Personen), `post_media` ausgeschlossen
  mit Grund. Achtung: `readable()` übersetzt `status` heute als Mitgliedsstatus, für
  `posts` muss `Posts::STATUS` gelten; `submitted_at`, `published_at`, `consent_at`,
  `reminded_at` als Zeitpunkte.

- [ ] **Tests schreiben** (`postsTest.php`), Namen und Kern:
  - `an editor publishes directly`: `aktion=veroeffentlichen` → Status `veroeffentlicht`.
  - `an organizer can only submit, and only inside the window`: Turnier mit `play_date`;
    Uhr auf Tag −8 → `GET post-edit` 403, Tag −7 → 200, Tag +7 → 200, Tag +8 → 403;
    `veroeffentlichen` → 403; `einreichen` → `wartet`; ohne oder mit fremdem Turnier → 422.
  - `after the window the own list stays readable, editing does not`.
  - `a submitted post is locked for its author` (post-save 404, Datensatz gleich).
  - `drafts of others are hidden, also from publishers; a post taken offline stays reachable`.
  - `reject needs a reason, resubmitting resets reason and reminder`.
  - `a stale version changes nothing`: zwei Browser; nach Änderung durch A liefert
    `freigeben` mit alter Version 409 und der Status bleibt `wartet`.
  - `a published post cannot be saved into an invalid state` (leerer Titel → 422).
  - `video links`: gültig `https://youtu.be/abc`; ungültig `http://…`, `javascript:alert(1)`,
    `https://a@b.de/x`, `https:///x`, mit Leerzeichen oder Zeilenumbruch.
  - `title and body are escaped` (`<script>` erscheint nicht roh).
- [ ] Rot, umsetzen, grün. Commit: `feat: write and review posts`

### Task 3: Fotos

**Dateien:** `Images.php` (neu), `Avatars.php`, `Media.php`, `PostPages.php`, `post-edit.php`,
`post-preview.php`, `tests/mediaTest.php`, `tests/support.php`

**Verbraucht:** `Posts::mayEdit`, `Posts::publish/submit`, Tabellen `media`, `post_media`.

**Liefert:**
- `Images::decode(string $bytes, int $maxBytes, int $maxPixels): array` mit
  `['image' => ?GdImage, 'error' => null|'type'|'size']`: Magic Bytes, strenger JPEG-Kopf,
  Speicherprüfung, Dekodieren, Aufrichten. Das ist der heutige Anfang von
  `Avatars::process`, der ihn danach aufruft; seine Texte und Grenzen bleiben,
  `photoTest.php` bleibt unverändert grün.
- `App::$media`; `Media::MAX_BYTES = 15 * 1024 * 1024`, `MAX_PIXELS = 25000000`,
  `MAX_PER_POST = 10`, `LONG_EDGE = 1600`, `THUMB_EDGE = 400`
- `Media::add(int $postId, int $by, string $bytes): ?string` (Fehlertext oder null)
- `Media::ofPost(int $postId): array` nach `position`
- `Media::describe(int $mediaId, string $alt, bool $consent, int $by): void`: Haken weg
  leert `consent_by`/`consent_at`; ein bestehender Haken behält Person und Zeit
- `Media::detach(int $postId, int $mediaId): void`
- `Media::incomplete(int $postId): int` (Fotos ohne Beschreibung oder Haken)
- `Media::path(array $media, bool $thumb): string`
- `Media::dir(): string` = `dirname(dbPath) . '/.ht-edg-media'`

**Ablage:** Beim Anlegen des Ordners eine `.htaccess` mit demselben Inhalt wie `GESPERRT`
in `app-package.mjs`. Dateinamen `.ht-<32 hex>.jpg` und `.ht-<32 hex>-klein.jpg`, so greift
auch die bestehende Dateiregel `^\.ht`. Erst Dateien schreiben, dann Datenbankzeile;
schlägt eines fehl, bleibt nichts zurück. `support.php` räumt den Ordner mit auf.

**Formular:** weiter `POST post-save` (`multipart/form-data`). Zusätzliche `aktion`:
`foto` (lädt Feld `foto` hoch) und `foto-entfernen-<id>`. Felder je Foto `alt[<id>]` und
`einverstanden[<id>]`. Jede Aktion speichert zuerst Text und Angaben, ein neuer Beitrag
wird dabei angelegt. Scheitert das Foto, bleibt der Text gespeichert und die Meldung steht
über dem Formular. Nur IDs, die an diesem Beitrag hängen, werden beachtet.
`einreichen` und `veroeffentlichen` (auch `post-review` `freigeben`) verlangen
`incomplete() === 0`, geprüft in der Transaktion des Statuswechsels. Meldung:
„Bitte bei jedem Foto eine Bildbeschreibung angeben und das Einverständnis bestätigen.“
Ohne `photosSupported()` kein Upload-Feld, `aktion=foto` → Meldung, nichts gespeichert außer Text.
Vorschaubilder im Formular brauchen die Route `GET media` aus Task 4; bis dahin ohne `<img>`.

- [ ] **Tests schreiben** (`mediaTest.php`, nutzt `jpegWithExif()` aus `photoTest.php`):
  - `a photo is turned, scaled and stripped`: 3200 × 1600 mit Orientation 6 → gespeichert
    800 × 1600, Vorschau 200 × 400, kein `Exif`, kein `GEHEIM` in beiden Dateien.
  - `small photos are not enlarged` (40 × 20 bleibt 40 × 20).
  - `files are protected on disk`: Ordner hat `.htaccess` mit `Require all denied`;
    jeder Bildname beginnt mit `.ht-`.
  - `submitting needs description and consent for every photo`: je ohne Text, ohne Haken,
    nur Leerzeichen → 422, Status unverändert; auch `freigeben` über `post-review`.
  - `removing the tick clears who and when`.
  - `the eleventh photo is refused`.
  - `a refused upload keeps the text`: Textdatei und `uploadFailed(…, UPLOAD_ERR_INI_SIZE)`
    → Titel und Text gespeichert, Meldung sichtbar, keine Datei, keine Zeile.
    (`Browser::upload`/`uploadFailed` dafür um zusätzliche Felder erweitern.)
  - `photo ids of other posts are ignored` (fremde ID in `alt[…]` und `foto-entfernen-…`
    ändert nichts).
  - `without photo tools text still works`.
- [ ] Rot, umsetzen, grün. Commit: `feat: attach photos to posts`

### Task 4: „Aktuelles“ und Bildausgabe

**Dateien:** `Pages/NewsPages.php`, Vorlagen `news`, `news-post`, `Router.php` (Context),
`layout.php`, `home.php`, `post-edit.php`, `post-preview.php`, `src/styles/app.css`,
`routes.php`, `tests/newsTest.php`, `accessTest.php`

**Liefert:**
- `Context::publicPage(string $template, string $title, array $data = []): Response`:
  für Abgemeldete ohne `csrf()`, also ohne Cookie; für Angemeldete wie `page()`.
- `Posts::published(int $limit, int $offset): array`, `Posts::countPublished(): int`
- `Media::visibleTo(int $mediaId, ?array $member): ?array`
- Routen `GET news`, `GET news-post` (`id`), `GET media` (`id`, `klein=1`), alle `public`

**Sichtbarkeit:** Öffentlich ist ein Foto nur, wenn es an einem Beitrag mit Status
`veroeffentlicht` hängt **und** eine nicht leere Beschreibung **und** `consent_at` hat.
Dieselbe Bedingung gilt für die Anzeige auf `news-post`. Sonst nur für `uploaded_by` und
`posts.publish` (angemeldet). Alles andere 404, auch fehlende Datei. Antwort
`Content-Type: image/jpeg`, `Cache-Control` bleibt `no-store, private`.

Anzeige: neueste zuerst nach `published_at`, 10 je Seite, Verfasser als „Vorname N.“
(erster Buchstabe mit `mb_substr`), Absätze an Leerzeilen, einzelne Umbrüche bleiben,
Video als Link „Video ansehen (Host)“ mit `rel="noopener noreferrer"`. Bildgrößen als
`width`/`height`, in der Liste die Vorschau des ersten sichtbaren Fotos. Leere Liste:
„Noch keine Beiträge.“ Link „Aktuelles“ in „Mein Bereich“ und in der App-Navigation.
Kein Eintrag in `src/data/navigation.js`.

- [ ] **Tests schreiben** (`newsTest.php`):
  - `only published posts are public` (die drei anderen Status: nicht in der Liste, `news-post` 404).
  - `a photo is public only while its post is`: Bildroute anonym 404 bei `entwurf` und
    `wartet`, 200 bei `veroeffentlicht`, nach `offline` wieder 404; Uploader und
    Redakteur 200, anderes Mitglied und Vorstand 404.
  - `a new undescribed photo on a published post stays hidden`: anonym 404, ID nicht im
    HTML von `news` und `news-post`; nach Beschreibung und Haken 200.
  - `anonymous visitors get no cookie and write nothing` (`$res->cookies === []`, `dump()` gleich).
  - `the author is shortened` (`Andreas B.`, Nachname, Adresse fehlen).
  - `eleven posts make two pages`; `?seite=abc` und `?seite=999` brechen nicht ab.
- [ ] `accessTest`: `news` public, `news-post` und `media` für alle sechs `404`.
- [ ] Rot, umsetzen, grün. Commit: `feat: show published posts under news`

### Task 5: Medienbibliothek und Mails

**Dateien:** `Pages/MediaPages.php`, `media-library.php`, `Media.php`, `Posts.php`,
`PostPages.php`, `Router.php`, `routes.php`, `posts.php`, `DataExport.php`,
`tests/postMailTest.php`, `mediaTest.php`, `accessTest.php`

**Liefert:**
- `Media::library(): array` (je Foto: Zahl der Verwendungen, Beschreibung, Größe),
  `Media::usedBytes(): int` (Summe `media.bytes`, beide Dateien),
  `Media::delete(int $id): bool` (nur ohne Zeile in `post_media`; entfernt beide Dateien)
- `GET media-library`, `POST media-delete`, beide `posts.publish`; Link auf `posts`.
  Löschen eines verwendeten Fotos: 422 mit Meldung. `audit_log`: `media_delete`.
  `accessTest`: `media-delete` für redakteur und admin `404`.
- Ablehnen schickt Mail `post_rejected`, Betreff „Ihr Beitrag wurde nicht freigegeben“,
  mit Titel, Grund und Link auf `?r=posts` (aus `base_url`); Versand nach der Antwort.
  Nicht an Ausgetretene.
- `Posts::sendDueReminders(): array`: Status `wartet`, `reminded_at IS NULL`,
  `submitted_at <= now − 48 * 3600`; je Beitrag eine Mail `post_reminder` an alle mit Rolle
  `redakteur` oder `admin` und Status nicht `ausgetreten`, Betreff
  „Ein Beitrag wartet auf Freigabe“. `reminded_at` wird nur gesetzt, wenn es Empfänger gibt,
  per `UPDATE … WHERE reminded_at IS NULL` in der Transaktion.
- `Router`: ruft nach den Turnier-Erinnerungen auch diese auf, mit **eigenem** `try`, damit
  ein Fehler weder das Formular noch die andere Erinnerung blockiert.
- Beide Mail-Arten in `DataExport::MAIL_KINDS`.

- [ ] **Tests schreiben** (`postMailTest.php`): nach 47:59 h keine Mail, nach 48:00 h
  genau eine je Empfänger durch das nächste POST eines beliebigen Mitglieds; zweites POST
  schickt nichts; reiner Seitenaufruf schickt nichts; nach Ablehnen und erneutem
  Einreichen beginnt die Frist neu. (Nach Zeitsprüngen neu anmelden.)
  Ablehnungsmail enthält Grund und Link.
- [ ] `mediaTest.php`: `used photos cannot be deleted`, `deleting removes both files`.
- [ ] Rot, umsetzen, grün. Commit: `feat: add media library and review mails`

### Task 6: Browser-Prüfungen, Abschluss

**Dateien:** `skripte/app-pages.mjs`, `skripte/e2e/anmeldung.test.mjs`, `app/seed/seed.php`,
`app/tests/seedTest.php`, `README.md`, `CLAUDE.md`, `alfahosting-bauen.mjs`, `app/tools/probe.php`

- [ ] Seed: ein veröffentlichter und ein wartender Beitrag ohne Fotos von erfundenen Personen.
- [ ] `app-pages.mjs`: alle neuen Seiten mit Leer- und Fehlerzuständen (Liste leer und voll,
  Bearbeiten mit Foto und Fehlern, Vorschau, Freigabe, Ablehnung, Aktuelles anonym,
  Beitrag mit Foto, Medienbibliothek) in den Farbprofilen. `media` in `ohneSeite`.
- [ ] E2E: Veranstalter reicht mit Foto ein, Redakteur gibt frei, anonym ist der Beitrag
  samt geladenem Bild sichtbar (`naturalWidth > 0`), nach „offline“ ist die Bildadresse 404.
- [ ] `npm run app:test`, `PHP=8.0 npm run app:test`, `npm run app:e2e`,
  `npm run pruefen:app`: alle grün, 0 axe-Verstöße, keine Überbreite bei 320 px.
- [ ] Lokal mit 3 bis 5 echten Handyfotos aus `~/Downloads` (hochkant und mit Standort,
  falls vorhanden) über `npm run app`: Ausrichtung stimmt, Metadaten weg. Fehlt eine
  Standort-Probe, das im Abschlussbericht sagen. Dabei die Upload-Grenze des lokalen
  PHP notieren. Fotos und Datenordner danach löschen.
- [ ] `probe.php` prüft schon GD, EXIF und Upload-Grenzen; prüfen, ob Speichergrenze und
  freier Speicherplatz angezeigt werden, sonst ergänzen.
- [ ] Upload-Anleitung in `alfahosting-bauen.mjs`: Sicherung = Datenbank **und**
  `.ht-edg-media`; Prüfschritt: Bildadresse im Dateisystem wird abgelehnt (403).
- [ ] README und CLAUDE.md: Schritt 6, Regel „Foto öffentlich nur mit Status,
  Beschreibung und Einwilligung“, neue Rechte-Regel. Den veralteten Abschnitt
  „Stand und offene Punkte“ berichtigen (Turniere fertig).
- [ ] Commit: `test: cover posts in the browser checks, update docs`
- [ ] Prüfung des ganzen Zweigs: Agent `ecc:php-reviewer` und Skill `ecc:security-review`;
  Funde beheben, Tests erneut, Commit `fix: close the issues found in the review of the posts step`.
- [ ] Erst nach Okay pushen, vorher Secret- und Namensprüfung, danach `gh run list`.
- [ ] `jetzt.md` (mit `updated`), `Agentic OS Tasks.md` und `log.md` aktualisieren.
