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

    /** @return array<int,int|null> mails to deliver */
    public function fillFromWaitlist(int $tournamentId): array {
        return [];
    }

    /** @return array<int,int|null> mails to deliver */
    public function cancelTournament(int $tournamentId, int $by): array {
        return $this->app->db->transaction(function () use ($tournamentId, $by) {
            $this->app->db->exec("UPDATE tournaments SET status = 'abgesagt', version = version + 1 WHERE id = ?", [$tournamentId]);
            $this->app->audit->log('tournament_cancel', $by, null, (string) $tournamentId);
            return [];
        });
    }
}
