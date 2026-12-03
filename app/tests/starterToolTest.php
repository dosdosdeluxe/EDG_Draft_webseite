<?php
// The starter list tool inside the members area: route "tournament-flights".

/** A tournament with MEMBER and MEMBER2 on a place, returns the tournament id. */
function flightsTournament(World $w, array $over = []): int {
    $t = newTournament($w, $over);
    setHcp($w, MEMBER, 182);
    setHcp($w, MEMBER2, 95);
    foreach ([MEMBER, MEMBER2] as $email) joinTournament($w->browser()->loginAs($email), $t);
    return $t;
}
function openFlights(Browser $captain, int $t): Edg\Response {
    $captain->get('tournament', ['id' => $t]);
    return $captain->post('tournament-flights', [], ['id' => $t]);
}
function startData(string $body): array {
    if (!preg_match('/<script type="application\/json" id="edg-start">(.*?)<\/script>/s', $body, $m)) throw new Failure('no start data in the page');
    return json_decode($m[1], true, 32, JSON_THROW_ON_ERROR);
}

test('the flights page hands the starter list tool the tournament and everybody with a place', function () {
    $w = new World();
    $t = flightsTournament($w);
    $res = openFlights($w->browser()->loginAs(CAPTAIN), $t);
    same(200, $res->status);
    same('text/html; charset=UTF-8', $res->headers['Content-Type']);
    same([
        'turnier' => ['id' => $t, 'name' => 'Eagle Tour Stop 1', 'datum' => '2027-04-17', 'ort' => 'Golfpark Gernsheim'],
        'csv' => "Neumann, R.;;;9.5;;;;;;\nBerger, A.;;;18.2;;;;;;\n",
    ], startData($res->body));
    contains('href="?r=tournament&amp;id=' . $t . '"', $res->body);
    lacks('<!--EDG-', $res->body, 'all placeholders filled');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'starter_flights'"));
    contains('Starterlisten-Tool geöffnet', ownExport($w, CAPTAIN)->body);
});

test('the tournament page offers the flights button, and a form without its token gets nothing', function () {
    $w = new World();
    $t = flightsTournament($w);
    $captain = $w->browser()->loginAs(CAPTAIN);
    contains('action="?r=tournament-flights&amp;id=' . $t . '"', $captain->get('tournament', ['id' => $t])->body);
    $res = $captain->post('tournament-flights', [], ['id' => $t], 'falsch');
    same(403, $res->status);
    lacks('edg-start', $res->body);
});

test('only the scripts of the tool may run on the flights page, other pages stay without script', function () {
    $w = new World();
    $t = flightsTournament($w);
    $captain = $w->browser()->loginAs(CAPTAIN);
    $res = openFlights($captain, $t);
    $csp = $res->headers['Content-Security-Policy'];
    // the first bare <script> is the tool, the two print windows write their own inside it
    yes((bool) preg_match('/<script>(.*?)<\/script>/s', $res->body, $tool), 'tool script');
    preg_match_all('/<script>(.*?)<\\\\\/script>/s', $tool[1], $print);
    same(2, count($print[1]), 'print scripts');
    $expected = array_values(array_unique(array_map(fn ($s) => "'sha256-" . base64_encode(hash('sha256', $s, true)) . "'", array_merge([$tool[1]], $print[1]))));
    yes((bool) preg_match('/(?:^|; )script-src ([^;]+)/', $csp, $m), 'script-src');
    $allowed = explode(' ', trim($m[1]));
    sort($expected); sort($allowed);
    same($expected, $allowed);
    foreach (["default-src 'none'", "form-action 'none'", "frame-ancestors 'none'", "base-uri 'none'"] as $part) contains($part, $csp);
    lacks("'unsafe-eval'", $csp);
    lacks('script-src', $captain->get('tournament', ['id' => $t])->headers['Content-Security-Policy']);
});

test('names cannot break out of the data block of the flights page', function () {
    $w = new World();
    $t = flightsTournament($w, ['name' => 'Cup </script><b>fett</b>']);
    $w->app->db->exec('UPDATE members SET last_name = ? WHERE email = ?', ['</script><img src=x onerror=alert(1)>', MEMBER]);
    $res = openFlights($w->browser()->loginAs(CAPTAIN), $t);
    same(200, $res->status);
    lacks('<img src=x', $res->body);
    lacks('<b>fett', $res->body);
    $data = startData($res->body);
    foreach ([$data['csv'], $data['turnier']['name']] as $value) {
        lacks('<', $value);
        lacks('>', $value);
    }
});

test('the shipped starter list tool carries no names, demo data or club texts', function () {
    $html = file_get_contents(__DIR__ . '/../starterliste/starterliste.html');
    foreach (['t-titel', 't-start-date', 't-stand-date', 't-stand-time', 't-spielform', 't-spielleitung', 't-platz'] as $id) {
        yes((bool) preg_match('/<input[^>]*id="' . $id . '"[^>]*>/', $html, $m), "field $id");
        yes(preg_match('/value="[^"]+"/', $m[0]) === 0, "field $id is prefilled");
    }
    foreach (['demoPlayers', 'demoHistory', 'load-demo-btn', 'Eintracht', 'Frankfurt'] as $word) lacks($word, $html);
});
