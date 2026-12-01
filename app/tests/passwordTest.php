<?php
test('forgot password gives every address the same answer and mails only known members', function () {
    $w = new World();
    $seen = [];
    foreach ([MEMBER, 'niemand@example.org', LEFT] as $email) {
        $b = $w->browser();
        $res = $b->requestReset($email);
        $seen[] = [$res->status, location($res), neutral($b->get('password-forgot', ['gesendet' => '1']))];
    }
    same($seen[0], $seen[1]);
    same($seen[0], $seen[2]);
    same('?r=password-forgot&gesendet=1', $seen[0][1]);
    contains('Der Link darin gilt 60 Minuten.', $seen[0][2]);
    same(1, count($w->mailsTo(MEMBER)));
    same(0, count($w->mailsTo('niemand@example.org')) + count($w->mailsTo(LEFT)));
    $mail = $w->lastMail(MEMBER);
    same('password_reset', $mail['kind']);
    contains(BASE_URL . '?r=password-set&t=', $mail['body']);
});

test('an invalid address on the forgot page is refused', function () {
    $w = new World();
    $res = $w->browser()->requestReset("a@example.org\r\nBcc: x@example.org");
    same(422, $res->status);
    contains('Bitte geben Sie eine gültige E-Mail-Adresse ein.', $res->body);
    same(0, (int) $w->value('SELECT COUNT(*) FROM login_requests'));
});

test('the set link: opening twice uses nothing, rules keep it alive, the POST works once', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $t = $w->resetToken(MEMBER);
    $phone = $w->browser();
    foreach ([1, 2] as $i) {
        $page = $phone->get('password-set', ['t' => $t]);
        same(200, $page->status);
        contains(MEMBER, $page->body);
        contains('autocomplete="new-password"', $page->body);
        contains('autocomplete="username"', $page->body);
    }
    same(422, $phone->setPasswordWith($t, TEST_PASSWORD, 'Abschlag am Sonntag 8')->status);
    $short = $phone->setPasswordWith($t, 'kurz');
    same(422, $short->status);
    contains('Das Passwort braucht mindestens 12 Zeichen.', $short->body);
    lacks('value="kurz"', $short->body);
    $res = $phone->setPasswordWith($t);
    same('?r=home&passwort=1', location($res));
    contains('Ihr Passwort ist gespeichert. Sie sind angemeldet.', $phone->get('home', ['passwort' => '1'])->body);
    yes(password_verify(TEST_PASSWORD, $w->member(MEMBER)['password_hash']));
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'password_set' AND details = 'reset'"));
    $again = $phone->setPasswordWith($t);
    same(410, $again->status);
    contains('Haben Sie Ihr Passwort gerade festgelegt', $again->body);
});

test('reset links expire after 60 minutes and only the newest one works', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $old = $w->resetToken(MEMBER);
    $w->wait(5);
    $w->browser()->requestReset(MEMBER);
    $t = $w->resetToken(MEMBER);
    same(410, $w->browser()->setPasswordWith($old)->status);
    $w->wait(3599);
    same(200, $w->browser()->get('password-set', ['t' => $t])->status);
    $w->wait(2);
    same(410, $w->browser()->get('password-set', ['t' => $t])->status);
    same(410, $w->browser()->setPasswordWith($t)->status);
    same(null, $w->member(MEMBER)['password_hash']);
});

test('a new password ends all sessions, closes open links and sends a notice', function () {
    $w = new World();
    $old = $w->browser()->loginAs(MEMBER);
    $old->refreshCsrf();
    $old->post('profile-email', ['email' => 'neu@example.org', 'current_password' => TEST_PASSWORD]);
    preg_match('/email-confirm&t=([A-Za-z0-9_-]+)/', $w->lastMail('neu@example.org')['body'], $m);
    $w->wait(1000);
    $w->browser()->requestReset(MEMBER);
    $phone = $w->browser();
    same(302, $phone->setPasswordWith($w->resetToken(MEMBER))->status);
    same(302, $old->get('home')->status, 'old session ended');
    same(200, $phone->get('home')->status, 'new session works');
    $anon = $w->browser(); $anon->get('login');
    same(410, $anon->post('email-confirm', ['t' => $m[1]])->status);
    same('password_changed', $w->lastMail(MEMBER)['kind']);
    same('Ihr Passwort wurde geändert', $w->lastMail(MEMBER)['subject']);
});

