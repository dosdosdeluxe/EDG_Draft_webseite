<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Who takes part in which tournament: invited, place, waiting list, cancelled. */
final class Entries {
    public const STATE = ['eingeladen' => 'Eingeladen', 'platz' => 'Platz', 'warteliste' => 'Warteliste', 'abgesagt' => 'Abgesagt'];
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    /** Entries of a tournament with the member's name, places first, then the waiting list in order. */
    public function ofTournament(int $tournamentId): array {
        return $this->app->db->all("SELECT e.*, m.first_name, m.last_name FROM entries e JOIN members m ON m.id = e.member_id
            WHERE e.tournament_id = ? ORDER BY CASE e.state WHEN 'platz' THEN 0 WHEN 'warteliste' THEN 1 WHEN 'eingeladen' THEN 2 ELSE 3 END,
            e.seq, m.last_name, m.first_name", [$tournamentId]);
    }

    private function mail(array $t, array $m, string $kind, string $subject, string $text): ?int {
        return $this->app->mailer->queue($kind, (int) $m['id'], $m['email'], $subject,
            'Guten Tag ' . trim($m['first_name'] . ' ' . $m['last_name']) . ",\n\n" . $text);
    }

    private static function when(array $t): string { return $t['name'] . ' am ' . germanDate($t['play_date']); }

    private function entry(int $tournamentId, int $memberId): ?array {
        return $this->app->db->one('SELECT * FROM entries WHERE tournament_id = ? AND member_id = ?', [$tournamentId, $memberId]);
    }

    /**
     * A place if one is free and nobody waits, otherwise the waiting list. Sending twice changes nothing.
     * @return array{state:?string,error:?string}
     */
    public function join(int $tournamentId, array $member): array {
        return $this->app->db->transaction(function () use ($tournamentId, $member) {
            $db = $this->app->db;
            $t = $this->app->tournaments->find($tournamentId);
            if (!$t || $t['status'] !== 'offen') return ['state' => null, 'error' => 'Für dieses Turnier kann man sich nicht anmelden.'];
            if ($member['status'] !== 'aktiv') return ['state' => null, 'error' => 'Nur aktive Mitglieder können sich anmelden.'];
            if ($this->app->today() > $t['deadline_on']) return ['state' => null, 'error' => 'Der Anmeldeschluss ist vorbei.'];
            $existing = $this->entry($tournamentId, (int) $member['id']);
            if ($existing && in_array($existing['state'], ['platz', 'warteliste'], true)) return ['state' => $existing['state'], 'error' => null];
            $placed = (int) $db->value("SELECT COUNT(*) FROM entries WHERE tournament_id = ? AND state = 'platz'", [$tournamentId]);
            $waiting = (int) $db->value("SELECT COUNT(*) FROM entries WHERE tournament_id = ? AND state = 'warteliste'", [$tournamentId]);
            $state = $placed < (int) $t['capacity'] && $waiting === 0 ? 'platz' : 'warteliste';
            $seq = (int) $t['next_seq'];
            $db->exec('UPDATE tournaments SET next_seq = next_seq + 1 WHERE id = ?', [$tournamentId]);
            $now = $this->app->now();
            if ($existing) {
                $db->exec('UPDATE entries SET state = ?, seq = ?, registered_at = ?, promoted_at = NULL WHERE tournament_id = ? AND member_id = ?',
                    [$state, $seq, $now, $tournamentId, $member['id']]);
            } else {
                $db->exec('INSERT INTO entries (tournament_id, member_id, state, seq, registered_at) VALUES (?, ?, ?, ?, ?)',
                    [$tournamentId, $member['id'], $state, $seq, $now]);
            }
            return ['state' => $state, 'error' => null];
        });
    }

    /**
     * Members cancel until the day before, the tournament staff until the day of play.
     * @return array{error:?string,mails:array}
     */
    public function leave(int $tournamentId, int $memberId, bool $byStaff): array {
        return $this->app->db->transaction(function () use ($tournamentId, $memberId, $byStaff) {
            $t = $this->app->tournaments->find($tournamentId);
            $entry = $this->entry($tournamentId, $memberId);
            if (!$t || !$entry || !in_array($entry['state'], ['platz', 'warteliste'], true) || $t['status'] === 'abgesagt') {
                return ['error' => 'Diese Anmeldung gibt es nicht.', 'mails' => []];
            }
            $today = $this->app->today();
            if (!$byStaff && $today >= $t['play_date']) {
                return ['error' => 'Absagen geht nur bis zum Vortag. Bitte melden Sie sich bei der Turnierleitung.', 'mails' => []];
            }
            if ($byStaff && $today > ($t['end_date'] ?? $t['play_date'])) return ['error' => 'Nach dem Turnier lässt sich nichts mehr ändern.', 'mails' => []];
            $this->app->db->exec("UPDATE entries SET state = 'abgesagt', seq = NULL WHERE tournament_id = ? AND member_id = ?", [$tournamentId, $memberId]);
            return ['error' => null, 'mails' => $this->fillFromWaitlist($tournamentId)];
        });
    }

    /**
     * Gives free places to the waiting list in order. Runs inside the caller's transaction,
     * the messages are queued there and delivered after the answer. Nobody is moved down.
     * @return array<int,int|null> mails to deliver
     */
    public function fillFromWaitlist(int $tournamentId): array {
        $db = $this->app->db;
        $t = $this->app->tournaments->find($tournamentId);
        if (!$t || $t['status'] !== 'offen' || $this->app->today() > ($t['end_date'] ?? $t['play_date'])) return [];
        $mails = [];
        while ((int) $db->value("SELECT COUNT(*) FROM entries WHERE tournament_id = ? AND state = 'platz'", [$tournamentId]) < (int) $t['capacity']) {
            $next = $db->one("SELECT e.member_id, m.* FROM entries e JOIN members m ON m.id = e.member_id
                WHERE e.tournament_id = ? AND e.state = 'warteliste' ORDER BY e.seq LIMIT 1", [$tournamentId]);
            if (!$next) break;
            $db->exec("UPDATE entries SET state = 'platz', promoted_at = ? WHERE tournament_id = ? AND member_id = ?", [$this->app->now(), $tournamentId, $next['member_id']]);
            $mails[] = $this->mail($t, $next, 'tournament_promoted', 'Sie haben einen Platz: ' . self::when($t),
                'für ' . self::when($t) . ' in ' . $t['venue'] . " ist ein Platz frei geworden. Sie sind dabei.\n"
                . "Können Sie doch nicht, sagen Sie bitte im Mitgliederbereich unter „Turniere“ ab:\n" . $this->app->config->baseUrl() . "?r=my-tournaments\n");
        }
        return $mails;
    }

    /** A member who left gives up all coming places; the waiting lists move up. Inside the caller's transaction. */
    public function memberLeft(int $memberId): array {
        $mails = [];
        foreach ($this->app->db->all("SELECT e.tournament_id FROM entries e JOIN tournaments t ON t.id = e.tournament_id
            WHERE e.member_id = ? AND e.state IN ('platz', 'warteliste') AND t.play_date >= ?", [$memberId, $this->app->today()]) as $e) {
            $this->app->db->exec("UPDATE entries SET state = 'abgesagt', seq = NULL WHERE tournament_id = ? AND member_id = ?", [$e['tournament_id'], $memberId]);
            $mails = array_merge($mails, $this->fillFromWaitlist((int) $e['tournament_id']));
        }
        return $mails;
    }

    /** @return array<int,int|null> mails to deliver */
    public function cancelTournament(int $tournamentId, int $by): array {
        return $this->app->db->transaction(function () use ($tournamentId, $by) {
            $t = $this->app->tournaments->find($tournamentId);
            if (!$t || $t['status'] === 'abgesagt') return [];
            $this->app->db->exec("UPDATE tournaments SET status = 'abgesagt', version = version + 1 WHERE id = ?", [$tournamentId]);
            $mails = [];
            foreach ($this->app->db->all("SELECT m.* FROM entries e JOIN members m ON m.id = e.member_id
                WHERE e.tournament_id = ? AND e.state IN ('platz', 'warteliste')", [$tournamentId]) as $m) {
                $mails[] = $this->mail($t, $m, 'tournament_cancelled', 'Abgesagt: ' . self::when($t),
                    self::when($t) . " ist abgesagt. Ihre Anmeldung ist damit erledigt.\n");
            }
            $this->app->audit->log('tournament_cancel', $by, null, $t['name']);
            return $mails;
        });
    }

    /** Open tournaments from today on, with the member's own entry and the place on the waiting list. */
    public function forMember(int $memberId): array {
        return $this->app->db->all("SELECT t.*, e.state AS my_state, e.seq AS my_seq,
            (SELECT COUNT(*) FROM entries x WHERE x.tournament_id = t.id AND x.state = 'platz') AS placed,
            (SELECT COUNT(*) FROM entries x WHERE x.tournament_id = t.id AND x.state = 'warteliste' AND x.seq <= e.seq) AS waiting_position
            FROM tournaments t LEFT JOIN entries e ON e.tournament_id = t.id AND e.member_id = ?
            WHERE t.status = 'offen' AND COALESCE(t.end_date, t.play_date) >= ? ORDER BY t.play_date", [$memberId, $this->app->today()]);
    }
}
