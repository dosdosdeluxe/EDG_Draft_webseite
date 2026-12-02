<?php
/** A season of 4 with the players given as emails, in the order of the first round: A1 B1 A2 B2. */
function seasonOf4(World $w, array $emails = [MEMBER, MEMBER2, EDITOR, BOARD]): array {
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('matchplay-admin');
    $b->refreshCsrf();
    same(302, $b->post('matchplay-season', ['year' => '2027', 'name' => 'Matchplay 2027', 'size' => '4'])->status);
    $season = (int) $w->value('SELECT MAX(id) FROM matchplay_seasons');
    $matches = $w->rows('SELECT id FROM matchplay_matches WHERE season_id = ? AND round = 1 ORDER BY position', [$season]);
    foreach ([[0, 0, 1], [1, 2, 3]] as [$i, $a, $bb]) {
        $b->refreshCsrf();
        same(302, $b->post('matchplay-pairing', ['player_a' => (string) $w->member($emails[$a])['id'], 'player_b' => (string) $w->member($emails[$bb])['id'],
            'version' => (string) $w->value('SELECT version FROM matchplay_matches WHERE id = ?', [$matches[$i]['id']])], ['id' => $matches[$i]['id']])->status);
    }
    return ['season' => $season, 'first' => (int) $matches[0]['id'], 'second' => (int) $matches[1]['id'],
        'final' => (int) $w->value('SELECT id FROM matchplay_matches WHERE season_id = ? AND round = 2', [$season])];
}
function matchVersion(World $w, int $id): string { return (string) $w->value('SELECT version FROM matchplay_matches WHERE id = ?', [$id]); }
function resultForm(array $over = []): array { return $over + ['winner' => '', 'result_type' => 'nm', 'n' => '3', 'm' => '2', 'up' => '1', 'hole' => '19']; }
function report(World $w, Browser $b, int $match, int $winner, array $over = []) {
    $b->refreshCsrf();
    return $b->post('matchplay-report', resultForm(array_replace(['winner' => (string) $winner, 'version' => matchVersion($w, $match)], $over)), ['id' => $match]);
}
function confirmResult(World $w, Browser $b, int $match, string $action = 'bestaetigen', string $reason = '') {
    $b->refreshCsrf();
    return $b->post('matchplay-confirm', ['aktion' => $action, 'grund' => $reason, 'version' => matchVersion($w, $match)], ['id' => $match]);
}
function decide(World $w, Browser $b, int $match, string $action, array $over = []) {
    $b->refreshCsrf();
    return $b->post('matchplay-decide', resultForm(array_replace(['aktion' => $action, 'version' => matchVersion($w, $match)], $over)), ['id' => $match]);
}
function mid(World $w, string $email): int { return (int) $w->member($email)['id']; }

test('a captain creates a season and the bracket is laid out', function () {
    $w = new World();
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('matchplay-admin');
    foreach ([4 => [2, 1], 8 => [4, 2, 1], 16 => [8, 4, 2, 1]] as $size => $perRound) {
        $b->refreshCsrf();
        same(302, $b->post('matchplay-season', ['year' => (string) (2030 + $size), 'name' => "Matchplay $size", 'size' => (string) $size])->status);
        $season = (int) $w->value('SELECT MAX(id) FROM matchplay_seasons');
        foreach ($perRound as $i => $count) {
            same($count, (int) $w->value('SELECT COUNT(*) FROM matchplay_matches WHERE season_id = ? AND round = ?', [$season, $i + 1]), "$size round " . ($i + 1));
        }
        same(array_sum($perRound), (int) $w->value('SELECT COUNT(*) FROM matchplay_matches WHERE season_id = ?', [$season]));
    }
    same(['Viertelfinale', 'Halbfinale', 'Finale'], array_map(fn ($r) => Edg\Matchplay::roundName(8, $r), [1, 2, 3]));
    same(['Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale'], array_map(fn ($r) => Edg\Matchplay::roundName(16, $r), [1, 2, 3, 4]));
    same(['Halbfinale', 'Finale'], array_map(fn ($r) => Edg\Matchplay::roundName(4, $r), [1, 2]));
});

