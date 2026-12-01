<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Messages from the board to members who agreed to receive them, and the unsubscribe link in each. */
final class Newsletter {
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    /** Members whose newest decision about newsletters is a yes, read at the moment of asking. */
    public function recipients(bool $withDormant): array {
        $statuses = $withDormant ? "'aktiv', 'ruhend'" : "'aktiv'";
        return $this->app->db->all("SELECT m.* FROM members m WHERE m.status IN ($statuses)
            AND (SELECT action FROM consent_events c WHERE c.member_id = m.id AND c.kind = 'rundmail' ORDER BY c.id DESC LIMIT 1) = 'erteilt'
            ORDER BY m.last_name, m.first_name");
    }

    /** Stores the checked message for the preview; old unsent drafts go. */
    public function draft(int $by, string $subject, string $body, bool $withDormant): int {
        return $this->app->db->transaction(function () use ($by, $subject, $body, $withDormant) {
            $now = $this->app->now();
            $this->app->db->exec('DELETE FROM newsletter_drafts WHERE sent_at IS NULL AND created_at < ?', [$now - 86400]);
            $this->app->db->exec('INSERT INTO newsletter_drafts (created_by, subject, body, with_dormant, created_at) VALUES (?, ?, ?, ?, ?)',
                [$by, $subject, $body, $withDormant ? 1 : 0, $now]);
            return $this->app->db->lastId();
        });
    }

    /**
     * Sends a draft of this author exactly once.
     * @return array<int,int|null>|string the mails to deliver, 'sent' if it went out before, 'gone' if there is no such draft
     */
    public function send(int $draftId, int $by) {
        return $this->app->db->transaction(function () use ($draftId, $by) {
            $d = $this->app->db->one('SELECT * FROM newsletter_drafts WHERE id = ? AND created_by = ?', [$draftId, $by]);
            if (!$d) return 'gone';
            if ($this->app->db->exec('UPDATE newsletter_drafts SET sent_at = ? WHERE id = ? AND sent_at IS NULL', [$this->app->now(), $draftId]) !== 1) return 'sent';
            [$subject, $body, $withDormant] = [$d['subject'], $d['body'], (bool) $d['with_dormant']];
            $mails = [];
            foreach ($this->recipients($withDormant) as $m) {
                $mails[] = $this->app->mailer->queue('rundmail', (int) $m['id'], $m['email'], $subject, rtrim($body) . "\n\n-- \n"
                    . 'Sie bekommen diese E-Mail, weil Sie Rundmails des Vereins zugestimmt haben. Abmelden: ' . $this->unsubscribeLink((int) $m['id']) . "\n");
            }
            $this->app->audit->log('message_sent', $by, null, count($mails) . ' Empfänger');
            return $mails;
        });
    }

    private function key(int $memberId): string { return hash_hmac('sha256', "unsubscribe|$memberId|rundmail", $this->app->config->secret()); }

    public function unsubscribeLink(int $memberId): string {
        return $this->app->config->baseUrl() . "?r=unsubscribe&m=$memberId&k=" . $this->key($memberId);
    }

    public function isValid(string $memberId, string $key): bool {
        return preg_match('/^[1-9]\d{0,9}$/', $memberId) === 1 && hash_equals($this->key((int) $memberId), $key)
            && $this->app->db->value('SELECT 1 FROM members WHERE id = ?', [(int) $memberId]) !== null;
    }

    /** Records a withdrawal unless there is none to make. */
    public function unsubscribe(int $memberId): void {
        $this->app->db->transaction(function () use ($memberId) {
            $current = $this->app->members->consents($memberId)['rundmail'] ?? null;
            if ($current && $current['action'] === 'erteilt') $this->app->members->recordOwnConsent($memberId, 'rundmail', 'widerrufen', 'abmeldelink');
        });
    }
}
