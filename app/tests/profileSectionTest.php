<?php
// Testbericht Paket A, A8: after a save the member lands on the card he edited, and the note sits in that card.

test('saving the name lands on the data card and shows the note there', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same('?r=profile&ok=daten#daten', location(saveProfile($w, $b, MEMBER, ['first_name' => 'Andreas'])));
    $page = $b->get('profile', ['ok' => 'daten'])->body;
    $card = strpos($page, 'id="daten"');
    $note = strpos($page, 'Gespeichert.');
    $next = strpos($page, 'id="darstellung"');
    same(true, $card !== false && $note !== false && $next !== false);
    same(true, $card < $note && $note < $next);
});

test('an unknown section shows no note at all', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    lacks('Gespeichert.', $b->get('profile', ['ok' => 'quatsch'])->body);
    lacks('Gespeichert.', $b->get('profile', ['ok' => '1'])->body);
});

test('each card has its anchor, so a redirect can point at it', function () {
    $page = (new World())->browser()->loginAs(MEMBER)->get('profile')->body;
    foreach (['daten', 'darstellung', 'avatar', 'passwort', 'einwilligungen'] as $id) contains("id=\"$id\"", $page, $id);
});