test('a season needs a valid year, name and size, and a year only once', function () {
    $w = new World();
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('matchplay-admin');
    foreach ([['year' => '1999', 'name' => 'X', 'size' => '4'], ['year' => '2027', 'name' => '', 'size' => '4'], ['year' => '2027', 'name' => 'X', 'size' => '6'],
        ['year' => 'abc', 'name' => 'X', 'size' => '4'], ['year' => '2027', 'name' => "Zeile\nzwei", 'size' => '4']] as $i => $fields) {
        $b->refreshCsrf();
        same(422, $b->post('matchplay-season', $fields)->status, "case $i");
    }
    same(0, (int) $w->value('SELECT COUNT(*) FROM matchplay_seasons'));
    $b->refreshCsrf();
    same(302, $b->post('matchplay-season', ['year' => '2027', 'name' => 'Matchplay 2027', 'size' => '4'])->status);
    $b->refreshCsrf();
    same(422, $b->post('matchplay-season', ['year' => '2027', 'name' => 'Noch einmal', 'size' => '4'])->status);
    same(1, (int) $w->value('SELECT COUNT(*) FROM matchplay_seasons'));
});

test('pairings: only active members, no member twice, only in the first round', function () {
    $w = new World();
    $b = $w->browser()->loginAs(CAPTAIN);
    $b->get('matchplay-admin');
    $b->refreshCsrf();
    $b->post('matchplay-season', ['year' => '2027', 'name' => 'Matchplay 2027', 'size' => '4']);
    $season = (int) $w->value('SELECT MAX(id) FROM matchplay_seasons');
    [$one, $two] = array_column($w->rows('SELECT id FROM matchplay_matches WHERE season_id = ? AND round = 1 ORDER BY position', [$season]), 'id');
    $final = (int) $w->value('SELECT id FROM matchplay_matches WHERE season_id = ? AND round = 2', [$season]);
    $pair = fn (int $m, $a, $bb) => (function () use ($w, $b, $m, $a, $bb) {
        $b->refreshCsrf();
        return $b->post('matchplay-pairing', ['player_a' => (string) $a, 'player_b' => (string) $bb, 'version' => matchVersion($w, $m)], ['id' => $m]);
    })();
    same(422, $pair($one, mid($w, MEMBER), mid($w, MEMBER))->status, 'the same person against themselves');
    same(422, $pair($one, mid($w, MEMBER), mid($w, LEFT))->status, 'a member who has left');
    same(422, $pair($one, mid($w, MEMBER), mid($w, DORMANT))->status, 'a dormant member');
    same(422, $pair($one, mid($w, MEMBER), 99999)->status, 'nobody');
    same(404, $pair($final, mid($w, MEMBER), mid($w, MEMBER2))->status, 'the final is filled by results');
    same(302, $pair($one, mid($w, MEMBER), mid($w, MEMBER2))->status);
    same(422, $pair($two, mid($w, MEMBER), mid($w, EDITOR))->status, 'already in another match');
    same(302, $pair($two, mid($w, EDITOR), mid($w, BOARD))->status);
    same([mid($w, MEMBER), mid($w, MEMBER2)], array_map('intval', array_values($w->row('SELECT player_a, player_b FROM matchplay_matches WHERE id = ?', [$one]))));
    same(2, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_pairing'"), 'both pairings are logged');
});

test('only the two players report, and only with both players set', function () {
    $w = new World();
    $s = seasonOf4($w);
    $a = mid($w, MEMBER);
    same(404, report($w, $w->browser()->loginAs(CAPTAIN), $s['first'], $a)->status, 'a captain who does not play');
    same(404, report($w, $w->browser()->loginAs(EDITOR), $s['first'], $a)->status, 'a player of another match');
    same(404, report($w, $w->browser()->loginAs(MEMBER), $s['final'], $a)->status, 'the final has no players yet');
    $res = report($w, $w->browser()->loginAs(MEMBER), $s['first'], $a);
    same(302, $res->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['gemeldet', $a, '3&2', $a, $w->now], [$m['status'], (int) $m['winner_id'], $m['result'], (int) $m['reported_by'], (int) $m['reported_at']]);
    same(409, report($w, $w->browser()->loginAs(MEMBER2), $s['first'], mid($w, MEMBER2))->status, 'a second report does not replace the first');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_report'"));
});

test('the winner must be one of the two players', function () {
    $w = new World();
    $s = seasonOf4($w);
    same(422, report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, EDITOR))->status);
    same(422, report($w, $w->browser()->loginAs(MEMBER), $s['first'], 0)->status);
    same('offen', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('results are accepted only in valid match play notation', function () {
    same('3&2', Edg\Matchplay::result(['result_type' => 'nm', 'n' => '3', 'm' => '2']));
    same('10&8', Edg\Matchplay::result(['result_type' => 'nm', 'n' => '10', 'm' => '8']));
    same('2&1', Edg\Matchplay::result(['result_type' => 'nm', 'n' => '2', 'm' => '1']));
    same('1 auf', Edg\Matchplay::result(['result_type' => 'up', 'up' => '1']));
    same('2 auf', Edg\Matchplay::result(['result_type' => 'up', 'up' => '2']));
    same('19. Loch', Edg\Matchplay::result(['result_type' => 'extra', 'hole' => '19']));
    same('36. Loch', Edg\Matchplay::result(['result_type' => 'extra', 'hole' => '36']));
    foreach ([
        ['nm', ['n' => '3', 'm' => '3']], ['nm', ['n' => '2', 'm' => '3']], ['nm', ['n' => '11', 'm' => '1']], ['nm', ['n' => '10', 'm' => '9']],
        ['nm', ['n' => '0', 'm' => '0']], ['nm', ['n' => '3', 'm' => '0']], ['nm', ['n' => '', 'm' => '2']], ['nm', ['n' => '3.5', 'm' => '2']], ['nm', ['n' => '-3', 'm' => '2']],
        ['up', ['up' => '3']], ['up', ['up' => '0']], ['extra', ['hole' => '18']], ['extra', ['hole' => '37']], ['extra', ['hole' => 'x']], ['kaputt', []],
    ] as [$type, $fields]) {
        same(null, Edg\Matchplay::result(['result_type' => $type] + $fields), $type . ' ' . json_encode($fields));
    }
});

test('the opponent confirms or disputes, nobody else, and never the own report', function () {
    $w = new World();
    $s = seasonOf4($w);
    $a = mid($w, MEMBER);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], $a);
    same(409, confirmResult($w, $w->browser()->loginAs(MEMBER), $s['first'])->status, 'the reporter');
    same(404, confirmResult($w, $w->browser()->loginAs(EDITOR), $s['first'])->status, 'someone else');
    same(302, confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first'])->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['bestaetigt', $w->now], [$m['status'], (int) $m['confirmed_at']]);
    same(409, confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first'], 'widersprechen', 'Doch nicht')->status, 'too late');
});

test('a dispute needs a reason and blocks until the captain decides', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    $b = $w->browser()->loginAs(MEMBER2);
    same(422, confirmResult($w, $b, $s['first'], 'widersprechen', '')->status, 'no reason');
    same(422, confirmResult($w, $b, $s['first'], 'widersprechen', str_repeat('x', 301))->status, 'too long');
    same(302, confirmResult($w, $b, $s['first'], 'widersprechen', 'Loch 12 war geteilt.')->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['strittig', 'Loch 12 war geteilt.'], [$m['status'], $m['dispute_reason']]);
});

test('the captain releases, the winner moves up, and a second release is refused', function () {
    $w = new World();
    $s = seasonOf4($w);
    $a = mid($w, MEMBER);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], $a);
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first']);
    $cap = $w->browser()->loginAs(CAPTAIN);
    same(302, decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) $a])->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['freigegeben', mid($w, CAPTAIN), 0, $w->now], [$m['status'], (int) $m['released_by'], (int) $m['released_auto'], (int) $m['released_at']]);
    $final = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['final']]);
    same([$a, null], [(int) $final['player_a'], $final['player_b']], 'slot a of the final');
    same(409, decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) $a])->status, 'already released');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_release'"));
    // second semi final: the winner takes slot b
    report($w, $w->browser()->loginAs(EDITOR), $s['second'], mid($w, EDITOR), ['result_type' => 'up', 'up' => '1']);
    confirmResult($w, $w->browser()->loginAs(BOARD), $s['second']);
    decide($w, $cap, $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR), 'result_type' => 'up', 'up' => '1']);
    $final = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['final']]);
    same([$a, mid($w, EDITOR)], [(int) $final['player_a'], (int) $final['player_b']]);
    // the final can now be played, and releasing it ends the season
    report($w, $w->browser()->loginAs(MEMBER), $s['final'], $a, ['result_type' => 'extra', 'hole' => '20']);
    same('gemeldet', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['final']]));
    confirmResult($w, $w->browser()->loginAs(EDITOR), $s['final']);
    same(302, decide($w, $cap, $s['final'], 'freigeben', ['winner' => (string) $a, 'result_type' => 'extra', 'hole' => '20'])->status);
    same('20. Loch', $w->value('SELECT result FROM matchplay_matches WHERE id = ?', [$s['final']]));
});

