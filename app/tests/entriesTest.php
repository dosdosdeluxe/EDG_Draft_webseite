<?php
function joinTournament(Browser $b, int $t) { $b->refreshCsrf(); return $b->post('tournament-join', ['t' => (string) $t]); }
function leaveTournament(Browser $b, int $t) { $b->refreshCsrf(); return $b->post('tournament-leave', ['t' => (string) $t]); }
function stateOf(World $w, int $t, string $email): ?string {
    return $w->value('SELECT state FROM entries WHERE tournament_id = ? AND member_id = ?', [$t, $w->member($email)['id']]);
}
function waitUntil(World $w, string $local): void { $w->now = berlin($local); }

test('places are given in order, then the waiting list', function () {
    $w = new World();
    $t = newTournament($w);
    $b = $w->browser()->loginAs(MEMBER);
    same("?r=my-tournaments&ok=platz&t=$t#turnier-$t", location(joinTournament($b, $t)));
    contains('Sie haben einen Platz.', $b->get('my-tournaments', ['ok' => 'platz', 't' => $t])->body);
    foreach ([MEMBER2, EDITOR] as $email) joinTournament($w->browser()->loginAs($email), $t);
    $late = $w->browser()->loginAs(BOARD);
    same("?r=my-tournaments&ok=warteliste&t=$t#turnier-$t", location(joinTournament($late, $t)));
    contains('Sie stehen auf der Warteliste (Nummer 1).', $late->get('my-tournaments', ['ok' => 'warteliste', 't' => $t])->body);
    same(['platz', 'platz', 'platz', 'warteliste'], [stateOf($w, $t, MEMBER), stateOf($w, $t, MEMBER2), stateOf($w, $t, EDITOR), stateOf($w, $t, BOARD)]);
});

test('sending the form twice changes nothing', function () {
    $w = new World();
    $t = newTournament($w);
    $b = $w->browser()->loginAs(MEMBER);
    joinTournament($b, $t);
    $row = $w->row('SELECT * FROM entries WHERE tournament_id = ?', [$t]);
    joinTournament($b, $t);
    same($row, $w->row('SELECT * FROM entries WHERE tournament_id = ?', [$t]));
    same(1, (int) $w->value('SELECT COUNT(*) FROM entries WHERE tournament_id = ?', [$t]));
});

test('a cancellation moves the first on the waiting list up and tells only them', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '1']);
    $first = $w->browser()->loginAs(MEMBER);
    joinTournament($first, $t);
    joinTournament($w->browser()->loginAs(MEMBER2), $t);
    joinTournament($w->browser()->loginAs(EDITOR), $t);
    same("?r=my-tournaments&ok=abgesagt&t=$t#turnier-$t", location(leaveTournament($first, $t)));
    same(['abgesagt', 'platz', 'warteliste'], [stateOf($w, $t, MEMBER), stateOf($w, $t, MEMBER2), stateOf($w, $t, EDITOR)]);
    $mail = $w->lastMail(MEMBER2);
    same('tournament_promoted', $mail['kind']);
    same('Sie haben einen Platz: Eagle Tour Stop 1 am 17.04.2027', $mail['subject']);
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'tournament_promoted' AND recipient <> ?", [MEMBER2]));
});

test('more places move people up in order, fewer places demote nobody', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '1']);
    foreach ([MEMBER, MEMBER2, EDITOR, BOARD] as $email) joinTournament($w->browser()->loginAs($email), $t);
    $captain = $w->browser()->loginAs(CAPTAIN);
    $version = $w->value('SELECT version FROM tournaments WHERE id = ?', [$t]);
    saveTournament($captain, tournamentForm(['capacity' => '3', 'version' => (string) $version]), $t);
    same(['platz', 'platz', 'platz', 'warteliste'], [stateOf($w, $t, MEMBER), stateOf($w, $t, MEMBER2), stateOf($w, $t, EDITOR), stateOf($w, $t, BOARD)]);
    $version = $w->value('SELECT version FROM tournaments WHERE id = ?', [$t]);
    saveTournament($captain, tournamentForm(['capacity' => '1', 'version' => (string) $version]), $t);
    same(3, (int) $w->value("SELECT COUNT(*) FROM entries WHERE tournament_id = ? AND state = 'platz'", [$t]));
});

