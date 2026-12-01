<?php
function importFile(World $w, Browser $b, string $csv) {
    $b->get('members-import');
    return $b->upload('members-import', 'datei', $csv);
}
function batchOf($res): string {
    if (!preg_match('/batch=(\d+)/', location($res), $m)) throw new Failure('no preview: ' . $res->status . ' ' . substr(strip_tags($res->body), 0, 300));
    return $m[1];
}
function applyImport(Browser $b, string $batch) {
    $b->get('members-import', ['batch' => $batch]);
    return $b->post('members-import-apply', ['batch' => $batch]);
}

test('a CSV from Excel is read with all column variants and creates the new members', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $csv = "\xEF\xBB\xBFID;Vorname;Nachname;E-Mail;Handicap;Eintrittsjahr;Status;Rolle;Turniere 2026\r\n"
        . "1;Erika;Muster;Erika.Muster@example.org;18,4;2019;aktiv;admin;3\r\n"
        . "2;Hans;Huber;hans.huber@example.org;;;;;\r\n\r\n";
    $batch = batchOf(importFile($w, $b, $csv));
    $page = $b->get('members-import', ['batch' => $batch])->body;
    contains('Muster', $page);
    contains('2 Mitglieder anlegen', $page);
    same('?r=members-import&angelegt=2', location(applyImport($b, $batch)));
    contains('2 Mitglieder angelegt.', $b->get('members-import', ['angelegt' => '2'])->body);
    $erika = $w->member('erika.muster@example.org');
    same(['mitglied', 'aktiv', '2019-01-01'], [$erika['role'], $erika['status'], $erika['joined_on']]);
    same([], $w->app->members->roles((int) $erika['id']));
    same([184, 'Import'], array_values(array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $w->row('SELECT hcpi_tenths, occasion FROM handicap_entries WHERE member_id = ?', [$erika['id']]))));
    $hans = $w->member('hans.huber@example.org');
    same(['aktiv', '2026-11-30'], [$hans['status'], $hans['joined_on']]);
    same(0, (int) $w->value('SELECT COUNT(*) FROM handicap_entries WHERE member_id = ?', [$hans['id']]));
    same('2 angelegt', $w->value("SELECT details FROM audit_log WHERE action = 'members_import'"));
    same(0, (int) $w->value('SELECT COUNT(*) FROM import_rows') + (int) $w->value('SELECT COUNT(*) FROM import_batches'));
});

test('Windows-1252, commas and other column names are understood', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $csv = mb_convert_encoding("Vorname,Nachname,Email,Telefon,Eintrittsdatum,Vorgabe\nJürgen,Größe,j.groesse@example.org,0170 1,15.03.2020,\"12,5\"\n", 'Windows-1252', 'UTF-8');
    $batch = batchOf(importFile($w, $b, $csv));
    contains('Größe', $b->get('members-import', ['batch' => $batch])->body);
    applyImport($b, $batch);
    $m = $w->member('j.groesse@example.org');
    same(['Jürgen', 'Größe', '0170 1', '2020-03-15'], [$m['first_name'], $m['last_name'], $m['phone'], $m['joined_on']]);
    same(125, (int) $w->value('SELECT hcpi_tenths FROM handicap_entries WHERE member_id = ?', [$m['id']]));
});

test('a missing column, an empty or a too big file is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $res = importFile($w, $b, "Vorname;Nachname\nA;B\n");
    same(422, $res->status);
    contains('Die Spalte „E-Mail“ fehlt in der ersten Zeile.', $res->body);
    $res = importFile($w, $b, '');
    same(422, $res->status);
    contains('Bitte eine CSV-Datei auswählen.', $res->body);
    $rows = "Vorname;Nachname;E-Mail\n";
    for ($i = 0; $i < 2001; $i++) $rows .= "A;B;a$i@example.org\n";
    $res = importFile($w, $b, $rows);
    same(422, $res->status);
    contains('Die Datei ist zu groß (höchstens 1 MB und 2000 Zeilen).', $res->body);
    same(422, importFile($w, $b, "Vorname;Nachname;E-Mail\n" . str_repeat('x', 1024 * 1024))->status);
    same(0, (int) $w->value('SELECT COUNT(*) FROM import_batches'));
});

