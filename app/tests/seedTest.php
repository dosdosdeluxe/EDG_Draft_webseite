<?php
test('seed data uses only example.org and has two test admins', function () {
    $w = new World();
    same(30, (int) $w->value('SELECT COUNT(*) FROM members'));
    same(0, (int) $w->value("SELECT COUNT(*) FROM members WHERE email NOT LIKE '%@example.org'"));
    same(2, (int) $w->value("SELECT COUNT(*) FROM members WHERE role = 'admin'"));
    same(2, (int) $w->value("SELECT COUNT(*) FROM member_roles WHERE role = 'admin'"));
    same(0, (int) $w->value("SELECT COUNT(*) FROM member_roles WHERE role = 'mitglied'"));
    yes((int) $w->value('SELECT COUNT(*) FROM handicap_entries') >= 60, 'history');
    yes((int) $w->value("SELECT COUNT(*) FROM consent_events WHERE action = 'widerrufen'") >= 1);
    same(124, (int) $w->value('SELECT hcpi_tenths FROM handicap_entries WHERE member_id = 1 ORDER BY valid_from DESC, id DESC LIMIT 1'));
});

test('bootstrap_admin_email adds one admin and a restart does not seed again', function () {
    $w = new World(['bootstrap_admin_email' => 'Ich@Real.Test']);
    same('admin', $w->member('ich@real.test')['role']);
    $w->boot();
    same(31, (int) $w->value('SELECT COUNT(*) FROM members'));
});

test('the schema version is recorded', function () {
    same(4, (int) (new World())->value('PRAGMA user_version'));
});
