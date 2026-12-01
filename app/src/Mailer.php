<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Mailer {
    private const KEEP = 7 * 86400;
    private App $app;
    /** @var callable(string,string,string,string):bool */
    private $transport;

    public function __construct(App $app, callable $transport) {
        $this->app = $app;
        $this->transport = $transport;
    }

    /** Stores the message and returns its id. Delivery happens later with deliver(). */
    public function queue(string $kind, ?int $memberId, string $recipient, string $subject, string $body): ?int {
        if ($this->app->config->mailMode() === 'off' || !Config::isValidEmail($recipient)) return null;
        $this->app->db->exec('DELETE FROM outbox WHERE created_at < ?', [$this->app->now() - self::KEEP]);
        $this->app->db->exec('INSERT INTO outbox (kind, member_id, recipient, subject, body, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$kind, $memberId, $recipient, $subject, $body, $this->app->now()]);
        return $this->app->db->lastId();
    }

    /** The old address learns about the change, but not the new address. */
    public function queueAddressChanged(int $memberId, string $oldAddress): ?int {
        return $this->queue('email_changed', $memberId, $oldAddress, 'Ihre E-Mail-Adresse beim Verein wurde geändert',
            "Guten Tag,\n\ndie E-Mail-Adresse für Ihren Zugang zum Mitgliederbereich wurde geändert.\n"
            . "Wenn Sie davon nichts wissen, melden Sie sich bitte beim Vorstand.\n");
    }

    /** Sent after every new password, so that a stranger setting one does not go unnoticed. */
    public function queuePasswordChanged(int $memberId, string $to): ?int {
        return $this->queue('password_changed', $memberId, $to, 'Ihr Passwort wurde geändert',
            "Guten Tag,\n\nfür Ihren Zugang zum Mitgliederbereich wurde ein neues Passwort festgelegt.\n"
            . "Waren Sie das nicht, legen Sie bitte über „Passwort vergessen?“ ein neues fest und melden Sie sich beim Vorstand.\n");
    }

    public function deliver(int $id): void {
        $mail = $this->app->db->one('SELECT * FROM outbox WHERE id = ? AND sent_at IS NULL', [$id]);
        if (!$mail) return;
        $channel = 'mailbox';
        if ($this->app->config->mailMode() === 'real' && $mail['recipient'] === $this->app->config->realOnlyTo()) {
            $channel = $this->sendReal($mail['recipient'], $mail['subject'], $mail['body']) ? 'real' : 'failed';
        }
        // Really sent mail loses its text: it must never be readable in the test mailbox.
        $this->app->db->exec("UPDATE outbox SET sent_at = ?, channel = ?, body = CASE WHEN ? = 'mailbox' THEN body ELSE '' END WHERE id = ?",
            [$this->app->now(), $channel, $channel, $id]);
    }

    /** The only place that lets a mail leave the server. */
    public function sendReal(string $to, string $subject, string $body): bool {
        $config = $this->app->config;
        if ($config->mailMode() !== 'real' || $to === '' || $to !== $config->realOnlyTo()) return false;
        $from = $config->mailFrom();
        if (!Config::isValidEmail($to) || !Config::isValidEmail($from) || preg_match('/[\r\n\0]/', $subject)) return false;
        $headers = "From: $from\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
        return ($this->transport)($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    }

    public function mailbox(): array {
        return $this->app->db->all("SELECT * FROM outbox WHERE channel = 'mailbox' AND created_at >= ? ORDER BY id DESC",
            [$this->app->now() - self::KEEP]);
    }
}
