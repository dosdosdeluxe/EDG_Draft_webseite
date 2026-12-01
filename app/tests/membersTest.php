<?php
/** The edit form as the server would send it back, with changes applied. */
function saveMember(World $w, Browser $b, string $email, array $changes) {
    $m = $w->member($email);
    $fields = array_replace([
        'first_name' => $m['first_name'], 'last_name' => $m['last_name'], 'email' => $m['email'],
        'phone' => (string) $m['phone'], 'joined_on' => $m['joined_on'], 'status' => $m['status'], 'version' => (string) $m['version'],
    ], $changes);
    $b->refreshCsrf();
    return $b->post('member-save', $fields, ['id' => $m['id']]);
}
function setRoles(World $w, Browser $b, string $email, array $roles) {
    $m = $w->member($email);
    $b->refreshCsrf();
    return $b->post('member-role', ['roles' => $roles, 'version' => (string) $m['version']], ['id' => $m['id']]);
}

test('address and status of others need all of their rights and more', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    foreach ([ADMIN, BOARD2, BOARD, EDITOR] as $target) {
        $before = $w->member($target);
        same(403, saveMember($w, $b, $target, ['email' => 'neu@example.org'])->status, "email of $target");
        same(403, saveMember($w, $b, $target, ['status' => 'ruhend'])->status, "status of $target");
        same($before, $w->member($target));
    }
    foreach ([CAPTAIN, MEMBER] as $target) {
        same(302, saveMember($w, $b, $target, ['status' => 'ruhend'])->status, "status of $target");
    }
});

test('a board member who is also editor may change an editor', function () {
    $w = new World();
    $w->app->db->exec("INSERT INTO member_roles (member_id, role) VALUES (?, 'redakteur')", [$w->member(BOARD)['id']]);
    same(302, saveMember($w, $w->browser()->loginAs(BOARD), EDITOR, ['status' => 'ruhend'])->status);
});

test('the board may change other fields of an admin', function () {
    $w = new World();
    same(302, saveMember($w, $w->browser()->loginAs(BOARD), ADMIN, ['phone' => '0170 000000'])->status);
    same('0170 000000', $w->member(ADMIN)['phone']);
});

test('the detail page offers identity fields only to someone strictly above', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $page = $b->get('member', ['id' => $w->member(ADMIN)['id']])->body;
    yes((bool) preg_match('/id="email"[^>]*readonly/', $page), 'email readonly');
    lacks('action="?r=member-role', $page, 'no role form for the board');
    $page = $b->get('member', ['id' => $w->member(MEMBER)['id']])->body;
    yes(!preg_match('/id="email"[^>]*readonly/', $page), 'email editable');
});

test('an admin may change everyone, also the other admin', function () {
    $w = new World();
    same(302, saveMember($w, $w->browser()->loginAs(ADMIN), ADMIN2, ['status' => 'ruhend'])->status);
});

test('the last admin cannot be demoted or removed', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    same(302, setRoles($w, $b, ADMIN2, [])->status);
    same(422, setRoles($w, $b, ADMIN, ['vorstand'])->status);
    same(422, saveMember($w, $b, ADMIN, ['status' => 'ausgetreten'])->status);
    same('admin', $w->member(ADMIN)['role']);
    same('aktiv', $w->member(ADMIN)['status']);
});

test('fewer than two admins show a warning', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    lacks('nur ein Admin', $b->get('members')->body);
    setRoles($w, $b, ADMIN2, []);
    contains('nur ein Admin', $b->get('members')->body);
});

test('an invalid role is refused', function () {
    $w = new World();
    same(422, setRoles($w, $w->browser()->loginAs(ADMIN), MEMBER, ['kaiser'])->status);
});

test('an address change ends sessions and links, informs the old address and is logged', function () {
    $w = new World();
    $victim = $w->browser()->loginAs(MEMBER);
    $w->wait(1000);
    $w->browser()->requestReset(MEMBER);
    $oldToken = $w->resetToken(MEMBER);
    $b = $w->browser()->loginAs(BOARD);
    same(302, saveMember($w, $b, MEMBER, ['email' => 'Neu.Berger@example.org'])->status);
    same('neu.berger@example.org', $w->member('neu.berger@example.org')['email']);
    same(302, $victim->get('home')->status);
    same(410, $w->browser()->setPasswordWith($oldToken)->status);
    contains('geändert', $w->lastMail(MEMBER)['body']);
    lacks('password-set', $w->lastMail(MEMBER)['body']);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'email_change'"));
});

test('only example.org or the configured real address can be a member address', function () {
    $w = new World(['mail' => ['real_only_to' => 'ich@real.test']]);
    $b = $w->browser()->loginAs(BOARD);
    same(422, saveMember($w, $b, MEMBER, ['email' => 'echt@anbieter.test'])->status);
    same(422, saveMember($w, $b, MEMBER, ['email' => 'x@example.org.evil.com'])->status);
    same(422, saveMember($w, $b, MEMBER, ['email' => MEMBER2])->status, 'duplicate');
    same(302, saveMember($w, $b, MEMBER, ['email' => 'ich@real.test'])->status);
});

