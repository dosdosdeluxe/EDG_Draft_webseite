<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Passwordless login: one mail with a link and a six digit code, both valid for 30 minutes. */
final class Auth {
    private const VALID = 30 * 60;
    public const CHANGE_VALID = 30 * 60;
    public const RESET_VALID = 3600;
    public const INVITE_VALID = 14 * 86400;
    private const TRIES_PER_REQUEST = 5;
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    private function emailKey(string $email): string { return hash_hmac('sha256', "mail|$email", $this->app->config->secret()); }
    private function codeMac(string $tokenHash, string $code): string {
        return hash_hmac('sha256', "code|$tokenHash|$code", $this->app->config->secret());
    }

    /** Behaves the same for every address. Returns the id of the mail to deliver, if there is one. */
    public function request(string $email, string $browserHash, string $ip): ?int {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $email, $browserHash, $ip) {
            $rate = $this->app->rateLimit;
            $limits = [
                [$rate->bucket('mail15', $email), 3, 900],
                [$rate->bucket('mailday', $email), 10, 86400],
                [$rate->bucket('ip', $ip), 20, 3600],
                [$rate->bucket('all', ''), 200, 3600],
            ];
            if (!$rate->isFree($limits)) return null;
            $rate->record($limits);

            $member = $db->one("SELECT * FROM members WHERE email = ? AND status <> 'ausgetreten'", [$email]);
            $token = App::randomToken();
            $tokenHash = hash('sha256', $token);
            $code = sprintf('%06d', random_int(0, 999999));
            $now = $this->app->now();
            $db->exec('DELETE FROM login_requests WHERE expires_at < ?', [$now - 86400]);
            $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, code_mac, browser_hash, created_at, expires_at)
                VALUES (?, ?, 'login', ?, ?, ?, ?, ?)",
                [$member['id'] ?? null, $this->emailKey($email), $tokenHash, $this->codeMac($tokenHash, $code), $browserHash, $now, $now + self::VALID]);
            if (!$member) return null;

            $link = $this->app->config->baseUrl() . '?r=login-link&t=' . $token;
            return $this->app->mailer->queue('login', (int) $member['id'], $member['email'], 'Ihre Anmeldung bei den Eagle Golfers',
                "Guten Tag,\n\nmit diesem Link melden Sie sich an:\n$link\n\n"
                . "Oder geben Sie auf der Anmeldeseite diesen Zahlencode ein:\n\n    $code\n\n"
                . "Link und Code gelten 30 Minuten.\nWenn Sie nichts angefordert haben, müssen Sie nichts tun.\n");
        });
    }

    private function open(string $token): ?array {
        return $this->app->db->one("SELECT r.id, r.email_key, r.member_id, m.email FROM login_requests r JOIN members m ON m.id = r.member_id
            WHERE r.token_hash = ? AND r.purpose = 'login' AND r.used_at IS NULL AND r.expires_at > ? AND m.status <> 'ausgetreten'",
            [hash('sha256', $token), $this->app->now()]);
    }

    /** Reading only: mail scanners open links, that must not use them up. */
    public function accountForLink(string $token): ?string { return $this->open($token)['email'] ?? null; }

    /** @return string|null the new session token */
    public function useLink(string $token, string $device): ?string {
        return $this->app->db->transaction(function () use ($token, $device) {
            $request = $this->open($token);
            return $request ? $this->consume($request, $device) : null;
        });
    }

    /** Only the newest request of this browser accepts a code. */
    public function useCode(string $code, string $browserHash, string $ip, string $device): ?string {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $code, $browserHash, $ip, $device) {
            $r = $db->one("SELECT * FROM login_requests WHERE browser_hash = ? AND purpose = 'login' ORDER BY id DESC LIMIT 1", [$browserHash]);
            if (!$r || $r['used_at'] !== null || $r['expires_at'] <= $this->app->now() || $r['failed_tries'] >= self::TRIES_PER_REQUEST) return null;
            $rate = $this->app->rateLimit;
            $limits = [['codeday:' . $r['email_key'], 10, 86400], [$rate->bucket('codeip', $ip), 30, 3600]];
            if (!$rate->isFree($limits)) return null;

            $right = hash_equals($r['code_mac'], $this->codeMac($r['token_hash'], $code));
            $member = $right && $r['member_id'] !== null
                ? $db->one("SELECT * FROM members WHERE id = ? AND status <> 'ausgetreten'", [$r['member_id']]) : null;
            if (!$member) {
                $db->exec('UPDATE login_requests SET failed_tries = failed_tries + 1 WHERE id = ?', [$r['id']]);
                $rate->record($limits);
                return null;
            }
            return $this->consume($r, $device);
        });
    }

    /**
     * Mails a confirmation link to the wished address. Nothing changes until it is confirmed there.
     * A taken address behaves like a free one. Returns the id of the mail to deliver, if there is one.
     */
    public function requestEmailChange(array $member, string $newEmail, string $ip): ?int {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $member, $newEmail, $ip) {
            $rate = $this->app->rateLimit;
            $limits = [
                [$rate->bucket('change', (string) $member['id']), 3, 900],
                [$rate->bucket('mail15', $newEmail), 3, 900],
                [$rate->bucket('mailday', $newEmail), 10, 86400],
                [$rate->bucket('ip', $ip), 20, 3600],
                [$rate->bucket('all', ''), 200, 3600],
            ];
            if (!$rate->isFree($limits)) return null;
            $rate->record($limits);
            $now = $this->app->now();
            // only the newest wish counts
            $db->exec("UPDATE login_requests SET used_at = ? WHERE member_id = ? AND purpose = 'email_change' AND used_at IS NULL", [$now, $member['id']]);
            if ($this->app->members->emailTaken($newEmail, (int) $member['id'])) return null;

            $token = App::randomToken();
            $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, new_email, token_hash, code_mac, browser_hash, created_at, expires_at)
                VALUES (?, ?, 'email_change', ?, ?, '', '', ?, ?)",
                [$member['id'], $this->emailKey($newEmail), $newEmail, hash('sha256', $token), $now, $now + self::VALID]);
            return $this->app->mailer->queue('email_confirm', (int) $member['id'], $newEmail, 'Bitte bestätigen Sie Ihre neue E-Mail-Adresse',
                "Guten Tag,\n\ndiese Adresse soll der neue Zugang für den Mitgliederbereich werden. Zum Bestätigen:\n"
                . $this->app->config->baseUrl() . "?r=email-confirm&t=$token\n\n"
                . "Der Link gilt 30 Minuten.\nWenn Sie nichts angefordert haben, müssen Sie nichts tun.\n");
        });
    }

    private function openChange(string $token): ?array {
        return $this->app->db->one("SELECT r.id, r.member_id, r.new_email, m.email FROM login_requests r JOIN members m ON m.id = r.member_id
            WHERE r.token_hash = ? AND r.purpose = 'email_change' AND r.used_at IS NULL AND r.expires_at > ? AND m.status <> 'ausgetreten'",
            [hash('sha256', $token), $this->app->now()]);
    }

    public function addressForChangeLink(string $token): ?string { return $this->openChange($token)['new_email'] ?? null; }

    /** @return array{member:int,mail:int|null}|null null if the link cannot be used */
    public function confirmEmailChange(string $token): ?array {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $token) {
            $r = $this->openChange($token);
            if (!$r) return null;
            $id = (int) $r['member_id'];
            $now = $this->app->now();
            if ($db->exec('UPDATE login_requests SET used_at = ? WHERE id = ? AND used_at IS NULL AND expires_at > ?', [$now, $r['id'], $now]) !== 1) return null;
            // checked again: the address may have been given away since the wish
            if (!$this->app->config->isAllowedMemberEmail($r['new_email']) || $this->app->members->emailTaken($r['new_email'], $id)) return null;
            $this->app->members->setEmail($id, $r['new_email']);
            $this->app->sessions->endAll($id);
            $this->closeRequests($id);
            $this->app->audit->log('email_change', $id, $id);
            return ['member' => $id, 'mail' => $this->app->mailer->queueAddressChanged($id, $r['email'])];
        });
    }

    private function consume(array $request, string $device): ?string {
        $db = $this->app->db;
        $now = $this->app->now();
        if ($db->exec('UPDATE login_requests SET used_at = ? WHERE id = ? AND used_at IS NULL AND expires_at > ?', [$now, $request['id'], $now]) !== 1) {
            return null;
        }
        $this->closeRequests((int) $request['member_id']);
        $this->app->audit->log('login', (int) $request['member_id'], (int) $request['member_id']);
        return $this->app->sessions->create((int) $request['member_id'], $device);
    }

    /** Closes the open links of a member, all of them or only those of the given purposes. */
    public function closeRequests(int $memberId, array $purposes = []): void {
        $sql = 'UPDATE login_requests SET used_at = ? WHERE member_id = ? AND used_at IS NULL';
        $params = [$this->app->now(), $memberId];
        if ($purposes) {
            $sql .= ' AND purpose IN (' . implode(',', array_fill(0, count($purposes), '?')) . ')';
            $params = array_merge($params, array_values($purposes));
        }
        $this->app->db->exec($sql, $params);
    }

    /**
     * "Forgot password": behaves the same for every address. Only a known member who has not left gets a mail.
     * Returns the id of the mail to deliver, if there is one.
     */
    public function requestReset(string $email, string $ip): ?int {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $email, $ip) {
            $rate = $this->app->rateLimit;
            $limits = [
                [$rate->bucket('mail15', $email), 3, 900],
                [$rate->bucket('mailday', $email), 10, 86400],
                [$rate->bucket('ip', $ip), 20, 3600],
                [$rate->bucket('all', ''), 200, 3600],
            ];
            if (!$rate->isFree($limits)) return null;
            $rate->record($limits);

            $member = $db->one("SELECT * FROM members WHERE email = ? AND status <> 'ausgetreten'", [$email]);
            $now = $this->app->now();
            $db->exec('DELETE FROM login_requests WHERE expires_at < ?', [$now - 86400]);
            // only the newest link works
            if ($member) $this->closeRequests((int) $member['id'], ['reset']);
            $token = App::randomToken();
            $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, created_at, expires_at) VALUES (?, ?, 'reset', ?, ?, ?)",
                [$member['id'] ?? null, $this->emailKey($email), hash('sha256', $token), $now, $now + self::RESET_VALID]);
            if (!$member) return null;
            return $this->app->mailer->queue('password_reset', (int) $member['id'], $member['email'], 'Neues Passwort für den Mitgliederbereich',
                "Guten Tag,\n\nmit diesem Link legen Sie ein neues Passwort fest:\n" . $this->setLink($token) . "\n\n"
                . "Der Link gilt 60 Minuten.\nWenn Sie nichts angefordert haben, müssen Sie nichts tun. Ihr bisheriges Passwort gilt weiter.\n");
        });
    }

    private function setLink(string $token): string { return $this->app->config->baseUrl() . '?r=password-set&t=' . $token; }

    /** The member behind an open invitation or reset link, with request_id and link_purpose. */
    private function openSetLink(string $token): ?array {
        return $this->app->db->one("SELECT m.*, r.id AS request_id, r.purpose AS link_purpose FROM login_requests r JOIN members m ON m.id = r.member_id
            WHERE r.token_hash = ? AND r.purpose IN ('invite', 'reset') AND r.used_at IS NULL AND r.expires_at > ? AND m.status <> 'ausgetreten'",
            [hash('sha256', $token), $this->app->now()]);
    }

    /** Reading only: the member an open invitation or reset link belongs to. */
    public function setLinkMember(string $token): ?array { return $this->openSetLink($token); }

    /**
     * Uses the link once: sets the password, ends every session, closes every open link, lifts the block
     * of the address, sends a notice and starts a new session.
     * @return array{session:string,mail:int|null}|null null if the link cannot be used
     */
    public function setPasswordWithLink(string $token, string $password, string $device): ?array {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $token, $password, $device) {
            $link = $this->openSetLink($token);
            if (!$link) return null;
            $now = $this->app->now();
            if ($db->exec('UPDATE login_requests SET used_at = ? WHERE id = ? AND used_at IS NULL AND expires_at > ?', [$now, $link['request_id'], $now]) !== 1) return null;
            $id = (int) $link['id'];
            $this->app->members->setPassword($id, Passwords::hash($password, $this->app->config->passwordOptions()), $now);
            $this->app->sessions->endAll($id);
            $this->closeRequests($id);
            $this->app->rateLimit->clear($this->app->rateLimit->bucket('pwfail', $link['email']));
            $this->app->audit->log('password_set', $id, $id, $link['link_purpose']);
            return [
                'mail' => $this->app->mailer->queuePasswordChanged($id, $link['email']),
                'session' => $this->app->sessions->create($id, $device),
            ];
        });
    }
}