test('the captain decides a dispute and may set the result herself', function () {
    $w = new World();
    $s = seasonOf4($w);
    $a = mid($w, MEMBER); $bb = mid($w, MEMBER2);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], $a);
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first'], 'widersprechen', 'Doch Neumann.');
    $cap = $w->browser()->loginAs(CAPTAIN);
    same(302, decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) $bb, 'result_type' => 'up', 'up' => '2'])->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['freigegeben', $bb, '2 auf'], [$m['status'], (int) $m['winner_id'], $m['result']]);
    same($bb, (int) $w->value('SELECT player_a FROM matchplay_matches WHERE id = ?', [$s['final']]));
    // nobody reported at all: the captain enters it
    same(302, decide($w, $cap, $s['second'], 'freigeben', ['winner' => (string) mid($w, BOARD)])->status);
    same('freigegeben', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['second']]));
});

test('the captain rejects a report and the match is open again', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first']);
    $cap = $w->browser()->loginAs(CAPTAIN);
    same(302, decide($w, $cap, $s['first'], 'zurueckweisen')->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['offen', null, null, null, null], [$m['status'], $m['winner_id'], $m['result'], $m['reported_at'], $m['confirmed_at']]);
    same(302, report($w, $w->browser()->loginAs(MEMBER2), $s['first'], mid($w, MEMBER2))->status, 'it can be reported again');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_reject'"));
});

