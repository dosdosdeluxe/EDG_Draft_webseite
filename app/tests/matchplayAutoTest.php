<?php
// Matchplay, part 2: mails, the release after 24 hours, the reminder and the public bracket.
// Uses the helpers of matchplayTest.php (seasonOf4, report, confirmResult, decide, mid, releasedFirst, slotsOf).

function kindsTo(World $w, string $email): array { return array_column($w->mailsTo($email), 'kind'); }
function matchMails(World $w, string $email): array { return array_values(array_filter(kindsTo($w, $email), fn ($k) => str_starts_with($k, 'match_'))); }
function giveNames(World $w): void {
    foreach ([MEMBER => ['Andreas', 'Berger'], MEMBER2 => ['Rolf', 'Neumann'], EDITOR => ['Manfred', 'Schulz'], BOARD => ['Kurt', 'Petersen']] as $email => [$first, $last]) {
        $w->app->db->exec('UPDATE members SET first_name = ?, last_name = ? WHERE email = ?', [$first, $last, $email]);
    }
}
function nameConsent(World $w, string $email, string $action): void {
    $w->app->db->exec("INSERT INTO consent_events (member_id, kind, action, at, source, recorded_by, text_version) VALUES (?, 'name_ergebnisliste', ?, ?, 'verwaltung', ?, 'test')",
        [mid($w, $email), $action, $w->now, mid($w, ADMIN)]);
}
/** The first match is reported and confirmed; returns the time of the confirmation. */
function confirmedFirst(World $w, array $s): int {
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first']);
    return $w->now;
}

test('a release mails the winner and the loser, and the next opponent once he is known', function () {
    $w = new World();
    giveNames($w);
    $s = releasedFirst($w);
    same(['match_won'], matchMails($w, MEMBER));
    same(['match_lost'], matchMails($w, MEMBER2));
    same([], matchMails($w, EDITOR), 'the final has no opponent yet');
    $won = $w->lastMail(MEMBER);
    contains('Andreas', $won['body']);
    contains('Finale', $won['body']);
    contains('steht noch nicht fest', $won['body']);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    same(['match_won'], matchMails($w, EDITOR));
    same(['match_lost'], matchMails($w, BOARD));
    contains($w->member(MEMBER)['last_name'], $w->lastMail(EDITOR)['body'], 'the winner learns who waits in the final');
    same(['match_won', 'match_next'], matchMails($w, MEMBER), 'the one already in the final learns who he meets');
    contains($w->member(EDITOR)['last_name'], $w->lastMail(MEMBER)['body']);
});

test('the winner of the final is told so, and the loser thanked', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    decide($w, $s['cap'], $s['final'], 'freigeben', ['winner' => (string) mid($w, MEMBER), 'result_type' => 'up', 'up' => '1']);
    $mail = $w->lastMail(MEMBER);
    same('match_won', $mail['kind']);
    contains('1 auf', $mail['body']);
    contains('gewonnen', $mail['body']);
    same('match_lost', $w->lastMail(EDITOR)['kind']);
});

test('nobody who has left gets a mail, and a failing mail does not stop the release', function () {
    $w = new World();
    $s = seasonOf4($w);
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE email = ?", [MEMBER2]);
    same(302, decide($w, $w->browser()->loginAs(CAPTAIN), $s['first'], 'freigeben', ['winner' => (string) mid($w, MEMBER)])->status);
    same([], matchMails($w, MEMBER2));
    same(['match_won'], matchMails($w, MEMBER));
    same('freigegeben', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('a correction mails both players, and the next opponent when the winner changed', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    $mine = count($w->mailsTo(MEMBER));
    same(302, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER2)])->status);
    same('match_corrected', $w->lastMail(MEMBER)['kind']);
    same('match_corrected', $w->lastMail(MEMBER2)['kind']);
    same('match_next_changed', $w->lastMail(EDITOR)['kind'], 'he waits in the final for somebody else now');
    contains($w->member(MEMBER2)['last_name'], $w->lastMail(EDITOR)['body']);
    same($mine + 1, count($w->mailsTo(MEMBER)));
    // only the result changes: the two players hear of it, nobody else
    $editorMails = count($w->mailsTo(EDITOR));
    same(302, decide($w, $s['cap'], $s['first'], 'korrigieren', ['winner' => (string) mid($w, MEMBER2), 'result_type' => 'up', 'up' => '2'])->status);
    same($editorMails, count($w->mailsTo(EDITOR)));
    same('match_corrected', $w->lastMail(MEMBER2)['kind']);
});