test('only active members, only open tournaments, only until the deadline', function () {
    $w = new World();
    $t = newTournament($w);
    $res = joinTournament($w->browser()->loginAs(DORMANT), $t);
    same(422, $res->status);
    contains('Nur aktive Mitglieder können sich anmelden.', $res->body);
    $draft = newTournament($w, ['status' => 'entwurf', 'name' => 'Geheimturnier']);
    $b = $w->browser()->loginAs(MEMBER);
    lacks('Geheimturnier', $b->get('my-tournaments')->body);
    same(422, joinTournament($b, $draft)->status);
    // sessions last 90 days: log in again after the jump in time
    waitUntil($w, '2027-04-10 23:59:00');
    $b = $w->browser()->loginAs(MEMBER);
    same("?r=my-tournaments&ok=platz&t=$t#turnier-$t", location(joinTournament($b, $t)), 'the deadline day counts');
    waitUntil($w, '2027-04-11 00:01:00');
    $res = joinTournament($w->browser()->loginAs(MEMBER2), $t);
    same(422, $res->status);
    contains('Der Anmeldeschluss ist vorbei.', $res->body);
});

test('members cancel until the day before, the captain removes until the day of play', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '1']);
    $b = $w->browser()->loginAs(MEMBER);
    joinTournament($b, $t);
    joinTournament($w->browser()->loginAs(MEMBER2), $t);
    waitUntil($w, '2027-04-17 08:00:00');
    $b = $w->browser()->loginAs(MEMBER);
    $res = leaveTournament($b, $t);
    same(422, $res->status);
    contains('Absagen geht nur bis zum Vortag. Bitte melden Sie sich bei der Turnierleitung.', $res->body);
    $captain = $w->browser()->loginAs(CAPTAIN);
    $captain->get('tournament', ['id' => $t]);
    same(302, $captain->post('tournament-entry-remove', ['member' => (string) $w->member(MEMBER)['id']], ['id' => $t])->status);
    same(['abgesagt', 'platz'], [stateOf($w, $t, MEMBER), stateOf($w, $t, MEMBER2)]);
    waitUntil($w, '2027-04-18 08:00:00');
    $captain->refreshCsrf();
    same(422, $captain->post('tournament-entry-remove', ['member' => (string) $w->member(MEMBER2)['id']], ['id' => $t])->status);
});

test('leaving the club frees the place for the waiting list', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '1']);
    joinTournament($w->browser()->loginAs(MEMBER), $t);
    joinTournament($w->browser()->loginAs(MEMBER2), $t);
    saveMember($w, $w->browser()->loginAs(BOARD), MEMBER, ['status' => 'ausgetreten']);
    same(['abgesagt', 'platz'], [stateOf($w, $t, MEMBER), stateOf($w, $t, MEMBER2)]);
    same('tournament_promoted', $w->lastMail(MEMBER2)['kind']);
});

test('cancelling the tournament tells everyone with a place or on the waiting list', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '1']);
    joinTournament($w->browser()->loginAs(MEMBER), $t);
    joinTournament($w->browser()->loginAs(MEMBER2), $t);
    $captain = $w->browser()->loginAs(CAPTAIN);
    $captain->get('tournament', ['id' => $t]);
    $captain->post('tournament-cancel', [], ['id' => $t]);
    same('abgesagt', $w->value('SELECT status FROM tournaments WHERE id = ?', [$t]));
    foreach ([MEMBER, MEMBER2] as $email) same('Abgesagt: Eagle Tour Stop 1 am 17.04.2027', $w->lastMail($email)['subject']);
    same(422, joinTournament($w->browser()->loginAs(EDITOR), $t)->status);
});

