<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Audit {
    private App $app;
    public function __construct(App $app) { $this->app = $app; }
    public function log(string $action, ?int $actor, ?int $subject = null, string $details = ''): void {
        $this->app->db->exec('INSERT INTO audit_log (at, actor_id, action, subject_member_id, details) VALUES (?, ?, ?, ?, ?)',
            [$this->app->now(), $actor, $action, $subject, $details]);
    }
}
