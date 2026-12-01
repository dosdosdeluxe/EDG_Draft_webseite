<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Session {
    public const LIFETIME = 90 * 86400;
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    public function create(int $memberId, string $device): string {
        $token = App::randomToken();
        $now = $this->app->now();
        $this->app->db->exec('DELETE FROM sessions WHERE expires_at <= ?', [$now]);
        $this->app->db->exec('INSERT INTO sessions (member_id, token_hash, created_at, last_seen_at, expires_at, device) VALUES (?, ?, ?, ?, ?, ?)',
            [$memberId, hash('sha256', $token), $now, $now, $now + self::LIFETIME, substr($device, 0, 200)]);
        return $token;
    }
    /** The member behind a session cookie, read fresh so that role and status apply at once. */
    public function member(string $token): ?array {
        if ($token === '') return null;
        $member = $this->app->db->one("SELECT m.*, s.id AS session_id, s.last_seen_at FROM sessions s JOIN members m ON m.id = s.member_id
            WHERE s.token_hash = ? AND s.expires_at > ? AND m.status <> 'ausgetreten'", [hash('sha256', $token), $this->app->now()]);
        if ($member) $member['roles'] = $this->app->members->roles((int) $member['id']);
        return $member;
    }
    public function touch(array $member): void {
        if ($this->app->now() - $member['last_seen_at'] < 3600) return;
        $this->app->db->exec('UPDATE sessions SET last_seen_at = ? WHERE id = ?', [$this->app->now(), $member['session_id']]);
    }
    public function end(int $sessionId): void { $this->app->db->exec('DELETE FROM sessions WHERE id = ?', [$sessionId]); }
    public function endOthers(int $memberId, int $keepSessionId): void {
        $this->app->db->exec('DELETE FROM sessions WHERE member_id = ? AND id <> ?', [$memberId, $keepSessionId]);
    }
    public function endAll(int $memberId): void { $this->app->db->exec('DELETE FROM sessions WHERE member_id = ?', [$memberId]); }
}
