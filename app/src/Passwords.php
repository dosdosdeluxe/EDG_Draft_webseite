<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Rules for passwords the members choose themselves, and how they are stored. */
final class Passwords {
    public const MIN = 12;
    public const MAX = 64;
    /** bcrypt only reads this many bytes */
    public const MAX_BYTES = 72;

    /** Compared with the letters of a password only, so "Passwort2026!!" counts as "passwort". */
    private const COMMON = [
        'passwort', 'password', 'kennwort', 'geheim', 'qwertz', 'qwerty', 'qwertzuiop', 'qwertyuiop', 'asdfgh',
        'abcdef', 'test', 'admin', 'hallo', 'willkommen', 'sommer', 'winter', 'golf', 'golfer', 'golfers', 'eagle',
        'eagles', 'eaglegolfers', 'dribbdebach', 'eaglegolfersdribbdebach', 'frankfurt', 'niederrad', 'eintracht',
        'fussball', 'fußball', 'iloveyou', 'letmein',
    ];

    /**
     * The first rule the new password breaks, as a sentence for the form, or null.
     * Nothing is trimmed: a password counts exactly as typed.
     */
    public static function problem(string $new, string $repeat, array $member): ?string {
        // bcrypt stops at a null byte (PHP 8.0) or refuses it (newer PHP versions)
        if (!mb_check_encoding($new, 'UTF-8') || preg_match('/\p{Cc}/u', $new)) {
            return 'Das Passwort enthält Zeichen, die nicht erlaubt sind.';
        }
        $length = mb_strlen($new, 'UTF-8');
        if ($length < self::MIN) return 'Das Passwort braucht mindestens 12 Zeichen.';
        if ($length > self::MAX || strlen($new) > self::MAX_BYTES) {
            return 'Das Passwort ist zu lang. Erlaubt sind höchstens 64 Zeichen, bei vielen Umlauten etwas weniger.';
        }
        $lower = mb_strtolower($new, 'UTF-8');
        $letters = preg_replace('/[^a-zäöüß]/u', '', $lower);
        if ($letters === '' || in_array($letters, self::COMMON, true) || count(array_unique(mb_str_split($new, 1, 'UTF-8'))) < 5) {
            return 'Dieses Passwort ist zu leicht zu erraten. Bitte wählen Sie ein anderes.';
        }
        $local = (string) strstr((string) ($member['email'] ?? ''), '@', true);
        foreach ([$member['last_name'] ?? '', $member['first_name'] ?? '', $local] as $part) {
            $part = mb_strtolower(trim((string) $part), 'UTF-8');
            if (mb_strlen($part, 'UTF-8') >= 4 && mb_strpos($lower, $part, 0, 'UTF-8') !== false) {
                return 'Das Passwort darf Ihren Namen oder Ihre E-Mail-Adresse nicht enthalten.';
            }
        }
        if (!hash_equals($new, $repeat)) return 'Die beiden Eingaben stimmen nicht überein.';
        return null;
    }

    public static function hash(string $password, array $options): string {
        return password_hash($password, PASSWORD_DEFAULT, $options);
    }

    public static function needsRehash(string $hash, array $options): bool {
        return password_needs_rehash($hash, PASSWORD_DEFAULT, $options);
    }
}
