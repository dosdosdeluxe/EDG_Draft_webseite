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

    // ---- the public bracket ------------------------------------------------------------------------------

    private const AUTO_AFTER = 24 * 3600;
    private const REMIND_AFTER = 12 * 3600;

    /** Public from the moment of the release, and from the moment the 24 hours rule applies, before anything wrote it down. */
    public static function isPublic(array $match, int $now): bool {
        if ($match['status'] === 'freigegeben') return true;
        return $match['status'] === 'bestaetigt' && $match['confirmed_at'] !== null && (int) $match['confirmed_at'] + self::AUTO_AFTER <= $now;
    }

    /** "Rolf N." with the consent to the name in result lists, otherwise only initials: "R. N.". */
    public static function publicName(array $match, string $slot, bool $consent): string {
        $first = $match[$slot . '_first'] ?? null;
        if ($first === null) return 'folgt';
        $last = (string) $match[$slot . '_last'];
        return $consent ? $first . ' ' . mb_substr($last, 0, 1, 'UTF-8') . '.' : mb_substr($first, 0, 1, 'UTF-8') . '. ' . mb_substr($last, 0, 1, 'UTF-8') . '.';
    }

    /** Whether the member allows the name in result lists. A member who never decided does not. */
    public function mayShowName(int $memberId): bool {
        $member = $this->app->members->find($memberId);
        // somebody who has left is no longer covered by a consent that nobody withdrew
        if (!$member || $member['status'] === 'ausgetreten') return false;
        return (($this->app->members->consents($memberId)['name_ergebnisliste']['action'] ?? '') === 'erteilt');
    }

    // ---- release after 24 hours and reminders (no cron: any form sent does it) ------------------------------

    /** Releases confirmed results that nobody touched for 24 hours. @return int[] ids of the mails to deliver */
    public function releaseDue(): array {
        $mails = [];
        $due = $this->app->db->all("SELECT id, version, winner_id, result FROM matchplay_matches WHERE status = 'bestaetigt' AND confirmed_at <= ? ORDER BY confirmed_at, id",
            [$this->app->now() - self::AUTO_AFTER]);
        foreach ($due as $m) {
            // one match that cannot be released must not hold back the others, nor lose the mails already queued
            try {
                if (!$this->release((int) $m['id'], (int) $m['version'], null, (int) $m['winner_id'], (string) $m['result'], true)) continue;
                $this->app->audit->log('matchplay_release_auto', null, null, 'Partie ' . $m['id']);
                $mails = array_merge($mails, $this->mailReleased((int) $m['id']));
            } catch (\Throwable $e) {
                error_log('edg matchplay release of ' . $m['id'] . ': ' . $e->getMessage());
            }
        }
        return $mails;
    }

    /** Reminds the captain once, after 12 hours, of a result that waits for a release or a decision. @return int[] */
    public function sendDueReminders(): array {
        $mails = [];
        $due = $this->app->db->all("SELECT m.id FROM matchplay_matches m WHERE m.reminded_at IS NULL AND (
            (m.status = 'bestaetigt' AND m.confirmed_at <= ?) OR (m.status = 'strittig' AND m.disputed_at <= ?)) ORDER BY m.id",
            [$this->app->now() - self::REMIND_AFTER, $this->app->now() - self::REMIND_AFTER]);
        foreach ($due as $row) {
            $mails = array_merge($mails, $this->app->db->transaction(function () use ($row): array {
                $match = $this->find((int) $row['id']);
                $recipients = $this->captains();
                // read again inside the transaction: a request that was faster has sent it already
                if (!$match || !$recipients || $match['reminded_at'] !== null || !in_array($match['status'], ['bestaetigt', 'strittig'], true)) return [];
                $disputed = $match['status'] === 'strittig';
                $what = $disputed
                    ? 'Es liegt ein Widerspruch vor: ' . $match['dispute_reason'] . ' Bitte entscheiden Sie.'
                    : 'Das Ergebnis ist von beiden bestätigt. Geben Sie es nicht frei, wird es 24 Stunden nach der Bestätigung von selbst freigegeben.';
                $ids = [];
                foreach ($recipients as $r) {
                    $ids[] = $this->tell((int) $r['id'], 'match_reminder', $disputed ? 'Ein Matchplay-Ergebnis ist strittig' : 'Ein Matchplay-Ergebnis wartet auf Freigabe',
                        "Guten Tag {$r['first_name']},\n\n" . self::roundOf($match) . ' (' . $match['season_name'] . '): ' . self::name($match, 'a') . ' gegen ' . self::name($match, 'b')
                        . ': ' . self::name($match, 'w') . ' gewinnt ' . $match['result'] . ".\n\n$what\n\n" . $this->url('matchplay-admin') . "\n");
                }
                $ids = array_values(array_filter($ids));
                // used up only when a mail was really queued: with the mail switched off or no valid address it is tried again
                if ($ids) $this->app->db->exec('UPDATE matchplay_matches SET reminded_at = ? WHERE id = ?', [$this->app->now(), $match['id']]);
                return $ids;
            }));
        }
        return $mails;
    }

    /** Captains, or board and admins if there is none. Not those who have left. */
    private function captains(): array {
        foreach (['spielfuehrer', 'vorstand'] as $role) {
            $rows = $this->app->db->all("SELECT * FROM members WHERE status <> 'ausgetreten' AND id IN (SELECT member_id FROM member_roles WHERE role = ?) ORDER BY id", [$role]);
            if ($rows) return $role === 'vorstand' ? array_merge($rows, $this->app->db->all("SELECT * FROM members WHERE status <> 'ausgetreten' AND id IN (SELECT member_id FROM member_roles WHERE role = 'admin') ORDER BY id")) : $rows;
        }
        return $this->app->db->all("SELECT * FROM members WHERE status <> 'ausgetreten' AND id IN (SELECT member_id FROM member_roles WHERE role = 'admin') ORDER BY id");
    }

    // ---- mails ---------------------------------------------------------------------------------------------

    private function url(string $route): string { return $this->app->config->baseUrl() . '?r=' . $route; }

    /** One mail to a member, unless he has left. Null if nothing was queued. */
    private function tell(int $memberId, string $kind, string $subject, string $body): ?int {
        $member = $this->app->members->find($memberId);
        if (!$member || $member['status'] === 'ausgetreten') return null;
        return $this->app->mailer->queue($kind, $memberId, $member['email'], $subject, $body);
    }

    /** The player waiting in the next match for the winner of this one, or null. */
    private function waitingIn(array $match): ?int {
        $next = $this->nextOf($match);
        if ($next === null) return null;
        $other = self::slotOf($match) === 'player_a' ? 'player_b' : 'player_a';
        return $next[$other] === null ? null : (int) $next[$other];
    }

    private function greeting(int $memberId): string {
        $member = $this->app->members->find($memberId);
        return 'Guten Tag' . ($member ? ' ' . $member['first_name'] : '') . ",\n\n";
    }

    private function line(array $match): string { return self::roundOf($match) . ' (' . $match['season_name'] . '): ' . self::name($match, 'a') . ' gegen ' . self::name($match, 'b'); }

    private function others(array $match): array { return array_filter([(int) $match['player_a'], (int) $match['player_b']]); }

    /** @return int[] */
    private function clean(array $ids): array { return array_values(array_filter($ids, fn ($id) => $id !== null)); }

    /** To the opponent: please confirm. */
    public function mailReported(int $id): array {
        $match = $this->find($id);
        if (!$match) return [];
        $reporter = (int) $match['reported_by'];
        $to = (int) $match['player_a'] === $reporter ? (int) $match['player_b'] : (int) $match['player_a'];
        $name = (int) $match['player_a'] === $reporter ? self::name($match, 'a') : self::name($match, 'b');
        return $this->clean([$this->tell($to, 'match_reported', 'Bitte bestätigen Sie das Ergebnis Ihrer Matchplay-Partie',
            $this->greeting($to) . "$name hat das Ergebnis Ihrer Partie gemeldet.\n\n" . $this->line($match) . "\n" . self::name($match, 'w') . ' gewinnt ' . $match['result']
            . ".\n\nStimmt das? Bitte bestätigen Sie es im Mitgliederbereich oder widersprechen Sie dort:\n" . $this->url('my-matchplay') . "\n")]);
    }

    /** To the one who reported: the opponent disagrees. */
    public function mailDisputed(int $id): array {
        $match = $this->find($id);
        if (!$match) return [];
        $to = (int) $match['reported_by'];
        return $this->clean([$this->tell($to, 'match_disputed', 'Ihr Gegner widerspricht dem gemeldeten Ergebnis',
            $this->greeting($to) . "Ihr Gegner widerspricht dem Ergebnis, das Sie gemeldet haben.\n\n" . $this->line($match) . "\nBegründung: " . $match['dispute_reason']
            . "\n\nDer Spielführer entscheidet. Sie müssen nichts tun.\n" . $this->url('my-matchplay') . "\n")]);
    }

    /** To both: the report was rejected, the match is open. */
    public function mailRejected(int $id): array {
        $match = $this->find($id);
        if (!$match) return [];
        $ids = [];
        foreach ($this->others($match) as $to) {
            $ids[] = $this->tell($to, 'match_rejected', 'Das gemeldete Ergebnis Ihrer Matchplay-Partie wurde zurückgewiesen',
                $this->greeting($to) . "Der Spielführer hat das gemeldete Ergebnis zurückgewiesen. Die Partie ist wieder offen.\n\n" . $this->line($match)
                . "\n\nBitte melden Sie das Ergebnis noch einmal:\n" . $this->url('my-matchplay') . "\n");
        }
        return $this->clean($ids);
    }

    /** After a release: the winner, the loser and the player already waiting in the next match. */
    public function mailReleased(int $id): array {
        $match = $this->find($id);
        if (!$match || $match['winner_id'] === null) return [];
        $winner = (int) $match['winner_id'];
        $loser = (int) $match['player_a'] === $winner ? (int) $match['player_b'] : (int) $match['player_a'];
        $loserName = self::name($match, (int) $match['player_a'] === $winner ? 'b' : 'a');
        $winnerName = self::name($match, 'w');
        $next = $this->nextOf($match);
        $ids = [];
        if ($next === null) {
            $ids[] = $this->tell($winner, 'match_won', 'Sie haben das Matchplay gewonnen',
                $this->greeting($winner) . 'Sie haben das Finale gegen ' . $loserName . ' mit ' . $match['result'] . ' gewonnen und sind Sieger des ' . $match['season_name'] . ". Herzlichen Glückwunsch.\n");
        } else {
            $waiting = $this->waitingIn($match);
            $nextRound = self::roundName((int) $match['size'], (int) $match['round'] + 1);
            $opponent = $waiting === null ? 'Ihr Gegner steht noch nicht fest.' : 'Ihr Gegner: ' . $this->fullName($waiting) . '.';
            $ids[] = $this->tell($winner, 'match_won', 'Sie sind im ' . $match['season_name'] . ' eine Runde weiter',
                $this->greeting($winner) . 'Ihre Partie gegen ' . $loserName . ' ist freigegeben: Sie haben ' . $match['result'] . " gewonnen.\n\nAls Nächstes spielen Sie im $nextRound. $opponent\n"
                . "Bitte vereinbaren Sie den Termin direkt untereinander und geben Sie ihn dem Spielführer durch.\n\n" . $this->url('my-matchplay') . "\n");
            if ($waiting !== null) {
                $ids[] = $this->tell($waiting, 'match_next', "Ihr Gegner im $nextRound steht fest",
                    $this->greeting($waiting) . "$winnerName hat sich durchgesetzt (" . $match['result'] . ") und spielt im $nextRound gegen Sie.\n"
                    . "Bitte vereinbaren Sie den Termin direkt untereinander und geben Sie ihn dem Spielführer durch.\n\n" . $this->url('my-matchplay') . "\n");
            }
        }
        $ids[] = $this->tell($loser, 'match_lost', 'Ihre Matchplay-Partie ist ausgewertet',
            $this->greeting($loser) . "Ihre Partie gegen $winnerName ist freigegeben: $winnerName hat " . $match['result'] . " gewonnen.\nDanke fürs Mitspielen.\n");
        return $this->clean($ids);
    }

    private function fullName(int $memberId): string {
        $m = $this->app->members->find($memberId);
        return $m ? $m['first_name'] . ' ' . $m['last_name'] : 'noch offen';
    }

    /** After a correction: both players; the one waiting in the next match if the winner changed. */
    public function mailCorrected(int $id, bool $winnerChanged): array {
        $match = $this->find($id);
        if (!$match) return [];
        $ids = [];
        foreach ($this->others($match) as $to) {
            $ids[] = $this->tell($to, 'match_corrected', 'Das Ergebnis Ihrer Matchplay-Partie wurde korrigiert',
                $this->greeting($to) . "Der Spielführer hat das Ergebnis Ihrer Partie korrigiert.\n\n" . $this->line($match) . "\nNeu: " . self::name($match, 'w') . ' gewinnt ' . $match['result']
                . ($winnerChanged ? ".\nDer Sieger hat sich geändert" : '') . ".\n\n" . $this->url('my-matchplay') . "\n");
        }
        $waiting = $winnerChanged ? $this->waitingIn($match) : null;
        if ($waiting !== null) {
            $nextRound = self::roundName((int) $match['size'], (int) $match['round'] + 1);
            $ids[] = $this->tell($waiting, 'match_next_changed', "Ihr Gegner im $nextRound hat sich geändert",
                $this->greeting($waiting) . 'Das Ergebnis einer Partie wurde korrigiert. Im ' . $nextRound . ' spielt jetzt ' . self::name($match, 'w') . " gegen Sie.\n\n" . $this->url('my-matchplay') . "\n");
        }
        return $this->clean($ids);
    }

    /** After taking a release back: both players, and the one waiting in the next match. */
    public function mailRevoked(int $id): array {
        $match = $this->find($id);
        if (!$match) return [];
        $ids = [];
        foreach ($this->others($match) as $to) {
            $ids[] = $this->tell($to, 'match_revoked', 'Die Freigabe Ihrer Matchplay-Partie wurde zurückgenommen',
                $this->greeting($to) . "Der Spielführer hat die Freigabe zurückgenommen. Die Partie ist wieder offen.\n\n" . $this->line($match) . "\n\n" . $this->url('my-matchplay') . "\n");
        }
        $waiting = $this->waitingIn($match);
        if ($waiting !== null) {
            $nextRound = self::roundName((int) $match['size'], (int) $match['round'] + 1);
            $ids[] = $this->tell($waiting, 'match_next_changed', "Ihr Gegner im $nextRound steht nicht mehr fest",
                $this->greeting($waiting) . "Eine Freigabe wurde zurückgenommen. Ihr Gegner im $nextRound steht nicht mehr fest. Sie hören, sobald es wieder feststeht.\n\n" . $this->url('my-matchplay') . "\n");
        }
        return $this->clean($ids);
    }
}
