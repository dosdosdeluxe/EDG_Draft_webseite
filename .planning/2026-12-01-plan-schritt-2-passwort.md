# Anmeldung mit Passwort: Umsetzungsplan

> **Für die Umsetzung:** superpowers:executing-plans (empfohlen, in einer Sitzung) oder superpowers:subagent-driven-development. Schritte als Checkboxen (`- [ ]`).

**Ziel:** Anmeldung per Link und Zahlencode durch E-Mail und Passwort ersetzen, mit Einladung, „Passwort vergessen“ und einem Code per Mail für Vorstand und Admin.

**Aufbau:** Die bestehende PHP-App (`app/`) wird erweitert: neue Klasse `Passwords` für Regeln und Hashing, `Auth` neu geschnitten (Anmelden, Code, Zurücksetzen, Einladen), Migration `002.sql`. Seiten, Rechte und Tests folgen dem vorhandenen Muster (eine Route je Eintrag in `routes.php`, Rechte nur in `Router`/`Permissions`, Tests über `Router::handle()` mit gestellter Uhr).

**Technik:** PHP 8.0 bis 8.5 ohne Abhängigkeiten, SQLite, `password_hash` (bcrypt), Tests mit `app/tests/run.php`, Browserprüfung mit Playwright.

**Design:** `.planning/2026-11-30-anmeldung-passwort-design.md` (freigegeben 30.11., mit Code für Vorstand und Admin). Bei Widerspruch gilt das Design.

## Globale Vorgaben

