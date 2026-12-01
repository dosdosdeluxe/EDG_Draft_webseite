<?php
const WRONG_PASSWORD = 'Abschlag am Sonntag 8';
function wrongCode(string $right): string { return $right === '000000' ? '111111' : '000000'; }

test('the right password logs in, a wrong one gets the generic answer', function () {
    $w = new World(); $w->givePassword(MEMBER);
    $b = $w->browser();
    $res = $b->login(MEMBER, WRONG_PASSWORD);
    same(422, $res->status);
    contains('E-Mail-Adresse oder Passwort stimmt nicht.', $res->body);
    contains('value="' . MEMBER . '"', $res->body);
    lacks(WRONG_PASSWORD, $res->body);
    same(302, $b->get('home')->status);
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
        same('Ihr Anmeldecode für die Eagle Golfers', $mail['subject']);
        lacks('t=', $mail['body']);
        contains('Der Code gilt 10 Minuten.', $mail['body']);
        $page = $b->get('login-code');
        contains('Deshalb haben wir Ihnen zusätzlich einen Code geschickt.', $page->body);
        same(302, $b->post('login-code', ['code' => $w->code($email)])->status);
        same(200, $b->get('home')->status);
    }
    $w->givePassword(MEMBER);
    same('?r=home', location($w->browser()->login(MEMBER)));
    same(0, count($w->mailsTo(MEMBER)));
});

test('wrong password, unknown, left and passwordless addresses get the same answer', function () {
    $w = new World(); $w->givePassword(MEMBER); $w->givePassword(LEFT);
    $seen = [];
    foreach ([[MEMBER, WRONG_PASSWORD], ['niemand@example.org', TEST_PASSWORD], [LEFT, TEST_PASSWORD], [MEMBER2, TEST_PASSWORD]] as [$email, $pw]) {
        $res = $w->browser()->login($email, $pw);
        $seen[] = [$res->status, location($res), str_replace($email, 'X', neutral($res))];
    }
    same($seen[0], $seen[1]); same($seen[0], $seen[2]); same($seen[0], $seen[3]);
    same(0, (int) $w->value('SELECT COUNT(*) FROM sessions'));
});

test('the address is accepted regardless of case and spaces, the password only as typed', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    same(302, $w->browser()->setPasswordWith($w->resetToken(MEMBER), ' Grüne Wiese am See ')->status);
    same(422, $w->browser()->login(MEMBER, 'Grüne Wiese am See')->status);
    same('?r=home', location($w->browser()->login(' A.Berger@Example.ORG ', ' Grüne Wiese am See ')));
});

test('an old hash is renewed at login and the time of setting stays', function () {
    $w = new World();
    $w->app->db->exec('UPDATE members SET password_hash = ?, password_set_at = 1000 WHERE email = ?',
        [password_hash(TEST_PASSWORD, PASSWORD_DEFAULT, ['cost' => 5]), MEMBER]);
    same('?r=home', location($w->browser()->login(MEMBER)));
    same(4, password_get_info($w->member(MEMBER)['password_hash'])['options']['cost']);
    same(1000, (int) $w->member(MEMBER)['password_set_at']);
});

test('ten wrong passwords per address and hour block the address, also unknown ones', function () {
    $w = new World(); $w->givePassword(MEMBER);
    foreach ([MEMBER, 'niemand@example.org'] as $email) {
        for ($i = 0; $i < 10; $i++) same(422, $w->browser(['REMOTE_ADDR' => "10.3.$i.1"])->login($email, WRONG_PASSWORD)->status);
    }
    $blocked = $w->browser(['REMOTE_ADDR' => '10.4.0.1'])->login(MEMBER);
    same(429, $blocked->status);
    contains('Zu viele Versuche.', $blocked->body);
    $unknown = $w->browser(['REMOTE_ADDR' => '10.4.0.2'])->login('niemand@example.org');
    same([429, str_replace(MEMBER, 'X', neutral($blocked))], [$unknown->status, str_replace('niemand@example.org', 'X', neutral($unknown))]);
    $w->wait(3601);
    same('?r=home', location($w->browser(['REMOTE_ADDR' => '10.4.0.3'])->login(MEMBER)));
});

