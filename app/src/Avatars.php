<?php
namespace Edg;
defined('EDG_APP') || exit;

/** The member's picture: one of the motifs or an own photo. Without one, the initials show. */
final class Avatars {
    public const MOTIFS = [
        'golfball' => 'Golfball', 'fahne' => 'Fahne', 'schlaeger' => 'Schläger', 'golfcap' => 'Golfcap',
        'fussball' => 'Fußball', 'tor' => 'Tor', 'pfeife' => 'Pfeife', 'pokal' => 'Pokal',
    ];
    /** Background colour and drawing on a 64 x 64 canvas. The avatars stay colourful in every color profile. */
    private const DRAWINGS = [
        'golfball' => ['#2f6b3a', '<circle cx="32" cy="27" r="14" fill="#fff"/><g fill="#c3cbd3"><circle cx="27" cy="22" r="1.8"/><circle cx="34" cy="20" r="1.8"/><circle cx="39" cy="26" r="1.8"/><circle cx="31" cy="28" r="1.8"/><circle cx="25" cy="31" r="1.8"/><circle cx="37" cy="34" r="1.8"/></g><path d="M24 42h16l-5 5v10h-6V47z" fill="#f0b429"/>'],
        'fahne' => ['#8fd0f0', '<ellipse cx="32" cy="49" rx="23" ry="9" fill="#2f6b3a"/><ellipse cx="31" cy="49" rx="6" ry="2.4" fill="#12301a"/><path d="M31 49V12" stroke="#17202a" stroke-width="3"/><path d="M32 12l19 7-19 8z" fill="#c8341c"/>'],
        'schlaeger' => ['#1a3a5c', '<g stroke="#e5e9ee" stroke-width="3.4" stroke-linecap="round"><path d="M18 13l24 34"/><path d="M46 13L22 47"/></g><g fill="#F5C518"><path d="M40 45l9 3c2 3-1 7-5 6l-7-5z"/><path d="M24 45l-9 3c-2 3 1 7 5 6l7-5z"/></g><circle cx="32" cy="54" r="4.5" fill="#fff"/>'],
        'golfcap' => ['#f0b429', '<path d="M14 37c0-12 8-20 19-20s17 9 17 20z" fill="#122848"/><path d="M46 37c8 0 13 3 13 6-6 2-15 0-21-3z" fill="#122848"/><path d="M14 37h36v5H14z" fill="#0b1a30"/><circle cx="32" cy="17" r="2.6" fill="#fff"/>'],
        'fussball' => ['#3a7c3f', '<circle cx="32" cy="32" r="20" fill="#fff"/><path d="M32 23l9 6.5-3.5 10.5h-11L23 29.5z" fill="#16181c"/><g stroke="#16181c" stroke-width="2.4"><path d="M32 23V12M41 29.5l10-4M37.5 40l6 9M26.5 40l-6 9M23 29.5l-10-4"/></g>'],
        'tor' => ['#12301a', '<path d="M10 46V18h44v28" fill="none" stroke="#fff" stroke-width="4"/><path d="M19 20v26M28 20v26M37 20v26M46 20v26M12 27h40M12 36h40" stroke="#8fa89a" stroke-width="1.2"/><circle cx="32" cy="45" r="8" fill="#fff"/><path d="M32 41l4 3-1.5 4.5h-5L28 44z" fill="#16181c"/>'],
        'pfeife' => ['#a8321f', '<circle cx="28" cy="38" r="14" fill="#fff"/><path d="M28 24h26v10H39z" fill="#fff"/><circle cx="28" cy="38" r="5" fill="#a8321f"/><path d="M17 24l-4-7M25 21v-8" stroke="#ffd7cd" stroke-width="3" stroke-linecap="round"/>'],
        'pokal' => ['#26292e', '<path d="M20 14h24v12c0 8-5 14-12 14s-12-6-12-14z" fill="#F5C518"/><path d="M20 18h-7c0 8 4 12 9 12M44 18h7c0 8-4 12-9 12" fill="none" stroke="#F5C518" stroke-width="3.5"/><path d="M29 39h6v8h-6zM22 47h20v6H22z" fill="#d4a820"/>'],
    ];

    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    /** motif or "photo", plus updated_at; null without an avatar. The image itself is not loaded here. */
    public function of(int $memberId): ?array {
        return $this->app->db->one('SELECT motif, image IS NOT NULL AS has_photo, updated_at FROM member_avatars WHERE member_id = ?', [$memberId]);
    }

