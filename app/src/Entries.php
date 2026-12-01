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
                WHERE e.tournament_id = ? AND e.state = 'warteliste' AND m.status = 'aktiv' ORDER BY e.seq LIMIT 1", [$tournamentId]);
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
            WHERE e.member_id = ? AND e.state IN ('platz', 'warteliste') AND COALESCE(t.end_date, t.play_date) >= ?", [$memberId, $this->app->today()]) as $e) {
            $this->app->db->exec("UPDATE entries SET state = 'abgesagt', seq = NULL WHERE tournament_id = ? AND member_id = ?", [$e['tournament_id'], $memberId]);
            $mails = array_merge($mails, $this->fillFromWaitlist((int) $e['tournament_id']));
        }
        return $mails;
    }

    /** @return array{error:?string,mails:array} */
    public function cancelTournament(int $tournamentId, int $by): array {
        return $this->app->db->transaction(function () use ($tournamentId, $by) {
            $t = $this->app->tournaments->find($tournamentId);
            if (!$t || $t['status'] === 'abgesagt') return ['error' => null, 'mails' => []];
            if ($this->app->today() > ($t['end_date'] ?? $t['play_date'])) return ['error' => 'Ein gespieltes Turnier lässt sich nicht absagen.', 'mails' => []];
            $this->app->db->exec("UPDATE tournaments SET status = 'abgesagt', version = version + 1 WHERE id = ?", [$tournamentId]);
            $mails = [];
            foreach ($this->app->db->all("SELECT m.* FROM entries e JOIN members m ON m.id = e.member_id
                WHERE e.tournament_id = ? AND e.state IN ('platz', 'warteliste')", [$tournamentId]) as $m) {
                $mails[] = $this->mail($t, $m, 'tournament_cancelled', 'Abgesagt: ' . self::when($t),
                    self::when($t) . " ist abgesagt. Ihre Anmeldung ist damit erledigt.\n");
            }
            $this->app->audit->log('tournament_cancel', $by, null, $t['name']);
            return ['error' => null, 'mails' => $mails];
        });
    }

    private function footer(array $m): string {
        return "\n-- \nSie bekommen diese E-Mail, weil Sie Rundmails des Vereins zugestimmt haben. Abmelden: "
            . $this->app->newsletter->unsubscribeLink((int) $m['id']) . "\n";
    }

    /**
     * Invites active members whose newest newsletter decision is a yes and who have no entry yet.
     * Anybody active may register without an invitation; the invitation is only the mailing.
     * @return array{error:?string,mails:array}
     */
    public function invite(int $tournamentId, int $by): array {
        return $this->app->db->transaction(function () use ($tournamentId, $by) {
            $t = $this->app->tournaments->find($tournamentId);
            if (!$t || $t['status'] !== 'offen') return ['error' => 'Einladen geht nur bei einem offenen Turnier.', 'mails' => []];
            if ($this->app->today() > $t['deadline_on']) return ['error' => 'Nach dem Anmeldeschluss gibt es keine Einladung mehr.', 'mails' => []];
            $now = $this->app->now();
            $mails = [];
            foreach ($this->app->newsletter->recipients(false) as $m) {
                if ($this->entry($tournamentId, (int) $m['id'])) continue;
                $this->app->db->exec("INSERT INTO entries (tournament_id, member_id, state, invited_at) VALUES (?, ?, 'eingeladen', ?)", [$tournamentId, $m['id'], $now]);
                $mails[] = $this->mail($t, $m, 'tournament_invite', 'Einladung: ' . self::when($t),
                    'wir laden Sie ein zu ' . self::when($t) . ' in ' . $t['venue'] . '.' . ($t['format'] !== '' ? ' Gespielt wird ' . $t['format'] . '.' : '')
                    . ' Es gibt ' . (int) $t['capacity'] . " Plätze.\nAnmelden können Sie sich bis " . germanDate($t['deadline_on'])
                    . " im Mitgliederbereich unter „Turniere“:\n" . $this->app->config->baseUrl() . "?r=my-tournaments\n" . $this->footer($m));
            }
            $this->app->audit->log('tournament_invite', $by, null, count($mails) . ' eingeladen: ' . $t['name']);
            return ['error' => null, 'mails' => $mails];
        });
    }

    /** Invited at least a day ago, no answer, active and still agreeing to newsletters. */
    private function remindRecipients(int $tournamentId): array {
        return $this->app->db->all("SELECT m.* FROM entries e JOIN members m ON m.id = e.member_id
            WHERE e.tournament_id = ? AND e.state = 'eingeladen' AND e.invited_at <= ? AND m.status = 'aktiv'
            AND (SELECT action FROM consent_events c WHERE c.member_id = m.id AND c.kind = 'rundmail' ORDER BY c.id DESC LIMIT 1) = 'erteilt'",
            [$tournamentId, $this->app->now() - 86400]);
    }

    /** Sends the reminder of one tournament exactly once; the UPDATE lets only one request win. Inside a transaction. */
    private function sendReminder(array $t): array {
        // not used up while nobody can receive it, e.g. before the invitation or on its day
        $recipients = $this->remindRecipients((int) $t['id']);
        if (!$recipients) return [];
        // the conditions are checked again: the tournament may have changed since it was read
        if ($this->app->db->exec("UPDATE tournaments SET reminded_at = ? WHERE id = ? AND reminded_at IS NULL AND status = 'offen' AND remind = 1", [$this->app->now(), $t['id']]) !== 1) return [];
        $mails = [];
        foreach ($recipients as $m) {
            $mails[] = $this->mail($t, $m, 'tournament_reminder', 'Erinnerung: Anmeldung für ' . $t['name'] . ' bis ' . germanDate($t['deadline_on']),
                'die Anmeldung für ' . self::when($t) . ' läuft noch bis ' . germanDate($t['deadline_on']) . ".\nAnmelden: "
                . $this->app->config->baseUrl() . "?r=my-tournaments\n" . $this->footer($m));
        }
        return $mails;
    }

    /** First day on which the reminder is due: two days before the deadline. */
    public static function reminderFrom(array $t): string {
        return (new \DateTimeImmutable($t['deadline_on']))->modify('-2 days')->format('Y-m-d');
    }

    /** Runs on every form sent: sends the reminders that are due. No cron needed. */
    public function sendDueReminders(): array {
        $today = $this->app->today();
        $mails = [];
        foreach ($this->app->db->all("SELECT * FROM tournaments WHERE status = 'offen' AND remind = 1 AND reminded_at IS NULL AND deadline_on >= ?", [$today]) as $t) {
            if ($today < self::reminderFrom($t)) continue;
            $mails = array_merge($mails, $this->app->db->transaction(fn () => $this->sendReminder($t)));
        }
        return $mails;
    }

    /** @return array{error:?string,mails:array} */
    public function remindNow(int $tournamentId): array {
        return $this->app->db->transaction(function () use ($tournamentId) {
            $t = $this->app->tournaments->find($tournamentId);
            if (!$t || $t['status'] !== 'offen' || $this->app->today() > $t['deadline_on']) return ['error' => 'Erinnern geht nur bei einem offenen Turnier vor dem Anmeldeschluss.', 'mails' => []];
            if ($t['reminded_at'] !== null) return ['error' => 'Die Erinnerung ist schon verschickt.', 'mails' => []];
            if (!$t['remind']) return ['error' => 'Für dieses Turnier ist keine Erinnerung vorgesehen.', 'mails' => []];
            if (!$this->remindRecipients($tournamentId)) {
                return ['error' => 'Es gibt noch niemanden zum Erinnern. Erinnert werden Eingeladene ohne Antwort, die vor mindestens einem Tag eingeladen wurden.', 'mails' => []];
            }
            return ['error' => null, 'mails' => $this->sendReminder($t)];
        });
    }

    /** For the tournament page: off, due from …, sent on …, missed. */
    public function reminderState(array $t): string {
        if (!$t['remind']) return 'Keine Erinnerung vorgesehen';
        if ($t['reminded_at'] !== null) return 'Erinnerung gesendet am ' . localDate((int) $t['reminded_at']);
        if ($this->app->today() > $t['deadline_on']) return 'Erinnerung verpasst: Im Zeitraum wurde die App nicht benutzt.';
        return 'Erinnerung fällig ab ' . germanDate(self::reminderFrom($t)) . ', beim nächsten Aufruf der App';
    }

    /**
     * The players with a place, for the import of the starter list tool: no header (it would become a player),
     * no quotes (they would stay), ";" between 10 fields, "Last, First", HCPI with a point, sorted by HCPI.
     */
    public function starterCsv(int $tournamentId): string {
        $rows = $this->app->db->all("SELECT m.first_name, m.last_name,
            (SELECT hcpi_tenths FROM handicap_entries h WHERE h.member_id = m.id ORDER BY h.valid_from DESC, h.id DESC LIMIT 1) AS hcpi
            FROM entries e JOIN members m ON m.id = e.member_id WHERE e.tournament_id = ? AND e.state = 'platz'", [$tournamentId]);
        usort($rows, fn ($a, $b) => [$a['hcpi'] === null, (int) $a['hcpi'], $a['last_name'], $a['first_name']]
            <=> [$b['hcpi'] === null, (int) $b['hcpi'], $b['last_name'], $b['first_name']]);
        // the tool splits on tab first, then ";", so neither may appear in a value
        $clean = fn (string $s): string => str_replace(["\t", ';', "\r", "\n", '"'], '', $s);
        $csv = '';
        foreach ($rows as $r) {
            $hcpi = $r['hcpi'] === null ? '' : number_format((int) $r['hcpi'] / 10, 1, '.', '');
            $csv .= implode(';', [$clean($r['last_name']) . ', ' . $clean($r['first_name']), '', '', $hcpi, '', '', '', '', '', '']) . "\n";
        }
        return $csv;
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
