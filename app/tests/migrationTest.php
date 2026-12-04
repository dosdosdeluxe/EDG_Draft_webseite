<?php
test('migration 002 keeps address changes and drops login links, codes, sessions and login mails', function () {
    $dir = sys_get_temp_dir() . '/edg-mig-' . bin2hex(random_bytes(4));
    mkdir($dir);
    copy(__DIR__ . '/../migrations/001.sql', "$dir/001.sql");
    $db = new Edg\Db("$dir/t.sqlite");
    $db->migrate($dir, fn () => null);
    $db->exec("INSERT INTO members (id, first_name, last_name, email, joined_on, status, role) VALUES (1, 'A', 'B', 'a@example.org', '2020-01-01', 'aktiv', 'mitglied')");
    $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, code_mac, browser_hash, created_at, expires_at) VALUES (1, 'k', 'login', 'h1', 'c', 'b', 1, 2)");
    $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, new_email, token_hash, code_mac, browser_hash, created_at, expires_at) VALUES (1, 'k2', 'email_change', 'n@example.org', 'h2', '', '', 3, 4)");
    $db->exec("INSERT INTO sessions (member_id, token_hash, created_at, last_seen_at, expires_at, device) VALUES (1, 's', 1, 1, 9, 'x')");
    $db->exec("INSERT INTO outbox (kind, member_id, recipient, subject, body, created_at) VALUES ('login', 1, 'a@example.org', 'S', 'B', 1), ('email_confirm', 1, 'n@example.org', 'S', 'B', 1)");
    $db->migrate(__DIR__ . '/../migrations', fn () => null);
    same(11, (int) $db->value('PRAGMA user_version'));
    // PHP 8.0 returns SQLite integers as strings
    same([['email_change', 'n@example.org', 'h2', 3, 4]], array_map(fn ($r) => [$r['purpose'], $r['new_email'], $r['token_hash'], (int) $r['created_at'], (int) $r['expires_at']],
        $db->all('SELECT purpose, new_email, token_hash, created_at, expires_at FROM login_requests')));
    same(0, (int) $db->value('SELECT COUNT(*) FROM sessions'));
    same(['email_confirm'], array_column($db->all('SELECT kind FROM outbox'), 'kind'));
    $columns = array_column($db->all('PRAGMA table_info(members)'), 'name');
    yes(in_array('password_hash', $columns, true) && in_array('password_set_at', $columns, true), 'password columns');
    $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, created_at, expires_at) VALUES (1, 'k', 'invite', 'h3', 1, 2)");
    $threw = false;
    try { $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, created_at, expires_at) VALUES (1, 'k', 'login', 'h4', 1, 2)"); }
    catch (PDOException $e) { $threw = true; }
    yes($threw, 'purpose login must be refused');
    $db = null;
    foreach (glob("$dir/*") as $f) unlink($f);
    rmdir($dir);
});

test('setPassword keeps the record version, clearPassword removes hash and time', function () {
    $w = new World();
    $id = (int) $w->member(MEMBER)['id'];
    $version = $w->member(MEMBER)['version'];
    $w->app->members->setPassword($id, 'hash', 1234);
    $m = $w->member(MEMBER);
    same(['hash', 1234, $version], [$m['password_hash'], (int) $m['password_set_at'], $m['version']]);
    $w->app->members->rehashPassword($id, 'neu');
    same(['neu', 1234], [$w->member(MEMBER)['password_hash'], (int) $w->member(MEMBER)['password_set_at']]);
    $w->app->members->clearPassword($id);
    same([null, null], [$w->member(MEMBER)['password_hash'], $w->member(MEMBER)['password_set_at']]);
});

test('endOthers keeps exactly the given session', function () {
    $w = new World();
    $id = (int) $w->member(MEMBER)['id'];
    foreach ([1, 2, 3] as $i) $w->app->sessions->create($id, "d$i");
    $w->app->sessions->create((int) $w->member(MEMBER2)['id'], 'other');
    $keep = (int) $w->value('SELECT id FROM sessions WHERE device = ?', ['d2']);
    $w->app->sessions->endOthers($id, $keep);
    same(['d2', 'other'], array_column($w->rows('SELECT device FROM sessions ORDER BY id'), 'device'));
});

