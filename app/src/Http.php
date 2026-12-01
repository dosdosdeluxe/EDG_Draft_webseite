<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Request {
    public string $method;
    public string $route;
    public array $query;
    public array $post;
    public array $cookies;
    public array $server;
    /** uploaded files as in $_FILES, only real uploads (see public/index.php) */
    public array $files;

    public function __construct(string $method, string $route, array $query = [], array $post = [], array $cookies = [], array $server = [], array $files = []) {
        $this->files = $files;
        $this->method = $method;
        $this->route = $route;
        $this->query = $query;
        $this->post = $post;
        $this->cookies = $cookies;
        $this->server = $server;
    }
    /** Form field or query value as a string; arrays count as empty. */
    public function input(string $name): string { return self::text($this->post[$name] ?? ''); }
    public function param(string $name): string { return self::text($this->query[$name] ?? ''); }
    /** Contents of an uploaded file, or null if there is none or it is bigger than $max bytes ('' for an empty file). */
    public function fileContents(string $name, int $max): ?string {
        $f = $this->files[$name] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($f['tmp_name'] ?? null)) return null;
        if ((int) ($f['size'] ?? 0) > $max) return null;
        $bytes = file_get_contents($f['tmp_name'], false, null, 0, $max + 1);
        return is_string($bytes) && strlen($bytes) <= $max ? $bytes : null;
    }
    /** True if PHP refused the upload because of its size limits, or it is bigger than $max. */
    public function fileTooBig(string $name, int $max): bool {
        $f = $this->files[$name] ?? null;
        return is_array($f) && (in_array($f['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) ($f['size'] ?? 0) > $max);
    }
    /** "8M" and the like from php.ini, in bytes. */
    public static function iniBytes(string $value): int {
        $n = (int) $value;
        $unit = strtolower(substr(trim($value), -1));
        return $unit === 'g' ? $n << 30 : ($unit === 'm' ? $n << 20 : ($unit === 'k' ? $n << 10 : $n));
    }
    /** A list field like roles[]; anything but strings is dropped. */
    public function inputList(string $name): array {
        $value = $this->post[$name] ?? [];
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
    /** A field like alt[7]: id => text, everything else is dropped. */
    public function inputMap(string $name): array {
        $value = $this->post[$name] ?? [];
        return is_array($value) ? array_filter($value, 'is_string') : [];
    }
    public function cookie(string $name): string { return self::text($this->cookies[$name] ?? ''); }
    public function serverValue(string $name): string { return self::text($this->server[$name] ?? ''); }
    private static function text($value): string { return is_string($value) || is_int($value) ? (string) $value : ''; }
}

final class Response {
    public int $status;
    public string $body;
    public array $headers;
    /** @var array<int,array{name:string,value:string,expires:int,path:string,secure:bool,httponly:bool,samesite:string}> */
    public array $cookies = [];
    /** @var callable[] run after the response has been sent */
    public array $after = [];

    public function __construct(int $status = 200, string $body = '', array $headers = []) {
        $this->status = $status;
        $this->body = $body;
        $this->headers = $headers + ['Content-Type' => 'text/html; charset=UTF-8'];
    }
    public static function redirect(string $to): self { return new self(302, '', ['Location' => $to]); }
}
