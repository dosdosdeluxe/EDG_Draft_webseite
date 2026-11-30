<?php
function saveProfile(World $w, Browser $b, string $email, array $changes, array $query = []) {
    $m = $w->member($email);
    $fields = array_replace(['first_name' => $m['first_name'], 'last_name' => $m['last_name'], 'phone' => (string) $m['phone'], 'version' => (string) $m['version']], $changes);
    $b->refreshCsrf();
    return $b->post('profile-save', $fields, $query);
}
function askNewAddress(World $w, Browser $b, string $new) {
    $b->refreshCsrf();
    return $b->post('profile-email', ['email' => $new]);
}
function confirmToken(World $w, string $to): string {
    if (!preg_match('/email-confirm&t=([A-Za-z0-9_-]+)/', $w->lastMail($to)['body'], $m)) throw new Failure('no confirm link');
    return $m[1];
}
function confirmAddress(World $w, string $token) {
    $anon = $w->browser();
    $anon->get('login');
    return $anon->post('email-confirm', ['t' => $token]);
}

// ── own data only ───────────────────────────────────────────────
test('the profile shows only the own data', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $page = $b->get('profile', ['id' => $w->member(MEMBER2)['id']])->body;
    contains(MEMBER, $page);
    lacks(MEMBER2, $page);
    contains('18,2', $page);
});

test('foreign member ids in profile requests are ignored', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $other = $w->member(MEMBER2);
    $before = [$other, $w->rows('SELECT * FROM consent_events WHERE member_id = ?', [$other['id']])];
    saveProfile($w, $b, MEMBER, ['phone' => '111', 'id' => $other['id'], 'member_id' => $other['id']], ['id' => $other['id']]);
    $b->refreshCsrf();
    $b->post('profile-consent', ['kind' => 'rundmail', 'action' => 'widerrufen', 'member_id' => $other['id']], ['id' => $other['id']]);
    $export = $b->post('profile-export', ['member_id' => $other['id']], ['id' => $other['id']]);
    same($before, [$w->member(MEMBER2), $w->rows('SELECT * FROM consent_events WHERE member_id = ?', [$other['id']])]);
    same('111', $w->member(MEMBER)['phone']);
    lacks(MEMBER2, $export->body);
});

test('a member can change name and phone but nothing else', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $res = saveProfile($w, $b, MEMBER, ['first_name' => 'Andreas', 'phone' => '', 'email' => 'x@example.org', 'status' => 'ruhend', 'role' => 'admin', 'joined_on' => '1990-01-01']);
    same(302, $res->status);
    $m = $w->member(MEMBER);
    same(['Andreas', null, 'aktiv', 'mitglied', '2014-04-01'], [$m['first_name'], $m['phone'], $m['status'], $m['role'], $m['joined_on']]);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'profile_change'"));
});

test('invalid or stale profile input is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    foreach ([['first_name' => ''], ['last_name' => "A\r\nB"], ['phone' => str_repeat('1', 41)]] as $bad) {
        same(422, saveProfile($w, $b, MEMBER, $bad)->status, key($bad));
    }
    same(302, saveProfile($w, $b, MEMBER, ['phone' => '1'])->status);
    same(409, saveProfile($w, $b, MEMBER, ['phone' => '2', 'version' => '1'])->status);
});

// ── address change ──────────────────────────────────────────────
test('asking for a new address changes nothing until it is confirmed there', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $res = askNewAddress($w, $b, ' Neu@Example.org ');
    same(302, $res->status);
    same(MEMBER, $w->member(MEMBER)['email']);
    $body = $w->lastMail('neu@example.org')['body'];
    contains(BASE_URL . '?r=email-confirm&t=', $body);
    lacks('login-link', $body);
    same(1, count($w->mailsTo(MEMBER)), 'only the login mail so far');
});

test('opening the confirmation link twice changes nothing, the POST works once', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $id = $w->member(MEMBER)['id'];
    askNewAddress($w, $b, 'neu@example.org');
    $t = confirmToken($w, 'neu@example.org');
    $anon = $w->browser();
    foreach ([1, 2] as $i) {
        $page = $anon->get('email-confirm', ['t' => $t]);
        same(200, $page->status);
        contains('neu@example.org', $page->body);
        lacks(MEMBER, $page->body, 'whoever holds the new address learns nothing else');
        lacks('Berger', $page->body);
    }
    same(MEMBER, $w->value('SELECT email FROM members WHERE id = ?', [$id]));
    $res = $anon->post('email-confirm', ['t' => $t]);
    same('?r=login&geaendert=1', location($res));
    same('neu@example.org', $w->value('SELECT email FROM members WHERE id = ?', [$id]));
    same(410, confirmAddress($w, $t)->status);
});

test('a confirmed change ends sessions, informs the old address and is logged', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $second = $w->browser(); $w->wait(1000); $second->loginAs(MEMBER);
    askNewAddress($w, $b, 'neu@example.org');
    confirmAddress($w, confirmToken($w, 'neu@example.org'));
    same(302, $b->get('home')->status);
    same(302, $second->get('home')->status);
    contains('geändert', $w->lastMail(MEMBER)['body']);
    lacks('neu@example.org', $w->lastMail(MEMBER)['body']);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'email_change'"));
    $w->wait(1000);
    $w->browser()->loginAs('neu@example.org');
});

test('confirming while logged in removes the session cookie', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    askNewAddress($w, $b, 'neu@example.org');
    $b->get('email-confirm', ['t' => confirmToken($w, 'neu@example.org')]);
    $b->post('email-confirm', ['t' => confirmToken($w, 'neu@example.org')]);
    yes(!isset($b->cookies['__Secure-edg_session']));
});