test('reset requests keep the mail limits and always give the same answer', function () {
    $w = new World();
    $answers = [];
    for ($i = 0; $i < 4; $i++) {
        $res = $w->browser(['REMOTE_ADDR' => '10.1.0.1'])->requestReset(MEMBER);
        $answers[] = [$res->status, location($res)];
    }
    same(3, count($w->mailsTo(MEMBER)));
    same($answers[0], $answers[3]);
    for ($i = 0; $i < 12; $i++) {
        $w->wait(1000);
        $w->browser(['REMOTE_ADDR' => '10.1.0.1'])->requestReset(MEMBER);
    }
    same(10, count($w->mailsTo(MEMBER)));

    $ip = new World();
    for ($i = 0; $i < 20; $i++) $ip->browser()->requestReset("x$i@example.org");
    $ip->browser()->requestReset(MEMBER);
    same(0, count($ip->mailsTo(MEMBER)));
    $ip->browser(['REMOTE_ADDR' => '10.9.9.9'])->requestReset(MEMBER);
    same(1, count($ip->mailsTo(MEMBER)));

    $all = new World();
    for ($i = 0; $i < 200; $i++) $all->browser(['REMOTE_ADDR' => '10.2.' . intdiv($i, 10) . '.1'])->requestReset("y$i@example.org");
    $all->browser(['REMOTE_ADDR' => '10.9.9.9'])->requestReset(MEMBER);
    same(0, count($all->mailsTo(MEMBER)));
});

test('a member who left gets no mail and an open link stops working', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $t = $w->resetToken(MEMBER);
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE email = ?", [MEMBER]);
    same(410, $w->browser()->get('password-set', ['t' => $t])->status);
    same(410, $w->browser()->setPasswordWith($t)->status);
    same(null, $w->member(MEMBER)['password_hash']);
});

test('set links and address confirmation links are not interchangeable', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->refreshCsrf();
    $b->post('profile-email', ['email' => 'neu@example.org', 'current_password' => TEST_PASSWORD]);
    preg_match('/email-confirm&t=([A-Za-z0-9_-]+)/', $w->lastMail('neu@example.org')['body'], $m);
    same(410, $w->browser()->setPasswordWith($m[1])->status);
    $w->browser()->requestReset(MEMBER2);
    $anon = $w->browser(); $anon->get('login');
    same(410, $anon->post('email-confirm', ['t' => $w->resetToken(MEMBER2)])->status);
    same(MEMBER, $w->member(MEMBER)['email']);
});

test('the password itself is stored nowhere and sent nowhere', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $w->browser()->setPasswordWith($w->resetToken(MEMBER));
    $hash = $w->member(MEMBER)['password_hash'];
    foreach (['outbox', 'audit_log', 'login_requests', 'sessions'] as $table) {
        $flat = serialize($w->rows("SELECT * FROM $table"));
        lacks(TEST_PASSWORD, $flat, $table);
        lacks($hash, $flat, $table);
    }
});

test('review: a stranger on one IP cannot use up the reset mails of a member', function () {
    $w = new World();
    for ($i = 0; $i < 12; $i++) { $w->browser(['REMOTE_ADDR' => '10.66.0.1'])->requestReset(MEMBER); $w->wait(1000); }
    same(10, count($w->mailsTo(MEMBER)), 'one IP gets at most 10 a day');
    $w->browser(['REMOTE_ADDR' => '10.77.0.1'])->requestReset(MEMBER);
    same(11, count($w->mailsTo(MEMBER)), 'the member on another IP still gets a link');
    $flood = new World();
    for ($i = 0; $i < 31; $i++) $flood->browser(['REMOTE_ADDR' => "10.5.$i.9"])->requestReset(MEMBER);
    same(30, count($flood->mailsTo(MEMBER)), 'but never more than 30 a day to one address');
});

test('review: a null byte in a new password is refused, not truncated', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $res = $w->browser()->setPasswordWith($w->resetToken(MEMBER), "x\0Abschlag am Sonntag");
    same(422, $res->status);
    contains('Das Passwort enthält Zeichen, die nicht erlaubt sind.', $res->body);
    same(null, $w->member(MEMBER)['password_hash']);
});
