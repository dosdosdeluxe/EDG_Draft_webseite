<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Checked rows of an upload, kept for one hour between preview and creating. */
final class ImportBatches {
    public const VALID = 3600;
    private const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'joined_on', 'status', 'hcpi_tenths', 'member_no', 'state', 'problem'];
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    public function create(int $by, array $rows): int {
        return $this->app->db->transaction(function () use ($by, $rows) {
            $db = $this->app->db;
            $now = $this->app->now();
            $db->exec('DELETE FROM import_batches WHERE expires_at <= ?', [$now]);
            $db->exec('INSERT INTO import_batches (created_by, created_at, expires_at) VALUES (?, ?, ?)', [$by, $now, $now + self::VALID]);
            $id = $db->lastId();
            foreach ($rows as $r) {
                $db->exec('INSERT INTO import_rows (batch_id, line, ' . implode(', ', self::FIELDS) . ') VALUES (?, ?' . str_repeat(', ?', count(self::FIELDS)) . ')',
                    array_merge([$id, $r['line']], array_map(fn ($f) => $r[$f], self::FIELDS)));
            }
            return $id;
        });
    }

    /** Runs on every POST, so that nothing outlives its hour for long. */
    public function purgeExpired(): void {
        $this->app->db->exec('DELETE FROM import_batches WHERE expires_at <= ?', [$this->app->now()]);
    }

    /** Only the uploader's own batch, and only while it is valid. */
    public function rows(int $id, int $by): ?array {
        $ok = $this->app->db->value('SELECT 1 FROM import_batches WHERE id = ? AND created_by = ? AND expires_at > ?', [$id, $by, $this->app->now()]);
        return $ok ? $this->app->db->all('SELECT * FROM import_rows WHERE batch_id = ? ORDER BY line', [$id]) : null;
    }

    /** Creates the new members of the batch and deletes it. Returns how many were created, null if the batch is gone. */
    public function apply(int $id, int $by): ?int {
        return $this->app->db->transaction(function () use ($id, $by) {
            $rows = $this->rows($id, $by);
            if ($rows === null) return null;
            $created = 0;
            foreach ($rows as $r) {
                // checked again: the address may have been taken since the preview
                if ($r['state'] !== 'neu' || $this->app->members->emailTaken($r['email'], 0)) continue;
                // checked again too: the number may have been given to somebody else since the preview
                if ($this->app->members->numberTaken($r['member_no'], 0)) continue;
                $memberId = $this->app->members->create($r);
                if ($r['hcpi_tenths'] !== null) $this->app->members->addHandicap($memberId, $this->app->today(), (int) $r['hcpi_tenths'], 'Import', $by);
                $created++;
            }
            $this->app->db->exec('DELETE FROM import_batches WHERE id = ?', [$id]);
            $this->app->audit->log('members_import', $by, null, "$created angelegt");
            return $created;
        });
    }
}
