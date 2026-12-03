<?php
// Written by hand, independent of src/routes.php. A route missing here fails the test.
// login = sent to the login page, no = 403, ok = handler reached
function expectedAccess(): array {
    $public = ['anon' => 'ok', 'mitglied' => 'ok', 'redakteur' => 'ok', 'spielfuehrer' => 'ok', 'vorstand' => 'ok', 'admin' => 'ok'];
    $self = ['anon' => 'login'] + $public;
    $board = ['anon' => 'login', 'mitglied' => 'no', 'redakteur' => 'no', 'spielfuehrer' => 'no', 'vorstand' => 'ok', 'admin' => 'ok'];
    $admin = ['vorstand' => 'no'] + $board;
    $captain = ['spielfuehrer' => 'ok'] + $board;
    // the test sends ?id= of a member; no tournament has that id
    $captain404 = ['anon' => 'login', 'mitglied' => 'no', 'redakteur' => 'no', 'spielfuehrer' => '404', 'vorstand' => '404', 'admin' => '404'];
    // no match has the id of a member, but you need to be logged in
    $self404 = ['anon' => 'login', 'mitglied' => '404', 'redakteur' => '404', 'spielfuehrer' => '404', 'vorstand' => '404', 'admin' => '404'];
    // no post has the id of a member
    $writer404 = ['anon' => 'login', 'mitglied' => 'no', 'redakteur' => '404', 'spielfuehrer' => 'no', 'vorstand' => 'no', 'admin' => '404'];
    return [
        'GET login' => $public, 'POST login' => $public,
        'GET login-code' => $public, 'POST login-code' => $public,
        'GET postfach' => $public,
        'GET password-forgot' => $public, 'POST password-forgot' => $public,
        'GET password-set' => $public, 'POST password-set' => $public,
        'GET email-confirm' => $public, 'POST email-confirm' => $public,
        'GET profile' => $self, 'POST profile-save' => $self, 'POST profile-email' => $self, 'POST profile-password' => $self, 'POST profile-colors' => $self, 'POST profile-avatar' => $self, 'POST profile-avatar-remove' => $self, 'POST profile-photo' => $self,
        // logged in without a photo: nothing to deliver
        'GET avatar' => ['anon' => 'login', 'mitglied' => '404', 'redakteur' => '404', 'spielfuehrer' => '404', 'vorstand' => '404', 'admin' => '404'],
        'POST profile-consent' => $self, 'POST profile-export' => $self,
        'POST member-export' => $admin,
        'GET home' => $self, 'POST logout' => $self, 'POST logout-all' => $self,
        'GET admin' => $captain,
        'GET tournaments' => $captain, 'GET tournament' => $captain404, 'GET tournament-edit' => $captain404,
        'POST tournament-save' => $captain404, 'POST tournament-cancel' => $captain404, 'POST tournament-organizers' => $captain404,
        'GET my-tournaments' => $self, 'POST tournament-join' => $self, 'POST tournament-leave' => $self, 'POST tournament-entry-remove' => $captain404,
        'POST tournament-invite' => $captain404, 'POST tournament-remind' => $captain404,
        'POST tournament-csv' => $captain404,
        'POST tournament-flights' => $captain404,
        'GET posts' => $self,
        'GET media-library' => ['redakteur' => 'ok', 'admin' => 'ok'] + ['anon' => 'login', 'mitglied' => 'no', 'spielfuehrer' => 'no', 'vorstand' => 'no'], 'POST media-delete' => $writer404,
        // no published post and no photo has the id of a member
        // no archive entry has the id of a member
        'GET archive' => $self, 'GET archive-edit' => $writer404, 'POST archive-save' => $writer404, 'GET archive-delete' => $writer404, 'POST archive-delete' => $writer404,
        'GET news' => $public,
        'GET news-post' => array_fill_keys(array_keys($public), '404'), 'GET media' => array_fill_keys(array_keys($public), '404'),
        'GET post-edit' => $writer404, 'POST post-save' => $writer404, 'GET post-preview' => $writer404, 'POST post-review' => $writer404,
        'GET post-delete' => $writer404, 'POST post-delete' => $writer404,
        'GET matchplay' => $public, 'GET matchplay-admin' => $captain, 'POST matchplay-season' => $captain, 'POST matchplay-pairing' => $captain404, 'POST matchplay-decide' => $captain404,
        // no match has the id of a member
        'GET my-matchplay' => $self, 'POST matchplay-report' => $self404, 'POST matchplay-confirm' => $self404,
        'GET message-new' => $board, 'POST message-new' => $board, 'POST message-send' => $board,
        'GET unsubscribe' => $public, 'POST unsubscribe' => $public,
        'GET members-import' => $board, 'POST members-import' => $board, 'POST members-import-apply' => $board,
        'GET members' => $board, 'GET member' => $board,
        'POST member-save' => $board, 'POST member-handicap' => $board,
        'POST member-consent-revoke' => $board, 'POST members-csv' => $board,
        'POST member-invite' => $board, 'GET members-invite' => $board, 'POST members-invite' => $board,
        'POST member-role' => $admin, 'POST member-sessions-end' => $admin,
    ];
}

