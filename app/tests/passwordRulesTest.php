<?php
test('password rules accept a short sentence and name the first broken rule', function () {
    $m = ['email' => 'a.berger@example.org', 'first_name' => 'A.', 'last_name' => 'Berger'];
    same(null, Edg\Passwords::problem('Abschlag am Sonntag 9', 'Abschlag am Sonntag 9', $m));
    same(null, Edg\Passwords::problem(' Grüne Wiese ', ' Grüne Wiese ', $m));
    $long = 'Das Passwort ist zu lang. Erlaubt sind höchstens 64 Zeichen, bei vielen Umlauten etwas weniger.';
    $weak = 'Dieses Passwort ist zu leicht zu erraten. Bitte wählen Sie ein anderes.';
    foreach ([
        ['kurz', 'Das Passwort braucht mindestens 12 Zeichen.'],
        [str_repeat('Ab1-', 16) . 'x', $long],           // 65 characters
        [str_repeat('ä', 37), $long],                     // 37 characters, 74 bytes
        ['Passwort2026!!', $weak], ['Dribbdebach 2026', $weak],
        ['123456789012', $weak], ['aaaaaaaaaaaa', $weak],
        ['Berger im Glück 2026', 'Das Passwort darf Ihren Namen oder Ihre E-Mail-Adresse nicht enthalten.'],
    ] as [$pw, $expected]) same($expected, Edg\Passwords::problem($pw, $pw, $m), $pw);
    same('Die beiden Eingaben stimmen nicht überein.', Edg\Passwords::problem('Abschlag am Sonntag 9', 'Abschlag am Sonntag 8', $m));
});

test('hashes are bcrypt with the configured cost and know when to be renewed', function () {
    $h = Edg\Passwords::hash('Abschlag am Sonntag 9', ['cost' => 4]);
    same('2y', password_get_info($h)['algo']);
    same(4, password_get_info($h)['options']['cost']);
    yes(password_verify('Abschlag am Sonntag 9', $h));
    same(false, Edg\Passwords::needsRehash($h, ['cost' => 4]));
    same(true, Edg\Passwords::needsRehash($h, ['cost' => 5]));
});

test('password_cost is optional and only accepted from 4 to 31', function () {
    same(['cost' => 4], (new World())->app->config->passwordOptions());
    foreach ([null, 3, 32, '12'] as $cost) {
        $w = new World();
        if ($cost === null) unset($w->config['password_cost']); else $w->config['password_cost'] = $cost;
        $w->boot();
        same([], $w->app->config->passwordOptions(), var_export($cost, true));
    }
});

test('review: control characters and broken UTF-8 are refused', function () {
    $m = ['email' => 'a.berger@example.org', 'first_name' => 'A.', 'last_name' => 'Berger'];
    foreach (["x\0Abschlag am Sonntag", "Abschlag am\tSonntag 9", "Abschlag am Sonntag \xC3"] as $pw) {
        same('Das Passwort enthält Zeichen, die nicht erlaubt sind.', Edg\Passwords::problem($pw, $pw, $m), bin2hex($pw));
    }
});