test('clear removes one rate bucket only', function () {
    $w = new World();
    $rate = $w->app->rateLimit;
    $a = [[$rate->bucket('x', 'a'), 5, 3600]];
    $b = [[$rate->bucket('x', 'b'), 5, 3600]];
    $rate->record($a); $rate->record($b);
    $rate->clear($a[0][0]);
    same([$b[0][0]], array_column($w->rows('SELECT bucket FROM rate_events'), 'bucket'));
});

test('the avatar table is rebuilt without losing a motif or a photo', function () {
    $dir = sys_get_temp_dir() . '/edg-mig-' . bin2hex(random_bytes(5));
    mkdir($dir);
    $db = new Edg\Db($dir . '/m.sqlite');
    // up to 008 only: copy the first eight migrations
    mkdir("$dir/m");
    foreach (glob(__DIR__ . '/../migrations/00[1-8].sql') as $file) copy($file, "$dir/m/" . basename($file));
    $db->migrate("$dir/m", fn () => null);
    $db->exec("INSERT INTO members (id, first_name, last_name, email, joined_on, status, role) VALUES (1, 'A', 'B', 'a@example.org', '2020-01-01', 'aktiv', 'mitglied'), (2, 'C', 'D', 'c@example.org', '2020-01-01', 'aktiv', 'mitglied')");
    $db->exec("INSERT INTO member_avatars (member_id, motif, image, updated_at) VALUES (1, 'pokal', NULL, 5)");
    $db->exec("INSERT INTO member_avatars (member_id, motif, image, updated_at) VALUES (2, NULL, x'ffd8ffe0', 6)");
    copy(__DIR__ . '/../migrations/009.sql', "$dir/m/009.sql");
    $db->migrate("$dir/m", fn () => null);
    same(9, (int) $db->value('PRAGMA user_version'));
    same(['pokal', null], [$db->value('SELECT motif FROM member_avatars WHERE member_id = 1'), $db->value('SELECT motif FROM member_avatars WHERE member_id = 2')]);
    same(4, strlen((string) $db->value('SELECT image FROM member_avatars WHERE member_id = 2')), 'the photo is still there');
    $db->exec("INSERT INTO members (id, first_name, last_name, email, joined_on, status, role) VALUES (3, 'E', 'F', 'e@example.org', '2020-01-01', 'aktiv', 'mitglied')");
    $db->exec("INSERT INTO member_avatars (member_id, motif, image, updated_at) VALUES (3, 'trikot-orange', NULL, 7)");
    same('trikot-orange', $db->value('SELECT motif FROM member_avatars WHERE member_id = 3'), 'a new motif is accepted');
    $db->exec("INSERT INTO members (id, first_name, last_name, email, joined_on, status, role) VALUES (4, 'G', 'H', 'g@example.org', '2020-01-01', 'aktiv', 'mitglied')");
    $refused = false;
    try { $db->exec("INSERT INTO member_avatars (member_id, motif, image, updated_at) VALUES (4, NULL, NULL, 8)"); } catch (Throwable $e) { $refused = str_contains($e->getMessage(), 'CHECK'); }
    yes($refused, 'one of motif and photo must still be given');
});

test('migration 010 adds the archive to a database with members and photos', function () {
    $dir = sys_get_temp_dir() . '/edg-mig-' . bin2hex(random_bytes(5));
    mkdir($dir);
    mkdir("$dir/m");
    foreach (glob(__DIR__ . '/../migrations/00[1-9].sql') as $file) copy($file, "$dir/m/" . basename($file));
    $db = new Edg\Db($dir . '/m.sqlite');
    $db->migrate("$dir/m", fn () => null);
    $db->exec("INSERT INTO members (id, first_name, last_name, email, joined_on, status, role) VALUES (1, 'A', 'B', 'a@example.org', '2020-01-01', 'aktiv', 'mitglied')");
    $db->exec("INSERT INTO media (id, uploaded_by, file, width, height, bytes, created_at) VALUES (1, 1, 'abc', 10, 10, 100, 1)");
    copy(__DIR__ . '/../migrations/010.sql', "$dir/m/010.sql");
    $db->migrate("$dir/m", fn () => null);
    same(10, (int) $db->value('PRAGMA user_version'));
    same(1, (int) $db->value('SELECT COUNT(*) FROM media'), 'photos stay');
    $db->exec("INSERT INTO archive_entries (chapter, year, title, name, media_id, created_by, created_at, updated_at, form_token) VALUES ('hall_of_fame', 2018, 'T', 'N', 1, 1, 1, 1, 'x')");
    same(1, (int) $db->value('SELECT version FROM archive_entries'));
});
