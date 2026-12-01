<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Call inside a transaction, so that counting and recording cannot be raced. */
final class RateLimit {
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    /** Bucket names carry no address and no IP in clear text. */
    public function bucket(string $kind, string $value): string {
        return $kind . ':' . hash_hmac('sha256', "rate|$kind|$value", $this->app->config->secret());
    }
    /** @param array<int,array{0:string,1:int,2:int}> $limits bucket, maximum, window in seconds */
    public function isFree(array $limits): bool {
        foreach ($limits as [$bucket, $max, $window]) {
            $n = (int) $this->app->db->value('SELECT COUNT(*) FROM rate_events WHERE bucket = ? AND at > ?', [$bucket, $this->app->now() - $window]);
            if ($n >= $max) return false;
        }
        return true;
    }
    public function clear(string $bucket): void {
        $this->app->db->exec('DELETE FROM rate_events WHERE bucket = ?', [$bucket]);
    }
    public function record(array $limits): void {
        $this->app->db->exec('DELETE FROM rate_events WHERE at <= ?', [$this->app->now() - 86400]);
        foreach ($limits as [$bucket]) {
            $this->app->db->exec('INSERT INTO rate_events (bucket, at) VALUES (?, ?)', [$bucket, $this->app->now()]);
        }
    }
}
