<?php
function inviteAllTo(World $w, int $t) {
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('tournament', ['id' => $t]);
    return $b->post('tournament-invite', [], ['id' => $t]);
}
function remindNow(World $w, int $t) {
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('tournament', ['id' => $t]);
    return $b->post('tournament-remind', [], ['id' => $t]);
}
function kindCount(World $w, string $kind): int { return (int) $w->value('SELECT COUNT(*) FROM outbox WHERE kind = ?', [$kind]); }

test('the invitation goes once to active members with newsletter consent who have not registered', function () {
    $w = new World();
    $t = newTournament($w);
    consent($w->browser()->loginAs(MEMBER2), 'rundmail', 'widerrufen');
    joinTournament($w->browser()->loginAs(MEMBER), $t);
    $expected = recipients($w, "'aktiv'") - 1;   // MEMBER is registered already
    same("?r=tournament&id=$t&eingeladen=$expected", location(inviteAllTo($w, $t)));
    same($expected, kindCount($w, 'tournament_invite'));
    same('platz', stateOf($w, $t, MEMBER));
    same(null, stateOf($w, $t, MEMBER2));
    same(null, stateOf($w, $t, DORMANT));
    $mail = $w->lastMail(EDITOR);
    same('Einladung: Eagle Tour Stop 1 am 17.04.2027', $mail['subject']);
    contains(BASE_URL . '?r=my-tournaments', $mail['body']);
    contains('Abmelden: ' . BASE_URL . '?r=unsubscribe&m=', $mail['body']);
    lacks('t=', str_replace(['?r=', '&m=', '&k='], '', $mail['body']));
    same('eingeladen', stateOf($w, $t, EDITOR));
    inviteAllTo($w, $t);
    same($expected, kindCount($w, 'tournament_invite'), 'nobody twice');
});

test('there is no invitation for a draft, a cancelled tournament or after the deadline', function () {
    $w = new World();
    $draft = newTournament($w, ['status' => 'entwurf']);
    same(422, inviteAllTo($w, $draft)->status);
    $t = newTournament($w);
    $w->app->db->exec("UPDATE tournaments SET status = 'abgesagt' WHERE id = ?", [$t]);
    same(422, inviteAllTo($w, $t)->status);
    $late = newTournament($w);
    waitUntil($w, '2027-04-11 09:00:00');
    $res = inviteAllTo($w, $late);
    same(422, $res->status);
    contains('Nach dem Anmeldeschluss gibt es keine Einladung mehr.', $res->body);
    same(0, kindCount($w, 'tournament_invite'));
});

test('the reminder goes out once, from two days before the deadline, to invited members without an answer', function () {
    $w = new World();
    $t = newTournament($w);
    inviteAllTo($w, $t);
    $invited = (int) $w->value("SELECT COUNT(*) FROM entries WHERE tournament_id = ? AND state = 'eingeladen'", [$t]);
    joinTournament($w->browser()->loginAs(MEMBER), $t);
    consent($w->browser()->loginAs(MEMBER2), 'rundmail', 'widerrufen');
    waitUntil($w, '2027-04-07 12:00:00');
    $w->browser()->requestReset(MEMBER);
    same(0, kindCount($w, 'tournament_reminder'), 'not yet');
    $w->app->db->exec('UPDATE entries SET invited_at = ? WHERE member_id = ?', [berlin('2027-04-08 08:30:00'), $w->member(EDITOR)['id']]);
    waitUntil($w, '2027-04-08 09:00:00');
    $w->browser()->requestReset(MEMBER);
    $expected = $invited - 3;   // MEMBER answered, MEMBER2 withdrew, EDITOR invited less than a day ago
    same($expected, kindCount($w, 'tournament_reminder'));
    same('Erinnerung: Anmeldung für Eagle Tour Stop 1 bis 10.04.2027', $w->lastMail(BOARD)['subject']);
    foreach ([MEMBER, MEMBER2, EDITOR] as $email) same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'tournament_reminder' AND recipient = ?", [$email]), $email);
    $w->browser()->requestReset(MEMBER2);
    same($expected, kindCount($w, 'tournament_reminder'), 'only once');
});

test('the captain sends the reminder by hand, then it counts as sent', function () {
    $w = new World();
    $t = newTournament($w);
    inviteAllTo($w, $t);
    $w->wait(2 * 86400);
    same("?r=tournament&id=$t&ok=1", location(remindNow($w, $t)));
    $n = kindCount($w, 'tournament_reminder');
    yes($n > 0, 'reminders sent');
    $b = $w->browser()->loginAs(CAPTAIN);
    contains('Erinnerung gesendet am 02.12.2026', $b->get('tournament', ['id' => $t])->body);
    $res = remindNow($w, $t);
    same(422, $res->status);
    contains('Die Erinnerung ist schon verschickt.', $res->body);
    same($n, kindCount($w, 'tournament_reminder'));
});

test('a reminder nobody triggered in time is shown as missed', function () {
    $w = new World();
    $t = newTournament($w);
    inviteAllTo($w, $t);
    waitUntil($w, '2027-04-11 09:00:00');
    $page = $w->browser()->loginAs(CAPTAIN)->get('tournament', ['id' => $t])->body;
    contains('Erinnerung verpasst', $page);
    same(0, kindCount($w, 'tournament_reminder'));
});

test('review: a reminder is not used up while nobody can receive it yet', function () {
    $w = new World();
    $t = newTournament($w, ['play_date' => '2026-12-10', 'deadline_on' => '2026-12-02']);
    inviteAllTo($w, $t);          // the same form would trigger the reminder check before anyone is invited
    same(null, $w->value('SELECT reminded_at FROM tournaments WHERE id = ?', [$t]));
    $res = remindNow($w, $t);     // invited less than a day ago
    same(422, $res->status);
    contains('Es gibt noch niemanden zum Erinnern.', $res->body);
    same(null, $w->value('SELECT reminded_at FROM tournaments WHERE id = ?', [$t]));
    $w->wait(86400 + 60);
    $w->browser()->requestReset(MEMBER);
    yes(kindCount($w, 'tournament_reminder') > 0, 'reminder goes out once someone can receive it');
});

test('review: a failing reminder never blocks forms like the login', function () {
    $w = new World();
    $t = newTournament($w);
    inviteAllTo($w, $t);
    waitUntil($w, '2027-04-08 09:00:00');
    $w->app->db->exec('UPDATE entries SET invited_at = 0');
    $w->app->db->exec('CREATE TRIGGER broken BEFORE INSERT ON outbox WHEN NEW.kind = \'tournament_reminder\' BEGIN SELECT RAISE(ABORT, \'kaputt\'); END');
    $w->givePassword(MEMBER);
    same('?r=home', location($w->browser()->login(MEMBER)));
});

test('review: pressing "remind now" when the reminder is just due counts as success', function () {
    $w = new World();
    $t = newTournament($w);
    inviteAllTo($w, $t);
    $w->app->db->exec('UPDATE entries SET invited_at = 0');
    $captain = $w->browser()->loginAs(CAPTAIN);
    waitUntil($w, '2027-04-08 09:00:00');
    $captain = $w->browser()->loginAs(CAPTAIN);
    $w->app->db->exec('UPDATE tournaments SET reminded_at = NULL WHERE id = ?', [$t]);
    $captain->get('tournament', ['id' => $t]);
    same("?r=tournament&id=$t&ok=1", location($captain->post('tournament-remind', [], ['id' => $t])));
});
