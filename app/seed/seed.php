<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Invented members from src/data/mitglieder.json. Runs once, inside the first migration. */
function seed(App $app): void {
    // in the upload package the file lies next to this script
    $file = is_file(__DIR__ . '/mitglieder.json') ? __DIR__ . '/mitglieder.json' : __DIR__ . '/../../src/data/mitglieder.json';
    $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $db = $app->db;

    $insert = function (array $m) use ($db, $app): void {
        $db->exec('INSERT INTO members (id, first_name, last_name, email, phone, joined_on, status, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$m['id'], $m['first_name'], $m['last_name'], $m['email'], $m['phone'], $m['joined_on'], $m['status'], $m['role']]);
        $id = $m['id'] ?? $db->lastId();
        if ($m['role'] !== 'mitglied') $db->exec('INSERT INTO member_roles (member_id, role) VALUES (?, ?)', [$id, $m['role']]);
        foreach ($m['handicaps'] as [$from, $tenths, $occasion]) {
            $db->exec('INSERT INTO handicap_entries (member_id, valid_from, hcpi_tenths, occasion, recorded_by, recorded_at) VALUES (?, ?, ?, ?, NULL, ?)',
                [$m['id'], $from, $tenths, $occasion, $app->now()]);
        }
        foreach ($m['consents'] as [$kind, $action, $date]) {
            $db->exec("INSERT INTO consent_events (member_id, kind, action, at, source, recorded_by, text_version) VALUES (?, ?, ?, ?, 'testdaten', NULL, 'entwurf-1')",
                [$m['id'], $kind, $action, strtotime("$date 12:00 UTC")]);
        }
    };

    foreach ($data['mitglieder'] as $m) {
        $cut = strrpos($m['name'], ' ');
        $tenths = (int) round((float) str_replace(',', '.', $m['hcp']) * 10);
        $joined = $m['eintritt'] . '-04-01';
        $consents = [['rundmail', 'erteilt', '2024-03-12'], ['name_ergebnisliste', 'erteilt', '2024-03-12']];
        if ($m['id'] % 2 === 1) $consents[] = ['fotos', 'erteilt', '2024-03-12'];
        if ($m['id'] === 3) $consents[] = ['fotos', 'widerrufen', '2026-08-04'];
        $insert([
            'id' => $m['id'],
            'first_name' => substr($m['name'], 0, $cut),
            'last_name' => substr($m['name'], $cut + 1),
            'email' => preg_replace('/@.*$/', '@example.org', $m['email']),
            'phone' => sprintf('0170 %07d', $m['id']),
            'joined_on' => $joined,
            'status' => $m['status'],
            'role' => $m['rolle'],
            'handicaps' => [[$joined, min(540, $tenths + 20), 'Aufnahme'], ['2026-09-20', $tenths, 'Turnierergebnis']],
            'consents' => $consents,
        ]);
    }

    // Test tournaments: two played ones and one open, dates relative to the day the database is created.
    $day = fn (int $days): string => (new \DateTimeImmutable($app->today()))->modify("$days days")->format('Y-m-d');
    $tournament = function (string $name, int $play, int $capacity, string $status, array $players) use ($db, $day): void {
        $db->exec('INSERT INTO tournaments (name, play_date, venue, format, capacity, deadline_on, remind, status, next_seq) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)',
            [$name, $day($play), 'Golfpark Gernsheim', 'Stableford', $capacity, $day($play - 7), $status, count($players) + 1]);
        $id = $db->lastId();
        foreach ($players as $i => $member) {
            $db->exec("INSERT INTO entries (tournament_id, member_id, state, seq, registered_at) VALUES (?, ?, 'platz', ?, 1)", [$id, $member, $i + 1]);
        }
    };
    $tournament('Eagle Tour Stop 4 (Testdaten)', -120, 12, 'offen', [1, 2, 4, 5, 8, 11, 13]);
    $tournament('Eagle Tour Stop 5 (Testdaten)', -60, 12, 'offen', [1, 2, 5, 7, 9, 12, 13, 15]);
    $tournament('Winter-Vierer (Testdaten)', 40, 12, 'offen', []);

    $admin = $app->config->bootstrapAdmin();
    if ($admin !== '' && Config::isValidEmail($admin) && !$db->value('SELECT 1 FROM members WHERE email = ?', [$admin])) {
        $insert([
            'id' => null, 'first_name' => 'Prototyp', 'last_name' => 'Admin', 'email' => $admin, 'phone' => null,
            'joined_on' => $app->today(), 'status' => 'aktiv', 'role' => 'admin', 'handicaps' => [], 'consents' => [],
        ]);
    }
}