test('every route is listed in the expectation table and vice versa', function () {
    $actual = array_keys(Edg\routes());
    $expected = array_keys(expectedAccess());
    sort($actual); sort($expected);
    same($expected, $actual);
});

test('every route enforces its right for anonymous and all five roles', function () {
    $accounts = ['anon' => null, 'mitglied' => MEMBER, 'redakteur' => EDITOR, 'spielfuehrer' => CAPTAIN, 'vorstand' => BOARD, 'admin' => ADMIN];
    $wrong = [];
    $w = new World();
    $target = $w->member(MEMBER2)['id'];
    foreach ($accounts as $role => $email) {
        foreach (expectedAccess() as $key => $row) {
            [$method, $route] = explode(' ', $key);
            // fresh session per call, logout routes end it
            $w->app->db->exec('DELETE FROM rate_events');
            $b = $w->browser();
            if ($email) $b->loginAs($email); else $b->get('login');
            $res = $method === 'GET' ? $b->get($route, ['id' => $target]) : $b->post($route, [], ['id' => $target]);
            $got = $res->status === 302 && location($res) === '?r=login' ? 'login' : ($res->status === 403 ? 'no' : ($res->status === 404 ? '404' : 'ok'));
            if ($got !== $row[$role]) $wrong[] = "$role $key: expected {$row[$role]}, got $got ({$res->status})";
        }
    }
    same([], $wrong);
});

test('a route without a right is an error, not an open door', function () {
    $threw = false;
    try { Edg\Permissions::allows(['role' => 'admin'], ''); } catch (LogicException $e) { $threw = true; }
    yes($threw, 'empty right must throw');
    $threw = false;
    try { Edg\Permissions::allows(['role' => 'admin'], 'tippfehler'); } catch (LogicException $e) { $threw = true; }
    yes($threw, 'unknown right must throw');
});

test('unknown route and wrong method are 404', function () {
    $b = (new World())->browser();
    same(404, $b->get('gibtsnicht')->status);
    same(404, $b->get('member-save')->status);
});

test('the role is read again on every request', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    same(200, $b->get('members')->status);
    $w->app->db->exec("UPDATE members SET role = 'mitglied' WHERE email = ?", [BOARD]);
    $w->app->db->exec('DELETE FROM member_roles WHERE member_id = ?', [$w->member(BOARD)['id']]);
    same(403, $b->get('members')->status);
});

test('POST without, with a wrong or with a foreign CSRF token is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same(403, $b->post('logout', [], [], '')->status);
    same(403, $b->post('logout', [], [], 'falsch')->status);
    $other = $w->browser()->loginAs(MEMBER2);
    same(403, $b->post('logout', [], [], $other->csrf)->status);
    same(200, $b->get('home')->status, 'still logged in');
});