- PHP 8.0 lauffähig: kein `enum`, kein `readonly`, kein `never`, keine `f(...)`-Callables, kein `new` in Parametervorgaben.
- Kein JavaScript in der Ausgabe der App, keine neue Abhängigkeit.
- Jede PHP-Datei außer `app/public/index.php` beginnt nach `namespace` mit `defined('EDG_APP') || exit;`.
- SQL nur in den Datenklassen (`Auth`, `MemberRepo`, `Session`, `RateLimit`, `Mailer`, `Audit`, `DataExport`, `Db`), nie in Vorlagen. Jede Ausgabe in Vorlagen durch `e()`.
- Routen für eigene Daten nehmen keine Mitglieds-ID. Jede neue Route steht in `app/src/routes.php` und in der Tabelle von `app/tests/accessTest.php`; GET-Routen zusätzlich in `skripte/app-pages.mjs` (Task 7).
- Neue Spalten stehen in `DataExport::SECTIONS` (sichtbar oder mit Grund versteckt).
- `001.sql` bleibt unverändert, Schemaänderungen nur in `app/migrations/002.sql`.
- Texte deutsch mit Umlauten, keine Gedankenstriche, Begriff immer „Passwort“.
- Werte: Passwort mindestens 12 Zeichen, höchstens 64 Zeichen und 72 Byte. Einladung 14 Tage (1 209 600 s), Zurücksetzen 60 Minuten (3600 s), Adressbestätigung 30 Minuten (wie bisher), Code 10 Minuten (600 s) mit 5 Versuchen. Fehlversuche beim Passwort: 10 je Adresse und Stunde, 30 je IP und Stunde. Versandgrenzen für „Passwort vergessen“: 3 je Adresse in 15 Minuten, 10 je Adresse am Tag, 20 je IP und Stunde, 200 je Stunde gesamt. Code nur für die Rollen `vorstand` und `admin`. Sitzung weiter 90 Tage.
- `TEST_PASSWORD` gibt es nur in Tests, gesetzt in Wegwerf-Datenbanken. Testdaten, Seed und Upload-Paket enthalten kein Passwort; auf dev26 legt jeder Tester seins über „Passwort vergessen?“ fest.
- Prüfbefehl: `PHP_WASM_DIR=$HOME/.php-wasm npm run app:test`, am Ende jeder Task auch mit `PHP=8.0` davor.
- Commits: konventionell, englisch, letzte Zeile `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Kein Push.

## Texte (Tests und Vorlagen verwenden genau diese)

| Stelle | Text |
|---|---|
| Anmeldung, Fehler | E-Mail-Adresse oder Passwort stimmt nicht. |
| Anmeldung, gesperrt (HTTP 429) | Zu viele Versuche. Bitte versuchen Sie es in einer Stunde noch einmal oder legen Sie über „Passwort vergessen?“ ein neues Passwort fest. |
| Anmeldung, Hinweis (immer sichtbar) | Noch kein Passwort? Über „Passwort vergessen?“ legen Sie eins fest. |
| Code-Seite, Einleitung | Als Vorstand oder Admin sehen Sie alle Mitgliederdaten. Deshalb haben wir Ihnen zusätzlich einen Code geschickt. Er gilt 10 Minuten. |
| Code, Fehler | Der Code passt nicht oder gilt nicht mehr. Melden Sie sich neu an, dann bekommen Sie einen neuen Code. |
| Passwort vergessen, nach dem Absenden | Wenn die Adresse dem Verein vorliegt, ist jetzt eine E-Mail unterwegs. Der Link darin gilt 60 Minuten. |
| Link ungültig (HTTP 410), Text | Dieser Link ist abgelaufen oder wurde schon benutzt. Haben Sie Ihr Passwort gerade festgelegt, melden Sie sich einfach an. Sonst fordern Sie über „Passwort vergessen?“ einen neuen Link an. |
| Startseite nach dem Festlegen | Ihr Passwort ist gespeichert. Sie sind angemeldet. |
| Regel: zu kurz | Das Passwort braucht mindestens 12 Zeichen. |
| Regel: zu lang | Das Passwort ist zu lang. Erlaubt sind höchstens 64 Zeichen, bei vielen Umlauten etwas weniger. |
| Regel: zu leicht | Dieses Passwort ist zu leicht zu erraten. Bitte wählen Sie ein anderes. |
| Regel: persönlich | Das Passwort darf Ihren Namen oder Ihre E-Mail-Adresse nicht enthalten. |
| Regel: ungleich | Die beiden Eingaben stimmen nicht überein. |
| Hinweis am Feld | Mindestens 12 Zeichen. Tipp: ein kurzer Satz, zum Beispiel drei Wörter. |
| Hinweis Prototyp | Bitte kein Passwort verwenden, das Sie woanders nutzen. |
| Profil, Passwort geändert | Ihr Passwort ist geändert. Auf anderen Geräten sind Sie jetzt abgemeldet. |
| Profil, falsches Passwort | Das Passwort stimmt nicht. |
| Mitglied, Einladung verschickt | Einladung verschickt. |
| Mitglied hat schon Passwort | Dieses Mitglied hat schon ein Passwort. |
| Mitglied ausgetreten | Ausgetretene Mitglieder bekommen keine Einladung. |
| Sammeleinladung, niemand offen | Zurzeit gibt es niemanden einzuladen. |
| Sammeleinladung, erledigt | `N` Einladungen verschickt. |
| Zugang: nichts | Noch kein Passwort, nicht eingeladen |
| Zugang: eingeladen | Eingeladen am `TT.MM.JJJJ`, Link gültig bis `TT.MM.JJJJ` |
| Zugang: abgelaufen | Einladung vom `TT.MM.JJJJ` abgelaufen |
| Zugang: Passwort | Passwort festgelegt am `TT.MM.JJJJ` |
| Zugang: ausgetreten | Ausgetreten: kein Zugang |

Mails (Art in `outbox.kind`, Betreff, Text; `{link}` aus `base_url`):

- `login_code`, „Ihr Anmeldecode für die Eagle Golfers“: `Guten Tag,\n\nIhr Code für die Anmeldung:\n\n    {code}\n\nDer Code gilt 10 Minuten.\nWenn Sie sich nicht gerade angemeldet haben, kennt jemand Ihr Passwort. Bitte legen Sie dann über „Passwort vergessen?“ ein neues fest.\n` (kein Link)
- `password_reset`, „Neues Passwort für den Mitgliederbereich“: `Guten Tag,\n\nmit diesem Link legen Sie ein neues Passwort fest:\n{link}\n\nDer Link gilt 60 Minuten.\nWenn Sie nichts angefordert haben, müssen Sie nichts tun. Ihr bisheriges Passwort gilt weiter.\n`
- `invite`, „Einladung in den Mitgliederbereich der Eagle Golfers“: `Guten Tag {Vorname} {Nachname},\n\nder Verein hat einen Mitgliederbereich. Dort sehen Sie Ihre Daten und Vorgaben und entscheiden selbst über Ihre Einwilligungen.\n\nMit diesem Link legen Sie Ihr Passwort fest:\n{link}\n\nDer Link gilt 14 Tage. Danach können Sie auf der Anmeldeseite über „Passwort vergessen?“ jederzeit einen neuen anfordern.\n`
- `password_changed`, „Ihr Passwort wurde geändert“: `Guten Tag,\n\nfür Ihren Zugang zum Mitgliederbereich wurde ein neues Passwort festgelegt.\nWaren Sie das nicht, legen Sie bitte über „Passwort vergessen?“ ein neues fest und melden Sie sich beim Vorstand.\n`

Link für Einladung und Zurücksetzen: `{base_url}?r=password-set&t={token}`.

## Worauf die Prüfung achten soll

1. Ein Passwort mit Leerzeichen am Rand oder Umlauten wird genau so gespeichert und meldet nur genau so an (Test in Task 4).
2. Doppelklick auf „Passwort speichern und anmelden“: Die zweite Antwort ist die 410-Seite, ihr Text schickt zur Anmeldung statt zu verwirren (Test in Task 3).
3. Alte Anmeldelinks im Testpostfach nach dem Update: Die Migration löscht Mails der Art `login`, alte Sitzungen enden (Test in Task 2).
4. Vorstand ändert die Adresse nach einer Einladung: Der alte Link ist ungültig, der Zugang zeigt „nicht eingeladen“ (Test in Task 5).
5. Sammeleinladung, wenn niemand mehr offen ist: kein Knopf, ein POST verschickt nichts (Test in Task 5).

## Dateien

| Datei | Aufgabe |
|---|---|
| `app/src/Passwords.php` (neu) | Regeln, Hash, Rehash |
| `app/migrations/002.sql` (neu) | Spalten für Passwort, neue Zwecke, Aufräumen |
| `app/src/Auth.php` | Anmelden, Code, Zurücksetzen, Einladen, Passwort ändern, Adresswechsel (bleibt) |
| `app/src/Pages/AuthPages.php` | Anmeldung, Code, Passwort vergessen, Passwort festlegen |
| `app/src/Pages/ProfilePages.php` | Passwort ändern, Adresswechsel mit Passwort |
| `app/src/Pages/MemberPages.php` | Einladen, Sammeleinladung, Zugangsstand, Austritt löscht Passwort |
| `app/src/MemberRepo.php`, `Session.php`, `RateLimit.php`, `Mailer.php`, `Config.php`, `DataExport.php`, `routes.php`, `bootstrap.php` | kleine Ergänzungen |
| `app/templates/login.php`, `login-code.php`, `password-forgot.php` (neu), `password-set.php` (neu), `members-invite.php` (neu), `profile.php`, `member.php`, `members.php`, `home.php`, `mailbox.php`; `login-link.php` (löschen) | Seiten |
| `app/tests/support.php`, `passwordRulesTest.php` (neu), `migrationTest.php` (neu), `passwordTest.php` (neu), `inviteTest.php` (neu), `loginTest.php` (neu geschrieben), übrige Tests angepasst | Tests |
| `skripte/app-pages.mjs`, `skripte/e2e/anmeldung.test.mjs` | Browserprüfung |
| `src/pages/vorschau/anmeldung.astro`, `src/pages/vorschau/index.astro`, `README.md`, `CLAUDE.md`, `.planning/PLAN-PHASE2.md`, `.planning/2026-11-30-avatar-farbprofile-design.md` | Texte und Doku |

---

### Task 0: Zweig und PHP

- [ ] **Schritt 1:** `git switch -c feat/passwort-anmeldung` (ausgehend von `feat/phase2-prototyp`, Arbeitsbaum sauber bis auf `.planning/`).
- [ ] **Schritt 2:** Fehlt `~/.php-wasm/node_modules/@php-wasm/node`: `mkdir -p ~/.php-wasm && cd ~/.php-wasm && npm install --ignore-scripts @php-wasm/cli@3.1.66` (rund 480 MB, wie in der README).
- [ ] **Schritt 3:** `PHP_WASM_DIR=$HOME/.php-wasm npm run app:test`. Erwartet: `101/101 passed`.

### Task 1: Passwortregeln und Hashing

**Dateien:** neu `app/src/Passwords.php`, `app/tests/passwordRulesTest.php`; ändern `app/src/Config.php`, `app/src/bootstrap.php` (`Passwords` nach `Config` laden), `app/config.example.php` (auskommentierte Zeile `// 'password_cost' => 12,` mit Hinweis „nur zum Testen niedriger“), `app/tests/support.php` (World-Standard `'password_cost' => 4`).

