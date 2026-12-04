<?php
namespace Edg;
defined('EDG_APP') || exit;

final class MemberRepo {
    public const STATUS = ['aktiv' => 'Aktiv', 'ruhend' => 'Ruhend', 'ausgetreten' => 'Ausgetreten'];
    public const CONSENTS = [
        'rundmail' => 'Rundmails des Vereins',
        'turnierergebnisse' => 'Turnierergebnisse per Mail',
        'fotos' => 'Fotos veröffentlichen',
        'name_ergebnisliste' => 'Name in Ergebnislisten',
    ];
    /** Wording shown to members. A draft until somebody with legal knowledge has checked it. */
    public const CONSENT_TEXT_VERSION = 'entwurf-1';
    private const AT_ONCE = ' Ein Widerruf wirkt sofort: Danach bekommen Sie diese E-Mails nicht mehr.';
    private const BY_HAND = ' Das geschieht nicht automatisch: Der Verein sieht Ihre Wahl und muss sie bei Veröffentlichungen beachten.';
    public const CONSENT_TEXTS = [
        'rundmail' => 'Einladungen, Absagen, Mitgliederversammlung.' . self::AT_ONCE,
        'turnierergebnisse' => 'Nachricht, sobald eine Wertung fertig ist.' . self::AT_ONCE,
        'fotos' => 'Bilder, auf denen Sie erkennbar sind.' . self::BY_HAND,
        'name_ergebnisliste' => 'Ihr Name erscheint öffentlich in den Wertungen.' . self::BY_HAND,
    ];
    public const COLOR_PROFILES = ['klassisch' => 'Klassisch', 'grau' => 'Grautöne', 'modern' => 'Modern'];
    public const BANDS = ['bis18' => 'bis 18,0', '18bis26' => '18,1 bis 26,0', 'ueber26' => 'über 26,0'];
    private const CURRENT = '(SELECT hcpi_tenths FROM handicap_entries h WHERE h.member_id = m.id ORDER BY valid_from DESC, id DESC LIMIT 1)';

    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    public function find(int $id): ?array {
        $m = $this->app->db->one('SELECT m.*, ' . self::CURRENT . ' AS hcpi_tenths FROM members m WHERE id = ?', [$id]);
        if ($m) $m['roles'] = $this->roles($id);
        return $m;
    }

