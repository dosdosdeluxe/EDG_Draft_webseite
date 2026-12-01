<?php
namespace Edg;
defined('EDG_APP') || exit;

final class Config {
    private array $values;

    public function __construct(array $values) {
        $secret = (string) ($values['secret'] ?? '');
        if (strlen($secret) < 32 || stripos($secret, 'BITTE-AENDERN') !== false) {
            throw new \RuntimeException('config: "secret" needs at least 32 random characters');
        }
        foreach (['base_url', 'db_path'] as $key) {
            if (empty($values[$key])) throw new \RuntimeException("config: \"$key\" is missing");
        }
        $this->values = $values;
    }

    public function secret(): string { return $this->values['secret']; }
    public function dbPath(): string { return $this->values['db_path']; }
    public function baseUrl(): string { return $this->values['base_url']; }
    public function isPrototype(): bool { return ($this->values['environment'] ?? '') === 'prototype'; }

    public function origin(): string {
        $u = parse_url($this->baseUrl());
        return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    }
    /** Folder of the app, used as cookie path. */
    public function cookiePath(): string {
        $path = parse_url($this->baseUrl(), PHP_URL_PATH) ?: '/';
        return substr($path, 0, strrpos($path, '/') + 1);
    }
    /** Anything but the two known values means off. */
    public function mailMode(): string {
        $mode = $this->values['mail']['mode'] ?? 'off';
        return in_array($mode, ['mailbox', 'real'], true) ? $mode : 'off';
    }
    public function mailFrom(): string { return (string) ($this->values['mail']['from'] ?? ''); }
    public function realOnlyTo(): string { return self::email((string) ($this->values['mail']['real_only_to'] ?? '')); }
    /** Cost for bcrypt; only a whole number from 4 to 31 counts, otherwise PHP's default. */
    public function passwordOptions(): array {
        $cost = $this->values['password_cost'] ?? null;
        return is_int($cost) && $cost >= 4 && $cost <= 31 ? ['cost' => $cost] : [];
    }
    public function bootstrapAdmin(): string { return self::email((string) ($this->values['bootstrap_admin_email'] ?? '')); }

    /** The prototype only knows invented addresses and the owner's own one. */
    public function isAllowedMemberEmail(string $email): bool {
        return substr($email, -12) === '@example.org'
            || ($email !== '' && ($email === $this->realOnlyTo() || $email === $this->bootstrapAdmin()));
    }

    public static function email(string $raw): string { return strtolower(trim($raw)); }

    public static function isValidEmail(string $email): bool {
        return strlen($email) <= 190 && !preg_match('/[\x00-\x20\x7f]/', $email)
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
