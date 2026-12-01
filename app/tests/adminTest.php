<?php
test('the administration page shows the open work in numbers', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $w->givePassword(MEMBER);
    invite($w, $b, MEMBER2);
    $without = (int) $w->value("SELECT COUNT(*) FROM members WHERE status IN ('aktiv', 'ruhend') AND password_hash IS NULL") - 1;
    $page = $b->get('admin')->body;
    contains('<h1>Verwaltung</h1>', $page);
    contains("<strong>$without</strong> Mitglieder ohne Passwort und ohne Einladung", $page);
    contains('<strong>1</strong> offene Einladungen', $page);
    contains('href="?r=members"', $page);
    contains('href="?r=members-invite"', $page);
});

test('the navigation leads board and admin to the administration, nobody else', function () {
    $w = new World();
    foreach ([BOARD, ADMIN] as $email) {
        $b = $w->browser()->loginAs($email);
        contains('href="?r=admin"', $b->get('home')->body);
        contains('href="?r=admin"', $b->get('profile')->body);
    }
    foreach ([MEMBER, EDITOR] as $email) lacks('href="?r=admin"', $w->browser()->loginAs($email)->get('home')->body, $email);
    // the captain manages tournaments there, but sees no member numbers
    $captain = $w->browser()->loginAs(CAPTAIN)->get('admin')->body;
    contains('href="?r=tournaments"', $captain);
    lacks('ohne Passwort und ohne Einladung', $captain);
});