**Schnittstellen (liefert):**
- `Passwords::MIN = 12`, `Passwords::MAX = 64`, `Passwords::MAX_BYTES = 72`
- `Passwords::problem(string $new, string $repeat, array $member): ?string`: erste verletzte Regel als Text aus der Tabelle oben, sonst `null`. Reihenfolge: zu kurz, zu lang (Zeichen oder Byte), zu leicht, persönlich, ungleich. Nichts wird getrimmt.
- `Passwords::hash(string $password, array $options): string` (`PASSWORD_DEFAULT`)
- `Passwords::needsRehash(string $hash, array $options): bool`
- `Config::passwordOptions(): array`: `['cost' => n]`, wenn `password_cost` eine ganze Zahl von 4 bis 31 ist, sonst `[]`.

„Zu leicht“ heißt: Die Buchstaben des Passworts (klein, alles außer a bis z, ä, ö, ü, ß entfernt) sind leer oder stehen in einer Liste in `Passwords` (mindestens: passwort, password, kennwort, geheim, qwertz, qwerty, qwertzuiop, qwertyuiop, asdfgh, abcdef, test, admin, hallo, willkommen, sommer, winter, golf, golfer, golfers, eagle, eagles, eaglegolfers, dribbdebach, eaglegolfersdribbdebach, frankfurt, niederrad, eintracht, fussball, fußball, iloveyou, letmein), oder das Passwort hat weniger als 5 verschiedene Zeichen. „Persönlich“: enthält (ohne Groß- und Kleinschreibung) den Nachnamen, den Vornamen oder den Teil der Adresse vor dem `@`, jeweils nur wenn mindestens 4 Zeichen lang.

- [ ] **Schritt 1: Tests schreiben**

```php
test('password rules accept a short sentence and name the first broken rule', function () {
    $m = ['email' => 'a.berger@example.org', 'first_name' => 'A.', 'last_name' => 'Berger'];
    same(null, Edg\Passwords::problem('Abschlag am Sonntag 9', 'Abschlag am Sonntag 9', $m));
    same(null, Edg\Passwords::problem(' Grüne Wiese ', ' Grüne Wiese ', $m));
    $long = 'Das Passwort ist zu lang. Erlaubt sind höchstens 64 Zeichen, bei vielen Umlauten etwas weniger.';
    $weak = 'Dieses Passwort ist zu leicht zu erraten. Bitte wählen Sie ein anderes.';
    foreach ([
        ['kurz', 'Das Passwort braucht mindestens 12 Zeichen.'],
        [str_repeat('Ab1-', 16) . 'x', $long],           // 65 Zeichen
        [str_repeat('ä', 37), $long],                     // 37 Zeichen, 74 Byte
        ['Passwort2026!!', $weak], ['Dribbdebach 2026', $weak],
        ['123456789012', $weak], ['aaaaaaaaaaaa', $weak],
        ['Berger im Glück 2026', 'Das Passwort darf Ihren Namen oder Ihre E-Mail-Adresse nicht enthalten.'],
    ] as [$pw, $expected]) same($expected, Edg\Passwords::problem($pw, $pw, $m), $pw);
    same('Die beiden Eingaben stimmen nicht überein.', Edg\Passwords::problem('Abschlag am Sonntag 9', 'Abschlag am Sonntag 8', $m));
});

test('hashes are bcrypt with the configured cost and know when to be renewed', function () {
    $h = Edg\Passwords::hash('Abschlag am Sonntag 9', ['cost' => 4]);
    same('2y', password_get_info($h)['algo']);
    same(4, password_get_info($h)['options']['cost']);
    yes(password_verify('Abschlag am Sonntag 9', $h));
    same(false, Edg\Passwords::needsRehash($h, ['cost' => 4]));
    same(true, Edg\Passwords::needsRehash($h, ['cost' => 5]));
});

test('password_cost is optional and only accepted from 4 to 31', function () {
    same(['cost' => 4], (new World())->app->config->passwordOptions());
    foreach ([null, 3, 32, '12'] as $cost) {
        $w = new World();
        if ($cost === null) unset($w->config['password_cost']); else $w->config['password_cost'] = $cost;
        $w->boot();
        same([], $w->app->config->passwordOptions(), var_export($cost, true));
    }
});
```