    public function all(): array {
        $today = $this->app->today();
        $byMember = [];
        foreach ($this->app->db->all('SELECT member_id, role FROM member_roles') as $r) $byMember[(int) $r['member_id']][] = $r['role'];
        return array_map(function (array $m) use ($byMember) {
            $m['roles'] = Permissions::sortRoles($byMember[(int) $m['id']] ?? []);
            return $m;
        }, $this->app->db->all('SELECT m.*, ' . self::CURRENT . " AS hcpi_tenths,
            (SELECT COUNT(*) FROM entries e JOIN tournaments t ON t.id = e.tournament_id WHERE e.member_id = m.id AND e.state = 'platz'
             AND t.status <> 'abgesagt' AND t.play_date >= ? AND t.play_date < ?) AS played
            FROM members m ORDER BY last_name, first_name", [substr($today, 0, 4) . '-01-01', $today]));
    }

    /** Extra roles, highest first. */
    public function roles(int $id): array {
        return Permissions::sortRoles(array_column($this->app->db->all('SELECT role FROM member_roles WHERE member_id = ?', [$id]), 'role'));
    }

    /** Filtering happens in PHP: SQLite compares umlauts case sensitively. */
    public function search(string $q, string $status, string $band, string $played = ''): array {
        return array_values(array_filter($this->all(), function (array $m) use ($q, $status, $band, $played): bool {
            if ($played === 'nein' && (int) $m['played'] > 0) return false;
            if ($q !== '' && mb_stripos($m['first_name'] . ' ' . $m['last_name'] . ' ' . $m['email'], $q, 0, 'UTF-8') === false) return false;
            if (isset(self::STATUS[$status]) && $m['status'] !== $status) return false;
            if (!isset(self::BANDS[$band])) return true;
            $h = $m['hcpi_tenths'];
            if ($h === null) return false;
            if ($band === 'bis18') return $h <= 180;
            if ($band === '18bis26') return $h > 180 && $h <= 260;
            return $h > 260;
        }));
    }

    /** A new member from an import: base role only, the version starts at 1. */
    public function create(array $f): int {
        $this->app->db->exec('INSERT INTO members (first_name, last_name, email, phone, joined_on, status, role, member_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$f['first_name'], $f['last_name'], $f['email'], $f['phone'] === '' ? null : $f['phone'], $f['joined_on'], $f['status'], 'mitglied', self::numberOrNull($f['member_no'] ?? '')]);
        return $this->app->db->lastId();
    }

    public function byEmail(string $email): ?array {
        $m = $this->app->db->one('SELECT * FROM members WHERE email = ?', [$email]);
        return $m ? $this->find((int) $m['id']) : null;
    }

    public function emailTaken(string $email, int $exceptId): bool {
        return (bool) $this->app->db->value('SELECT 1 FROM members WHERE email = ? AND id <> ?', [$email, $exceptId]);
    }

    /** False if somebody else has saved the record in the meantime. */
    public function update(int $id, int $version, array $f): bool {
        return $this->app->db->exec('UPDATE members SET first_name = ?, last_name = ?, email = ?, phone = ?, joined_on = ?, status = ?, member_no = ?, version = version + 1
            WHERE id = ? AND version = ?',
            [$f['first_name'], $f['last_name'], $f['email'], $f['phone'] === '' ? null : $f['phone'], $f['joined_on'], $f['status'], self::numberOrNull($f['member_no'] ?? ''), $id, $version]) === 1;
    }

    /** The format of a member number: optional, at most 20 letters, digits, dots, dashes or slashes. */
    public static function validNumber(string $no): bool { return $no === '' || preg_match('/^[A-Za-z0-9.\/-]{1,20}$/', $no) === 1; }

    /** Another member has this number. */
    public function numberTaken(string $no, int $exceptId): bool {
        return $no !== '' && (bool) $this->app->db->value('SELECT 1 FROM members WHERE member_no = ? AND id <> ?', [$no, $exceptId]);
    }

    private static function numberOrNull(string $no): ?string { return $no === '' ? null : $no; }

    /** Replaces all extra roles; members.role becomes the highest. False if the record was saved in the meantime. */
    public function setRoles(int $id, int $version, array $roles): bool {
        $db = $this->app->db;
        if ($db->exec('UPDATE members SET role = ?, version = version + 1 WHERE id = ? AND version = ?', [Permissions::highest($roles), $id, $version]) !== 1) return false;
        $db->exec('DELETE FROM member_roles WHERE member_id = ?', [$id]);
        foreach ($roles as $role) $db->exec('INSERT INTO member_roles (member_id, role) VALUES (?, ?)', [$id, $role]);
        return true;
    }

    /** Admins who can still log in. */
    public function adminCount(int $exceptId = 0): int {
        return (int) $this->app->db->value("SELECT COUNT(*) FROM member_roles r JOIN members m ON m.id = r.member_id
            WHERE r.role = 'admin' AND m.status <> 'ausgetreten' AND m.id <> ?", [$exceptId]);
    }

    public function handicapHistory(int $id): array {
        return $this->app->db->all('SELECT * FROM handicap_entries WHERE member_id = ? ORDER BY valid_from DESC, id DESC', [$id]);
    }

    public function addHandicap(int $id, string $validFrom, int $tenths, string $occasion, int $by): void {
        $this->app->db->exec('INSERT INTO handicap_entries (member_id, valid_from, hcpi_tenths, occasion, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $validFrom, $tenths, $occasion, $by, $this->app->now()]);
    }

    /** Latest event per kind; a kind without a row was never consented to. */
    public function consents(int $id): array {
        $latest = [];
        foreach ($this->app->db->all('SELECT * FROM consent_events WHERE member_id = ? ORDER BY id', [$id]) as $event) {
            $latest[$event['kind']] = $event;
        }
        return $latest;
    }

    /** The member's own name and phone. False if the record was saved in the meantime. */
    public function updateContact(int $id, int $version, string $first, string $last, string $phone): bool {
        return $this->app->db->exec('UPDATE members SET first_name = ?, last_name = ?, phone = ?, version = version + 1 WHERE id = ? AND version = ?',
            [$first, $last, $phone === '' ? null : $phone, $id, $version]) === 1;
    }

    /** The record version stays: a new password must not collide with an open edit form. */
    public function setPassword(int $id, string $hash, int $at): void {
        $this->app->db->exec('UPDATE members SET password_hash = ?, password_set_at = ? WHERE id = ?', [$hash, $at, $id]);
    }

    /** Same password, stronger hash: the time of setting stays. */
    public function rehashPassword(int $id, string $hash): void {
        $this->app->db->exec('UPDATE members SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    public function setColorProfile(int $id, string $profile): void {
        $this->app->db->exec('UPDATE members SET color_profile = ? WHERE id = ?', [$profile, $id]);
    }

    public function clearPassword(int $id): void {
        $this->app->db->exec('UPDATE members SET password_hash = NULL, password_set_at = NULL WHERE id = ?', [$id]);
    }

    public function setEmail(int $id, string $email): void {
        $this->app->db->exec('UPDATE members SET email = ?, version = version + 1 WHERE id = ?', [$email, $id]);
    }

    /** Only for the member's own decision, so there is one id for "who" and "about whom". */
    public function recordOwnConsent(int $id, string $kind, string $action, string $source = 'mitglied'): void {
        $this->app->db->exec('INSERT INTO consent_events (member_id, kind, action, at, source, recorded_by, text_version) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $kind, $action, $this->app->now(), $source, $id, self::CONSENT_TEXT_VERSION]);
    }

    /** Staff can only ever record a withdrawal, so this class offers nothing else for others. */
    public function withdrawConsent(int $id, array $current, int $by): void {
        $this->app->db->exec("INSERT INTO consent_events (member_id, kind, action, at, source, recorded_by, text_version) VALUES (?, ?, 'widerrufen', ?, 'verwaltung', ?, ?)",
            [$id, $current['kind'], $this->app->now(), $by, $current['text_version']]);
    }
}
