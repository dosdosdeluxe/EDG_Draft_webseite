<?php
test('identity changes need all rights of the target and at least one more', function () {
    $who = fn (string ...$roles) => ['roles' => $roles];
    $cases = [
        [['vorstand'], [], true], [['vorstand'], ['spielfuehrer'], true],
        [['vorstand'], ['redakteur'], false], [['vorstand'], ['vorstand'], false], [['vorstand'], ['admin'], false],
        [['vorstand', 'redakteur'], ['redakteur'], true], [['vorstand', 'redakteur'], ['vorstand'], true],
        [['vorstand', 'redakteur'], ['spielfuehrer'], true], [['vorstand', 'redakteur'], ['vorstand', 'redakteur'], false],
        [['redakteur'], ['spielfuehrer'], false], [['admin'], ['admin'], true],
    ];
    foreach ($cases as [$actor, $target, $expected]) {
        same($expected, Edg\Permissions::mayChangeIdentity($who(...$actor), $who(...$target)), implode('+', $actor) . ' on ' . implode('+', $target));
    }
    yes(Edg\Permissions::mayChangeIdentity($who('vorstand'), ['roles' => [], 'organizes' => true]), 'the temporary right does not count');
});

test('writing is allowed for editor, admin and an organizer, publishing never for the organizer', function () {
    foreach ([[['redakteur'], false, true, true], [['admin'], false, true, true], [['vorstand'], false, false, false],
              [[], true, true, false], [[], false, false, false]] as [$roles, $organizes, $write, $publish]) {
        $m = ['roles' => $roles, 'organizes' => $organizes];
        same([$write, $publish], [Edg\Permissions::allows($m, 'posts.write'), Edg\Permissions::allows($m, 'posts.publish')]);
    }
});
