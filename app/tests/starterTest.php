<?php
function setHcp(World $w, string $email, ?int $tenths): void {
    $id = $w->member($email)['id'];
    $w->app->db->exec('DELETE FROM handicap_entries WHERE member_id = ?', [$id]);
    if ($tenths !== null) $w->app->db->exec("INSERT INTO handicap_entries (member_id, valid_from, hcpi_tenths, occasion, recorded_by, recorded_at) VALUES (?, '2026-11-30', ?, 'Test', NULL, 1)", [$id, $tenths]);
}

test('the starter CSV has only players with a place, sorted by handicap, exactly in the format of the starter list tool', function () {
    $w = new World();
    $t = newTournament($w, ['capacity' => '4']);
    setHcp($w, MEMBER, 182);
    setHcp($w, MEMBER2, 95);
    setHcp($w, EDITOR, null);
    setHcp($w, ADMIN, -15);
    $w->app->db->exec("UPDATE members SET first_name = ? WHERE email = ?", ["M.;\t\"x\r\n", EDITOR]);
    foreach ([MEMBER, MEMBER2, EDITOR, ADMIN, BOARD] as $email) joinTournament($w->browser()->loginAs($email), $t);
    $captain = $w->browser()->loginAs(CAPTAIN);
    $captain->get('tournament', ['id' => $t]);
    $res = $captain->post('tournament-csv', [], ['id' => $t]);
    same(200, $res->status);
    same('text/csv; charset=UTF-8', $res->headers['Content-Type']);
    contains('attachment; filename="starterliste-2027-04-17.csv"', $res->headers['Content-Disposition']);
    same("Wagner, H.;;;-1.5;;;;;;\nNeumann, R.;;;9.5;;;;;;\nBerger, A.;;;18.2;;;;;;\nSchulz, M.x;;;;;;;;;\n", $res->body);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'starter_csv'"));
});

test('the member list counts the tournaments played this year and filters those without one', function () {
    $w = new World();
    $past = newTournament($w, ['name' => 'Frühjahr', 'play_date' => '2026-06-01', 'deadline_on' => '2026-05-25']);
    $coming = newTournament($w);
    $insert = "INSERT INTO entries (tournament_id, member_id, state, seq, registered_at) VALUES (?, ?, ?, ?, 1)";
    $w->app->db->exec($insert, [$past, $w->member(MEMBER)['id'], 'platz', 1]);
    $w->app->db->exec($insert, [$past, $w->member(MEMBER2)['id'], 'abgesagt', null]);
    $w->app->db->exec($insert, [$coming, $w->member(MEMBER2)['id'], 'platz', 1]);
    $b = $w->browser()->loginAs(BOARD);
    $page = $b->get('members')->body;
    contains('Turniere 2026', $page);
    yes((bool) preg_match('/data-member="' . $w->member(MEMBER)['id'] . '".*?<td class="gespielt">1<\/td>/s', $page), 'MEMBER played one');
    $none = $b->get('members', ['gespielt' => 'nein'])->body;
    contains('Neumann, R.', $none);
    lacks('Berger, A.', $none);
});
