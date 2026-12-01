<?php
test('without a valid mail mode nothing is stored or sent and there is no mailbox', function () {
    foreach (['off', 'Mailbox', '', 'smtp'] as $mode) {
        $w = new World(['mail' => ['mode' => $mode]]);
        $b = $w->browser();
        same(302, $b->requestReset(MEMBER)->status);
        same(0, (int) $w->value('SELECT COUNT(*) FROM outbox'), "mode '$mode'");
        same([], $w->sent);
        same(404, $b->get('postfach')->status);
    }
    $w = new World();
    unset($w->config['mail']['mode']);
    $w->boot();
    same(404, $w->browser()->get('postfach')->status, 'missing mode');
});

test('mailbox mode never calls the real transport', function () {
    $w = new World(['mail' => ['real_only_to' => 'ich@real.test']]);
    $w->browser()->requestReset(MEMBER);
    same([], $w->sent);
});

test('real mode sends only to the one configured address', function () {
    $w = new World(['mail' => ['mode' => 'real', 'real_only_to' => 'ich@real.test'], 'bootstrap_admin_email' => 'ich@real.test']);
    $w->browser()->requestReset(MEMBER);
    same([], $w->sent, 'other recipients stay in the mailbox');
    $w->browser()->requestReset('ich@real.test');
    same(1, count($w->sent));
    same('ich@real.test', $w->sent[0]['to']);
    contains('From: prototyp@example.org', $w->sent[0]['headers']);
    contains('Content-Type: text/plain; charset=UTF-8', $w->sent[0]['headers']);
    $page = $w->browser()->get('postfach')->body;
    contains(MEMBER, $page);
    lacks('ich@real.test', $page, 'really sent mail stays out of the mailbox');
    $row = $w->lastMail('ich@real.test');
    same('', $row['body'], 'login link is not kept');
    same('real', $row['channel']);
});

test('mail is only delivered after the response', function () {
    $w = new World(['mail' => ['mode' => 'real', 'real_only_to' => 'ich@real.test'], 'bootstrap_admin_email' => 'ich@real.test']);
    $b = $w->browser(); $b->get('password-forgot');
    $res = (new Edg\Router($w->app))->handle(new Edg\Request('POST', 'password-forgot', [], ['email' => 'ich@real.test', 'csrf' => $b->csrf], $b->cookies, ['REMOTE_USER' => 'd', 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_ORIGIN' => 'http://127.0.0.1:8081']));
    same([], $w->sent);
    foreach ($res->after as $task) $task();
    same(1, count($w->sent));
});

test('the real send refuses other recipients and header injection', function () {
    $mailbox = new World(['mail' => ['real_only_to' => 'ich@real.test']]);
    same(false, $mailbox->app->mailer->sendReal('ich@real.test', 'S', 'B'), 'never outside mode real');
    $w = new World(['mail' => ['mode' => 'real', 'real_only_to' => 'ich@real.test']]);
    same(false, $w->app->mailer->sendReal('wer@anders.test', 'S', 'B'));
    same(false, $w->app->mailer->sendReal("ich@real.test\r\nBcc: x@y.test", 'S', 'B'));
    same(false, $w->app->mailer->sendReal('ich@real.test', "S\r\nBcc: x@y.test", 'B'));
    same([], $w->sent);
    same(true, $w->app->mailer->sendReal('ich@real.test', 'Anmeldung für Müller', 'B'));
    contains('=?UTF-8?B?', $w->sent[0]['subject']);
});

test('links come from base_url, never from the Host header', function () {
    $w = new World();
    $w->browser(['HTTP_HOST' => 'evil.example'])->requestReset(MEMBER);
    $body = $w->lastMail(MEMBER)['body'];
    contains(BASE_URL . '?r=password-set&t=', $body);
    lacks('evil.example', $body);
});

test('the test mailbox needs no app login, links work and mails vanish after 7 days', function () {
    $w = new World();
    $w->browser()->requestReset(MEMBER);
    $page = $w->browser()->get('postfach');
    same(200, $page->status);
    contains(MEMBER, $page->body);
    contains('href="' . BASE_URL . '?r=password-set&amp;t=', $page->body);
    $w->wait(7 * 86400 + 1);
    lacks(MEMBER, $w->browser()->get('postfach')->body, 'hidden after 7 days');
    $w->browser()->requestReset(MEMBER2);
    same(0, count($w->mailsTo(MEMBER)), 'deleted on the next write');
});

test('the mailbox also links the address confirmation', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->post('profile-email', ['email' => 'neu@example.org', 'current_password' => TEST_PASSWORD]);
    contains('href="' . BASE_URL . '?r=email-confirm&amp;t=', $w->browser()->get('postfach')->body);
});