test('POST with a foreign or missing Origin is refused', function () {
    foreach (['https://evil.example', null] as $origin) {
        $w = new World();
        $b = $w->browser(['HTTP_ORIGIN' => $origin]);
        $b->get('login');
        same(403, $b->post('login', ['email' => MEMBER])->status);
        same(0, count($w->mailsTo(MEMBER)));
    }
});

test('no GET route changes the database', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    $anon = $w->browser();
    $anon->requestReset(MEMBER);
    $id = $w->member(MEMBER)['id'];
    $before = $w->dump();
    $w->wait(7200);
    foreach (array_keys(expectedAccess()) as $key) {
        [$method, $route] = explode(' ', $key);
        if ($method !== 'GET') continue;
        $b->get($route, ['id' => $id, 't' => $w->resetToken(MEMBER)]);
        $anon->get($route, ['id' => $id, 't' => $w->resetToken(MEMBER)]);
    }
    same($before, $w->dump());
});

test('a GET route that tries to write fails, and POST can write afterwards', function () {
    $w = new World();
    $routes = Edg\routes() + ['GET boese' => ['public', fn ($ctx) => $ctx->app->db->exec('DELETE FROM members')]];
    $b = $w->browser();
    $threw = false;
    try { (new Edg\Router($w->app, $routes))->handle(new Edg\Request('GET', 'boese', [], [], [], ['REMOTE_USER' => 'd'])); }
    catch (PDOException $e) { $threw = true; }
    yes($threw, 'write during GET went through');
    same(30, (int) $w->value('SELECT COUNT(*) FROM members'));
    same(302, $b->requestReset(MEMBER)->status);
});

test('the app is locked without the dev password protection', function () {
    $w = new World();
    foreach (['login', 'postfach', 'home'] as $route) {
        same(403, $w->browser(['REMOTE_USER' => null])->get($route)->status, $route);
    }
    same(403, $w->browser(['REMOTE_USER' => null, 'PHP_AUTH_USER' => 'angreifer'])->get('postfach')->status, 'PHP_AUTH_USER');
    same(403, $w->browser(['REMOTE_USER' => ''])->get('postfach')->status, 'empty');
    same(200, $w->browser(['REMOTE_USER' => null, 'REDIRECT_REMOTE_USER' => 'dev'])->get('postfach')->status);
});

test('php -S counts as protected only over loopback', function () {
    $w = new World();
    $local = ['REMOTE_USER' => null, 'SAPI' => 'cli-server'];
    same(200, $w->browser($local + ['REMOTE_ADDR' => '127.0.0.1'])->get('postfach')->status);
    same(403, $w->browser($local + ['REMOTE_ADDR' => '192.168.1.20'])->get('postfach')->status);
});

test('the app is locked unless environment is exactly prototype', function () {
    foreach (['live', '', 'Prototype'] as $env) {
        $w = new World(['environment' => $env]);
        same(403, $w->browser()->get('login')->status, "env '$env'");
    }
});

test('the app refuses to start with a placeholder or short secret', function () {
    $example = require __DIR__ . '/../config.example.php';
    foreach ([$example['secret'], 'kurz', ''] as $secret) {
        $threw = false;
        try { new World(['secret' => $secret]); } catch (RuntimeException $e) { $threw = true; }
        yes($threw, "secret '$secret' accepted");
    }
});

test('every response carries the security headers', function () {
    $w = new World();
    foreach ([$w->browser()->get('login'), $w->browser()->get('nix'), $w->browser(['REMOTE_USER' => null])->get('login')] as $res) {
        contains("default-src 'none'", $res->headers['Content-Security-Policy']);
        contains("frame-ancestors 'none'", $res->headers['Content-Security-Policy']);
        contains("form-action 'self'", $res->headers['Content-Security-Policy']);
        lacks('script-src', $res->headers['Content-Security-Policy']);
        contains('no-store', $res->headers['Cache-Control']);
        contains('noindex', $res->headers['X-Robots-Tag']);
        same('same-origin', $res->headers['Referrer-Policy']);
        same('nosniff', $res->headers['X-Content-Type-Options']);
    }
});
