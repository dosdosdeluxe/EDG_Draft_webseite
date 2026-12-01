<?php
function pickMotif(Browser $b, string $motif, array $query = []) {
    $b->refreshCsrf();
    return $b->post('profile-avatar', ['motiv' => $motif], $query);
}

test('a member picks a motif and sees it on the profile and the start page', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same('?r=profile&ok=1', location(pickMotif($b, 'pokal')));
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
    same('?r=profile&ok=1', location($b->post('profile-avatar-remove')));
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
