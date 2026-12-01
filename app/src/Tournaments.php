<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Tournaments of the club and who organizes them. Registration lives in Entries. */
final class Tournaments {
    public const STATUS = ['entwurf' => 'Entwurf', 'offen' => 'Offen für Anmeldungen', 'abgesagt' => 'Abgesagt'];
    /** Organizers may write posts from 7 days before the first to 7 days after the last day. */
    public const ORGANIZER_DAYS = 7;
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    public function find(int $id): ?array { return $this->app->db->one('SELECT * FROM tournaments WHERE id = ?', [$id]); }

    public function all(): array { return $this->app->db->all('SELECT * FROM tournaments ORDER BY play_date DESC, id DESC'); }

    /** @return int|string the id, or 'stale' if somebody saved in the meantime */
    public function save(?int $id, int $version, array $f) {
        $db = $this->app->db;
        $values = [$f['name'], $f['play_date'], $f['end_date'] === '' ? null : $f['end_date'], $f['venue'], $f['format'],
            (int) $f['capacity'], $f['deadline_on'], $f['remind'] ? 1 : 0, $f['status']];
        if ($id === null) {
            $db->exec('INSERT INTO tournaments (name, play_date, end_date, venue, format, capacity, deadline_on, remind, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $values);
            return $db->lastId();
        }
        $changed = $db->exec('UPDATE tournaments SET name = ?, play_date = ?, end_date = ?, venue = ?, format = ?, capacity = ?, deadline_on = ?,
            remind = ?, status = ?, version = version + 1 WHERE id = ? AND version = ? AND status <> \'abgesagt\'', array_merge($values, [$id, $version]));
        return $changed === 1 ? $id : 'stale';
    }

    public function organizers(int $id): array {
        return $this->app->db->all('SELECT m.* FROM tournament_organizers o JOIN members m ON m.id = o.member_id
            WHERE o.tournament_id = ? ORDER BY m.last_name, m.first_name', [$id]);
    }

    public function setOrganizer(int $tournamentId, int $memberId, bool $on): void {
        $this->app->db->exec($on ? 'INSERT OR IGNORE INTO tournament_organizers (tournament_id, member_id) VALUES (?, ?)'
            : 'DELETE FROM tournament_organizers WHERE tournament_id = ? AND member_id = ?', [$tournamentId, $memberId]);
    }

    /** Whether the member organizes a tournament that is not cancelled and whose window contains $now (Frankfurt time). */
    public function organizerWindowOpen(int $memberId, int $now): bool { return (bool) $this->openForOrganizer($memberId, $now); }

    /** The tournaments this member may write about right now. */
    public function openForOrganizer(int $memberId, int $now): array {
        $tz = new \DateTimeZone('Europe/Berlin');
        $open = [];
        foreach ($this->app->db->all("SELECT t.* FROM tournament_organizers o JOIN tournaments t ON t.id = o.tournament_id
            JOIN members m ON m.id = o.member_id WHERE o.member_id = ? AND t.status <> 'abgesagt' AND m.status <> 'ausgetreten'", [$memberId]) as $t) {
            $from = (new \DateTimeImmutable($t['play_date'] . ' 00:00:00', $tz))->modify('-' . self::ORGANIZER_DAYS . ' days')->getTimestamp();
            $until = (new \DateTimeImmutable(($t['end_date'] ?? $t['play_date']) . ' 00:00:00', $tz))->modify('+' . (self::ORGANIZER_DAYS + 1) . ' days')->getTimestamp();
            if ($now >= $from && $now < $until) $open[] = $t;
        }
        return $open;
    }
}