test('taking a release back mails both players and the next opponent', function () {
    $w = new World();
    $s = releasedFirst($w);
    decide($w, $s['cap'], $s['second'], 'freigeben', ['winner' => (string) mid($w, EDITOR)]);
    same(302, decide($w, $s['cap'], $s['first'], 'zuruecknehmen')->status);
    same('match_revoked', $w->lastMail(MEMBER)['kind']);
    same('match_revoked', $w->lastMail(MEMBER2)['kind']);
    same('match_next_changed', $w->lastMail(EDITOR)['kind']);
    contains('nicht mehr fest', $w->lastMail(EDITOR)['body']);
});

test('a confirmed result is released by itself after 24 hours, on the next form sent', function () {
    $w = new World();
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    $w->now = $at + 24 * 3600 - 60;
    $w->browser()->loginAs(BOARD);
    same('bestaetigt', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]), 'not yet');
    $w->now = $at + 24 * 3600;
    $w->browser()->loginAs(BOARD);
    $m = $w->row('SELECT * FROM matchplay_matches WHERE id = ?', [$s['first']]);
    same(['freigegeben', 1, null, $w->now], [$m['status'], (int) $m['released_auto'], $m['released_by'], (int) $m['released_at']]);
    same([mid($w, MEMBER), null], slotsOf($w, $s['final']), 'the winner moved up');
    same(['match_won'], matchMails($w, MEMBER));
    same(['match_reported', 'match_lost'], matchMails($w, MEMBER2));
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'matchplay_release_auto'"));
    $w->browser()->loginAs(BOARD);
    same(['match_won'], matchMails($w, MEMBER), 'once only');
});

test('a disputed or unconfirmed result is never released by itself', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    report($w, $w->browser()->loginAs(EDITOR), $s['second'], mid($w, EDITOR));
    confirmResult($w, $w->browser()->loginAs(BOARD), $s['second'], 'widersprechen', 'Nein.');
    $w->now += 10 * 24 * 3600;
    $w->browser()->loginAs(CAPTAIN);
    same('gemeldet', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
    same('strittig', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['second']]));
});