- [ ] **Schritt 2:** `PHP_WASM_DIR=$HOME/.php-wasm npm run app:test -- password` → erwartet FAIL (`Class "Edg\Passwords" not found`).
- [ ] **Schritt 3:** `Passwords` und `Config::passwordOptions()` umsetzen.
- [ ] **Schritt 4:** Gleicher Befehl → PASS; danach ganzer Lauf grün (104/104).
- [ ] **Schritt 5:** Commit `feat: add password rules and hashing`.

### Task 2: Migration 002 und Datenzugriff

**Dateien:** neu `app/migrations/002.sql`, `app/tests/migrationTest.php`; ändern `app/src/MemberRepo.php`, `app/src/Session.php`, `app/src/RateLimit.php`, `app/src/DataExport.php`, `app/tests/seedTest.php` (Version 2).

**Schnittstellen (liefert):**
- `MemberRepo::setPassword(int $id, string $hash, int $at): void` setzt Hash und `password_set_at`, ändert `version` nicht.
- `MemberRepo::rehashPassword(int $id, string $hash): void` (nur Hash)
- `MemberRepo::clearPassword(int $id): void` (Hash und Zeit auf NULL)
- `Session::endOthers(int $memberId, int $keepSessionId): void`
- `RateLimit::clear(string $bucket): void`
- `DataExport`: `members.password_set_at` sichtbar als „Passwort festgelegt am“, `members.password_hash` versteckt (`secret`); `password_set_at` als Zeitpunkt formatiert.

`002.sql` (genau so):

```sql
ALTER TABLE members ADD COLUMN password_hash TEXT;
ALTER TABLE members ADD COLUMN password_set_at INTEGER;
-- login links and codes are gone; pending address changes stay valid
CREATE TABLE login_requests_new (
  id INTEGER PRIMARY KEY,
  member_id INTEGER REFERENCES members(id) ON DELETE CASCADE,
  email_key TEXT NOT NULL,
  purpose TEXT NOT NULL CHECK (purpose IN ('invite','reset','email_change','second_factor')),
  new_email TEXT,
  token_hash TEXT NOT NULL UNIQUE,
  code_mac TEXT NOT NULL DEFAULT '',
  browser_hash TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  failed_tries INTEGER NOT NULL DEFAULT 0,
  used_at INTEGER
);
INSERT INTO login_requests_new SELECT id, member_id, email_key, purpose, new_email, token_hash, code_mac,
  browser_hash, created_at, expires_at, failed_tries, used_at FROM login_requests WHERE purpose = 'email_change';
DROP TABLE login_requests;
ALTER TABLE login_requests_new RENAME TO login_requests;
CREATE INDEX login_requests_member ON login_requests(member_id, purpose);
-- everybody logs in again, now with a password
DELETE FROM sessions;
DELETE FROM outbox WHERE kind = 'login';
```

- [ ] **Schritt 1: Tests schreiben**

`migrationTest.php`:
- `migration 002 keeps address changes and drops login links, codes, sessions and login mails`: Temporärer Ordner nur mit einer Kopie von `001.sql`, `new Edg\Db(...)`, `migrate($ordner, fn () => null)`, ein Mitglied, je eine Zeile `login_requests` mit `purpose` `login` und `email_change`, eine Sitzung, Mails der Art `login` und `email_confirm` einfügen. Dann `migrate(__DIR__ . '/../migrations', fn () => null)`. Erwartet: `PRAGMA user_version` = 2; in `login_requests` nur die `email_change`-Zeile mit unveränderten Werten; 0 Sitzungen; in `outbox` nur `email_confirm`; `members` hat `password_hash` und `password_set_at`; ein INSERT mit `purpose = 'invite'` gelingt, mit `'login'` wirft er `PDOException`.
- `setPassword keeps the record version, clearPassword removes hash and time`.
- `endOthers keeps exactly the given session`.
- `clear removes one rate bucket only`.

`seedTest.php`: `same(2, ...)` statt 1.

- [ ] **Schritt 2:** `npm run app:test -- migration` → FAIL (Version 1).
- [ ] **Schritt 3:** Migration, Repo-, Session-, RateLimit- und Export-Ergänzungen umsetzen.
- [ ] **Schritt 4:** Ganzer Lauf grün, auch `every table and column of the schema is either exported or excluded on purpose`.
- [ ] **Schritt 5:** Commit `feat: add password columns and new request purposes`.

### Task 3: Passwort vergessen und Passwort festlegen

**Dateien:** ändern `app/src/Auth.php`, `app/src/Mailer.php`, `app/src/Pages/AuthPages.php`, `app/src/routes.php`, `app/src/DataExport.php`, `app/templates/home.php`, `app/templates/mailbox.php`, `app/tests/accessTest.php`, `app/tests/support.php`; neu `app/templates/password-forgot.php`, `app/templates/password-set.php`, `app/tests/passwordTest.php`.