    public function setMotif(int $memberId, string $motif): void {
        $this->app->db->exec('INSERT OR REPLACE INTO member_avatars (member_id, motif, image, updated_at) VALUES (?, ?, NULL, ?)',
            [$memberId, $motif, $this->app->now()]);
    }

    public function setPhoto(int $memberId, string $jpeg): void {
        $this->app->db->exec('INSERT OR REPLACE INTO member_avatars (member_id, motif, image, updated_at) VALUES (?, NULL, ?, ?)',
            [$memberId, $jpeg, $this->app->now()]);
    }

    public function photo(int $memberId): ?string {
        $image = $this->app->db->value('SELECT image FROM member_avatars WHERE member_id = ? AND image IS NOT NULL', [$memberId]);
        return is_string($image) ? $image : null;
    }

    public function remove(int $memberId): void {
        $this->app->db->exec('DELETE FROM member_avatars WHERE member_id = ?', [$memberId]);
    }

    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_PIXELS = 25000000;
    public const SIZE = 256;
    public const NOT_A_PHOTO = 'Bitte ein Foto im Format JPG oder PNG wählen.';
    public const TOO_BIG = 'Das Foto ist zu groß (höchstens 5 MB und 25 Megapixel).';

    /** Whether this server can turn and re-encode photos. */
    public static function photoToolsPresent(): bool {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg') && function_exists('imagecopyresampled')
            && function_exists('exif_read_data') && function_exists('imagetypes') && (imagetypes() & IMG_JPG) && (imagetypes() & IMG_PNG);
    }

    /**
     * Upright, cut to the middle square, 256 x 256, transparency white, re-encoded as JPEG.
     * Type and size come from the file header before anything is decoded; the original is not kept.
     * @return array{jpeg:?string,error:?string}
     */
    public static function process(string $bytes): array {
        if (strlen($bytes) > self::MAX_BYTES) return ['jpeg' => null, 'error' => self::TOO_BIG];
        // only JPEG or PNG by their first bytes, before any decoder sees the file
        if (strncmp($bytes, "\xFF\xD8\xFF", 3) !== 0 && strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return ['jpeg' => null, 'error' => self::NOT_A_PHOTO];
        }
        $isJpeg = strncmp($bytes, "\xFF\xD8\xFF", 3) === 0;
        // getimagesize reads a JPEG header differently from the decoder; a crafted file could hide its real size
        if ($isJpeg) {
            $size = self::jpegSize($bytes);
        } else {
            try { $info = @getimagesizefromstring($bytes); } catch (\Throwable $e) { $info = false; }
            $size = $info && $info[2] === IMAGETYPE_PNG ? [$info[0], $info[1]] : null;
        }
        if ($size === null || $size[0] < 1 || $size[1] < 1) return ['jpeg' => null, 'error' => self::NOT_A_PHOTO];
        $info = [$size[0], $size[1], $isJpeg ? IMAGETYPE_JPEG : IMAGETYPE_PNG];
        $pixels = $info[0] * $info[1];
        if ($pixels > self::MAX_PIXELS || !self::memoryFor($pixels)) return ['jpeg' => null, 'error' => self::TOO_BIG];
        try { $img = @imagecreatefromstring($bytes); } catch (\Throwable $e) { $img = false; }
        // the decoder must see what the header said
        if (!$img || imagesx($img) !== $info[0] || imagesy($img) !== $info[1]) return ['jpeg' => null, 'error' => self::NOT_A_PHOTO];
        if ($info[2] === IMAGETYPE_JPEG) $img = self::upright($img, $bytes);
        if (!$img) return ['jpeg' => null, 'error' => self::NOT_A_PHOTO];
        $w = imagesx($img);
        $h = imagesy($img);
        $side = min($w, $h);
        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagejpeg($out, null, 85);
        return ['jpeg' => (string) ob_get_clean(), 'error' => null];
    }