test('a released match cannot be rejected, reported or paired again', function () {
    $w = new World();
    $s = seasonOf4($w);
    $cap = $w->browser()->loginAs(CAPTAIN);
    decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) mid($w, MEMBER)]);
    same(409, decide($w, $cap, $s['first'], 'zurueckweisen')->status);
    same(409, report($w, $w->browser()->loginAs(MEMBER2), $s['first'], mid($w, MEMBER2))->status);
    $cap->refreshCsrf();
    same(409, $cap->post('matchplay-pairing', ['player_a' => (string) mid($w, MEMBER), 'player_b' => (string) mid($w, EDITOR), 'version' => matchVersion($w, $s['first'])], ['id' => $s['first']])->status);
});

test('a match changed meanwhile is not moved on an old version', function () {
    $w = new World();
    $s = seasonOf4($w);
    $b = $w->browser()->loginAs(MEMBER);
    $b->refreshCsrf();
    $old = matchVersion($w, $s['first']);
    report($w, $w->browser()->loginAs(MEMBER2), $s['first'], mid($w, MEMBER2));
    same(409, $b->post('matchplay-report', resultForm(['winner' => (string) mid($w, MEMBER), 'version' => $old]), ['id' => $s['first']])->status);
    same(mid($w, MEMBER2), (int) $w->value('SELECT winner_id FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('players see their matches and the opponent', function () {
    $w = new World();
    $s = seasonOf4($w);
    $page = $w->browser()->loginAs(MEMBER)->get('my-matchplay');
    same(200, $page->status);
    contains('Halbfinale', $page->body);
    contains($w->member(MEMBER2)['last_name'], $page->body, 'the opponent');
    lacks($w->member(EDITOR)['last_name'], $page->body, 'a player of another match');
    $none = $w->browser()->loginAs(CAPTAIN)->get('my-matchplay');
    same(200, $none->status);
    contains('nicht in einer Partie', $none->body);
});

test('the captain overview lists the waiting reports first', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    $page = $w->browser()->loginAs(CAPTAIN)->get('matchplay-admin');
    same(200, $page->status);
    contains('Wartet auf Freigabe', $page->body);
    contains('Matchplay 2027', $page->body);
});

test('matches are in the data export of the players, not of others', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    $mine = $w->browser()->loginAs(MEMBER)->post('profile-export');
    same(200, $mine->status);
    contains('Matchplay-Partien', $mine->body);
    contains('3&amp;2', $mine->body, 'the reported result');
    $other = $w->browser()->loginAs(ADMIN2)->post('profile-export')->body;
    lacks('3&amp;2', $other, 'the result of others');
    lacks('Neumann', $mine->body, 'the opponent is another person');
});

