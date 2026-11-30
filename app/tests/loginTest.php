<?php
test('known, unknown and left addresses get the same answer', function () {
    $w = new World();
    $seen = [];
    foreach ([MEMBER, 'niemand@example.org', LEFT] as $email) {
        $b = $w->browser();
        $res = $b->requestLogin($email);
        $page = $b->get('login-code');
        $seen[] = [$res->status, location($res), neutral($page), array_keys($b->cookies)];
    }
    same($seen[0], $seen[1]);
    same($seen[0], $seen[2]);
    same(3, (int) $w->value('SELECT COUNT(*) FROM login_requests'));
    same(1, count($w->mailsTo(MEMBER)));
    same(0, count($w->mailsTo('niemand@example.org')));
    same(0, count($w->mailsTo(LEFT)));
});

test('the address is accepted regardless of case and spaces', function () {
    $w = new World();
    $w->browser()->requestLogin('  A.Berger@Example.ORG ');
    same(1, count($w->mailsTo(MEMBER)));
});

test('an invalid address gets an error message and no request row', function () {
    $w = new World();
    $res = $w->browser()->requestLogin("a@example.org\r\nBcc: x@example.org");
    same(422, $res->status);
    same(0, (int) $w->value('SELECT COUNT(*) FROM login_requests'));
});

test('token is stored only hashed and the code only as HMAC', function () {
    $w = new World();
    $w->browser()->requestLogin(MEMBER);
    $row = $w->row('SELECT * FROM login_requests');
    same(hash('sha256', $w->token(MEMBER)), $row['token_hash']);
    $flat = implode('|', array_map('strval', $row));
    lacks($w->token(MEMBER), $flat);
    lacks($w->code(MEMBER), $row['code_mac']);
    same(1800, (int) $row['expires_at'] - (int) $row['created_at']);
});

test('opening the link twice uses nothing, the POST works once', function () {
    $w = new World();
    $w->browser()->requestLogin(MEMBER);
    $t = $w->token(MEMBER);
    $mail = $w->browser();   // another browser, like a mail scanner or a phone
    foreach ([1, 2] as $i) {
        $page = $mail->get('login-link', ['t' => $t]);
        same(200, $page->status);
        contains(MEMBER, $page->body, 'shows the account');
        contains('Jetzt anmelden', $page->body);
    }
    same(0, (int) $w->value('SELECT COUNT(*) FROM sessions'));
    $res = $mail->post('login-link', ['t' => $t]);
    same(302, $res->status);
    same('?r=home', location($res));
    same(200, $mail->get('home')->status);
    $again = $w->browser();
    $again->get('login-link', ['t' => $t]);
    $again->get('login');
    same(410, $again->post('login-link', ['t' => $t])->status);
    same(1, (int) $w->value('SELECT COUNT(*) FROM sessions'));
});

test('link and code expire after 30 minutes', function () {
    $w = new World();
    $b = $w->browser();
    $b->requestLogin(MEMBER);
    $b->get('login-code');
    $w->wait(1801);
    same(422, $b->post('login-code', ['code' => $w->code(MEMBER)])->status);
    same(410, $b->get('login-link', ['t' => $w->token(MEMBER)])->status);
    $b->get('login');
    same(410, $b->post('login-link', ['t' => $w->token(MEMBER)])->status);
    same(0, (int) $w->value('SELECT COUNT(*) FROM sessions'));
});

test('the code logs in the browser that asked for it', function () {
    $w = new World();
    $b = $w->browser();
    $b->requestLogin(MEMBER);
    $b->get('login-code');
    $res = $b->post('login-code', ['code' => ' ' . substr($w->code(MEMBER), 0, 3) . ' ' . substr($w->code(MEMBER), 3)]);
    same(302, $res->status);
    same(200, $b->get('home')->status);
});

test('the code is useless in another browser', function () {
    $w = new World();
    $w->browser()->requestLogin(MEMBER);
    $other = $w->browser();
    $other->get('login-code');
    same(422, $other->post('login-code', ['code' => $w->code(MEMBER)])->status);
});

test('only the newest request of a browser accepts its code', function () {
    $w = new World();
    $b = $w->browser();
    $b->requestLogin(MEMBER);
    $old = $w->code(MEMBER);
    $w->wait(5);
    $b->requestLogin(MEMBER);
    $b->get('login-code');
    if ($old !== $w->code(MEMBER)) same(422, $b->post('login-code', ['code' => $old])->status);
    same(302, $b->post('login-code', ['code' => $w->code(MEMBER)])->status);
});

function wrongCode(string $right): string { return $right === '000000' ? '111111' : '000000'; }