**Schnittstellen:**
- Verwendet: `Passwords::problem/hash`, `MemberRepo::setPassword`, `RateLimit::clear`, `Session::endAll/create`.
- Liefert:
  - `Auth::RESET_VALID = 3600`, `Auth::INVITE_VALID = 1209600`, `Auth::CHANGE_VALID = 1800` (bisher `VALID`)
  - `Auth::requestReset(string $email, string $ip): ?int` (Mail-ID). Gleiche Grenzen wie bisher `request()`, Zeile auch für unbekannte Adressen (`member_id` NULL), ältere offene `reset`-Zeilen des Mitglieds werden geschlossen.
  - `Auth::setLinkMember(string $token): ?array` (Mitglied zu einem offenen `invite`- oder `reset`-Link, nicht ausgetreten)
  - `Auth::setPasswordWithLink(string $token, string $password, string $device): ?array` → `['session' => string, 'mail' => ?int]`. In einer Transaktion: Link atomar verbrauchen, Hash und Zeit setzen, alle Sitzungen beenden, alle offenen Links schließen, Sperrzähler `pwfail` der Adresse löschen, Protokoll `password_set` (Einzelheit `invite` oder `reset`), Mail `password_changed`, neue Sitzung.
  - `Auth::closeRequests(int $memberId, array $purposes = []): void` (leer = alle)
  - `Mailer::queuePasswordChanged(int $memberId, string $to): ?int`
  - Routen: `GET password-forgot` → `AuthPages::forgotForm`, `POST password-forgot` → `requestReset`, `GET password-set` → `setForm`, `POST password-set` → `setPassword`, alle `public`. Felder: `email`; `t`, `password`, `password_repeat`.
  - `AuthPages::startSession(Context $c, string $token, string $to = '?r=home')`
  - Weiterleitungen: nach `POST password-forgot` immer `?r=password-forgot&gesendet=1` (ungültige Adresse: 422 mit „Bitte geben Sie eine gültige E-Mail-Adresse ein.“); nach erfolgreichem `POST password-set` `?r=home&passwort=1`; Regelverstoß 422, Link bleibt gültig; ungültiger Link 410.
  - `password-set.php` zeigt die Adresse als Text und in einem schreibgeschützten Feld mit `autocomplete="username"`, dazu zwei Felder mit `autocomplete="new-password"`, beide Hinweise am Feld.
  - Testpostfach: macht Links auf `password-set` und `email-confirm` anklickbar.
  - Export: Zweck `invite` „Einladung“, `reset` „Neues Passwort“, `second_factor` „Anmeldecode“; Mailarten `password_reset` „Neues Passwort“, `password_changed` „Hinweis auf neues Passwort“, `invite` „Einladung“, `login_code` „Anmeldecode“; Vorgang `password_set` „Passwort festgelegt“.
  - Test-Helfer: `Browser::requestReset(string $email): Response`, `World::resetToken(string $email): string` (Muster `password-set&t=`), `Browser::setPasswordWith(string $token, string $pw = TEST_PASSWORD, ?string $repeat = null): Response`, Konstante `TEST_PASSWORD = 'Abschlag am Sonntag 9'`.

- [ ] **Schritt 1: Tests schreiben** (`passwordTest.php`)

```php
test('forgot password gives every address the same answer and mails only known members', function () {
    $w = new World();
    $seen = [];
    foreach ([MEMBER, 'niemand@example.org', LEFT] as $email) {
        $b = $w->browser();
        $res = $b->requestReset($email);
        $seen[] = [$res->status, location($res), neutral($b->get('password-forgot', ['gesendet' => '1']))];
    }
    same($seen[0], $seen[1]); same($seen[0], $seen[2]);
    same('?r=password-forgot&gesendet=1', $seen[0][1]);
    same(1, count($w->mailsTo(MEMBER)));
    same(0, count($w->mailsTo('niemand@example.org')) + count($w->mailsTo(LEFT)));
    contains(BASE_URL . '?r=password-set&t=', $w->lastMail(MEMBER)['body']);
});

test('the set link: opening twice uses nothing, rules keep it alive, the POST works once', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $t = $w->resetToken(MEMBER);
    $phone = $w->browser();
    foreach ([1, 2] as $i) { $p = $phone->get('password-set', ['t' => $t]); same(200, $p->status); contains(MEMBER, $p->body); }
    same(422, $phone->setPasswordWith($t, TEST_PASSWORD, 'Abschlag am Sonntag 8')->status);
    same(422, $phone->setPasswordWith($t, 'kurz')->status);
    $res = $phone->setPasswordWith($t);
    same('?r=home&passwort=1', location($res));
    contains('Ihr Passwort ist gespeichert.', $phone->get('home', ['passwort' => '1'])->body);
    yes(password_verify(TEST_PASSWORD, $w->member(MEMBER)['password_hash']));
    $again = $phone->setPasswordWith($t);
    same(410, $again->status);
    contains('Haben Sie Ihr Passwort gerade festgelegt', $again->body);
});
```

Weitere Tests in derselben Datei (Name und Kern der Prüfung):
- `reset links expire after 60 minutes and only the newest one works` (3599 s gültig, 3601 s 410; älterer Link nach neuer Anforderung 410)
- `a new password ends all sessions, closes open links and sends a notice` (vorher angemeldet und Adresswechsel angefordert; danach alte Sitzung 302, Bestätigungslink 410, letzte Mail an MEMBER hat Art `password_changed`)
- `reset requests keep the mail limits` (3 in 15 Minuten, 10 am Tag je Adresse, 20 je IP und Stunde, 200 je Stunde gesamt, Antwort immer gleich; Tests aus dem alten `loginTest.php` übernehmen)
- `a member who left gets no mail and an old link stops working` (Link anfordern, dann `status = 'ausgetreten'`: GET und POST 410)
- `set links and address confirmation links are not interchangeable`
- `the password itself is stored nowhere and sent nowhere` (nach dem Festlegen kommt `TEST_PASSWORD` in keiner Zeile von `outbox`, `audit_log`, `login_requests` vor; der Hash nicht in `outbox`)

In `accessTest.php` die vier Routen als `$public` ergänzen.

- [ ] **Schritt 2:** `npm run app:test -- password` → FAIL (Route fehlt, 404).
- [ ] **Schritt 3:** Umsetzen (die alte Link-Anmeldung bleibt bis Task 4 stehen).
- [ ] **Schritt 4:** Ganzer Lauf grün.
- [ ] **Schritt 5:** Commit `feat: add forgotten password flow`.

### Task 4: Anmeldung mit Passwort, Code für Vorstand und Admin

