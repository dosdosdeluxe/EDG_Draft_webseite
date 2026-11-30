<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Db {
    private \PDO $pdo;

    public function __construct(string $path) {
        $this->pdo = new \PDO('sqlite:' . $path, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        // no WAL: the storage may be a network drive
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    private function statement(string $sql, array $params): \PDOStatement {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st;
    }
    /** Runs a writing statement, returns the number of changed rows. */
    public function exec(string $sql, array $params = []): int { return $this->statement($sql, $params)->rowCount(); }
    public function all(string $sql, array $params = []): array { return $this->statement($sql, $params)->fetchAll(); }
    public function one(string $sql, array $params = []): ?array { return $this->all($sql, $params)[0] ?? null; }
    public function value(string $sql, array $params = []) { $row = $this->one($sql, $params); return $row ? reset($row) : null; }
    public function lastId(): int { return (int) $this->pdo->lastInsertId(); }

    /**
     * BEGIN IMMEDIATE takes the write lock right away. PDO::beginTransaction() would only lock
     * on the first write, so two requests could both read the same free state.
     */
    public function transaction(callable $fn) {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $fn();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public function queryOnly(bool $on): void { $this->pdo->exec('PRAGMA query_only = ' . ($on ? '1' : '0')); }

    /** Applies migrations/NNN.sql in order; $after runs inside the same transaction. */
    public function migrate(string $dir, callable $after): void {
        $files = glob($dir . '/*.sql');
        sort($files);
        if ((int) $this->value('PRAGMA user_version') >= count($files)) return;
        $this->transaction(function () use ($files, $after) {
            // read again: another request may have been faster
            $version = (int) $this->value('PRAGMA user_version');
            foreach ($files as $index => $file) {
                if ($index < $version) continue;
                $this->pdo->exec(file_get_contents($file));
                $this->pdo->exec('PRAGMA user_version = ' . ($index + 1));
            }
            if ($version === 0) $after();
        });
    }
}
