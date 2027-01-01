<?php
// Testbericht Paket A, A10: the confirmation sits in the card of the tournament that was joined or left.

test('joining shows the confirmation in that tournament card, with name and date', function () {
    $w = new World();
    $t = newTournament($w, ['name' => 'Holy Mountain']);
    $b = $w->browser()->loginAs(MEMBER);
    same("?r=my-tournaments&ok=platz&t=$t#turnier-$t", location(joinTournament($b, $t)));
    $page = $b->get('my-tournaments', ['ok' => 'platz', 't' => $t])->body;
    $card = strpos($page, "id=\"turnier-$t\"");
    $note = strpos($page, 'Ihre Anmeldung für Holy Mountain am');
    same(true, $card !== false && $note !== false && $card < $note);
});

test('the confirmation appears once, inside the card', function () {
    $w = new World();
    $t = newTournament($w, ['name' => 'Holy Mountain']);
    $b = $w->browser()->loginAs(MEMBER);
    joinTournament($b, $t);
    $page = $b->get('my-tournaments', ['ok' => 'platz', 't' => $t])->body;
    same(1, substr_count($page, 'Ihre Anmeldung für Holy Mountain am'));
});

test('a tournament id that is not a number shows no confirmation', function () {
    $w = new World();
    $t = newTournament($w, ['name' => 'Holy Mountain']);
    $b = $w->browser()->loginAs(MEMBER);
    joinTournament($b, $t);
    lacks('Ihre Anmeldung für Holy Mountain', $b->get('my-tournaments', ['ok' => 'platz', 't' => 'abc'])->body);
    lacks('Ihre Anmeldung für Holy Mountain', $b->get('my-tournaments', ['ok' => 'platz'])->body);
});

test('leaving shows the cancellation in that card', function () {
    $w = new World();
    $t = newTournament($w, ['name' => 'Holy Mountain']);
    $b = $w->browser()->loginAs(MEMBER);
    joinTournament($b, $t);
    same("?r=my-tournaments&ok=abgesagt&t=$t#turnier-$t", location(leaveTournament($b, $t)));
    contains('Ihre Absage für Holy Mountain ist gespeichert.', $b->get('my-tournaments', ['ok' => 'abgesagt', 't' => $t])->body);
});