**Dateien:** ändern `app/src/Auth.php` (alte `request`, `open`, `accountForLink`, `useLink` entfernen), `app/src/Pages/AuthPages.php`, `app/src/routes.php` (`login-link` entfernen), `app/templates/login.php`, `app/templates/login-code.php`; löschen `app/templates/login-link.php`; Tests: `loginTest.php` neu, `support.php`, `accessTest.php`, `mailTest.php`, `membersTest.php`, `profileTest.php`, `exportTest.php` an die neue Anmeldung anpassen.

**Schnittstellen:**
- `Auth::SECOND_FACTOR_ROLES = ['vorstand', 'admin']`, `Auth::CODE_VALID = 600`, `Auth::CODE_TRIES = 5`
- `Auth::login(string $email, string $password, string $browserHash, string $ip, string $device): array` → `['status' => 'ok'|'code'|'wrong'|'blocked', 'session' => ?string, 'mail' => ?int]`. Ablauf in einer Transaktion: Grenzen `pwfail` (Adresse, 10/h) und `pwfailip` (IP, 30/h) prüfen, sonst `blocked`. Mitglied ohne Passwort, ausgetreten oder unbekannt: trotzdem einmal `password_hash` rechnen, Fehlversuch zählen, `wrong`. Falsches Passwort: Fehlversuch zählen, `wrong`. Richtig: veralteten Hash erneuern (`rehashPassword`), dann bei Vorstand und Admin Versandgrenzen `mail15`/`mailday` prüfen (sonst `blocked`), offene `second_factor`-Zeilen schließen, neue Zeile mit Code (HMAC wie bisher) und `browser_hash`, Mail `login_code`, `code`. Sonst offene `invite`/`reset`/`second_factor`-Links schließen, Protokoll `login`, Sitzung, `ok`.
- `Auth::useCode(...)`: wie bisher, aber `purpose = 'second_factor'`; bei Erfolg schließt sie `invite`/`reset`/`second_factor`, nicht `email_change`.
- Seiten: `POST login` (Felder `email`, `password`) → `ok`: `?r=home`; `code`: `?r=login-code`; `wrong`: 422; `blocked`: 429. Das Formular behält die eingegebene Adresse, nie das Passwort. `login.php`: Feld E-Mail mit `autocomplete="username"`, Passwort mit `autocomplete="current-password"`, Link „Passwort vergessen?“, immer der Hinweis „Noch kein Passwort?“, Link zum Testpostfach.
- Test-Helfer: `World::givePassword(string $email, string $pw = TEST_PASSWORD): void` (direkt in die Datenbank, Kosten 4), `Browser::login(string $email, string $pw = TEST_PASSWORD): Response`, `Browser::loginAs(string $email): self` (gibt bei Bedarf ein Passwort, meldet an, erledigt bei Vorstand und Admin den Code aus `World::code()`, löscht danach `rate_events`, damit mehrere Anmeldungen in einem Test nicht an die Versandgrenze stoßen). `requestLogin` und `token` entfallen.

- [ ] **Schritt 1: Tests schreiben** (`loginTest.php` ersetzt die alte Datei)

```php
test('the right password logs in, a wrong one gets the generic answer', function () {
    $w = new World(); $w->givePassword(MEMBER);
    $b = $w->browser();
    $res = $b->login(MEMBER, 'Abschlag am Sonntag 8');
    same(422, $res->status);
    contains('E-Mail-Adresse oder Passwort stimmt nicht.', $res->body);
    lacks('Abschlag am Sonntag 8', $res->body);
    same('?r=home', location($b->login(MEMBER)));
    same(200, $b->get('home')->status);
});

test('board and admin get a code by mail, members do not', function () {
    $w = new World();
    foreach ([BOARD, ADMIN] as $email) {
        $w->givePassword($email);
        $b = $w->browser();
        same('?r=login-code', location($b->login($email)));
        same(302, $b->get('home')->status, 'no session before the code');
        $mail = $w->lastMail($email);
        same('login_code', $mail['kind']);
        lacks('t=', $mail['body']);
        $b->get('login-code');
        same(302, $b->post('login-code', ['code' => $w->code($email)])->status);
        same(200, $b->get('home')->status);
    }
    $w->givePassword(MEMBER);
    same('?r=home', location($w->browser()->login(MEMBER)));
});
```

Weitere Tests (Name und Kern):
- `wrong password, unknown, left and passwordless addresses get the same answer` (Status und `neutral()`-Text nach Ersetzen der Adresse gleich)
- `the address is accepted regardless of case and spaces, the password only as typed` (Passwort `' Grüne Wiese am See '` über den Link setzen; `login(' A.Berger@Example.ORG ', ' Grüne Wiese am See ')` klappt, `'Grüne Wiese am See'` ohne Rand 422)
- `an old hash is renewed at login` (Hash mit Kosten 5 setzen, anmelden, Kosten jetzt 4, `password_set_at` unverändert)
- `ten wrong passwords per address and hour block the address, also unknown ones` (zehnmal falsch aus verschiedenen IPs, dann richtig: 429 mit Sperrtext; gleiche Antwort für `niemand@example.org`; nach 3601 s klappt es)
- `thirty wrong passwords per IP and hour block that IP`
- `a new password lifts the block of the address` (sperren, über den Link neu setzen, anmelden klappt)
- `the code works once, only in this browser, and expires after 10 minutes`
- `five wrong codes lock the code`, `ten wrong codes per address and day and thirty per IP and hour block further tries` (aus den alten Tests übernehmen, Zweck `second_factor`)
- `a member who left cannot log in, even with the right password`
- `a dormant member can log in`
- `logging in closes open set links but keeps a pending address change`
- `the login form helps password managers` (`autocomplete="username"` und `autocomplete="current-password"`)
- unverändert übernehmen: Cookie gehärtet, gehasht, genau 90 Tage; `php -S` ohne Präfix; Abmelden einzeln und überall; Anmelden und Abmelden im Protokoll.

