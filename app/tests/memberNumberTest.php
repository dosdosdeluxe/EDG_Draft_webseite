<?php
// The club's member number: optional, unique when given, kept by the board, read by the import.

test('the board sets, changes and clears the member number, a wrong or taken one is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    same(302, saveMember($w, $b, MEMBER, ['member_no' => 'V-1042'])->status);
    same('V-1042', $w->member(MEMBER)['member_no']);
    contains('value="V-1042"', $b->get('member', ['id' => $w->member(MEMBER)['id']])->body);

    $before = $w->member(MEMBER)['version'];
    $res = saveMember($w, $b, MEMBER2, ['member_no' => 'V-1042']);
    same(422, $res->status);
    contains('schon zu einem anderen Mitglied', $res->body);
    same(null, $w->member(MEMBER2)['member_no']);

    same(422, saveMember($w, $b, MEMBER2, ['member_no' => 'mit Leerzeichen'])->status);
    same(422, saveMember($w, $b, MEMBER2, ['member_no' => str_repeat('1', 21)])->status);
    same(null, $w->member(MEMBER2)['member_no']);

    same(302, saveMember($w, $b, MEMBER, ['member_no' => ''])->status);
    same(null, $w->member(MEMBER)['member_no']);
    yes($before !== null, 'version existed');
});

test('the member number is only for the board, never for a member', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $b->refreshCsrf();
    $res = $b->post('member-save', ['member_no' => 'V-9', 'first_name' => 'A', 'last_name' => 'B', 'email' => MEMBER, 'phone' => '', 'joined_on' => '2020-01-01', 'status' => 'aktiv', 'version' => '1'], ['id' => $w->member(MEMBER)['id']]);
    same(403, $res->status);
    same(null, $w->member(MEMBER)['member_no']);
});

test('the import reads the member number and shows a taken one as a faulty row', function () {
    $w = new World();
    $w->app->db->exec("UPDATE members SET member_no = 'V-7' WHERE email = ?", [MEMBER]);
    $b = $w->browser()->loginAs(BOARD);
    $csv = "Vorname;Nachname;E-Mail;Mitgliedsnummer\r\n"
        . "Erika;Muster;erika.muster@example.org;V-100\r\n"
        . "Hans;Huber;hans.huber@example.org;V-7\r\n";
    $batch = batchOf(importFile($w, $b, $csv));
    $page = $b->get('members-import', ['batch' => $batch])->body;
    contains('1 Mitglied anlegen', $page);
    contains('V-7', $page);
    applyImport($b, $batch);
    same('V-100', $w->member('erika.muster@example.org')['member_no']);
    same(null, $w->value("SELECT id FROM members WHERE email = 'hans.huber@example.org'"));
});

test('the data export names the member number, the internal number is called so no more', function () {
    $w = new World();
    $w->app->db->exec("UPDATE members SET member_no = 'V-55' WHERE email = ?", [MEMBER]);
    $html = ownExport($w, MEMBER)->body;
    contains('Vereinsnummer', $html);
    contains('V-55', $html);
    contains('Interne Nummer', $html);
    lacks('>Mitgliedsnummer<', str_replace('Vereinsnummer', '', $html));
});

test('the member list as CSV ends with the member number', function () {
    $w = new World();
    $w->app->db->exec("UPDATE members SET member_no = 'V-55' WHERE email = ?", [MEMBER]);
    $b = $w->browser()->loginAs(BOARD);
    $b->refreshCsrf();
    $lines = explode("\r\n", substr($b->post('members-csv')->body, 3));
    yes(str_ends_with($lines[0], ';"Vorgabe";"Mitgliedsnummer"'), 'header: ' . $lines[0]);
    $berger = current(array_filter($lines, fn ($l) => str_contains($l, 'a.berger@example.org')));
    yes(str_ends_with($berger, ';"V-55"'), 'row: ' . $berger);
    $neumann = current(array_filter($lines, fn ($l) => str_contains($l, 'r.neumann@example.org')));
    yes(str_ends_with($neumann, ';""'), 'empty number: ' . $neumann);
});