test('a get request never releases anything', function () {
    $w = new World();
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    $b = $w->browser()->loginAs(BOARD);
    $w->now = $at + 40 * 3600;
    $before = $w->dump();
    $b->get('my-matchplay');
    $b->get('matchplay-admin');
    $w->browser()->get('matchplay');
    same($before, $w->dump(), 'reading changes nothing');
    same('bestaetigt', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('the captain is reminded after 12 hours, once, before the automatic release', function () {
    $w = new World();
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    $w->now = $at + 12 * 3600 - 60;
    $w->browser()->loginAs(BOARD);
    same([], matchMails($w, CAPTAIN), 'too early');
    $w->now = $at + 12 * 3600;
    $w->browser()->loginAs(BOARD);
    same(['match_reminder'], matchMails($w, CAPTAIN));
    contains('24 Stunden', $w->lastMail(CAPTAIN)['body']);
    $w->now = $at + 13 * 3600;
    $w->browser()->loginAs(BOARD);
    same(['match_reminder'], matchMails($w, CAPTAIN), 'once only');
    same('bestaetigt', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('a dispute is reminded too, and it says nothing about a release by itself', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first'], 'widersprechen', 'Loch 12.');
    $w->now += 13 * 3600;
    $w->browser()->loginAs(BOARD);
    same(['match_reminder'], matchMails($w, CAPTAIN));
    lacks('automatisch', $w->lastMail(CAPTAIN)['body']);
    contains('Widerspruch', $w->lastMail(CAPTAIN)['body']);
});

test('the reminder is not used up while nobody can receive it', function () {
    $w = new World();
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    $w->app->db->exec("DELETE FROM member_roles WHERE role IN ('spielfuehrer', 'vorstand', 'admin')");
    $w->now = $at + 13 * 3600;
    $w->browser()->loginAs(MEMBER);
    same(null, $w->value('SELECT reminded_at FROM matchplay_matches WHERE id = ?', [$s['first']]));
});

test('the public bracket shows initials without consent and the name with it', function () {
    $w = new World();
    giveNames($w);
    $s = releasedFirst($w);
    nameConsent($w, MEMBER, 'widerrufen');
    nameConsent($w, MEMBER2, 'erteilt');
    $res = $w->browser()->get('matchplay');
    same(200, $res->status);
    same([], $res->cookies, 'no cookie for a visitor');
    contains('Rolf N.', $res->body, 'with consent: first name and initial');
    contains('A. B.', $res->body, 'without consent: initials');
    lacks('Andreas', $res->body);
    lacks('Berger', $res->body);
    lacks('Neumann', $res->body);
    contains('Halbfinale', $res->body);
    contains('3&amp;2', $res->body, 'the released result');
});

test('the public bracket hides what is not released and never shows a dispute', function () {
    $w = new World();
    giveNames($w);
    $s = seasonOf4($w);
    foreach ([MEMBER, MEMBER2, EDITOR, BOARD] as $email) nameConsent($w, $email, 'erteilt');
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first'], 'widersprechen', 'Geheimer Grund 12.');
    report($w, $w->browser()->loginAs(EDITOR), $s['second'], mid($w, EDITOR), ['result_type' => 'nm', 'n' => '7', 'm' => '6']);
    $body = $w->browser()->get('matchplay')->body;
    contains('wartet auf Freigabe', $body);
    lacks('Geheimer Grund', $body);
    lacks('3&amp;2', $body, 'a reported result is not public');
    lacks('7&amp;6', $body);
    lacks($w->member(MEMBER)['email'], $body);
});

test('a confirmed result is public after 24 hours even before anything wrote it down', function () {
    $w = new World();
    giveNames($w);
    $s = seasonOf4($w);
    nameConsent($w, MEMBER, 'erteilt'); nameConsent($w, MEMBER2, 'erteilt');
    $at = confirmedFirst($w, $s);
    $w->now = $at + 24 * 3600 - 60;
    lacks('3&amp;2', $w->browser()->get('matchplay')->body);
    $w->now = $at + 24 * 3600;
    $before = $w->dump();
    contains('3&amp;2', $w->browser()->get('matchplay')->body, 'visible from the moment the rule applies');
    same($before, $w->dump(), 'reading did not write it down');
});

test('the public bracket without a season says so, and names an empty place as to follow', function () {
    $w = new World();
    contains('noch keine', $w->browser()->get('matchplay')->body);
    $s = seasonOf4($w);
    $body = $w->browser()->get('matchplay')->body;
    contains('folgt', $body);
});

test('the public bracket can show an older season', function () {
    $w = new World();
    $cap = $w->browser()->loginAs(CAPTAIN);
    $cap->get('matchplay-admin');
    foreach ([2027, 2028] as $year) { $cap->refreshCsrf(); $cap->post('matchplay-season', ['year' => (string) $year, 'name' => "Matchplay $year", 'size' => '4']); }
    $old = (int) $w->value('SELECT id FROM matchplay_seasons WHERE year = 2027');
    $latest = $w->browser()->get('matchplay')->body;
    contains('Matchplay 2028', $latest);
    contains('Matchplay 2027', $w->browser()->get('matchplay', ['saison' => (string) $old])->body);
    same(200, $w->browser()->get('matchplay', ['saison' => '99999'])->status, 'an unknown season shows the latest');
});

test('reporting mails the opponent with the result and the way to confirm it', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    same(['match_reported'], matchMails($w, MEMBER2));
    same([], matchMails($w, MEMBER), 'the reporter gets none');
    $mail = $w->lastMail(MEMBER2);
    contains('3&2', $mail['body']);
    contains('r=my-matchplay', $mail['body']);
    contains($w->member(MEMBER)['last_name'], $mail['body']);
});

test('a dispute tells the one who reported', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    confirmResult($w, $w->browser()->loginAs(MEMBER2), $s['first'], 'widersprechen', 'Loch 12 war geteilt.');
    same(['match_disputed'], matchMails($w, MEMBER));
    contains('Spielführer', $w->lastMail(MEMBER)['body']);
    contains('Loch 12 war geteilt.', $w->lastMail(MEMBER)['body']);
});

test('a rejected report tells both players that the match is open again', function () {
    $w = new World();
    $s = seasonOf4($w);
    report($w, $w->browser()->loginAs(MEMBER), $s['first'], mid($w, MEMBER));
    decide($w, $w->browser()->loginAs(CAPTAIN), $s['first'], 'zurueckweisen');
    same('match_rejected', $w->lastMail(MEMBER)['kind']);
    same('match_rejected', $w->lastMail(MEMBER2)['kind']);
});

test('one match that cannot be released does not hold back the others', function () {
    $w = new World();
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    report($w, $w->browser()->loginAs(EDITOR), $s['second'], mid($w, EDITOR));
    confirmResult($w, $w->browser()->loginAs(BOARD), $s['second']);
    // the place of the first winner in the final is taken: releasing the first match fails
    $w->app->db->exec('UPDATE matchplay_matches SET player_a = ? WHERE id = ?', [mid($w, BOARD), $s['final']]);
    $w->now += 25 * 3600;
    $w->browser()->loginAs(CAPTAIN);
    same('bestaetigt', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]), 'the broken one stays');
    same('freigegeben', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['second']]), 'the other one is released');
    same('match_won', $w->lastMail(EDITOR)['kind']);
});