Anpassungen in anderen Tests: alle Stellen mit `requestLogin`, `token()`, `login-link` auf `requestReset`, `resetToken()`, `password-set` umstellen (unter anderem `mailTest` „links come from base_url“ und „the test mailbox ... links work“, `membersTest` „an address change ends sessions and links“ und „member data is escaped everywhere“, `accessTest` „no GET route changes the database“ und „a GET route that tries to write fails“, `exportTest` „the export contains no token, code, hash or working link“, wo zusätzlich `members.password_hash` geprüft wird). `profileTest` „login links and confirmation links are not interchangeable“ entfällt (ersetzt durch den Test aus Task 3). Tabelle in `accessTest.php`: `login-link` raus.

- [ ] **Schritt 2:** `npm run app:test -- login` → FAIL.
- [ ] **Schritt 3:** Umsetzen.
- [ ] **Schritt 4:** Ganzer Lauf grün; `grep -rn "login-link\|requestLogin" app/` findet nichts.
- [ ] **Schritt 5:** Commit `feat: log in with password and a mailed code for board and admin`.

### Task 5: Einladungen

**Dateien:** ändern `app/src/Auth.php`, `app/src/Pages/MemberPages.php`, `app/src/routes.php`, `app/src/DataExport.php` (Vorgang `invite_sent` „Einladung verschickt“), `app/templates/member.php` (Karte „Zugang“), `app/templates/members.php` (Knopf „Einladungen verschicken“ als Link auf `?r=members-invite`, Meldung nach dem Versand), `app/tests/accessTest.php`; neu `app/templates/members-invite.php`, `app/tests/inviteTest.php`.

**Schnittstellen:**
- `Auth::invite(array $member, int $by): ?int`: schließt offene `invite`-Zeilen des Mitglieds, legt eine neue an (14 Tage), Mail `invite`, Protokoll `invite_sent` (Handelnder, Betroffener). Zählt nicht gegen die öffentlichen Versandgrenzen.
- `Auth::inviteCandidates(): array`: Mitglieder mit Status `aktiv` oder `ruhend`, ohne Passwort, ohne gültige Einladung, sortiert nach Nachname, Vorname.
- `Auth::inviteAll(int $by): array` (Mail-IDs)
- `Auth::latestInvite(int $memberId): ?array` (neueste `invite`-Zeile)
- Routen (`members.manage`): `POST member-invite` (mit `?id=`), `GET members-invite`, `POST members-invite`.
- Weiterleitungen: `?r=member&id=N&eingeladen=1`; `?r=members&eingeladen=N`. Bei Passwort oder Austritt 422 mit dem Text aus der Tabelle.
- `MemberPages::show()` gibt `access` mit `state` (`left`, `password`, `invited`, `expired`, `none`) und den Daten an die Vorlage. Knopf „Einladung senden“ bei `none` und `expired`, „Einladung erneut senden“ mit dem Satz „Der bisherige Link wird damit ungültig.“ bei `invited`, kein Knopf bei `password` und `left`.
- `members-invite.php`: Zahl und Namen der Empfänger, Knopf „`N` Einladungen verschicken“; bei null nur der Satz aus der Tabelle.

- [ ] **Schritt 1: Tests schreiben** (`inviteTest.php`)
- `the board invites a member and the link sets the password, valid for 14 days` (Mail `invite` mit Vor- und Nachname; 1 209 599 s gültig, danach 410)
- `a second invitation replaces the first`
- `members with a password or who left get no invitation` (422, Texte aus der Tabelle, keine Mail)
- `invite all reaches active and dormant members without password and without a valid invitation` (je ein Mitglied mit Passwort, mit gültiger Einladung, mit abgelaufener Einladung, ausgetreten vorbereiten; GET zeigt die richtige Zahl und die Namen; POST schickt genau diese Zahl Mails; Weiterleitung `?r=members&eingeladen=N`; Liste zeigt „`N` Einladungen verschickt.“)
- `invite all with nobody left shows no button and sends nothing`
- `changing the address after an invitation kills the old link` (Einladung, Vorstand ändert Adresse, alter Link 410, Zugang zeigt „Noch kein Passwort, nicht eingeladen“)
- `the detail page shows the access state` (alle fünf Zustände mit Datum)
- `invitations are logged and named in words in the export`
- In `accessTest.php` die drei Routen als `$board` ergänzen.

- [ ] **Schritt 2:** `npm run app:test -- invite` → FAIL.
- [ ] **Schritt 3:** Umsetzen.
- [ ] **Schritt 4:** Ganzer Lauf grün.
- [ ] **Schritt 5:** Commit `feat: invite members to set their password`.

### Task 6: Profil und Austritt

**Dateien:** ändern `app/src/Auth.php`, `app/src/Pages/ProfilePages.php`, `app/src/Pages/MemberPages.php` (`save`: bei Wechsel auf `ausgetreten` zusätzlich `clearPassword`), `app/src/routes.php`, `app/src/DataExport.php` (Vorgang `password_change` „Passwort geändert“), `app/templates/profile.php`, `app/tests/accessTest.php`, `app/tests/profileTest.php`, `app/tests/exportTest.php` und `app/tests/mailTest.php` (Adresswechsel mit Passwort).

**Schnittstellen:**
- `Auth::verifyCurrent(array $member, string $password, string $ip): string` → `ok`, `wrong`, `blocked`; zählt Fehlversuche in denselben Grenzen wie die Anmeldung.
- `Auth::changePassword(array $member, string $new): ?int`: Hash setzen, `Session::endOthers` mit `$member['session_id']`, alle offenen Links schließen, Sperrzähler löschen, Protokoll `password_change`, Mail `password_changed`.
- Route `POST profile-password` (`self`), Felder `current_password`, `password`, `password_repeat`; Erfolg `?r=profile&pw=1`; falsches Passwort 422 „Das Passwort stimmt nicht.“; gesperrt 429; Regelverstoß 422.
- `POST profile-email` braucht zusätzlich `current_password`; falsch: 422, keine Mail, keine Zeile in `login_requests`.
- `profile.php`: neue Karte „Passwort ändern“ (drei Felder mit passendem `autocomplete`, Hinweise am Feld), Feld „Ihr Passwort (zur Sicherheit)“ in der Adresskarte.

