<?php
test('rights are the union of all roles', function () {
    $w = new World();
    same(302, setRoles($w, $w->browser()->loginAs(ADMIN), MEMBER, ['redakteur', 'vorstand'])->status);
    same(200, $w->browser()->loginAs(MEMBER)->get('members')->status);
    same(403, $w->browser()->loginAs(EDITOR)->get('members')->status);
});

test('with several roles the rights of all of them count', function () {
    $w = new World();
    $admin = $w->browser()->loginAs(ADMIN);
    setRoles($w, $admin, CAPTAIN, ['spielfuehrer', 'redakteur']);
    setRoles($w, $admin, BOARD2, ['vorstand', 'redakteur']);
    $b = $w->browser()->loginAs(BOARD);
    same(403, saveMember($w, $b, CAPTAIN, ['status' => 'ruhend'])->status, 'captain who also writes');
    same(403, saveMember($w, $b, BOARD2, ['status' => 'ruhend'])->status);
    setRoles($w, $admin, CAPTAIN, ['spielfuehrer']);
    $b->refreshCsrf();
    same(302, saveMember($w, $b, CAPTAIN, ['status' => 'ruhend'])->status, 'captain only');
});

test('the admin assigns several roles and the highest one is kept as main role', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    same(302, setRoles($w, $b, MEMBER, ['redakteur', 'spielfuehrer'])->status);
    $id = (int) $w->member(MEMBER)['id'];
    same('spielfuehrer', $w->member(MEMBER)['role']);
    same(['spielfuehrer', 'redakteur'], $w->app->members->roles($id));
    same('mitglied > spielfuehrer,redakteur', $w->value("SELECT details FROM audit_log WHERE action = 'role_change'"));
    $page = $b->get('member', ['id' => $id])->body;
    contains('name="roles[]" value="redakteur" checked', $page);
    contains('name="roles[]" value="spielfuehrer" checked', $page);
    lacks('name="roles[]" value="admin" checked', $page);
    contains('Spielführer, Redakteur', $b->get('members')->body);
    same(302, setRoles($w, $b, MEMBER, [])->status);
    same(['mitglied', []], [$w->member(MEMBER)['role'], $w->app->members->roles($id)]);
});

test('the last admin cannot lose the admin role', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    same(302, setRoles($w, $b, ADMIN2, ['vorstand'])->status);
    $res = setRoles($w, $b, ADMIN, ['vorstand', 'redakteur']);
    same(422, $res->status);
    contains('Mindestens ein Admin muss bleiben.', $res->body);
    same(['admin'], $w->app->members->roles((int) $w->member(ADMIN)['id']));
});

test('unknown roles are refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(ADMIN);
    foreach ([['kaiser'], ['mitglied'], ['redakteur', 'boss']] as $roles) same(422, setRoles($w, $b, MEMBER, $roles)->status, implode(',', $roles));
    same([], $w->app->members->roles((int) $w->member(MEMBER)['id']));
});

test('anyone holding the board role needs the code, whatever else they are', function () {
    $w = new World();
    setRoles($w, $w->browser()->loginAs(ADMIN), EDITOR, ['redakteur', 'vorstand']);
    $w->givePassword(EDITOR);
    same('?r=login-code', location($w->browser()->login(EDITOR)));
});

test('roles appear in words in the export', function () {
    $w = new World();
    setRoles($w, $w->browser()->loginAs(ADMIN), MEMBER, ['redakteur']);
    $html = $w->browser()->loginAs(MEMBER)->post('profile-export')->body;
    contains('Rollen', $html);
    contains('<td>Redakteur</td>', $html);
    lacks('<td>redakteur</td>', $html);
});

test('migration 003 takes over the old single role', function () {
    $dir = sys_get_temp_dir() . '/edg-mig3-' . bin2hex(random_bytes(4));
    mkdir($dir);
    foreach (['001.sql', '002.sql'] as $f) copy(__DIR__ . "/../migrations/$f", "$dir/$f");
    $db = new Edg\Db("$dir/t.sqlite");
    $db->migrate($dir, fn () => null);
    $db->exec("INSERT INTO members (id, first_name, last_name, email, joined_on, status, role) VALUES (1, 'A', 'B', 'a@example.org', '2020-01-01', 'aktiv', 'vorstand'), (2, 'C', 'D', 'c@example.org', '2020-01-01', 'aktiv', 'mitglied')");
    $db->migrate(__DIR__ . '/../migrations', fn () => null);
    same([['member_id' => 1, 'role' => 'vorstand']], array_map(fn ($r) => ['member_id' => (int) $r['member_id'], 'role' => $r['role']], $db->all('SELECT * FROM member_roles')));
    $db = null;
    foreach (glob("$dir/*") as $f) unlink($f);
    rmdir($dir);
});

test('becoming board or admin ends the open sessions, so the code is asked next time', function () {
    $w = new World();
    $member = $w->browser()->loginAs(MEMBER);
    $editor = $w->browser()->loginAs(EDITOR);
    $admin = $w->browser()->loginAs(ADMIN);
    setRoles($w, $admin, MEMBER, ['vorstand']);
    setRoles($w, $admin, EDITOR, ['redakteur', 'spielfuehrer']);
    same(302, $member->get('home')->status, 'promoted to the board: logged out');
    same(200, $editor->get('home')->status, 'no board or admin role: stays logged in');
});

test('review: an admin who also becomes board stays logged in, and the code follows the roles', function () {
    $w = new World();
    $admin = $w->browser()->loginAs(ADMIN);
    same(302, setRoles($w, $admin, ADMIN, ['admin', 'vorstand'])->status);
    same(200, $admin->get('home')->status, 'already had a role that needs the code');
    // the code depends on the roles, not on the main role column
    $w->app->db->exec("UPDATE members SET role = 'mitglied' WHERE email = ?", [BOARD]);
    $w->givePassword(BOARD);
    same('?r=login-code', location($w->browser()->login(BOARD)));
});
