<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * Matchplay: seasons and the matches of the knockout bracket.
 * A match goes offen -> gemeldet -> bestaetigt (or strittig) -> freigegeben. Every change of status is one UPDATE
 * that names the version the person saw. The winner of a released match moves into the next round.
 */
final class Matchplay {
    public const STATUS = ['offen' => 'Offen', 'gemeldet' => 'Wartet auf Bestätigung', 'bestaetigt' => 'Wartet auf Freigabe',
        'strittig' => 'Strittig', 'freigegeben' => 'Freigegeben'];
    public const SIZES = [4, 8, 16];
    private const ROUND_NAMES = ['Finale', 'Halbfinale', 'Viertelfinale', 'Achtelfinale'];
    private const SELECT = 'SELECT m.*, s.year, s.name AS season_name, s.size,
        a.first_name AS a_first, a.last_name AS a_last, b.first_name AS b_first, b.last_name AS b_last, w.first_name AS w_first, w.last_name AS w_last
        FROM matchplay_matches m JOIN matchplay_seasons s ON s.id = m.season_id
        LEFT JOIN members a ON a.id = m.player_a LEFT JOIN members b ON b.id = m.player_b LEFT JOIN members w ON w.id = m.winner_id';
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    public static function rounds(int $size): int { return (int) round(log($size, 2)); }

    public static function roundName(int $size, int $round): string { return self::ROUND_NAMES[self::rounds($size) - $round] ?? "Runde $round"; }

    /**
     * The result in match play notation, or null if the input is not one:
     * "N&M" (N up with M to play: N more than M, M at least 1, N at most 10, N plus M at most 18),
     * "1 auf" or "2 auf" after 18 holes, "19. Loch" to "36. Loch" for a win in extra holes.
     */
    public static function result(array $f): ?string {
        $number = fn (string $key): ?int => isset($f[$key]) && is_string($f[$key]) && preg_match('/^[1-9]\d?$/', $f[$key]) === 1 ? (int) $f[$key] : null;
        switch ($f['result_type'] ?? '') {
            case 'nm':
                $n = $number('n'); $m = $number('m');
                return $n !== null && $m !== null && $n > $m && $n <= 10 && $n + $m <= 18 ? "$n&$m" : null;
            case 'up':
                $up = $number('up');
                return $up === 1 || $up === 2 ? "$up auf" : null;
            case 'extra':
                $hole = $number('hole');
                return $hole !== null && $hole >= 19 && $hole <= 36 ? "$hole. Loch" : null;
        }
        return null;
    }

    /** The form fields for a stored result, so that the form shows it again. */
    public static function fields(?string $result): array {
        $defaults = ['result_type' => 'nm', 'n' => '3', 'm' => '2', 'up' => '1', 'hole' => '19'];
        if ($result !== null && preg_match('/^(\d+)&(\d+)$/', $result, $p)) return ['result_type' => 'nm', 'n' => $p[1], 'm' => $p[2]] + $defaults;
        if ($result !== null && preg_match('/^([12]) auf$/', $result, $p)) return ['result_type' => 'up', 'up' => $p[1]] + $defaults;
        if ($result !== null && preg_match('/^(\d+)\. Loch$/', $result, $p)) return ['result_type' => 'extra', 'hole' => $p[1]] + $defaults;
        return $defaults;
    }

    public static function name(array $match, string $slot): string {
        $first = $match[$slot . '_first'] ?? null;
        return $first === null ? 'noch offen' : $first . ' ' . $match[$slot . '_last'];
    }

    public static function roundOf(array $match): string { return self::roundName((int) $match['size'], (int) $match['round']); }

    /** The other player of a match, as a member id; null if the member does not play it. */
    public static function opponentOf(array $match, int $memberId): ?int {
        if ($match['player_a'] === null || $match['player_b'] === null) return null;
        if ((int) $match['player_a'] === $memberId) return (int) $match['player_b'];
        return (int) $match['player_b'] === $memberId ? (int) $match['player_a'] : null;
    }

    public static function plays(array $match, int $memberId): bool { return self::opponentOf($match, $memberId) !== null; }

    public function seasons(): array { return $this->app->db->all('SELECT * FROM matchplay_seasons ORDER BY year DESC'); }

    public function season(int $id): ?array { return $this->app->db->one('SELECT * FROM matchplay_seasons WHERE id = ?', [$id]); }

    public function find(int $id): ?array { return $this->app->db->one(self::SELECT . ' WHERE m.id = ?', [$id]); }

    public function matches(int $seasonId): array {
        return $this->app->db->all(self::SELECT . ' WHERE m.season_id = ? ORDER BY m.round, m.position', [$seasonId]);
    }

    public function ofMember(int $memberId): array {
        return $this->app->db->all(self::SELECT . ' WHERE m.player_a = ? OR m.player_b = ? ORDER BY s.year DESC, m.round, m.position', [$memberId, $memberId]);
    }