- [ ] **Schritt 1: Tests schreiben** (in `profileTest.php`)
- `changing the password needs the current one, keeps this session and ends the others`
- `a wrong current password counts as a failed attempt and blocks after ten`
- `the new password must follow the rules`
- `a password change sends a notice and logs no password`
- `asking for a new address needs the current password`
- `leaving the club removes the password` (Vorstand setzt `ausgetreten`, `password_hash` und `password_set_at` sind NULL)
- Helfer `askNewAddress()` schickt `current_password => TEST_PASSWORD` mit; in `accessTest.php` `POST profile-password` als `$self`.

- [ ] **Schritt 2:** `npm run app:test -- profile` → FAIL.
- [ ] **Schritt 3:** Umsetzen.
- [ ] **Schritt 4:** Ganzer Lauf grün mit PHP 8.5 und `PHP=8.0`.
- [ ] **Schritt 5:** Commit `feat: change password in the profile, require it for address changes`.

### Task 7: Im echten Browser prüfen

**Dateien:** `skripte/app-pages.mjs`, `skripte/e2e/anmeldung.test.mjs`.

**Schnittstellen:**
- `TESTPASSWORT = 'Abschlag am Sonntag 9'`
- `passwortSetzen(seite, url, email)`: Anmeldeseite, „Passwort vergessen?“, Adresse senden, Testpostfach, neuester Link für diese Adresse, zweimal das Passwort, Weiterleitung auf `r=home`.
- `anmelden(seite, url, email)`: beim ersten Mal je Lauf über `passwortSetzen`, sonst Anmeldeformular; bei Vorstand und Admin den Code aus dem Testpostfach eintragen.
- `anfordern` entfällt.

- [ ] **Schritt 1:** `ansichten()` erweitern, sodass jede GET-Route und jeder neue Zustand einmal besucht wird: Anmeldung, falsches Passwort, gesperrt (zehn Fehlversuche), Passwort vergessen, „Link angefordert“, Passwort festlegen, Regelverstoß, ungültiger Link, Code-Seite, falscher Code, Startseite nach dem Festlegen, Profil mit Passwortkarte, Passwort geändert, falsches aktuelles Passwort, Mitglied mit jedem Zugangsstand, Sammeleinladung mit Empfängern, nach dem Versand, ohne Empfänger.
- [ ] **Schritt 2:** E2E-Tests umschreiben: `a member sets the password via the forgotten password link and logs in with it`, `opening the set link twice consumes nothing, the second POST shows the friendly 410`, `the board needs the code from the mail`, `an invitation leads straight into the member area`, Cookie-Test, 403-Test, Vorstand filtert und exportiert, Mitglied wechselt die Adresse mit Passwort, ohne Mail kein Testpostfach.
- [ ] **Schritt 3:** `PHP_WASM_DIR=$HOME/.php-wasm npm run app:e2e` → alle Tests bestanden.
- [ ] **Schritt 4:** `PHP_WASM_DIR=$HOME/.php-wasm npm run pruefen:app` → „0 Fundstellen“, keine Meldung „GET-Route … wird nicht geprüft“.
- [ ] **Schritt 5:** Commit `test: cover password login in the browser checks`.

### Task 8: Attrappen und Doku

**Dateien:** `src/pages/vorschau/anmeldung.astro` (E-Mail und Passwort, „Passwort vergessen?“, Ablauf in drei Schritten: Einladung, Passwort festlegen, angemeldet bleiben; Kasten „Warum kein Passwort?“ ersetzen durch „Passwort vergessen?“ mit dem Satz, dass das ohne Vorstand geht), `src/pages/vorschau/index.astro` (Karte „Anmeldung mit Passwort“, Text: „Jedes Mitglied legt sein Passwort selbst fest. Wer es vergisst, setzt es per E-Mail-Link neu, ohne den Vorstand.“), `README.md` (Abschnitt Mitglieder-Prototyp: Anmeldung mit Passwort; Testkonten bekommen ihr Passwort über „Passwort vergessen?“ und das Testpostfach), `CLAUDE.md` (Etappe-Beschreibung, Hinweis auf `TEST_PASSWORD` und `password_cost` nur in Tests), `.planning/PLAN-PHASE2.md` (Abschnitt 7 auf Passwort umschreiben, Etappe 3 nimmt die nächste freie Migrationsnummer), `.planning/2026-11-30-avatar-farbprofile-design.md` (statt `002.sql` die nächste freie Nummer, Turniere ebenso).

- [ ] **Schritt 1:** Änderungen vornehmen.
- [ ] **Schritt 2:** `npm run build`, dann `node skripte/axe-pruefung.mjs` (erwartet 0 Verstöße) und `node skripte/breite-pruefen.mjs` (keine Überbreite ab 320 px).
- [ ] **Schritt 3:** Ganzer PHP-Lauf mit 8.5 und 8.0, `npm run app:e2e`, `npm run pruefen:app`.
- [ ] **Schritt 4:** `grep -rn "ohne Passwort\|Anmeldelink\|Zahlencode" src app skripte README.md CLAUDE.md` findet nur noch Absichtliches (Verlauf, Dev-Passwortschutz).
- [ ] **Schritt 5:** Commit `docs: describe password login`.
- [ ] **Schritt 6:** `jetzt.md` und `Agentic OS Tasks.md` abhaken, `log.md` ergänzen.
