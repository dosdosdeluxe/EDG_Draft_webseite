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
    public const BANDS = ['bis18' => 'bis 18,0', '18bis26' => '18,1 bis 26,0', 'ueber26' => 'über 26,0'];
    private const CURRENT = '(SELECT hcpi_tenths FROM handicap_entries h WHERE h.member_id = m.id ORDER BY valid_from DESC, id DESC LIMIT 1)';

    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    public function find(int $id): ?array {
        return $this->app->db->one('SELECT m.*, ' . self::CURRENT . ' AS hcpi_tenths FROM members m WHERE id = ?', [$id]);
    }

    public function all(): array {
        return $this->app->db->all('SELECT m.*, ' . self::CURRENT . ' AS hcpi_tenths FROM members m ORDER BY last_name, first_name');
    }

    /** Filtering happens in PHP: SQLite compares umlauts case sensitively. */
    public function search(string $q, string $status, string $band): array {
        return array_values(array_filter($this->all(), function (array $m) use ($q, $status, $band): bool {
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

    public function emailTaken(string $email, int $exceptId): bool {
        return (bool) $this->app->db->value('SELECT 1 FROM members WHERE email = ? AND id <> ?', [$email, $exceptId]);
    }

    /** False if somebody else has saved the record in the meantime. */
    public function update(int $id, int $version, array $f): bool {
        return $this->app->db->exec('UPDATE members SET first_name = ?, last_name = ?, email = ?, phone = ?, joined_on = ?, status = ?, version = version + 1
            WHERE id = ? AND version = ?',
            [$f['first_name'], $f['last_name'], $f['email'], $f['phone'] === '' ? null : $f['phone'], $f['joined_on'], $f['status'], $id, $version]) === 1;
    }

    public function setRole(int $id, int $version, string $role): bool {
        return $this->app->db->exec('UPDATE members SET role = ?, version = version + 1 WHERE id = ? AND version = ?', [$role, $id, $version]) === 1;
    }

    /** Admins who can still log in. */
    public function adminCount(int $exceptId = 0): int {
        return (int) $this->app->db->value("SELECT COUNT(*) FROM members WHERE role = 'admin' AND status <> 'ausgetreten' AND id <> ?", [$exceptId]);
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

    /** Staff can only ever record a withdrawal, so this class offers nothing else for others. */
    public function withdrawConsent(int $id, array $current, int $by): void {
        $this->app->db->exec("INSERT INTO consent_events (member_id, kind, action, at, source, recorded_by, text_version) VALUES (?, ?, 'widerrufen', ?, 'verwaltung', ?, ?)",
            [$id, $current['kind'], $this->app->now(), $by, $current['text_version']]);
    }
}