test('the reminder is used up only when a mail was queued', function () {
    $w = new World(['mail' => ['mode' => 'off']]);
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    $w->now = $at + 13 * 3600;
    $w->browser()->loginAs(MEMBER);
    same(null, $w->value('SELECT reminded_at FROM matchplay_matches WHERE id = ?', [$s['first']]), 'mail is off, nothing was sent');
});

test('a reminder that was sent meanwhile is not sent twice', function () {
    $w = new World();
    $s = seasonOf4($w);
    $at = confirmedFirst($w, $s);
    $w->now = $at + 13 * 3600;
    $w->app->db->exec('UPDATE matchplay_matches SET reminded_at = ? WHERE id = ?', [$w->now - 60, $s['first']]);
    $w->browser()->loginAs(MEMBER);
    same([], matchMails($w, CAPTAIN));
});

test('a member who has left is shown with initials even if the consent was never withdrawn', function () {
    $w = new World();
    giveNames($w);
    $s = releasedFirst($w);
    nameConsent($w, MEMBER, 'erteilt');
    contains('Andreas B.', $w->browser()->get('matchplay')->body, 'a member with consent');
    $w->app->db->exec("UPDATE members SET status = 'ausgetreten' WHERE email = ?", [MEMBER]);
    $body = $w->browser()->get('matchplay')->body;
    lacks('Andreas', $body);
    contains('A. B.', $body);
});

test('the winner column uses the consent of the winner, not of the loser', function () {
    $w = new World();
    giveNames($w);
    $s = releasedFirst($w);
    nameConsent($w, MEMBER, 'widerrufen');
    nameConsent($w, MEMBER2, 'erteilt');
    $body = $w->browser()->get('matchplay')->body;
    contains('A. B. gewinnt 3&amp;2', $body, 'the winner has no consent: initials, although the loser allowed his name');
    lacks('Andreas B. gewinnt', $body);
});

test('a mail that fails after a release does not turn the release into an error page', function () {
    $w = new World();
    $s = seasonOf4($w);
    $cap = $w->browser()->loginAs(CAPTAIN);
    $cap->get('matchplay-admin');
    // the mailer cannot write: the outbox is gone
    $w->app->db->exec('DROP TABLE outbox');
    $res = decide($w, $cap, $s['first'], 'freigeben', ['winner' => (string) mid($w, MEMBER)]);
    same(302, $res->status);
    same('freigegeben', $w->value('SELECT status FROM matchplay_matches WHERE id = ?', [$s['first']]));
});