test('invalid fields are refused and nothing is saved', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $before = $w->member(MEMBER);
    foreach ([['last_name' => ''], ['last_name' => "A\nB"], ['joined_on' => '2026-02-30'], ['status' => 'weg'], ['phone' => str_repeat('1', 60)]] as $bad) {
        same(422, saveMember($w, $b, MEMBER, $bad)->status, key($bad));
    }
    same($before, $w->member(MEMBER));
});

test('a stale form does not overwrite newer changes', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    same(302, saveMember($w, $b, MEMBER, ['phone' => '1'])->status);
    same(409, saveMember($w, $b, MEMBER, ['phone' => '2', 'version' => '1'])->status);
    same('1', $w->member(MEMBER)['phone']);
});

test('leaving the club ends all sessions', function () {
    $w = new World();
    $victim = $w->browser()->loginAs(MEMBER);
    saveMember($w, $w->browser()->loginAs(BOARD), MEMBER, ['status' => 'ausgetreten']);
    same(302, $victim->get('home')->status);
    same(0, (int) $w->value('SELECT COUNT(*) FROM sessions WHERE member_id = ?', [$w->member(MEMBER)['id']]));
});

test('an admin can end the sessions of a member', function () {
    $w = new World();
    $victim = $w->browser()->loginAs(MEMBER);
    $b = $w->browser()->loginAs(ADMIN);
    same(302, $b->post('member-sessions-end', [], ['id' => $w->member(MEMBER)['id']])->status);
    same(302, $victim->get('home')->status);
    same(200, $b->get('home')->status);
});

test('unknown member ids are 404', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    same(404, $b->get('member', ['id' => 9999])->status);
    same(404, $b->get('member', ['id' => '1 OR 1=1'])->status);
    same(404, $b->get('member', ['id' => ['1']])->status);
    same(404, $b->post('member-save', [], ['id' => 9999])->status);
});

test('a handicap entry accepts a comma and keeps the history', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $id = $w->member(MEMBER)['id'];
    $count = (int) $w->value('SELECT COUNT(*) FROM handicap_entries WHERE member_id = ?', [$id]);
    $b->get('member', ['id' => $id]);
    same(302, $b->post('member-handicap', ['hcpi' => '17,4', 'valid_from' => '2026-11-30', 'occasion' => 'Herbstturnier'], ['id' => $id])->status);
    same($count + 1, (int) $w->value('SELECT COUNT(*) FROM handicap_entries WHERE member_id = ?', [$id]));
    $page = $b->get('member', ['id' => $id])->body;
    contains('17,4', $page); contains('Herbstturnier', $page);
});

test('impossible handicap entries are refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $id = $w->member(MEMBER)['id'];
    $b->get('member', ['id' => $id]);
    $ok = ['hcpi' => '17,4', 'valid_from' => '2026-11-30', 'occasion' => 'x'];
    foreach ([['hcpi' => '54,1'], ['hcpi' => '-10,1'], ['hcpi' => '1,23'], ['hcpi' => 'abc'], ['hcpi' => ''], ['valid_from' => '2026-12-01'], ['valid_from' => '31.11.2026'], ['occasion' => '']] as $bad) {
        same(422, $b->post('member-handicap', array_replace($ok, $bad), ['id' => $id])->status, implode(' ', $bad));
    }
    same(302, $b->post('member-handicap', array_replace($ok, ['hcpi' => '-1,5']), ['id' => $id])->status, 'plus handicap');
    same(-15, (int) $w->value('SELECT hcpi_tenths FROM handicap_entries WHERE member_id = ? ORDER BY valid_from DESC, id DESC LIMIT 1', [$id]));
});

test('the board can record a withdrawal but never a consent', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $id = $w->member(MEMBER)['id'];
    $w->app->db->exec("DELETE FROM consent_events WHERE member_id = ?", [$id]);
    $w->app->db->exec("INSERT INTO consent_events (member_id, kind, action, at, source, recorded_by, text_version) VALUES (?, 'fotos', 'erteilt', 1, 'testdaten', NULL, 'entwurf-1')", [$id]);
    $b->get('member', ['id' => $id]);
    same(302, $b->post('member-consent-revoke', ['kind' => 'fotos', 'action' => 'erteilt'], ['id' => $id])->status);
    $last = $w->row('SELECT * FROM consent_events WHERE member_id = ? ORDER BY id DESC LIMIT 1', [$id]);
    same('widerrufen', $last['action']);
    same(2, (int) $w->value('SELECT COUNT(*) FROM consent_events WHERE member_id = ?', [$id]), 'append only');
    same(422, $b->post('member-consent-revoke', ['kind' => 'fotos'], ['id' => $id])->status, 'nothing left to withdraw');
    same(422, $b->post('member-consent-revoke', ['kind' => 'rundmail'], ['id' => $id])->status, 'never given');
});

