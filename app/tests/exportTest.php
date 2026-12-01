<?php
function ownExport(World $w, string $email = MEMBER) {
    $b = $w->browser()->loginAs($email);
    return $b->post('profile-export');
}

test('every table and column of the schema is either exported or excluded on purpose', function () {
    // reads the real schema, so tables of later stages cannot be forgotten
    $w = new World();
    $missing = [];
    foreach (array_column($w->rows("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"), 'name') as $table) {
        if (isset(Edg\DataExport::EXCLUDED_TABLES[$table])) continue;
        $section = Edg\DataExport::SECTIONS[$table] ?? null;
        if (!$section) { $missing[] = $table; continue; }
        foreach (array_column($w->rows("PRAGMA table_info($table)"), 'name') as $column) {
            if (!isset($section['columns'][$column]) && !isset($section['hidden'][$column])) $missing[] = "$table.$column";
        }
    }
    same([], $missing);
});

test('every listed column really appears in the export', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $html = $b->post('profile-export')->body;
    foreach (Edg\DataExport::SECTIONS as $table => $section) {
        contains($section['title'], $html, $table);
        foreach ($section['columns'] as $column => $label) contains($label, $html, "$table.$column");
    }
});

test('the export is a readable HTML download, marked as draft, without scripts', function () {
    $res = ownExport(new World());
    same(200, $res->status);
    contains('text/html', $res->headers['Content-Type']);
    contains('attachment; filename="meine-daten-2026-11-30.html"', $res->headers['Content-Disposition']);
    contains('<!doctype html>', $res->body);
    contains('Entwurf', $res->body);
    lacks('<script', $res->body);
    foreach ([MEMBER, '18,2', '20,2', 'Rundmails des Vereins', '04.08.2026'] as $expected) contains($expected, $res->body);
});

test('the export contains no token, code, hash or working link', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->refreshCsrf();
    $b->post('profile-email', ['email' => 'neu@example.org', 'current_password' => TEST_PASSWORD]);
    $change = $w->lastMail('neu@example.org')['body'];
    preg_match('/t=([A-Za-z0-9_-]+)/', $change, $m);
    $w->wait(1000);
    $w->browser()->requestReset(MEMBER);
    $secrets = [$w->resetToken(MEMBER), $m[1], $b->cookies['__Secure-edg_session'], $w->member(MEMBER)['password_hash'], TEST_PASSWORD];
    foreach ($w->rows('SELECT token_hash, code_mac, browser_hash, email_key FROM login_requests') as $r) $secrets = array_merge($secrets, array_filter(array_values($r)));
    foreach ($w->rows('SELECT token_hash FROM sessions') as $r) $secrets[] = $r['token_hash'];
    $b->refreshCsrf();
    $html = $b->post('profile-export')->body;
    foreach ($secrets as $secret) lacks($secret, $html);
    contains('neu@example.org', $html, 'the pending address is own data');
});

test('the export reveals nobody else', function () {
    $w = new World();
    $board = $w->browser()->loginAs(BOARD);
    $other = $w->member(MEMBER);
    $board->get('member', ['id' => $other['id']]);
    $board->post('member-handicap', ['hcpi' => '17,0', 'valid_from' => '2026-11-30', 'occasion' => 'FREMDANLASS'], ['id' => $other['id']]);
    $board->refreshCsrf();
    $own = $board->post('profile-export')->body;
    foreach (['Berger', MEMBER, 'FREMDANLASS'] as $foreign) lacks($foreign, $own);
    $w->wait(1000);
    $his = ownExport($w)->body;
    contains('FREMDANLASS', $his);
    foreach (['Petersen', BOARD] as $foreign) lacks($foreign, $his, 'no name of the staff member');
    contains('Verwaltung', $his);
});

test('member data is escaped in the export', function () {
    $w = new World();
    $w->app->db->exec('UPDATE members SET last_name = ? WHERE email = ?', ['<script>alert(1)</script>', MEMBER]);
    lacks('<script', ownExport($w)->body);
});

test('exports are logged and contain their own log entry', function () {
    $w = new World();
    contains('Datenexport', ownExport($w)->body);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'data_export'"));
});

test('an admin can export the data of a member, the board cannot', function () {
    $w = new World();
    $id = $w->member(MEMBER)['id'];
    $board = $w->browser()->loginAs(BOARD);
    lacks('member-export', $board->get('member', ['id' => $id])->body);
    $board->refreshCsrf();
    same(403, $board->post('member-export', [], ['id' => $id])->status);
    $admin = $w->browser()->loginAs(ADMIN);
    contains('member-export', $admin->get('member', ['id' => $id])->body);
    $res = $admin->post('member-export', [], ['id' => $id]);
    same(200, $res->status);
    contains(MEMBER, $res->body);
    lacks(ADMIN, $res->body);
    $admin->get('home');
    same(404, $admin->post('member-export', [], ['id' => 9999])->status);
});

test('what the own actions changed about others stays out of the export', function () {
    $w = new World();
    $admin = $w->browser()->loginAs(ADMIN);
    $other = $w->member(MEMBER2);
    $admin->post('member-role', ['roles' => ['vorstand'], 'version' => (string) $other['version']], ['id' => $other['id']]);
    same('vorstand', $w->member(MEMBER2)['role']);
    $admin->refreshCsrf();
    $html = $admin->post('profile-export')->body;
    contains('Rolle geändert', $html, 'the own action is listed');
    lacks('mitglied &gt; vorstand', $html);
});

test('the export uses words, not internal values', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->post('profile-email', ['email' => 'neu@example.org', 'current_password' => TEST_PASSWORD]);
    $b->refreshCsrf();
    $b->post('profile-consent', ['kind' => 'turnierergebnisse', 'action' => 'erteilt']);
    $b->refreshCsrf();
    $html = $b->post('profile-export')->body;
    foreach (['login', 'email_change', 'email_confirm', 'testdaten', 'mitglied', 'mailbox'] as $internal) lacks("<td>$internal</td>", $html);
    foreach (['Anmeldung', 'Neue Adresse bestätigen', 'Beispieldaten', 'Ihr Profil', 'Testpostfach'] as $word) contains($word, $html);
});
