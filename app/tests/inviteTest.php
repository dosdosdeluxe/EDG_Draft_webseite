<?php
function invite(World $w, Browser $b, string $email) {
    $b->refreshCsrf();
    return $b->post('member-invite', [], ['id' => $w->member($email)['id']]);
}
function memberPage(World $w, Browser $b, string $email): string {
    return $b->get('member', ['id' => $w->member($email)['id']])->body;
}

test('the board invites a member and the link is valid for 14 days', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $id = $w->member(MEMBER)['id'];
    same("?r=member&id=$id&eingeladen=1", location(invite($w, $b, MEMBER)));
    contains('Einladung verschickt.', $b->get('member', ['id' => $id, 'eingeladen' => '1'])->body);
    $mail = $w->lastMail(MEMBER);
    same('invite', $mail['kind']);
    same('Einladung in den Mitgliederbereich der Eagle Golfers', $mail['subject']);
    contains('Guten Tag A. Berger,', $mail['body']);
    contains('Der Link gilt 14 Tage.', $mail['body']);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'invite_sent' AND actor_id = ? AND subject_member_id = ?", [$w->member(BOARD)['id'], $id]));
    $t = $w->resetToken(MEMBER);
    $w->wait(1209599);
    same(200, $w->browser()->get('password-set', ['t' => $t])->status);
    $w->wait(2);
    same(410, $w->browser()->get('password-set', ['t' => $t])->status);
});

test('an invitation link sets the password and logs the member in', function () {
    $w = new World();
    invite($w, $w->browser()->loginAs(ADMIN), MEMBER);
    $b = $w->browser();
    same('?r=home&passwort=1', location($b->setPasswordWith($w->resetToken(MEMBER))));
    same(200, $b->get('home')->status);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'password_set' AND details = 'invite'"));
});

test('a second invitation replaces the first', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    invite($w, $b, MEMBER);
    $first = $w->resetToken(MEMBER);
    $w->wait(5);
    invite($w, $b, MEMBER);
    same(410, $w->browser()->setPasswordWith($first)->status);
    same(302, $w->browser()->setPasswordWith($w->resetToken(MEMBER))->status);
});

test('members with a password or who left get no invitation', function () {
    $w = new World();
    $w->givePassword(MEMBER2);
    $b = $w->browser()->loginAs(BOARD);
    $res = invite($w, $b, MEMBER2);
    same(422, $res->status);
    contains('Dieses Mitglied hat schon ein Passwort.', $res->body);
    $res = invite($w, $b, LEFT);
    same(422, $res->status);
    contains('Ausgetretene Mitglieder bekommen keine Einladung.', $res->body);
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'invite'"));
});

test('invite all reaches active and dormant members without password and without a valid invitation', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $w->givePassword(MEMBER);
    invite($w, $b, EDITOR);          // expires below
    $w->wait(1209601);
    $b->refreshCsrf();
    invite($w, $b, MEMBER2);         // still valid
    $expected = (int) $w->value("SELECT COUNT(*) FROM members WHERE status IN ('aktiv', 'ruhend') AND password_hash IS NULL") - 1;
    $page = $b->get('members-invite')->body;
    contains("$expected Einladungen verschicken", $page);
    contains('Schulz, M.', $page);
    contains('Sommer, W.', $page);
    foreach (['Berger, A.', 'Neumann, R.', 'Beck, H.', 'Petersen, K.'] as $name) lacks($name, $page);
    $before = (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'invite'");
    $res = $b->post('members-invite');
    same("?r=members&eingeladen=$expected", location($res));
    same($expected, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'invite'") - $before);
    contains("$expected Einladungen verschickt.", $b->get('members', ['eingeladen' => (string) $expected])->body);
});

test('invite all with nobody left shows no button and sends nothing', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $w->app->db->exec("UPDATE members SET password_hash = 'x' WHERE status <> 'ausgetreten' AND password_hash IS NULL");
    $page = $b->get('members-invite')->body;
    contains('Zurzeit gibt es niemanden einzuladen.', $page);
    lacks('action="?r=members-invite"', $page);
    same('?r=members&eingeladen=0', location($b->post('members-invite')));
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'invite'"));
});

test('changing the address after an invitation kills the old link', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    invite($w, $b, MEMBER);
    $t = $w->resetToken(MEMBER);
    same(302, saveMember($w, $b, MEMBER, ['email' => 'neu.berger@example.org'])->status);
    same(410, $w->browser()->setPasswordWith($t)->status);
    contains('Noch kein Passwort, nicht eingeladen', memberPage($w, $b, 'neu.berger@example.org'));
});

test('the detail page shows the access state', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $w->givePassword(MEMBER);
    $page = memberPage($w, $b, MEMBER);
    contains('Passwort festgelegt am 30.11.2026', $page);
    lacks('action="?r=member-invite', $page);
    $page = memberPage($w, $b, LEFT);
    contains('Ausgetreten: kein Zugang', $page);
    lacks('action="?r=member-invite', $page);
    $page = memberPage($w, $b, MEMBER2);
    contains('Noch kein Passwort, nicht eingeladen', $page);
    contains('Einladung senden', $page);
    invite($w, $b, MEMBER2);
    $page = memberPage($w, $b, MEMBER2);
    contains('Eingeladen am 30.11.2026, Link gültig bis 14.12.2026', $page);
    contains('Einladung erneut senden', $page);
    contains('Der bisherige Link wird damit ungültig.', $page);
    $w->wait(1209601);
    $page = memberPage($w, $b, MEMBER2);
    contains('Einladung vom 30.11.2026 abgelaufen', $page);
    contains('Einladung senden', $page);
    lacks($w->member(MEMBER)['password_hash'], memberPage($w, $b, MEMBER));
});

test('invitations are logged and named in words in the export', function () {
    $w = new World();
    invite($w, $w->browser()->loginAs(BOARD), MEMBER);
    $w->browser()->setPasswordWith($w->resetToken(MEMBER));
    $w->wait(1000);
    $html = $w->browser()->loginAs(MEMBER)->post('profile-export')->body;
    foreach (['Einladung verschickt', 'Einladung', 'Passwort festgelegt'] as $word) contains($word, $html);
    lacks('<td>invite</td>', $html);
    lacks('<td>invite_sent</td>', $html);
});

test('review: an address change by the board removes the password, so a new invitation works', function () {
    $w = new World();
    $w->givePassword(MEMBER);
    $b = $w->browser()->loginAs(BOARD);
    same(302, saveMember($w, $b, MEMBER, ['email' => 'neu.berger@example.org'])->status);
    same([null, null], [$w->member('neu.berger@example.org')['password_hash'], $w->member('neu.berger@example.org')['password_set_at']]);
    same(422, $w->browser()->login('neu.berger@example.org')->status, 'old password is gone');
    same(302, invite($w, $b, 'neu.berger@example.org')->status);
});