test('thirty wrong passwords per IP and hour block that IP', function () {
    $w = new World(); $w->givePassword(MEMBER);
    for ($i = 0; $i < 30; $i++) $w->browser()->login("x$i@example.org", WRONG_PASSWORD);
    same(429, $w->browser()->login(MEMBER)->status);
    same('?r=home', location($w->browser(['REMOTE_ADDR' => '10.9.9.9'])->login(MEMBER)));
});

test('a new password lifts the block of the address', function () {
    $w = new World(); $w->givePassword(MEMBER);
    for ($i = 0; $i < 10; $i++) $w->browser(['REMOTE_ADDR' => "10.5.$i.1"])->login(MEMBER, WRONG_PASSWORD);
    same(429, $w->browser(['REMOTE_ADDR' => '10.6.0.1'])->login(MEMBER)->status);
    $w->browser()->requestReset(MEMBER);
    $w->browser()->setPasswordWith($w->resetToken(MEMBER), 'Neuer Abschlag am Montag');
    same('?r=home', location($w->browser(['REMOTE_ADDR' => '10.6.0.2'])->login(MEMBER, 'Neuer Abschlag am Montag')));
});

test('the code works once, only in this browser, and expires after 10 minutes', function () {
    $w = new World(); $w->givePassword(BOARD);
    $b = $w->browser();
    $b->login(BOARD);
    $code = $w->code(BOARD);
    $other = $w->browser(); $other->get('login-code');
    same(422, $other->post('login-code', ['code' => $code])->status);
    $b->get('login-code');
    same(302, $b->post('login-code', ['code' => $code])->status);
    yes($w->value("SELECT used_at FROM login_requests WHERE purpose = 'second_factor'") !== null, 'code used');
    $w->wait(1000);
    $late = $w->browser();
    $late->login(BOARD);
    $w->wait(601);
    $late->get('login-code');
    $res = $late->post('login-code', ['code' => $w->code(BOARD)]);
    same(422, $res->status);
    contains('Der Code passt nicht oder gilt nicht mehr.', $res->body);
});

test('five wrong codes lock the code', function () {
    $w = new World(); $w->givePassword(BOARD);
    $b = $w->browser();
    $b->login(BOARD);
    $b->get('login-code');
    for ($i = 0; $i < 5; $i++) same(422, $b->post('login-code', ['code' => wrongCode($w->code(BOARD))])->status);
    same(422, $b->post('login-code', ['code' => $w->code(BOARD)])->status);
    same(5, (int) $w->value("SELECT failed_tries FROM login_requests WHERE purpose = 'second_factor'"));
});

test('ten wrong codes per address and day block further tries', function () {
    $w = new World(); $w->givePassword(BOARD);
    foreach ([0, 1] as $round) {
        $b = $w->browser(['REMOTE_ADDR' => "10.0.1.$round"]);
        $b->login(BOARD);
        $b->get('login-code');
        for ($i = 0; $i < 5; $i++) $b->post('login-code', ['code' => wrongCode($w->code(BOARD))]);
        $w->wait(1000);
    }
    $b = $w->browser(['REMOTE_ADDR' => '10.0.2.9']);
    $b->login(BOARD);
    $b->get('login-code');
    same(422, $b->post('login-code', ['code' => $w->code(BOARD)])->status);
});

test('thirty wrong codes per IP and hour block further tries', function () {
    $w = new World();
    foreach ([BOARD, BOARD2, ADMIN, ADMIN2] as $email) $w->givePassword($email);
    foreach ([BOARD, BOARD2, ADMIN] as $email) {
        foreach ([0, 1] as $round) {
            $b = $w->browser();
            $b->login($email);
            $b->get('login-code');
            for ($i = 0; $i < 5; $i++) $b->post('login-code', ['code' => wrongCode($w->code($email))]);
        }
    }
    $b = $w->browser();
    $b->login(ADMIN2);
    $b->get('login-code');
    same(422, $b->post('login-code', ['code' => $w->code(ADMIN2)])->status);
});

test('a member who left cannot log in, even with the right password', function () {
    $w = new World(); $w->givePassword(MEMBER);
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE email = ?", [MEMBER]);
    same(422, $w->browser()->login(MEMBER)->status);
});