test('the winners of an eight player bracket move to the right places in every round', function () {
    $w = new World();
    $cap = $w->browser()->loginAs(CAPTAIN);
    $cap->get('matchplay-admin');
    $cap->refreshCsrf();
    $cap->post('matchplay-season', ['year' => '2028', 'name' => 'Matchplay 2028', 'size' => '8']);
    $season = (int) $w->value('SELECT MAX(id) FROM matchplay_seasons');
    $ids = array_map('intval', array_column($w->rows("SELECT id FROM members WHERE status = 'aktiv' ORDER BY id LIMIT 8"), 'id'));
    same(8, count($ids));
    $first = array_column($w->rows('SELECT id FROM matchplay_matches WHERE season_id = ? AND round = 1 ORDER BY position', [$season]), 'id');
    foreach ($first as $i => $match) {
        $cap->refreshCsrf();
        same(302, $cap->post('matchplay-pairing', ['player_a' => (string) $ids[$i * 2], 'player_b' => (string) $ids[$i * 2 + 1], 'version' => matchVersion($w, (int) $match)], ['id' => $match])->status);
    }
    // the first player wins every match of the first round
    foreach ($first as $i => $match) same(302, decide($w, $cap, (int) $match, 'freigeben', ['winner' => (string) $ids[$i * 2]])->status);
    $second = $w->rows('SELECT * FROM matchplay_matches WHERE season_id = ? AND round = 2 ORDER BY position', [$season]);
    same([[$ids[0], $ids[2]], [$ids[4], $ids[6]]], array_map(fn ($m) => [(int) $m['player_a'], (int) $m['player_b']], $second), 'matches 1+2 and 3+4 meet');
    // the second semi final goes to slot b of the final
    same(302, decide($w, $cap, (int) $second[1]['id'], 'freigeben', ['winner' => (string) $ids[6]])->status);
    same(302, decide($w, $cap, (int) $second[0]['id'], 'freigeben', ['winner' => (string) $ids[0]])->status);
    $final = $w->row('SELECT * FROM matchplay_matches WHERE season_id = ? AND round = 3', [$season]);
    same([$ids[0], $ids[6]], [(int) $final['player_a'], (int) $final['player_b']], 'slot a from match 1, slot b from match 2');
    same(1, (int) $w->value('SELECT COUNT(*) FROM matchplay_matches WHERE season_id = ? AND round = 3', [$season]));
});

test('a sixteen player bracket has the right rounds and positions', function () {
    $w = new World();
    $cap = $w->browser()->loginAs(CAPTAIN);
    $cap->get('matchplay-admin');
    $cap->refreshCsrf();
    $cap->post('matchplay-season', ['year' => '2029', 'name' => 'Matchplay 2029', 'size' => '16']);
    $season = (int) $w->value('SELECT MAX(id) FROM matchplay_seasons');
    same([8, 4, 2, 1], array_map(fn ($r) => (int) $w->value('SELECT COUNT(*) FROM matchplay_matches WHERE season_id = ? AND round = ?', [$season, $r]), [1, 2, 3, 4]));
    same(['Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale'], array_map(fn ($r) => Edg\Matchplay::roundName(16, $r), [1, 2, 3, 4]));
});

