<?php
declare(strict_types=1);

define('EDG_APP', true);
require __DIR__ . '/../src/bootstrap.php';

use Edg\App;
use Edg\Request;
use Edg\Response;
use Edg\Router;

const BASE_URL = 'http://127.0.0.1:8081/mitglieder/index.php';
const ADMIN = 'h.wagner@example.org';
const ADMIN2 = 'j.vogel@example.org';
const BOARD = 'k.petersen@example.org';
const BOARD2 = 'g.brandt@example.org';
const CAPTAIN = 't.richter@example.org';
const EDITOR = 'm.schulz@example.org';
const MEMBER = 'a.berger@example.org';
const MEMBER2 = 'r.neumann@example.org';
const DORMANT = 'w.sommer@example.org';
const LEFT = 'h.beck@example.org';
/** Only ever set in throwaway test databases. */
const TEST_PASSWORD = 'Abschlag am Sonntag 9';

final class World {
    public int $now;
    /** @var array<int,array> mails handed to the real transport */
    public array $sent = [];
    public App $app;
    public array $config;
    private string $dir;

    public function __construct(array $overrides = []) {
        $this->now = gmmktime(10, 0, 0, 11, 30, 2026);
        $this->dir = sys_get_temp_dir() . '/edg-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->config = array_replace_recursive([
            'environment' => 'prototype',
            'base_url' => BASE_URL,
            'secret' => str_repeat('k', 40),
            'db_path' => $this->dir . '/test.sqlite',
            'mail' => ['mode' => 'mailbox', 'from' => 'prototyp@example.org', 'real_only_to' => ''],
            'bootstrap_admin_email' => '',
            'password_cost' => 4,
        ], $overrides);
        $this->boot();
        register_shutdown_function(function () {
            $remove = function (string $dir) use (&$remove): void {
                foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $name) is_dir("$dir/$name") ? $remove("$dir/$name") : @unlink("$dir/$name");
                @rmdir($dir);
            };
            $remove($this->dir);
        });
    }
    public function boot(): App {
        return $this->app = new App(
            $this->config,
            fn (): int => $this->now,
            function (string $to, string $subject, string $body, string $headers): bool {
                $this->sent[] = compact('to', 'subject', 'body', 'headers');
                return true;
            }
        );
    }
    /** For tests that count posts: the seed brings two. */
    public function withoutSeedPosts(): self { $this->app->db->exec('DELETE FROM posts'); return $this; }
    public function browser(array $server = []): Browser { return new Browser($this, $server); }
    public function wait(int $seconds): void { $this->now += $seconds; }
    public function rows(string $sql, array $params = []): array { return $this->app->db->all($sql, $params); }
    public function row(string $sql, array $params = []): ?array { return $this->rows($sql, $params)[0] ?? null; }
    public function value(string $sql, array $params = []) { $r = $this->row($sql, $params); return $r ? array_values($r)[0] : null; }
    public function member(string $email): array { return $this->row('SELECT * FROM members WHERE email = ?', [$email]) ?? throw new Failure("no member $email"); }
    public function mailsTo(string $email): array { return $this->rows('SELECT * FROM outbox WHERE recipient = ? ORDER BY id', [$email]); }
    public function lastMail(string $email): array { $m = $this->mailsTo($email); if (!$m) throw new Failure("no mail to $email"); return $m[count($m) - 1]; }
    /** Straight into the database with the cheapest cost, the way through the forms is tested elsewhere. */
    public function givePassword(string $email, string $pw = TEST_PASSWORD): void {
        $this->app->db->exec('UPDATE members SET password_hash = ?, password_set_at = ? WHERE email = ?',
            [password_hash($pw, PASSWORD_DEFAULT, ['cost' => 4]), $this->now, $email]);
    }
    public function resetToken(string $email): string {
        if (!preg_match('/password-set&t=([A-Za-z0-9_-]+)/', $this->lastMail($email)['body'], $m)) throw new Failure('no set link in mail');
        return $m[1];
    }
    public function code(string $email): string {
        if (!preg_match('/^\s*(\d{6})\s*$/m', $this->lastMail($email)['body'], $m)) throw new Failure('no code in mail');
        return $m[1];
    }
    public function dump(): string {
        $out = [];
        foreach ($this->rows("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name") as $t) {
            $out[$t['name']] = $this->rows("SELECT * FROM {$t['name']} ORDER BY rowid");
        }
        return serialize($out);
    }
}