test('the member page shows the own state and the export lists registrations', function () {
    $w = new World();
    $t = newTournament($w, ['name' => 'Holy Mountain']);
    $b = $w->browser()->loginAs(MEMBER);
    $page = $b->get('my-tournaments')->body;
    contains('Holy Mountain', $page);
    contains('Anmelden', $page);
    joinTournament($b, $t);
    contains('Sie haben einen Platz', $b->get('my-tournaments')->body);
    $b->refreshCsrf();
    $html = $b->post('profile-export')->body;
    contains('Turnieranmeldungen', $html);
    contains('<td>Holy Mountain</td>', $html);
    contains('<td>Platz</td>', $html);
});

test('review: the captain removes a registration with a button on the tournament page', function () {
    $w = new World();
    $t = newTournament($w);
    joinTournament($w->browser()->loginAs(MEMBER), $t);
    $page = $w->browser()->loginAs(CAPTAIN)->get('tournament', ['id' => $t])->body;
    contains('action="?r=tournament-entry-remove&amp;id=' . $t . '"', $page);
    contains('Entfernen<span class="sr-only">: Berger', $page);
});

test('review: an organizer who left the club loses the window and can be removed', function () {
    $w = new World();
    $t = newTournament($w);
    $member = (int) $w->member(MEMBER)['id'];
    $w->app->tournaments->setOrganizer($t, $member, true);
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE id = ?", [$member]);
    same(false, $w->app->tournaments->organizerWindowOpen($member, berlin('2027-04-17 12:00:00')));
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('tournament', ['id' => $t]);
    same(302, $b->post('tournament-organizers', ['member' => (string) $member, 'action' => 'remove'], ['id' => $t])->status);
    same(0, (int) $w->value('SELECT COUNT(*) FROM tournament_organizers'));
});

test('review: a dormant member on the waiting list is skipped, not moved up', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '1']);
    $first = $w->browser()->loginAs(MEMBER);
    joinTournament($first, $t);
    joinTournament($w->browser()->loginAs(MEMBER2), $t);
    joinTournament($w->browser()->loginAs(EDITOR), $t);
    $w->app->db->exec("UPDATE members SET status = 'ruhend' WHERE email = ?", [MEMBER2]);
    leaveTournament($first, $t);
    same(['warteliste', 'platz'], [stateOf($w, $t, MEMBER2), stateOf($w, $t, EDITOR)]);
});

test('review: leaving during a tournament of several days frees the place', function () {
    $w = new World();
    $t = newTournament($w, ['play_date' => '2026-11-29', 'end_date' => '2026-12-01', 'deadline_on' => '2026-11-29', 'capacity' => '2']);
    $w->app->db->exec("INSERT INTO entries (tournament_id, member_id, state, seq, registered_at) VALUES (?, ?, 'platz', 1, 1)", [$t, $w->member(MEMBER)['id']]);
    saveMember($w, $w->browser()->loginAs(BOARD), MEMBER, ['status' => 'ausgetreten']);
    same('abgesagt', stateOf($w, $t, MEMBER));
});

test('review: a tournament already played cannot be cancelled', function () {
    $w = new World();
    $t = newTournament($w, ['play_date' => '2026-10-01', 'deadline_on' => '2026-09-25']);
    $w->app->db->exec("INSERT INTO entries (tournament_id, member_id, state, seq, registered_at) VALUES (?, ?, 'platz', 1, 1)", [$t, $w->member(MEMBER)['id']]);
    $b = $w->browser()->loginAs(CAPTAIN);
    lacks('action="?r=tournament-cancel', $b->get('tournament', ['id' => $t])->body);
    $res = $b->post('tournament-cancel', [], ['id' => $t]);
    same(422, $res->status);
    same('offen', $w->value('SELECT status FROM tournaments WHERE id = ?', [$t]));
    same(0, (int) $w->value("SELECT COUNT(*) FROM outbox WHERE kind = 'tournament_cancelled'"));
});