test('every step refuses an old version of the match', function () {
    $w = new World();
    $s = seasonOf4($w);
    $cap = $w->browser()->loginAs(CAPTAIN);
    $old = matchVersion($w, $s['first']);
    // somebody else changes the match: paired again by the captain
    $cap->refreshCsrf();
    same(302, $cap->post('matchplay-pairing', ['player_a' => (string) mid($w, MEMBER), 'player_b' => (string) mid($w, MEMBER2), 'version' => $old], ['id' => $s['first']])->status);
    same(409, report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER), ['version' => $old])->status, 'report');
    $cap->refreshCsrf();
    same(409, $cap->post('matchplay-pairing', ['player_a' => (string) mid($w, MEMBER), 'player_b' => (string) mid($w, MEMBER2), 'version' => $old], ['id' => $s['first']])->status, 'pairing');
    same(409, decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) mid($w, MEMBER), 'version' => $old])->status, 'release');
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    $seen = matchVersion($w, $s['first']);
    $other = $w->browser()->loginAs(MEMBER2);
    confirmResult($w, $other, $s['first'], 'bestaetigen');
    $other->refreshCsrf();
    same(409, $other->post('matchplay-confirm', ['aktion' => 'bestaetigen', 'version' => $seen], ['id' => $s['first']])->status, 'confirm on an old version');
    same(409, decide($w, $cap, $s['first'], 'zurueckweisen', ['version' => $seen])->status, 'reject on an old version');
    same('bestaetigt', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('a match that is not fully paired cannot be released', function () {
    $w = new World();
    $s = seasonOf4($w);
    $cap = $w->browser()->loginAs(CAPTAIN);
    same(409, decide($w, $cap, $s['final'], 'freigeben', ['winner' => (string) mid($w, MEMBER)])->status);
    same('offen', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['final']]));
});

test('a normal member and a board member without the right cannot reach the captain pages', function () {
    $w = new World();
    $s = seasonOf4($w);
    $b = $w->browser()->loginAs(MEMBER);
    same(403, $b->get('matchplay-admin')->status);
    $b->refreshCsrf();
    same(403, $b->post('matchplay-decide', resultForm(['aktion' => 'freigeben', 'winner' => (string) mid($w, MEMBER), 'version' => matchVersion($w, $s['first'])]), ['id' => $s['first']])->status);
    same('offen', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('the export names who won, as you or your opponent', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER2));
    $mine = $w->browser()->loginAs(MEMBER)->post('profile-export')->body;
    contains('Sieger', $mine);
    contains('Ihr Gegner', $mine);
    $theirs = $w->browser()->loginAs(MEMBER2)->post('profile-export')->body;
    contains('Sieger', $theirs);
    lacks('Ihr Gegner', preg_replace('/.*Matchplay-Partien/s', '', $theirs), 'the opponent won, not the one who looks');
});

/** A season of 4 where the first match is released with MEMBER as winner. */
function releasedFirst(World $w): array {
    $s = seasonOf4($w);
    $cap = $w->browser()->loginAs(CAPTAIN);
    same(302, decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) mid($w, MEMBER)])->status);
    return $s + ['cap' => $cap];
}
function slotsOf(World $w, int $match): array {
    $m = $w->row('SELECT player_a, player_b FROM matchplay_matches WHERE id = ?', [$match]);
    return [$m['player_a'] === null ? null : (int) $m['player_a'], $m['player_b'] === null ? null : (int) $m['player_b']];
}

test('a released result can be corrected: same winner, only the result', function () {
    $w = new World();
    $s = releasedFirst($w);
    $before = matchVersion($w, $s['final']);
    same(302, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER), 'result_type' => 'up', 'up' => '1'])->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['freigegeben', '1 auf', mid($w, MEMBER)], [$m['status'], $m['result'], (int) $m['winner_id']]);
    same($before, matchVersion($w, $s['final']), 'the next match is not touched');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_correct'"));
});

test('a result can be corrected even when the next round is already played, if the winner stays', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    decide($w, $s['cap'], $s['final'], 'freigeben', ['winner' => (string) mid($w, MEMBER)]);
    same(302, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER), 'result_type' => 'nm', 'n' => '5', 'm' => '4'])->status);
    same('5&4', $w->value('SELECT result FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('another winner replaces the place in the next round while that match is still open', function () {
    $w = new World();
    $s = releasedFirst($w);
    same([mid($w, MEMBER), null], slotsOf($w, $s['final']));
    $before = matchVersion($w, $s['final']);
    same(302, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER2)])->status);
    same(mid($w, MEMBER2), (int) $w->value('SELECT winner_id FROM matchplay_matches WHERE id = ?', [$s['first']]));
    same([mid($w, MEMBER2), null], slotsOf($w, $s['final']), 'the corrected winner takes the place');
    yes(matchVersion($w, $s['final']) !== $before, 'a form of the next match opened before is outdated');
});