final class Browser {
    public array $cookies = [];
    /** attributes of the last Set-Cookie per name */
    public array $cookieMeta = [];
    public string $csrf = '';
    private World $w;
    private array $server;

    public function __construct(World $w, array $server = []) {
        $this->w = $w;
        $this->server = $server + ['REMOTE_USER' => 'devtester', 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_ORIGIN' => 'http://127.0.0.1:8081'];
    }
    public function get(string $route, array $query = []): Response { return $this->send('GET', $route, $query, []); }
    /** $csrf: null = the token of the last page seen */
    public function post(string $route, array $fields = [], array $query = [], ?string $csrf = null): Response {
        $fields['csrf'] = $csrf ?? $this->csrf;
        return $this->send('POST', $route, $query, $fields);
    }
    /** A form with one file, like a browser sends it after the upload. */
    public function upload(string $route, string $field, string $content, array $fields = [], array $query = []): Response {
        $path = tempnam(sys_get_temp_dir(), 'edg-up');
        file_put_contents($path, $content);
        $fields['csrf'] = $this->csrf;
        $files = [$field => ['name' => 'mitglieder.csv', 'tmp_name' => $path, 'size' => strlen($content), 'error' => UPLOAD_ERR_OK]];
        try { return $this->send('POST', $route, $query, $fields, $files); } finally { @unlink($path); }
    }
    /** An upload that PHP already refused, e.g. over upload_max_filesize. */
    public function uploadFailed(string $route, string $field, int $error, array $fields = [], array $query = []): Response {
        $files = [$field => ['name' => 'gross.jpg', 'tmp_name' => '', 'size' => 0, 'error' => $error]];
        return $this->send('POST', $route, $query, $fields + ['csrf' => $this->csrf], $files);
    }
    private function send(string $method, string $route, array $query, array $post, array $files = []): Response {
        $server = array_filter($this->server, fn ($v) => $v !== null);
        $res = (new Router($this->w->app))->handle(new Request($method, $route, $query, $post, $this->cookies, $server, $files));
        foreach ($res->after as $task) $task();
        foreach ($res->cookies as $c) {
            $this->cookieMeta[$c['name']] = $c;
            if ($c['value'] === '') unset($this->cookies[$c['name']]);
            else $this->cookies[$c['name']] = $c['value'];
        }
        if (preg_match('/name="csrf" value="([^"]+)"/', $res->body, $m)) $this->csrf = $m[1];
        return $res;
    }
    /** Fetch a page so that $this->csrf matches the current cookies. */
    public function refreshCsrf(): void {
        $res = $this->get('home');
        if ($res->status !== 200) $this->get('login');
    }
    public function requestReset(string $email): Response {
        $this->get('password-forgot');
        return $this->post('password-forgot', ['email' => $email]);
    }
    /** Opens the link page first, like a person would; the forgot page provides a CSRF token even when the link is dead. */
    public function setPasswordWith(string $token, string $pw = TEST_PASSWORD, ?string $repeat = null): Response {
        $this->get('password-forgot');
        $this->get('password-set', ['t' => $token]);
        return $this->post('password-set', ['t' => $token, 'password' => $pw, 'password_repeat' => $repeat ?? $pw]);
    }
    public function login(string $email, string $pw = TEST_PASSWORD): Response {
        $this->get('login');
        return $this->post('login', ['email' => $email, 'password' => $pw]);
    }
    /**
     * Gives the account a password if it has none, logs in and, for board and admin, enters the mailed code.
     * Rate counters are cleared afterwards so that several logins in one test do not hit the mail limit.
     */
    public function loginAs(string $email): self {
        if ($this->w->value('SELECT password_hash FROM members WHERE email = ?', [$email]) === null) $this->w->givePassword($email);
        $res = $this->login($email);
        if (location($res) === '?r=login-code') {
            $this->get('login-code');
            $res = $this->post('login-code', ['code' => $this->w->code($email)]);
        }
        same('?r=home', location($res), "login of $email");
        $this->w->app->db->exec('DELETE FROM rate_events');
        $this->refreshCsrf();
        return $this;
    }
}

function location(Response $r): string { return $r->headers['Location'] ?? ''; }
/** Body without per-visitor values, to compare two responses. */
function neutral(Response $r): string { return preg_replace('/name="csrf" value="[^"]+"/', 'csrf', $r->body); }
