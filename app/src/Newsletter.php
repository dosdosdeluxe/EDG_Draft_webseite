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

    /** @return array<int,int|null> one entry per recipient: the mail to deliver, if any */
    public function send(string $subject, string $body, bool $withDormant, int $by): array {
        return $this->app->db->transaction(function () use ($subject, $body, $withDormant, $by) {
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