test('another winner is refused once the next match has begun, and nothing changes', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    report($w, $w->browser()->loginAs(MEMBER), $s['final'], mid($w, MEMBER));
    same('gemeldet', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['final']]));
    $res = decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER2)]);
    same(409, $res->status);
    contains('nächste Partie', $res->body);
    same(mid($w, MEMBER), (int) $w->value('SELECT winner_id FROM matchplay_matches WHERE id = ?', [$s['first']]));
    same(mid($w, MEMBER), (int) $w->value('SELECT player_a FROM matchplay_matches WHERE id = ?', [$s['final']]));
});

test('a correction needs a valid result and a winner of the match, and a released match', function () {
    $w = new World();
    $s = releasedFirst($w);
    same(422, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, EDITOR)])->status, 'not a player of the match');
    same(422, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER), 'n' => '3', 'm' => '3'])->status, 'invalid result');
    same(409, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER), 'version' => '1'])->status, 'old version');
    same(409, decide($w, $s['cap'], $s['second'], 'korrigieren', ['winner' => (string) mid($w, EDITOR)])->status, 'a match that was not released');
});

test('a release can be withdrawn while the next match is open, the winner leaves the next round', function () {
    $w = new World();
    $s = releasedFirst($w);
    same(302, decide($w, $s['cap'], $s['first'], 'zuruecknehmen')->status);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['offen', null, null, null, null, 0], [$m['status'], $m['winner_id'], $m['result'], $m['released_by'], $m['released_at'], (int) $m['released_auto']]);
    same([null, null], slotsOf($w, $s['final']), 'the place in the next round is free again');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_revoke'"));
    same(302, report($w, $w->browser()->loginAs(MEMBER2), $s['first'], mid($w, MEMBER2))->status, 'the match can be played again');
});

test('a release cannot be withdrawn once the next match has begun, only from the back', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    decide($w, $s['cap'], $s['final'], 'freigeben', ['winner' => (string) mid($w, MEMBER)]);
    $res = decide($w, $s['cap'], $s['first'], 'zuruecknehmen');
    same(409, $res->status);
    contains('nächste Partie', $res->body);
    same('freigegeben', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
    // from the back: the final first, then the semi final
    same(302, decide($w, $s['cap'], $s['final'], 'zuruecknehmen')->status, 'the final has no next match');
    same(302, decide($w, $s['cap'], $s['first'], 'zuruecknehmen')->status);
    same('offen', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
    same([null, mid($w, EDITOR)], slotsOf($w, $s['final']), 'only the withdrawn place is free');
});

test('only a released match can be withdrawn', function () {
    $w = new World();
    $s = seasonOf4($w);
    $cap = $w->browser()->loginAs(CAPTAIN);
    same(409, decide($w, $cap, $s['first'], 'zuruecknehmen')->status);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    same(409, decide($w, $cap, $s['first'], 'zuruecknehmen')->status, 'reported is not released');
});

test('the captain overview offers the correction for released matches', function () {
    $w = new World();
    $s = releasedFirst($w);
    $page = $s['cap']->get('matchplay-admin');
    contains('Korrektur speichern', $page->body);
    contains('Freigabe zurücknehmen', $page->body);
});

test('the correction itself refuses a winner who does not play the match', function () {
    $w = new World();
    $s = releasedFirst($w);
    $version = (int) matchVersion($w, $s['first']);
    yes($w->app->matchplay->correct($s['first'], $version, mid($w, EDITOR), '3&2') !== null, 'refused');
    same(mid($w, MEMBER), (int) $w->value('SELECT winner_id FROM matchplay_matches WHERE id = ?', [$s['first']]));
    same((string) $version, matchVersion($w, $s['first']), 'nothing was written');
});

test('another winner is also refused when the next match is already released', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    decide($w, $s['cap'], $s['final'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    same(409, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER2)])->status);
    same(mid($w, MEMBER), (int) $w->value('SELECT winner_id FROM matchplay_matches WHERE id = ?', [$s['first']]));
    same(mid($w, EDITOR), (int) $w->value('SELECT winner_id FROM matchplay_matches WHERE id = ?', [$s['final']]));
});
