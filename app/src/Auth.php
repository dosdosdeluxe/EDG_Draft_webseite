<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * Login with address and password. Board and admin also enter a code that comes by mail.
 * Invitations and "forgot password" lead to the same page to set a password.
 */
final class Auth {
    public const CHANGE_VALID = 30 * 60;
    public const RESET_VALID = 3600;
    public const INVITE_VALID = 14 * 86400;
    /** These roles see every member's data, a password alone is not enough for them. */
    public const SECOND_FACTOR_ROLES = ['vorstand', 'admin'];
    public const CODE_VALID = 600;
    public const CODE_TRIES = 5;
    private const NO = ['status' => 'wrong', 'session' => null, 'mail' => null];
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    private function emailKey(string $email): string { return hash_hmac('sha256', "mail|$email", $this->app->config->secret()); }
    private function codeMac(string $tokenHash, string $code): string {
        return hash_hmac('sha256', "code|$tokenHash|$code", $this->app->config->secret());
    }

    /**
     * Checks address and password. Every unknown, left or passwordless address costs the same work and counts
     * as a failed try, so neither the answer nor the block tells which addresses exist.
     * @return array{status:string,session:?string,mail:?int} status ok, code, wrong or blocked
     */
    public function login(string $email, string $password, string $browserHash, string $ip, string $device): array {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $email, $password, $browserHash, $ip, $device) {
            $rate = $this->app->rateLimit;
            $limits = [[$rate->bucket('pwfail', $email), 10, 3600], [$rate->bucket('pwfailip', $ip), 30, 3600]];
            if (!$rate->isFree($limits)) return ['status' => 'blocked'] + self::NO;
            $member = $db->one("SELECT * FROM members WHERE email = ? AND status <> 'ausgetreten'", [$email]);
            $hash = $member['password_hash'] ?? null;
            $options = $this->app->config->passwordOptions();
            // Without a hash of its own, check against a stored one: same cost, same time, and
            // password_verify never throws (password_hash refuses a null byte on newer PHP).
            $right = $hash !== null && password_verify($password, $hash);
            if ($hash === null) password_verify($password, $this->comparisonHash($options));
            if (!$right) {
                $rate->record($limits);
                return self::NO;
            }
            $id = (int) $member['id'];
            if (Passwords::needsRehash($hash, $options)) $this->app->members->rehashPassword($id, Passwords::hash($password, $options));

            if (array_intersect($this->app->members->roles($id), self::SECOND_FACTOR_ROLES)) {
                // own counters: requests for a new password must not block the code
                $mailLimits = [[$rate->bucket('code15', $email), 3, 900], [$rate->bucket('codeday', $email), 10, 86400]];
                if (!$rate->isFree($mailLimits)) return ['status' => 'blocked'] + self::NO;
                $rate->record($mailLimits);
                $this->closeRequests($id, ['second_factor']);
                $tokenHash = hash('sha256', App::randomToken());
                $code = sprintf('%06d', random_int(0, 999999));
                $now = $this->app->now();
                $db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, code_mac, browser_hash, created_at, expires_at)
                    VALUES (?, ?, 'second_factor', ?, ?, ?, ?, ?)",
                    [$id, $this->emailKey($email), $tokenHash, $this->codeMac($tokenHash, $code), $browserHash, $now, $now + self::CODE_VALID]);
                $mail = $this->app->mailer->queue('login_code', $id, $member['email'], 'Ihr Anmeldecode für die Eagle Golfers',
                    "Guten Tag,\n\nIhr Code für die Anmeldung:\n\n    $code\n\nDer Code gilt 10 Minuten.\n"
                    . "Wenn Sie sich nicht gerade angemeldet haben, kennt jemand Ihr Passwort. Bitte legen Sie dann über „Passwort vergessen?“ ein neues fest.\n");
                return ['status' => 'code', 'session' => null, 'mail' => $mail];
            }
            return ['status' => 'ok', 'session' => $this->startLogin($id, $device), 'mail' => null];
        });
    }

    private function comparisonHash(array $options): string {
        $stored = $this->app->db->value('SELECT password_hash FROM members WHERE password_hash IS NOT NULL LIMIT 1');
        return is_string($stored) ? $stored : Passwords::hash(App::randomToken(), $options);
    }

    /** Open set links and codes are no longer needed; a pending address change stays. */
    private function startLogin(int $memberId, string $device): string {
        $this->closeRequests($memberId, ['invite', 'reset', 'second_factor']);
        $this->app->audit->log('login', $memberId, $memberId);
        return $this->app->sessions->create($memberId, $device);
    }

    /**
     * The current password of a logged-in member, before changing password or address.
     * Wrong tries count against the same limits as the login, so a stolen session cannot guess it.
     * @return string ok, wrong or blocked
     */
    public function verifyCurrent(array $member, string $password, string $ip): string {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $member, $password, $ip) {
            $rate = $this->app->rateLimit;
            $limits = [[$rate->bucket('pwfail', $member['email']), 10, 3600], [$rate->bucket('pwfailip', $ip), 30, 3600]];
            if (!$rate->isFree($limits)) return 'blocked';
            $hash = $db->value('SELECT password_hash FROM members WHERE id = ?', [$member['id']]);
            if ($hash !== null && password_verify($password, $hash)) return 'ok';
            $rate->record($limits);
            return 'wrong';
        });
    }

    /** Keeps this session, ends the others, closes every open link. Returns the notice mail to deliver. */
    public function changePassword(array $member, string $new): ?int {
        return $this->app->db->transaction(function () use ($member, $new) {
            $id = (int) $member['id'];
            $this->app->members->setPassword($id, Passwords::hash($new, $this->app->config->passwordOptions()), $this->app->now());
            $this->app->sessions->endOthers($id, (int) $member['session_id']);
            $this->closeRequests($id);
            $this->app->rateLimit->clear($this->app->rateLimit->bucket('pwfail', $member['email']));
            $this->app->audit->log('password_change', $id, $id);
            return $this->app->mailer->queuePasswordChanged($id, $member['email']);
        });
    }

    /** Only the newest request of this browser accepts a code. */
    public function useCode(string $code, string $browserHash, string $ip, string $device): ?string {
        $db = $this->app->db;
        return $db->transaction(function () use ($db, $code, $browserHash, $ip, $device) {
            $r = $db->one("SELECT * FROM login_requests WHERE browser_hash = ? AND purpose = 'second_factor' ORDER BY id DESC LIMIT 1", [$browserHash]);
            if (!$r || $r['used_at'] !== null || $r['expires_at'] <= $this->app->now() || $r['failed_tries'] >= self::CODE_TRIES) return null;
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
                [$member['id'], $this->emailKey($newEmail), $newEmail, hash('sha256', $token), $now, $now + self::CHANGE_VALID]);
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
        return $this->startLogin((int) $request['member_id'], $device);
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
            // Counted per address and IP: a stranger on one IP cannot use up the member's links.
            // The daily cap per address protects the mailbox from many IPs.
            $limits = [
                [$rate->bucket('reset15', "$email|$ip"), 3, 900],
                [$rate->bucket('resetday', "$email|$ip"), 10, 86400],
                [$rate->bucket('resetaddr', $email), 30, 86400],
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

    /** One invitation per member: a new one closes the old link. Not counted against the public mail limits. */
    private function sendInvite(array $member, int $by): ?int {
        $id = (int) $member['id'];
        $this->closeRequests($id, ['invite']);
        $token = App::randomToken();
        $now = $this->app->now();
        $this->app->db->exec("INSERT INTO login_requests (member_id, email_key, purpose, token_hash, created_at, expires_at) VALUES (?, ?, 'invite', ?, ?, ?)",
            [$id, $this->emailKey($member['email']), hash('sha256', $token), $now, $now + self::INVITE_VALID]);
        $this->app->audit->log('invite_sent', $by, $id);
        return $this->app->mailer->queue('invite', $id, $member['email'], 'Einladung in den Mitgliederbereich der Eagle Golfers',
            'Guten Tag ' . trim($member['first_name'] . ' ' . $member['last_name']) . ",\n\n"
            . "der Verein hat einen Mitgliederbereich. Dort sehen Sie Ihre Daten und Vorgaben und entscheiden selbst über Ihre Einwilligungen.\n\n"
            . "Mit diesem Link legen Sie Ihr Passwort fest:\n" . $this->setLink($token) . "\n\n"
            . "Der Link gilt 14 Tage. Danach können Sie auf der Anmeldeseite über „Passwort vergessen?“ jederzeit einen neuen anfordern.\n");
    }

    /** The caller makes sure the member has no password and has not left. */
    public function invite(array $member, int $by): ?int {
        return $this->app->db->transaction(fn () => $this->sendInvite($member, $by));
    }

    /** Active and dormant members without password and without a valid invitation. */
    public function inviteCandidates(): array {
        return $this->app->db->all("SELECT m.* FROM members m WHERE m.status IN ('aktiv', 'ruhend') AND m.password_hash IS NULL
            AND NOT EXISTS (SELECT 1 FROM login_requests r WHERE r.member_id = m.id AND r.purpose = 'invite' AND r.used_at IS NULL AND r.expires_at > ?)
            ORDER BY m.last_name, m.first_name", [$this->app->now()]);
    }

    /** @return array<int,int|null> one entry per invited member: the mail to deliver, if any */
    public function inviteAll(int $by): array {
        return $this->app->db->transaction(function () use ($by) {
            $mails = [];
            foreach ($this->inviteCandidates() as $member) $mails[] = $this->sendInvite($member, $by);
            return $mails;
        });
    }

    public function openInviteCount(): int {
        return (int) $this->app->db->value("SELECT COUNT(*) FROM login_requests WHERE purpose = 'invite' AND used_at IS NULL AND expires_at > ?", [$this->app->now()]);
    }

    public function latestInvite(int $memberId): ?array {
        return $this->app->db->one("SELECT * FROM login_requests WHERE member_id = ? AND purpose = 'invite' ORDER BY id DESC LIMIT 1", [$memberId]);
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