test('a dormant member can log in', function () {
    (new World())->browser()->loginAs(DORMANT);
});

test('logging in closes open set links but keeps a pending address change', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->refreshCsrf();
    $b->post('profile-email', ['email' => 'neu@example.org', 'current_password' => TEST_PASSWORD]);
    preg_match('/email-confirm&t=([A-Za-z0-9_-]+)/', $w->lastMail('neu@example.org')['body'], $m);
    $w->wait(1000);
    $w->browser()->requestReset(MEMBER);
    $reset = $w->resetToken(MEMBER);
    same('?r=home', location($w->browser()->login(MEMBER)));
    same(410, $w->browser()->setPasswordWith($reset)->status);
    $anon = $w->browser(); $anon->get('login');
    same('?r=login&geaendert=1', location($anon->post('email-confirm', ['t' => $m[1]])));
});

test('the login form helps password managers and points to the forgotten password', function () {
    $page = (new World())->browser()->get('login')->body;
    contains('autocomplete="username"', $page);
    contains('autocomplete="current-password"', $page);
    contains('href="?r=password-forgot"', $page);
    contains('Noch kein Passwort? Über „Passwort vergessen?“ legen Sie eins fest.', $page);
});

test('session cookie is hardened, stored hashed and lasts exactly 90 days', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same(true, isset($b->cookies['__Secure-edg_session']));
    $meta = $b->cookieMeta['__Secure-edg_session'];
    same(true, $meta['secure']); same(true, $meta['httponly']);
    same('Lax', $meta['samesite']); same('/mitglieder/', $meta['path']);
    same(hash('sha256', $b->cookies['__Secure-edg_session']), $w->value('SELECT token_hash FROM sessions'));
    $w->wait(90 * 86400 - 60);
    same(200, $b->get('home')->status);
    $w->wait(120);
    same(302, $b->get('home')->status);
});

test('under php -S the cookie has no prefix and no Secure flag', function () {
    $w = new World();
    $b = $w->browser(['REMOTE_USER' => null, 'SAPI' => 'cli-server', 'REMOTE_ADDR' => '127.0.0.1'])->loginAs(MEMBER);
    yes(isset($b->cookies['edg_session']));
    same(false, $b->cookieMeta['edg_session']['secure']);
});

test('logout ends this session only, logout-all ends all', function () {
    $w = new World();
    $a = $w->browser()->loginAs(MEMBER);
    $w->wait(1000);
    $b = $w->browser()->loginAs(MEMBER);
    $stolen = $a->cookies;
    same('?r=login&abgemeldet=1', location($a->post('logout')));
    $a->cookies = $stolen;
    same(302, $a->get('home')->status, 'old cookie is dead');
    same(200, $b->get('home')->status);
    $w->wait(1000);
    $c = $w->browser()->loginAs(MEMBER);
    $c->post('logout-all');
    same(302, $b->get('home')->status);
    same(302, $c->get('home')->status);
});

test('login and logout are written to the audit log', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->post('logout');
    same(['login', 'logout'], array_column($w->rows('SELECT action FROM audit_log ORDER BY id'), 'action'));
});

test('review: a password with a null byte gets the same answer for every address and counts as a failed try', function () {
    $w = new World(); $w->givePassword(MEMBER);
    $seen = [];
    foreach ([MEMBER, 'niemand@example.org', MEMBER2, LEFT] as $email) {
        $res = $w->browser()->login($email, "abc\0defghijklm");
        $seen[] = [$res->status, str_replace($email, 'X', neutral($res))];
    }
    same($seen[0], $seen[1]); same($seen[0], $seen[2]); same($seen[0], $seen[3]);
    same(422, $seen[0][0]);
    same(4, (int) $w->value("SELECT COUNT(*) FROM rate_events WHERE bucket LIKE 'pwfail:%'"));
});

test('review: requests for a new password do not block the code of board and admin', function () {
    $w = new World(); $w->givePassword(BOARD);
    for ($i = 0; $i < 10; $i++) { $w->browser(['REMOTE_ADDR' => "10.8.$i.1"])->requestReset(BOARD); $w->wait(1000); }
    same('?r=login-code', location($w->browser()->login(BOARD)));
});
