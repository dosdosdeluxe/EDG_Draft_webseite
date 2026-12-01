<?php
function tournamentForm(array $over = []): array {
    return array_replace(['name' => 'Eagle Tour Stop 1', 'play_date' => '2027-04-17', 'end_date' => '', 'venue' => 'Golfpark Gernsheim',
        'format' => 'Stableford', 'capacity' => '3', 'deadline_on' => '2027-04-10', 'remind' => '1', 'status' => 'offen', 'version' => '0'], $over);
}
function saveTournament(Browser $b, array $f, ?int $id = null) {
    $b->refreshCsrf();
    return $b->post('tournament-save', $f, $id ? ['id' => $id] : []);
}
function newTournament(World $w, array $over = []): int {
    same(302, saveTournament($w->browser()->loginAs(CAPTAIN), tournamentForm($over))->status, 'tournament saved');
    return (int) $w->value('SELECT MAX(id) FROM tournaments');
}
/** Seconds since 1970 for a wall clock time in Frankfurt. */
function berlin(string $local): int { return (new DateTimeImmutable($local, new DateTimeZone('Europe/Berlin')))->getTimestamp(); }

test('the captain creates a tournament and finds it in the list', function () {
    $w = new World();
    $b = $w->browser()->loginAs(CAPTAIN);
    $res = saveTournament($b, tournamentForm());
    $id = (int) $w->value('SELECT MAX(id) FROM tournaments');
    same("?r=tournament&id=$id", location($res));
    $t = $w->row('SELECT * FROM tournaments WHERE id = ?', [$id]);
    same(['Eagle Tour Stop 1', '2027-04-17', null, 3, '2027-04-10', 1, 'offen'],
        [$t['name'], $t['play_date'], $t['end_date'], (int) $t['capacity'], $t['deadline_on'], (int) $t['remind'], $t['status']]);
    contains('Eagle Tour Stop 1', $b->get('tournaments')->body);
    contains('Golfpark Gernsheim', $b->get('tournament', ['id' => $id])->body);
    contains('href="?r=tournaments"', $b->get('admin')->body);
});

test('invalid tournament fields are refused and nothing is saved', function () {
    $w = new World();
    $b = $w->browser()->loginAs(CAPTAIN);
    $before = (int) $w->value('SELECT COUNT(*) FROM tournaments');
    foreach ([['name' => ''], ['play_date' => '2027-02-30'], ['capacity' => '0'], ['capacity' => 'viele'],
              ['deadline_on' => '2027-04-18'], ['end_date' => '2027-04-16'], ['status' => 'irgendwas']] as $bad) {
        same(422, saveTournament($b, tournamentForm($bad))->status, key($bad));
    }
    same($before, (int) $w->value('SELECT COUNT(*) FROM tournaments'));
});

test('a stale tournament form does not overwrite newer changes', function () {
    $w = new World();
    $id = newTournament($w);
    $b = $w->browser()->loginAs(BOARD);
    same(302, saveTournament($b, tournamentForm(['venue' => 'Neu', 'version' => '1']), $id)->status);
    same(409, saveTournament($b, tournamentForm(['venue' => 'Alt', 'version' => '1']), $id)->status);
    same('Neu', $w->value('SELECT venue FROM tournaments WHERE id = ?', [$id]));
});

test('organizers are added and removed on the tournament page', function () {
    $w = new World();
    $id = newTournament($w);
    $b = $w->browser()->loginAs(CAPTAIN);
    $member = (int) $w->member(MEMBER)['id'];
    $b->get('tournament', ['id' => $id]);
    same(302, $b->post('tournament-organizers', ['member' => (string) $member, 'action' => 'add'], ['id' => $id])->status);
    contains('Berger, A.', $b->get('tournament', ['id' => $id])->body);
    same([$member], array_map('intval', array_column($w->rows('SELECT member_id FROM tournament_organizers WHERE tournament_id = ?', [$id]), 'member_id')));
    $b->refreshCsrf();
    $b->post('tournament-organizers', ['member' => (string) $member, 'action' => 'remove'], ['id' => $id]);
    same(0, (int) $w->value('SELECT COUNT(*) FROM tournament_organizers'));
    $b->refreshCsrf();
    same(422, $b->post('tournament-organizers', ['member' => '99999', 'action' => 'add'], ['id' => $id])->status);
});

test('the organizer window opens 7 days before and closes 7 days after, also across the clock change', function () {
    $w = new World();
    // summer time begins on 28 March 2027
    $id = newTournament($w, ['play_date' => '2027-03-30', 'deadline_on' => '2027-03-25']);
    $member = (int) $w->member(MEMBER)['id'];
    $w->app->tournaments->setOrganizer($id, $member, true);
    $t = $w->app->tournaments;
    same(false, $t->organizerWindowOpen($member, berlin('2027-03-22 23:59:59')));
    same(true, $t->organizerWindowOpen($member, berlin('2027-03-23 00:00:00')));
    same(true, $t->organizerWindowOpen($member, berlin('2027-04-06 23:59:59')));
    same(false, $t->organizerWindowOpen($member, berlin('2027-04-07 00:00:00')));
    same(false, $t->organizerWindowOpen((int) $w->member(MEMBER2)['id'], berlin('2027-03-30 12:00:00')), 'not an organizer');
    $w->app->db->exec("UPDATE tournaments SET end_date = '2027-04-01' WHERE id = ?", [$id]);
    same(true, $t->organizerWindowOpen($member, berlin('2027-04-08 23:59:59')), 'counted from the last day');
    $w->app->db->exec("UPDATE tournaments SET status = 'abgesagt' WHERE id = ?", [$id]);
    same(false, $t->organizerWindowOpen($member, berlin('2027-03-30 12:00:00')), 'cancelled');
});

test('being organizer is part of the data export, with the tournament name', function () {
    $w = new World();
    $id = newTournament($w, ['name' => 'Holy Mountain']);
    $w->app->tournaments->setOrganizer($id, (int) $w->member(MEMBER)['id'], true);
    $html = $w->browser()->loginAs(MEMBER)->post('profile-export')->body;
    contains('Veranstalter von Turnieren', $html);
    contains('<td>Holy Mountain</td>', $html);
});