test('faulty rows are named with their line and none of them is created', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $csv = "Vorname;Nachname;E-Mail;Status;Handicap;Eintrittsjahr\n"
        . "Gut;Zeile;gut@example.org;ruhend;-2,0;2001\n"
        . "Ohne;Adresse;keine-adresse;;;\n"
        . "Falscher;Status;fs@example.org;weg;;\n"
        . "Zu;Hoch;zh@example.org;;99;\n"
        . "Doppelt;Eins;gut@example.org;;;\n"
        . "Kein;Datum;kd@example.org;;;31.02.2020\n"
        . ";Ohne Vorname;ov@example.org;;;\n";
    $batch = batchOf(importFile($w, $b, $csv));
    $page = $b->get('members-import', ['batch' => $batch])->body;
    foreach (['Zeile 3', 'Keine gültige E-Mail-Adresse.', 'Zeile 4', 'Status muss aktiv, ruhend oder ausgetreten sein.',
              'Zeile 5', 'Handicap nicht lesbar (zum Beispiel 18,4).', 'Zeile 6', 'Diese Adresse steht weiter oben schon.',
              'Zeile 7', 'Eintritt nicht lesbar (Jahr oder TT.MM.JJJJ).',
              'Zeile 8', 'Bitte einen Vornamen angeben (höchstens 60 Zeichen).', '1 Mitglieder anlegen'] as $text) contains($text, $page);
    applyImport($b, $batch);
    same(31, (int) $w->value('SELECT COUNT(*) FROM members'));
    $gut = $w->member('gut@example.org');
    same(['ruhend', '2001-01-01'], [$gut['status'], $gut['joined_on']]);
    same(-20, (int) $w->value('SELECT hcpi_tenths FROM handicap_entries WHERE member_id = ?', [$gut['id']]));
});

test('existing addresses stay unchanged and show what differs', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $before = $w->member(MEMBER);
    $batch = batchOf(importFile($w, $b, "Vorname;Nachname;E-Mail;Status\nAndreas;Berger;" . MEMBER . ";ruhend\n"));
    $page = $b->get('members-import', ['batch' => $batch])->body;
    contains('schon vorhanden', $page);
    contains('Abweichend: Vorname, Status', $page);
    lacks('Mitglieder anlegen</button>', $page);
    applyImport($b, $batch);
    same($before, $w->member(MEMBER));
});

test('a preview belongs to its uploader and expires after an hour', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $batch = batchOf(importFile($w, $b, "Vorname;Nachname;E-Mail\nA;B;ab@example.org\n"));
    $admin = $w->browser()->loginAs(ADMIN);
    same(410, $admin->get('members-import', ['batch' => $batch])->status);
    same(410, $admin->post('members-import-apply', ['batch' => $batch])->status);
    $w->wait(3601);
    $res = $b->get('members-import', ['batch' => $batch]);
    same(410, $res->status);
    contains('Diese Vorschau ist abgelaufen. Bitte laden Sie die Datei noch einmal hoch.', $res->body);
    $b->get('members-import');
    same(410, $b->post('members-import-apply', ['batch' => $batch])->status);
    same(30, (int) $w->value('SELECT COUNT(*) FROM members'));
});

test('review: a file with addresses the prototype does not allow is refused and nothing of it is stored', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $res = importFile($w, $b, "Vorname;Nachname;E-Mail;Telefon\nEchte;Person;echte.person@gmail.com;0170 123\nGut;Zeile;gut@example.org;\n");
    same(422, $res->status);
    contains('1 Zeilen haben Adressen, die im Prototyp nicht erlaubt sind (nur @example.org). Nichts wurde gespeichert.', $res->body);
    lacks('echte.person', $res->body);
    same(0, (int) $w->value('SELECT COUNT(*) FROM import_rows'));
});

test('review: an expired preview is deleted with the next form sent by anyone', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    batchOf(importFile($w, $b, "Vorname;Nachname;E-Mail\nA;B;ab@example.org\n"));
    $w->wait(3601);
    $w->browser()->requestReset(MEMBER);
    same(0, (int) $w->value('SELECT COUNT(*) FROM import_rows') + (int) $w->value('SELECT COUNT(*) FROM import_batches'));
});