    /**
     * Width and height of a JPEG, read strictly: only markers between segments, exactly one frame header,
     * lengths checked, nothing the decoder would read differently. Null if the file is not like that.
     */
    private static function jpegSize(string $b): ?array {
        $n = strlen($b);
        $i = 2;
        $size = null;
        while ($i + 4 <= $n) {
            if ($b[$i] !== "\xFF") return null;
            $marker = ord($b[$i + 1]);
            if ($marker === 0xFF) { $i++; continue; }   // fill byte before a marker
            if ($marker === 0xDA) return $size;          // start of scan: the header is over
            // markers without length (SOI, EOI, RSTn, TEM) do not belong before the scan
            if ($marker === 0x00 || $marker === 0x01 || $marker === 0xD8 || $marker === 0xD9 || ($marker >= 0xD0 && $marker <= 0xD7)) return null;
            $length = unpack('n', substr($b, $i + 2, 2))[1];
            if ($length < 2 || $i + 2 + $length > $n) return null;
            if ($marker >= 0xC0 && $marker <= 0xCF && !in_array($marker, [0xC4, 0xC8, 0xCC], true)) {
                if ($size !== null || $length < 8) return null;
                $size = [unpack('n', substr($b, $i + 7, 2))[1], unpack('n', substr($b, $i + 5, 2))[1]];
            }
            $i += 2 + $length;
        }
        return null;
    }

    /** A decoded image takes about 4 bytes per pixel, turning it needs a second copy. */
    private static function memoryFor(int $pixels): bool {
        $need = $pixels * 8 + 16 * 1024 * 1024;
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < $need + memory_get_usage()) {
            @ini_set('memory_limit', (string) max(256 * 1024 * 1024, $need + memory_get_usage()));
            $limit = self::bytes((string) ini_get('memory_limit'));
        }
        return $limit <= 0 || $limit >= $need + memory_get_usage();
    }

    private static function bytes(string $value): int {
        $n = (int) $value;
        $unit = strtolower(substr(trim($value), -1));
        return $unit === 'g' ? $n << 30 : ($unit === 'm' ? $n << 20 : ($unit === 'k' ? $n << 10 : $n));
    }

    /** Applies the EXIF orientation of a phone photo. */
    private static function upright($img, string $bytes) {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        try { $exif = @exif_read_data($stream); } catch (\Throwable $e) { $exif = false; }
        fclose($stream);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        // imagerotate turns counter-clockwise
        $turn = [3 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($turn !== 0) $img = imagerotate($img, $turn, 0);
        if (!$img) return false;
        if (in_array($orientation, [2, 5, 7], true)) imageflip($img, IMG_FLIP_HORIZONTAL);
        if ($orientation === 4) imageflip($img, IMG_FLIP_VERTICAL);
        return $img;
    }

    /** Decorative: the name always stands next to it. */
    public static function svg(string $motif, string $class = 'app-avatar'): string {
        [$background, $drawing] = self::DRAWINGS[$motif];
        return '<svg class="' . e($class) . '" data-motiv="' . e($motif) . '" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
            . '<circle cx="32" cy="32" r="32" fill="' . $background . '"/>' . $drawing . '</svg>';
    }

    public static function initials(array $m): string {
        $first = fn (string $s) => mb_strtoupper(mb_substr(trim($s), 0, 1, 'UTF-8'), 'UTF-8');
        return $first((string) $m['first_name']) . $first((string) $m['last_name']);
    }
}