test('a taken address gets the same answer and no mail', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $free = askNewAddress($w, $b, 'frei@example.org');
    $taken = askNewAddress($w, $b, MEMBER2);
    same(302, $free->status);
    same([$free->status, location($free)], [$taken->status, location($taken)]);
    same(1, count($w->mailsTo('frei@example.org')));
    same(0, count($w->mailsTo(MEMBER2)));
});

test('an address taken in the meantime cannot be confirmed', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    askNewAddress($w, $b, 'neu@example.org');
    $w->app->db->exec("UPDATE members SET email = 'neu@example.org' WHERE email = ?", [MEMBER2]);
    same(410, confirmAddress($w, confirmToken($w, 'neu@example.org'))->status);
    same(MEMBER, $w->member(MEMBER)['email']);
});

test('invalid, foreign-domain and unchanged addresses are refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    foreach (['quatsch', 'echt@anbieter.test', MEMBER, "a@example.org\nBcc: b@example.org"] as $bad) {
        same(422, askNewAddress($w, $b, $bad)->status, $bad);
    }
    same(0, (int) $w->value("SELECT COUNT(*) FROM login_requests WHERE purpose = 'email_change'"));
});

test('only the newest confirmation link works and it expires after 30 minutes', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    askNewAddress($w, $b, 'eins@example.org');
    $old = confirmToken($w, 'eins@example.org');
    askNewAddress($w, $b, 'zwei@example.org');
    same(410, confirmAddress($w, $old)->status);
    $t = confirmToken($w, 'zwei@example.org');
    $w->wait(1801);
    same(410, confirmAddress($w, $t)->status);
    same(MEMBER, $w->member(MEMBER)['email']);
});

test('login links and confirmation links are not interchangeable', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    askNewAddress($w, $b, 'neu@example.org');
    $change = confirmToken($w, 'neu@example.org');
    $anon = $w->browser(); $anon->get('login');
    same(410, $anon->post('login-link', ['t' => $change])->status);
    $w->wait(1000);
    $w->browser()->requestLogin(MEMBER);
    same(410, confirmAddress($w, $w->token(MEMBER))->status);
    same(MEMBER, $w->member(MEMBER)['email']);
});

test('logout everywhere also kills a pending address change', function () {
    // someone with a stolen session must not be able to confirm their address afterwards
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    askNewAddress($w, $b, 'angreifer@example.org');
    $t = confirmToken($w, 'angreifer@example.org');
    $b->refreshCsrf();
    $b->post('logout-all');
    same(410, confirmAddress($w, $t)->status);
    same(MEMBER, $w->member(MEMBER)['email']);
});

test('address change requests are rate limited per account', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    for ($i = 0; $i < 5; $i++) askNewAddress($w, $b, "n$i@example.org");
    same(3, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'email_confirm'"));
});

// ── consents ────────────────────────────────────────────────────
function consent(Browser $b, string $kind, string $action) {
    $b->refreshCsrf();
    return $b->post('profile-consent', ['kind' => $kind, 'action' => $action]);
}

test('a member gives and withdraws consent, nothing is overwritten', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $id = $w->member(MEMBER)['id'];
    $w->app->db->exec('DELETE FROM consent_events WHERE member_id = ?', [$id]);
    same(302, consent($b, 'fotos', 'erteilt')->status);
    same(302, consent($b, 'fotos', 'widerrufen')->status);
    $rows = $w->rows('SELECT action, source, recorded_by, text_version FROM consent_events WHERE member_id = ? ORDER BY id', [$id]);
    same(['erteilt', 'widerrufen'], array_column($rows, 'action'));
    same('mitglied', $rows[0]['source']);
    same((int) $id, (int) $rows[0]['recorded_by']);
    yes($rows[0]['text_version'] !== '');
});

test('sending the same consent state twice adds no event', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $id = $w->member(MEMBER)['id'];
    $w->app->db->exec('DELETE FROM consent_events WHERE member_id = ?', [$id]);
    consent($b, 'rundmail', 'widerrufen');
    consent($b, 'rundmail', 'erteilt');
    consent($b, 'rundmail', 'erteilt');
    same(1, (int) $w->value('SELECT COUNT(*) FROM consent_events WHERE member_id = ?', [$id]));
});

test('unknown consent kinds and actions are refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same(422, consent($b, 'alles', 'erteilt')->status);
    same(422, consent($b, 'fotos', 'geloescht')->status);
});

test('only mail consents claim to take effect at once, and the texts are marked as draft', function () {
    $w = new World();
    $page = $w->browser()->loginAs(MEMBER)->get('profile')->body;
    preg_match_all('/<li data-consent="([a-z_]+)">(.*?)<\/li>/s', $page, $m, PREG_SET_ORDER);
    same(['rundmail', 'turnierergebnisse', 'fotos', 'name_ergebnisliste'], array_column($m, 1));
    foreach ($m as [, $kind, $html]) {
        $claims = strpos($html, 'wirkt sofort') !== false;
        same(in_array($kind, ['rundmail', 'turnierergebnisse'], true), $claims, $kind);
    }
    contains('Entwurf', $page);
});

test('the handicap history shows the direction of each change', function () {
    $w = new World();
    $id = $w->member(MEMBER)['id'];
    $w->app->db->exec("INSERT INTO handicap_entries (member_id, valid_from, hcpi_tenths, occasion, recorded_by, recorded_at) VALUES (?, '2026-10-01', 190, 'hoch', NULL, 1), (?, '2026-10-02', 190, 'gleich', NULL, 1)", [$id, $id]);
    $page = $w->browser()->loginAs(MEMBER)->get('profile')->body;
    foreach (['Verbessert', 'Erhöht', 'Unverändert', 'Erster Eintrag'] as $word) contains($word, $page);
});