function listedNames(string $html): array {
    preg_match_all('/data-member="(\d+)"/', $html, $m);
    return array_map('intval', $m[1]);
}

test('the handicap filter splits at 18,0 / 18,1 and 26,0 / 26,1', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $ids = [];
    foreach ([180 => MEMBER, 181 => MEMBER2, 260 => CAPTAIN, 261 => EDITOR] as $tenths => $email) {
        $ids[$tenths] = (int) $w->member($email)['id'];
        $w->app->db->exec("INSERT INTO handicap_entries (member_id, valid_from, hcpi_tenths, occasion, recorded_by, recorded_at) VALUES (?, '2026-11-30', ?, 't', NULL, 1)", [$ids[$tenths], $tenths]);
    }
    $low = listedNames($b->get('members', ['band' => 'bis18'])->body);
    $mid = listedNames($b->get('members', ['band' => '18bis26'])->body);
    $high = listedNames($b->get('members', ['band' => 'ueber26'])->body);
    yes(in_array($ids[180], $low, true) && !in_array($ids[181], $low, true), 'bis 18,0');
    yes(in_array($ids[181], $mid, true) && in_array($ids[260], $mid, true) && !in_array($ids[261], $mid, true), '18,1 bis 26,0');
    yes(in_array($ids[261], $high, true) && !in_array($ids[260], $high, true), 'über 26,0');
    same(30, count($low) + count($mid) + count($high));
});

test('search and status filter work and treat input as text', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    same(1, count(listedNames($b->get('members', ['q' => 'berger'])->body)));
    same(1, count(listedNames($b->get('members', ['q' => 'KÖHLER'])->body)), 'umlaut, any case');
    same(0, count(listedNames($b->get('members', ['q' => '%'])->body)));
    same(2, count(listedNames($b->get('members', ['status' => 'ruhend'])->body)));
    same(30, count(listedNames($b->get('members', ['status' => ['x'], 'q' => ['y']])->body)));
});

test('all states and roles have a proper label', function () {
    $w = new World();
    $page = $w->browser()->loginAs(BOARD)->get('members', ['q' => 'beck'])->body;
    contains('Ausgetreten', $page); lacks('Ruhend</span>', $page);
    $page = $w->browser()->loginAs(ADMIN)->get('members')->body;
    foreach (['Redakteur', 'Admin', 'Spielführer', 'Vorstand'] as $label) contains($label, $page);
});

test('member data is escaped everywhere and no page contains a script', function () {
    $w = new World();
    $evil = '"><script>alert(1)</script>';
    $w->app->db->exec('UPDATE members SET last_name = ?, phone = ? WHERE email = ?', [$evil, $evil, MEMBER]);
    $w->app->db->exec("UPDATE handicap_entries SET occasion = ? WHERE member_id = ?", [$evil, $w->member(MEMBER)['id']]);
    $b = $w->browser()->loginAs(ADMIN);
    $own = $w->browser()->loginAs(MEMBER);
    $pages = [
        $b->get('members'), $b->get('members', ['q' => $evil]), $b->get('member', ['id' => $w->member(MEMBER)['id']]),
        $own->get('home'), $w->browser()->get('postfach'), $w->browser()->get('password-set', ['t' => $evil]),
    ];
    foreach ($pages as $page) lacks('<script', $page->body);
    contains('&lt;script&gt;', $pages[2]->body);
    $b->refreshCsrf();
    $res = $b->post('member-save', ['first_name' => 'A', 'last_name' => '', 'email' => $evil, 'phone' => $evil, 'joined_on' => $evil, 'status' => $evil, 'version' => '1'], ['id' => $w->member(MEMBER)['id']]);
    same(422, $res->status);
    lacks('<script', $res->body);
});

test('every page shows the prototype banner', function () {
    $w = new World();
    foreach ([$w->browser()->get('login'), $w->browser()->get('postfach'), $w->browser()->loginAs(ADMIN)->get('members')] as $page) {
        contains('Prototyp: nur erfundene Daten', $page->body);
    }
});

test('the member CSV has a BOM, defuses formulas and is logged', function () {
    $w = new World();
    $w->app->db->exec("UPDATE members SET last_name = '=HYPERLINK(\"x\")', phone = '+49 170 1' WHERE email = ?", [MEMBER]);
    $w->app->db->exec("UPDATE members SET first_name = '@x; \"y\"' WHERE email = ?", [MEMBER2]);
    $b = $w->browser()->loginAs(BOARD);
    $b->get('members');
    $res = $b->post('members-csv');
    same(200, $res->status);
    contains('text/csv', $res->headers['Content-Type']);
    contains('attachment; filename=', $res->headers['Content-Disposition']);
    same("\xEF\xBB\xBF", substr($res->body, 0, 3));
    contains("\"'=HYPERLINK(\"\"x\"\")\"", $res->body);
    contains("\"'+49 170 1\"", $res->body);
    contains("\"'@x; \"\"y\"\"\"", $res->body);
    contains('12,4', $res->body);
    same(31, substr_count($res->body, "\r\n"));
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'members_export'"));
});
