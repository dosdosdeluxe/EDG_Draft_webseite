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
    same(5, (int) $db->value('PRAGMA user_version'));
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
