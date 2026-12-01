<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Reading uploaded photos safely, for avatars and for the photos of posts. */
final class Images {
    /**
     * Upright image of a JPEG or PNG. Type and size come from the file header before anything is decoded.
     * @return array{image:?\GdImage|resource,error:?string} error: 'type' or 'size'
     */
    public static function decode(string $bytes, int $maxBytes, int $maxPixels): array {
        $fail = fn (string $why): array => ['image' => null, 'error' => $why];
        if (strlen($bytes) > $maxBytes) return $fail('size');
        // only JPEG or PNG by their first bytes, before any decoder sees the file
        if (strncmp($bytes, "\xFF\xD8\xFF", 3) !== 0 && strncmp($bytes, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return $fail('type');
        }
        $isJpeg = strncmp($bytes, "\xFF\xD8\xFF", 3) === 0;
        // getimagesize reads a JPEG header differently from the decoder; a crafted file could hide its real size
        if ($isJpeg) {
            $size = self::jpegSize($bytes);
        } else {
            try { $info = @getimagesizefromstring($bytes); } catch (\Throwable $e) { $info = false; }
            $size = $info && $info[2] === IMAGETYPE_PNG ? [$info[0], $info[1]] : null;
        }
        if ($size === null || $size[0] < 1 || $size[1] < 1) return $fail('type');
        $info = [$size[0], $size[1], $isJpeg ? IMAGETYPE_JPEG : IMAGETYPE_PNG];
        $pixels = $info[0] * $info[1];
        if ($pixels > $maxPixels || !self::memoryFor($pixels)) return $fail('size');
        try { $img = @imagecreatefromstring($bytes); } catch (\Throwable $e) { $img = false; }
        // the decoder must see what the header said
        if (!$img || imagesx($img) !== $info[0] || imagesy($img) !== $info[1]) return $fail('type');
        if ($info[2] === IMAGETYPE_JPEG) $img = self::upright($img, $bytes);
        if (!$img) return $fail('type');
        return ['image' => $img, 'error' => null];
    }

    /** Scaled so that the long edge has at most $edge pixels, never enlarged, transparency white. */
    public static function fit($img, int $edge) {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $edge / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($tw, $th);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        return $out;
    }

    /** A new JPEG carries none of the metadata of the original. */
    public static function jpeg($img): string {
        ob_start();
        imagejpeg($img, null, 85);
        return (string) ob_get_clean();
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
}
