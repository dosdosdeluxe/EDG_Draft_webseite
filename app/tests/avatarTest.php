<?php
function pickMotif(Browser $b, string $motif, array $query = []) {
    $b->refreshCsrf();
    return $b->post('profile-avatar', ['motiv' => $motif], $query);
}

test('a member picks a motif and sees it on the profile and the start page', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same('?r=profile&ok=avatar#avatar', location(pickMotif($b, 'pokal')));
    same('pokal', $w->value('SELECT motif FROM member_avatars WHERE member_id = ?', [$w->member(MEMBER)['id']]));
    $profile = $b->get('profile')->body;
    contains('data-motiv="pokal"', $profile);
    contains('name="motiv" value="pokal" checked', $profile);
    contains('data-motiv="pokal"', $b->get('home')->body);
    foreach (['Golfball', 'Fahne', 'Schläger', 'Golfcap', 'Fußball', 'Tor', 'Pfeife', 'Pokal'] as $name) contains($name, $profile);
});

test('an unknown motif is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same(422, pickMotif($b, 'krone')->status);
    same(0, (int) $w->value('SELECT COUNT(*) FROM member_avatars'));
});

test('without an avatar the initials show, and removing goes back to them', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    contains('app-avatar--initialen" aria-hidden="true">AB</span>', $b->get('profile')->body);
    lacks('Avatar entfernen', $b->get('profile')->body);
    pickMotif($b, 'fahne');
    $b->refreshCsrf();
    same('?r=profile&ok=avatar#avatar', location($b->post('profile-avatar-remove')));
    same(0, (int) $w->value('SELECT COUNT(*) FROM member_avatars'));
    contains('>AB</span>', $b->get('profile')->body);
});

test('a member only ever changes the own avatar', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $other = $w->member(MEMBER2)['id'];
    pickMotif($b, 'tor', ['id' => $other]);
    same(null, $w->value('SELECT motif FROM member_avatars WHERE member_id = ?', [$other]));
    same('tor', $w->value('SELECT motif FROM member_avatars WHERE member_id = ?', [$w->member(MEMBER)['id']]));
});

test('the motif is part of the data export, in words', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    pickMotif($b, 'schlaeger');
    $b->refreshCsrf();
    $html = $b->post('profile-export')->body;
    contains('<td>Schläger</td>', $html);
    lacks('<td>schlaeger</td>', $html);
});

test('every motif belongs to exactly one group', function () {
    $listed = array_merge(...array_values(Edg\Avatars::GROUPS));
    $keys = array_keys(Edg\Avatars::MOTIFS);
    sort($listed); sort($keys);
    same($keys, $listed);
    same(count($listed), count(array_unique($listed)), 'no motif twice');
    same(['Trikots', 'Fußball und Adler', 'Golf'], array_keys(Edg\Avatars::GROUPS));
    yes(count(Edg\Avatars::GROUPS['Trikots']) >= 12, 'at least twelve jerseys');
});

test('every motif draws well formed SVG without ids, scripts, images, links or text', function () {
    foreach (array_keys(Edg\Avatars::MOTIFS) as $key) {
        $svg = Edg\Avatars::svg($key);
        $doc = new DOMDocument();
        yes(@$doc->loadXML($svg), "$key is well formed");
        foreach ([' id=', '<image', '<text', 'href', '<script', 'style=', 'font'] as $bad) lacks($bad, $svg, $key);
        contains('aria-hidden="true"', $svg, $key);
        contains('viewBox="0 0 64 64"', $svg, $key);
    }
});

test('the jerseys keep to the pattern: their names say neither a club, a sponsor nor a year', function () {
    foreach (Edg\Avatars::GROUPS['Trikots'] as $key) {
        $label = Edg\Avatars::MOTIFS[$key];
        foreach (['Eintracht', 'Frankfurt', 'adidas', 'Nike', 'Minolta', 'Hoechst', 'Samsung', 'Indeed', 'Portas', 'Infotec', 'Remington', 'Krombacher', 'Alfa'] as $name) {
            lacks(strtolower($name), strtolower($label), $key);
        }
        same(0, preg_match('/\d{4}/', $label), "$key has no year in its name");
    }
});

test('the picker shows every group and every motif', function () {
    $w = new World();
    $html = $w->browser()->loginAs(MEMBER)->get('profile')->body;
    foreach (array_keys(Edg\Avatars::GROUPS) as $group) contains(htmlspecialchars($group, ENT_QUOTES, 'UTF-8'), $html, $group);
    same(count(Edg\Avatars::MOTIFS), substr_count($html, 'name="motiv"'));
    foreach (Edg\Avatars::MOTIFS as $label) contains(htmlspecialchars($label, ENT_QUOTES, 'UTF-8'), $html, $label);
});

test('every motif can be picked and shows on the start page', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    foreach (array_keys(Edg\Avatars::MOTIFS) as $key) {
        same(302, pickMotif($b, $key)->status, $key);
        same($key, $w->value('SELECT motif FROM member_avatars WHERE member_id = ?', [$w->member(MEMBER)['id']]), $key);
        contains('data-motiv="' . $key . '"', $b->get('home')->body, $key);
    }
});

test('the motifs that existed before are still there under the same names', function () {
    foreach (['golfball', 'fahne', 'schlaeger', 'golfcap', 'fussball', 'tor', 'pfeife', 'pokal'] as $key) yes(isset(Edg\Avatars::MOTIFS[$key]), $key);
});

test('a stored motif that the app does not know any more shows the initials, not an error page', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $w->app->db->exec("INSERT OR REPLACE INTO member_avatars (member_id, motif, image, updated_at) VALUES (?, 'gibt-es-nicht', NULL, 5)", [$w->member(MEMBER)['id']]);
    foreach (['home', 'profile'] as $route) {
        $res = $b->get($route);
        same(200, $res->status, $route);
        lacks('data-motiv="gibt-es-nicht"', $res->body, $route);
        lacks('?r=avatar', $res->body, "$route shows no broken photo");
    }
    contains('app-avatar--initialen', $b->get('home')->body);
});
