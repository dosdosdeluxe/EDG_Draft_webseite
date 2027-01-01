<?php
function chooseColors(Browser $b, string $profile) {
    $b->refreshCsrf();
    return $b->post('profile-colors', ['profil' => $profile]);
}

test('a member chooses a color profile and every page of the member area uses it', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same('?r=profile&ok=darstellung#darstellung', location(chooseColors($b, 'grau')));
    same('grau', $w->member(MEMBER)['color_profile']);
    foreach (['home', 'profile'] as $route) contains('data-profil="grau"', $b->get($route)->body, $route);
    contains('data-profil="klassisch"', $w->browser()->loginAs(MEMBER2)->get('home')->body);
    contains('data-profil="klassisch"', $w->browser()->get('login')->body);
    same(1, substr_count($b->get('home')->body, 'data-profil='));
});

test('unknown color profiles are refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    foreach (['pink', '', 'grau" onload="x'] as $bad) same(422, chooseColors($b, $bad)->status, $bad);
    same('klassisch', $w->member(MEMBER)['color_profile']);
});

test('the profile page offers the three profiles in words, the chosen one checked', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    chooseColors($b, 'modern');
    $page = $b->get('profile')->body;
    contains('name="profil" value="modern" checked', $page);
    foreach (['Klassisch', 'Grautöne', 'Modern'] as $label) contains($label, $page);
});

test('the color profile is part of the data export, in words', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    chooseColors($b, 'grau');
    $b->refreshCsrf();
    $html = $b->post('profile-export')->body;
    contains('Farbprofil', $html);
    contains('<td>Grautöne</td>', $html);
});