    public function hasMatches(int $memberId): bool {
        return (bool) $this->app->db->value('SELECT 1 FROM matchplay_matches WHERE player_a = ? OR player_b = ? LIMIT 1', [$memberId, $memberId]);
    }

    /** Matches that wait for the captain: reported, confirmed or disputed; disputes first. */
    public function waiting(): array {
        return $this->app->db->all(self::SELECT . " WHERE m.status IN ('gemeldet', 'bestaetigt', 'strittig')
            ORDER BY CASE m.status WHEN 'strittig' THEN 0 WHEN 'bestaetigt' THEN 1 ELSE 2 END, m.reported_at, m.id");
    }

    /** @return int|string the id of the new season, or 'year' if that year already has one */
    public function createSeason(int $year, string $name, int $size, int $by) {
        return $this->app->db->transaction(function () use ($year, $name, $size, $by) {
            $db = $this->app->db;
            if ($db->value('SELECT 1 FROM matchplay_seasons WHERE year = ?', [$year])) return 'year';
            $db->exec('INSERT INTO matchplay_seasons (year, name, size, created_at, created_by) VALUES (?, ?, ?, ?, ?)', [$year, $name, $size, $this->app->now(), $by]);
            $id = $db->lastId();
            for ($round = 1; $round <= self::rounds($size); $round++) {
                for ($position = 1; $position <= $size / (2 ** $round); $position++) {
                    $db->exec('INSERT INTO matchplay_matches (season_id, round, position) VALUES (?, ?, ?)', [$id, $round, $position]);
                }
            }
            return $id;
        });
    }

    /**
     * The captain sets the two players of a match in the first round.
     * @return ?string null on success, 'stale' or 'locked' for a conflict, otherwise the problem as text
     */
    public function pair(int $matchId, int $version, int $playerA, int $playerB, int $by): ?string {
        return $this->app->db->transaction(function () use ($matchId, $version, $playerA, $playerB, $by): ?string {
            $db = $this->app->db;
            $match = $db->one('SELECT * FROM matchplay_matches WHERE id = ?', [$matchId]);
            if (!$match) return 'stale';
            if ($match['status'] !== 'offen') return 'locked';
            if ((int) $match['version'] !== $version) return 'stale';
            if ($playerA === $playerB) return 'Bitte zwei verschiedene Spieler wählen.';
            foreach ([$playerA, $playerB] as $id) {
                $member = $this->app->members->find($id);
                if (!$member || $member['status'] !== 'aktiv') return 'Spielen können nur aktive Mitglieder.';
                if ($db->value('SELECT 1 FROM matchplay_matches WHERE season_id = ? AND round = 1 AND id <> ? AND (player_a = ? OR player_b = ?) LIMIT 1',
                    [$match['season_id'], $matchId, $id, $id])) return 'Ein Spieler steht schon in einer anderen Partie dieser Saison.';
            }
            $db->exec('UPDATE matchplay_matches SET player_a = ?, player_b = ?, version = version + 1 WHERE id = ?', [$playerA, $playerB, $matchId]);
            $this->app->audit->log('matchplay_pairing', $by, null, "Partie $matchId");
            return null;
        });
    }

    /** One status change on a known version; false if the match is no longer what the person saw. */
    private function move(int $id, int $version, array $from, string $set, array $params, string $and = ''): bool {
        $marks = implode(',', array_fill(0, count($from), '?'));
        return $this->app->db->exec("UPDATE matchplay_matches SET $set, version = version + 1 WHERE id = ? AND version = ? AND status IN ($marks) $and",
            array_merge($params, [$id, $version], $from)) === 1;
    }

    private const BOTH_PLAYERS = 'AND player_a IS NOT NULL AND player_b IS NOT NULL';
    private const CLEAR = "winner_id = NULL, result = NULL, reported_by = NULL, reported_at = NULL, confirmed_at = NULL, disputed_at = NULL, dispute_reason = NULL, reminded_at = NULL";

    public function report(int $id, int $version, int $by, int $winner, string $result): bool {
        return $this->move($id, $version, ['offen'], "status = 'gemeldet', winner_id = ?, result = ?, reported_by = ?, reported_at = ?",
            [$winner, $result, $by, $this->app->now()], self::BOTH_PLAYERS);
    }

    public function confirm(int $id, int $version): bool {
        return $this->move($id, $version, ['gemeldet'], "status = 'bestaetigt', confirmed_at = ?", [$this->app->now()]);
    }

    public function dispute(int $id, int $version, string $reason): bool {
        return $this->move($id, $version, ['gemeldet'], "status = 'strittig', disputed_at = ?, dispute_reason = ?", [$this->app->now(), $reason]);
    }

    /** Back to open: whatever was reported is dropped. */
    public function reject(int $id, int $version): bool {
        return $this->move($id, $version, ['gemeldet', 'bestaetigt', 'strittig'], "status = 'offen', " . self::CLEAR, []);
    }

    /** The match the winner moves into, or null for the final. */
    public function nextOf(array $match): ?array {
        if ((int) $match['round'] >= self::rounds((int) $match['size'])) return null;
        return $this->app->db->one('SELECT * FROM matchplay_matches WHERE season_id = ? AND round = ? AND position = ?',
            [$match['season_id'], (int) $match['round'] + 1, (int) (((int) $match['position'] + 1) / 2)]);
    }

    /** The column of the next match that this match feeds. Only these two names ever reach SQL. */
    private static function slotOf(array $match): string { return (int) $match['position'] % 2 === 1 ? 'player_a' : 'player_b'; }

    /**
     * Corrects winner and result of a released match. The same winner is always possible. Another winner replaces
     * the place in the next match, which is only allowed while nothing has been reported there.
     * @return ?string null on success, 'stale' if the match is not what the person saw, 'winner' if he does not play it, 'blocked' if the next match has begun
     */
    public function correct(int $id, int $version, int $winner, string $result): ?string {
        return $this->app->db->transaction(function () use ($id, $version, $winner, $result): ?string {
            $match = $this->find($id);
            if (!$match || $match['status'] !== 'freigegeben' || (int) $match['version'] !== $version) return 'stale';
            // whoever calls this: the winner is one of the two players
            if (!in_array($winner, [(int) $match['player_a'], (int) $match['player_b']], true)) return 'winner';
            $next = $this->nextOf($match);
            $other = (int) $match['winner_id'] !== $winner;
            if ($other && $next !== null && $next['status'] !== 'offen') return 'blocked';
            $this->app->db->exec('UPDATE matchplay_matches SET winner_id = ?, result = ?, version = version + 1 WHERE id = ?', [$winner, $result, $id]);
            if ($other && $next !== null) {
                $slot = self::slotOf($match);
                $moved = $this->app->db->exec("UPDATE matchplay_matches SET $slot = ?, version = version + 1 WHERE id = ? AND status = 'offen' AND $slot = ?",
                    [$winner, $next['id'], $match['winner_id']]);
                if ($moved !== 1) throw new \RuntimeException('matchplay: the place in the next round could not be replaced');
            }
            return null;
        });
    }

    /**
     * Takes a release back: the match is open again and the winner leaves the next match, which must still be open.
     * @return ?string null on success, 'stale' or 'blocked' as with correct()
     */
    public function revoke(int $id, int $version): ?string {
        return $this->app->db->transaction(function () use ($id, $version): ?string {
            $match = $this->find($id);
            if (!$match || $match['status'] !== 'freigegeben' || (int) $match['version'] !== $version) return 'stale';
            $next = $this->nextOf($match);
            if ($next !== null && $next['status'] !== 'offen') return 'blocked';
            $this->app->db->exec("UPDATE matchplay_matches SET status = 'offen', released_by = NULL, released_at = NULL, released_auto = 0, " . self::CLEAR . ', version = version + 1 WHERE id = ?', [$id]);
            if ($next !== null) {
                $slot = self::slotOf($match);
                $moved = $this->app->db->exec("UPDATE matchplay_matches SET $slot = NULL, version = version + 1 WHERE id = ? AND status = 'offen' AND $slot = ?", [$next['id'], $match['winner_id']]);
                if ($moved !== 1) throw new \RuntimeException('matchplay: the winner was not in the next round');
            }
            return null;
        });
    }

    /** Releases a match with the result as the captain decided it, and moves the winner into the next round. */
    public function release(int $id, int $version, ?int $by, int $winner, string $result, bool $auto = false): bool {
        return $this->app->db->transaction(function () use ($id, $version, $by, $winner, $result, $auto): bool {
            $moved = $this->move($id, $version, ['offen', 'gemeldet', 'bestaetigt', 'strittig'],
                "status = 'freigegeben', winner_id = ?, result = ?, released_by = ?, released_at = ?, released_auto = ?",
                [$winner, $result, $by, $this->app->now(), $auto ? 1 : 0], self::BOTH_PLAYERS);
            if (!$moved) return false;
            $match = $this->find($id);
            if ((int) $match['round'] < self::rounds((int) $match['size'])) {
                // the column names are these two and nothing else
                $slot = self::slotOf($match);
                $filled = $this->app->db->exec("UPDATE matchplay_matches SET $slot = ?, version = version + 1 WHERE season_id = ? AND round = ? AND position = ? AND $slot IS NULL",
                    [$winner, $match['season_id'], (int) $match['round'] + 1, (int) (((int) $match['position'] + 1) / 2)]);
                // never silently: the whole release is rolled back
                if ($filled !== 1) throw new \RuntimeException('matchplay: the place in the next round is taken or missing');
            }
            return true;
        });
    }
}