test('five wrong codes lock the request', function () {
    $w = new World();
    $b = $w->browser();
    $b->requestLogin(MEMBER);
    $b->get('login-code');
    for ($i = 0; $i < 5; $i++) same(422, $b->post('login-code', ['code' => wrongCode($w->code(MEMBER))])->status);
    same(422, $b->post('login-code', ['code' => $w->code(MEMBER)])->status);
    same(5, (int) $w->value('SELECT failed_tries FROM login_requests'));
});

test('ten wrong codes per address and day block further tries', function () {
    $w = new World();
    foreach ([0, 1] as $round) {
        $b = $w->browser(['REMOTE_ADDR' => "10.0.1.$round"]);
        $b->requestLogin(MEMBER);
        $b->get('login-code');
        for ($i = 0; $i < 5; $i++) $b->post('login-code', ['code' => wrongCode($w->code(MEMBER))]);
        $w->wait(1000);
    }
    $b = $w->browser(['REMOTE_ADDR' => '10.0.2.9']);
    $b->requestLogin(MEMBER);
    $b->get('login-code');
    same(422, $b->post('login-code', ['code' => $w->code(MEMBER)])->status);
});

test('thirty wrong codes per IP and hour block further tries', function () {
    $w = new World();
    $people = [MEMBER, MEMBER2, BOARD, BOARD2, CAPTAIN, EDITOR];
    foreach ($people as $email) {
        $b = $w->browser();
        $b->requestLogin($email);
        $b->get('login-code');
        for ($i = 0; $i < 5; $i++) $b->post('login-code', ['code' => wrongCode($w->code($email))]);
    }
    $b = $w->browser();
    $b->requestLogin(ADMIN);
    $b->get('login-code');
    same(422, $b->post('login-code', ['code' => $w->code(ADMIN)])->status);
});

test('at most 3 mails per address in 15 minutes and 10 per day, answer unchanged', function () {
    $w = new World();
    $answers = [];
    for ($i = 0; $i < 4; $i++) {
        $res = $w->browser(['REMOTE_ADDR' => "10.1.0.$i"])->requestLogin(MEMBER);
        $answers[] = [$res->status, location($res)];
    }
    same(3, count($w->mailsTo(MEMBER)));
    same($answers[0], $answers[3]);
    for ($i = 0; $i < 12; $i++) {
        $w->wait(1000);
        $w->browser(['REMOTE_ADDR' => "10.1.1.$i"])->requestLogin(MEMBER);
    }
    same(10, count($w->mailsTo(MEMBER)));
    $w->wait(86400);
    $w->browser()->requestLogin(MEMBER);
    same(11, count($w->mailsTo(MEMBER)));
});

test('at most 20 requests per IP and hour', function () {
    $w = new World();
    for ($i = 0; $i < 20; $i++) $w->browser()->requestLogin("x$i@example.org");
    $w->browser()->requestLogin(MEMBER);
    same(0, count($w->mailsTo(MEMBER)));
    $w->browser(['REMOTE_ADDR' => '10.9.9.9'])->requestLogin(MEMBER);
    same(1, count($w->mailsTo(MEMBER)));
});

test('at most 200 requests per hour in total', function () {
    $w = new World();
    for ($i = 0; $i < 200; $i++) $w->browser(['REMOTE_ADDR' => "10.2." . intdiv($i, 10) . ".1"])->requestLogin("y$i@example.org");
    $w->browser(['REMOTE_ADDR' => '10.9.9.9'])->requestLogin(MEMBER);
    same(0, count($w->mailsTo(MEMBER)));
});

test('rate limit keys contain no address and no IP in clear text', function () {
    $w = new World();
    $w->browser()->requestLogin(MEMBER);
    foreach ($w->rows('SELECT bucket FROM rate_events') as $r) {
        lacks('berger', $r['bucket']);
        lacks('10.0.0.1', $r['bucket']);
    }
});

test('logging in closes the other open requests of the account', function () {
    $w = new World();
    $first = $w->browser();
    $first->requestLogin(MEMBER);
    $oldToken = $w->token(MEMBER);
    $w->wait(5);
    $w->browser()->loginAs(MEMBER);
    $b = $w->browser();
    $b->get('login');
    same(410, $b->post('login-link', ['t' => $oldToken])->status);
});

test('a member who left after asking cannot use the link', function () {
    $w = new World();
    $b = $w->browser();
    $b->requestLogin(MEMBER);
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE email = ?", [MEMBER]);
    $b->get('login');
    same(410, $b->post('login-link', ['t' => $w->token(MEMBER)])->status);
});

test('a dormant member can log in', function () {
    (new World())->browser()->loginAs(DORMANT);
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
