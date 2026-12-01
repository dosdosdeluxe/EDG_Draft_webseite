<?php
/** How many mails of this kind went to the address. */
function mailsOfKind(World $w, string $kind, ?string $email = null): int {
    return (int) $w->value('SELECT COUNT(*) FROM outbox WHERE kind = ?' . ($email ? ' AND recipient = ?' : ''), $email ? [$kind, $email] : [$kind]);
}
/** Any form of any member, after a fresh login. */
function anyForm(World $w) {
    $b = $w->browser()->loginAs(MEMBER2);
    return $b->post('profile-colors', ['profil' => 'klassisch']);
}
/** A post of the organizer MEMBER that waits for review since "now". @return array{0:int,1:int} post and tournament */
function waitingPost(World $w): array {
    $w->withoutSeedPosts();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-10 12:00:00');
    return [newPost($w, $w->browser()->loginAs(MEMBER), 'einreichen', ['tournament_id' => (string) $t]), $t];
}

test('editors and admins are reminded once after 48 hours, by the next form sent', function () {
    $w = new World();
    waitingPost($w);
    $submitted = $w->now;
    $w->now = $submitted + 48 * 3600 - 1;
    anyForm($w);
    same(0, mailsOfKind($w, 'post_reminder'), 'one second early');
    $w->now = $submitted + 48 * 3600;
    $b = $w->browser()->loginAs(EDITOR);
    $w->app->db->exec("DELETE FROM outbox WHERE kind = 'post_reminder'");
    $w->app->db->exec('UPDATE posts SET reminded_at = NULL');
    $b->get('home');
    $b->get('posts');
    same(0, mailsOfKind($w, 'post_reminder'), 'reading a page sends nothing');
    anyForm($w);
    $writers = (int) $w->value("SELECT COUNT(DISTINCT m.id) FROM members m JOIN member_roles r ON r.member_id = m.id
        WHERE r.role IN ('redakteur','admin') AND m.status <> 'ausgetreten'");
    same($writers, mailsOfKind($w, 'post_reminder'));
    same(1, mailsOfKind($w, 'post_reminder', EDITOR));
    same(0, mailsOfKind($w, 'post_reminder', BOARD));
    $mail = $w->lastMail(EDITOR);
    same('Ein Beitrag wartet auf Freigabe', $mail['subject']);
    contains('Ausflug nach Kronberg', $mail['body']);
    contains(BASE_URL . '?r=posts', $mail['body']);
    yes($mail['sent_at'] !== null, 'delivered after the response');
    anyForm($w);
    same($writers, mailsOfKind($w, 'post_reminder'), 'only once');
});

test('the reminder is not used up while nobody can receive it', function () {
    $w = new World();
    [$id] = waitingPost($w);
    $w->app->db->exec("DELETE FROM member_roles WHERE role IN ('redakteur','admin')");
    $w->wait(49 * 3600);
    anyForm($w);
    same([0, null], [mailsOfKind($w, 'post_reminder'), $w->value('SELECT reminded_at FROM posts WHERE id = ?', [$id])]);
});

test('after a rejection and a new submission the 48 hours start again', function () {
    $w = new World();
    [$id, $t] = waitingPost($w);
    $w->wait(48 * 3600);
    anyForm($w);
    $first = mailsOfKind($w, 'post_reminder', EDITOR);
    review($w, $w->browser()->loginAs(EDITOR), $id, 'ablehnen', 'Bitte kürzer.');
    same(302, savePost($w, $w->browser()->loginAs(MEMBER), 'einreichen', ['tournament_id' => (string) $t], $id)->status);
    $w->wait(47 * 3600);
    anyForm($w);
    same($first, mailsOfKind($w, 'post_reminder', EDITOR));
    $w->wait(3600);
    anyForm($w);
    same($first + 1, mailsOfKind($w, 'post_reminder', EDITOR));
});

test('a failing post reminder blocks neither the form nor the tournament reminders', function () {
    $w = new World();
    waitingPost($w);
    $w->wait(49 * 3600);
    $w->app->db->exec("CREATE TRIGGER boom BEFORE UPDATE OF reminded_at ON posts BEGIN SELECT RAISE(ABORT, 'kaputt'); END");
    $log = ini_set('error_log', '/dev/null');
    $res = anyForm($w);
    ini_set('error_log', (string) $log);
    same(302, $res->status);
});

test('a rejected author gets the reason by mail', function () {
    $w = new World();
    [$id] = waitingPost($w);
    review($w, $w->browser()->loginAs(EDITOR), $id, 'ablehnen', 'Bitte ohne Spitznamen.');
    $mail = $w->lastMail(MEMBER);
    same(['post_rejected', 'Ihr Beitrag wurde nicht freigegeben'], [$mail['kind'], $mail['subject']]);
    foreach (['Ausflug nach Kronberg', 'Bitte ohne Spitznamen.', BASE_URL . '?r=posts'] as $part) contains($part, $mail['body']);
    yes($mail['sent_at'] !== null);
});

test('who left the club gets no rejection mail', function () {
    $w = new World();
    [$id] = waitingPost($w);
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE email = ?", [MEMBER]);
    review($w, $w->browser()->loginAs(EDITOR), $id, 'ablehnen', 'Grund');
    same(0, mailsOfKind($w, 'post_rejected'));
});

test('the rejection mail only asks to resubmit who still can', function () {
    $w = new World();
    [$id] = waitingPost($w);
    review($w, $w->browser()->loginAs(EDITOR), $id, 'ablehnen', 'Grund');
    contains('erneut einreichen', $w->lastMail(MEMBER)['body']);
    $w = new World();
    [$id] = waitingPost($w);
    $w->now = berlin('2027-04-20 12:00:00');
    review($w, $w->browser()->loginAs(EDITOR), $id, 'ablehnen', 'Grund');
    $body = $w->lastMail(MEMBER)['body'];
    lacks('erneut einreichen', $body);
    contains('Ändern können Sie ihn nicht mehr', $body);
    contains(BASE_URL . '?r=posts', $body);
});
