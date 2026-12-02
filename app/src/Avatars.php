<?php
namespace Edg;
defined('EDG_APP') || exit;

/** The member's picture: one of the motifs or an own photo. Without one, the initials show. */
final class Avatars {
    public const MOTIFS = [
        'golfball' => 'Golfball', 'fahne' => 'Fahne', 'schlaeger' => 'Schläger', 'golfcap' => 'Golfcap', 'tee' => 'Tee', 'golftasche' => 'Golftasche',
        'fussball' => 'Fußball', 'tor' => 'Tor', 'pfeife' => 'Pfeife', 'pokal' => 'Pokal', 'adler' => 'Adler', 'handschuhe' => 'Handschuhe',
        'schal' => 'Fanschal', 'flutlicht' => 'Flutlicht',
        'trikot-streifen' => 'Schwarz-rot gestreift', 'trikot-streifen-lang' => 'Schwarz-rot gestreift, lange Ärmel',
        'trikot-nadel-schwarz' => 'Schwarz mit roten Nadelstreifen', 'trikot-nadel-weiss' => 'Weiß mit schwarzen Nadelstreifen',
        'trikot-schwarzweiss' => 'Schwarz-weiß gestreift', 'trikot-rot-kragen' => 'Rot mit weißem Kragen',
        'trikot-weiss-v' => 'Weiß mit schwarzem V-Ausschnitt', 'trikot-weiss-gruen' => 'Weiß mit grünem Kragen',
        'trikot-orange' => 'Orange mit schwarzen Bündchen', 'trikot-weiss-orange' => 'Weiß mit orangen Streifen',
        'trikot-weiss-blau' => 'Weiß mit blauen Streifen', 'trikot-schaerpe-streifen' => 'Schwarz-rot gestreift mit weißer Schärpe',
        'trikot-rot-schaerpe' => 'Rot mit weißer Schärpe', 'trikot-gelb-winkel' => 'Gelb mit blau-weißen Winkeln',
    ];
    /**
     * The picker shows them in these groups. The jerseys follow patterns of old and new football shirts: stripes, pinstripes,
     * collars, cuffs, sashes. They carry no crest, no sponsor and no maker's mark, and their names say no club, brand or year.
     */
    public const GROUPS = [
        'Trikots' => ['trikot-streifen', 'trikot-streifen-lang', 'trikot-nadel-schwarz', 'trikot-nadel-weiss', 'trikot-schwarzweiss', 'trikot-rot-kragen', 'trikot-weiss-v',
            'trikot-weiss-gruen', 'trikot-orange', 'trikot-weiss-orange', 'trikot-weiss-blau', 'trikot-schaerpe-streifen', 'trikot-rot-schaerpe', 'trikot-gelb-winkel'],
        'Fußball und Adler' => ['fussball', 'tor', 'pfeife', 'pokal', 'adler', 'handschuhe', 'schal', 'flutlicht'],
        'Golf' => ['golfball', 'fahne', 'schlaeger', 'golfcap', 'tee', 'golftasche'],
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
        'adler' => ['#c8102e', '<path d="M13 52c1-8 6-12 13-13l20 1c5 3 7 8 7 12a23 23 0 0 1-40 0z" fill="#3b2a1e"/><path d="M18 50l5 5M26 47l5 6M35 47l4 6" stroke="#5a4130" stroke-width="2" stroke-linecap="round"/><path d="M19 37c-3-14 4-25 17-25 8 0 13 5 13 12v9c-1 6-7 10-14 10-8 0-14-1-16-6z" fill="#f7f5ef"/><path d="M45 19c8-1 13 3 13 10 0 4-3 6-5 4-1-3-3-4-6-3l-6 1z" fill="#f6b800"/><path d="M47 29l5-.5" stroke="#b98400" stroke-width="1.6" stroke-linecap="round"/><circle cx="40.5" cy="26.5" r="2.7" fill="#f6b800"/><circle cx="41" cy="26.5" r="1.4" fill="#15171a"/><path d="M33 20.5l12 4" stroke="#b9b2a0" stroke-width="2" stroke-linecap="round"/>'],
        'handschuhe' => ['#2f6b3a', '<g fill="#f6b800"><rect x="19" y="14" width="5.5" height="24" rx="2.7"/><rect x="25.5" y="10" width="5.5" height="28" rx="2.7"/><rect x="32" y="10" width="5.5" height="28" rx="2.7"/><rect x="38.5" y="14" width="5.5" height="24" rx="2.7"/><rect x="19" y="30" width="25" height="20" rx="6"/><path d="M19 38l-8-5c-2 2-1 5 1 6l9 7z"/></g><rect x="21" y="49" width="22" height="8" rx="2" fill="#15171a"/><rect x="21" y="52" width="22" height="2" fill="#fff"/>'],
        'schal' => ['#1b2a41', '<g fill="#c8102e"><rect x="8" y="23" width="6" height="16"/><rect x="20" y="23" width="6" height="16"/><rect x="32" y="23" width="6" height="16"/><rect x="44" y="23" width="6" height="16"/><rect x="38" y="39" width="5" height="17"/></g><g fill="#15171a"><rect x="14" y="23" width="6" height="16"/><rect x="26" y="23" width="6" height="16"/><rect x="38" y="23" width="6" height="16"/><rect x="50" y="23" width="6" height="16"/><rect x="43" y="39" width="5" height="17"/></g><path d="M8 23v16M56 23v16" stroke="#d9dde2" stroke-width="2"/><path d="M38 56h10" stroke="#d9dde2" stroke-width="2" stroke-dasharray="1.2 1.3"/>'],
        'flutlicht' => ['#0f1b33', '<path d="M19 28L11 53h16zM45 28l8 25H37z" fill="#fff" fill-opacity=".16"/><rect x="30" y="26" width="4" height="32" fill="#8a929c"/><rect x="12" y="8" width="40" height="20" rx="2" fill="#3a3f48"/><g fill="#fff"><circle cx="19" cy="14" r="2.4"/><circle cx="27" cy="14" r="2.4"/><circle cx="35" cy="14" r="2.4"/><circle cx="43" cy="14" r="2.4"/><circle cx="19" cy="22" r="2.4"/><circle cx="27" cy="22" r="2.4"/><circle cx="35" cy="22" r="2.4"/><circle cx="43" cy="22" r="2.4"/></g>'],
        'tee' => ['#8fd0f0', '<ellipse cx="32" cy="54" rx="21" ry="8" fill="#2f6b3a"/><path d="M29.5 55l1.2-14h2.6l1.2 14z" fill="#c8341c"/><ellipse cx="32" cy="41" rx="5" ry="1.8" fill="#c8341c"/><circle cx="32" cy="32" r="9.5" fill="#fff"/><g fill="#c3cbd3"><circle cx="28" cy="28" r="1.5"/><circle cx="34" cy="27" r="1.5"/><circle cx="31" cy="33" r="1.5"/><circle cx="37" cy="33" r="1.5"/><circle cx="27" cy="35" r="1.5"/></g>'],
        'golftasche' => ['#e8d8b4', '<g stroke="#8a929c" stroke-width="2.2" stroke-linecap="round"><path d="M28 28L24 9"/><path d="M32 28V7"/><path d="M36 28l5-19"/></g><circle cx="24" cy="8" r="4" fill="#c8341c"/><circle cx="32" cy="6" r="4" fill="#fff"/><circle cx="41" cy="8" r="4" fill="#f6b800"/><rect x="22" y="26" width="20" height="31" rx="7" fill="#1a3a5c"/><rect x="25" y="40" width="14" height="13" rx="3" fill="#27527f"/><path d="M22 34h20" stroke="#f0b429" stroke-width="2"/>'],
    ];

    private const RED = '#c8102e';
    private const BLACK = '#15171a';
    private const WHITE = '#f7f7f4';
    private const LIGHT = '#dfe5ea';
    private const NIGHT = '#1b2a41';
    /**
     * Jerseys: background, and the parts. len short|long; body, arm, collar, cuff colours; stripes (every second vertical
     * stripe), pin (thin vertical lines), sash (diagonal band), sleeve (two lines along the sleeves), v (V neck), extra (raw shapes).
     */
    private const JERSEYS = [
        'trikot-streifen' => [self::LIGHT, ['body' => self::RED, 'arm' => self::BLACK, 'collar' => self::BLACK, 'stripes' => self::BLACK]],
        'trikot-streifen-lang' => [self::LIGHT, ['len' => 'long', 'body' => self::RED, 'arm' => self::BLACK, 'collar' => self::BLACK, 'cuff' => self::RED, 'stripes' => self::BLACK]],
        'trikot-nadel-schwarz' => [self::LIGHT, ['body' => self::BLACK, 'arm' => self::BLACK, 'collar' => self::RED, 'pin' => self::RED, 'cuff' => self::RED]],
        'trikot-nadel-weiss' => [self::NIGHT, ['body' => self::WHITE, 'arm' => self::WHITE, 'collar' => self::BLACK, 'pin' => self::BLACK]],
        'trikot-schwarzweiss' => ['#b9c7d6', ['body' => self::BLACK, 'arm' => self::BLACK, 'collar' => self::BLACK, 'stripes' => self::WHITE]],
        'trikot-rot-kragen' => [self::LIGHT, ['len' => 'long', 'body' => self::RED, 'arm' => self::RED, 'collar' => self::WHITE, 'cuff' => self::WHITE]],
        'trikot-weiss-v' => [self::NIGHT, ['body' => self::WHITE, 'arm' => self::WHITE, 'collar' => self::BLACK, 'cuff' => self::BLACK, 'v' => true]],
        'trikot-weiss-gruen' => [self::NIGHT, ['body' => self::WHITE, 'arm' => self::WHITE, 'collar' => '#1f7a3d', 'cuff' => '#1f7a3d']],
        'trikot-orange' => [self::NIGHT, ['len' => 'long', 'body' => '#f28c00', 'arm' => '#f28c00', 'collar' => self::BLACK, 'cuff' => self::BLACK]],
        'trikot-weiss-orange' => [self::NIGHT, ['len' => 'long', 'body' => self::WHITE, 'arm' => self::WHITE, 'collar' => '#f28c00', 'cuff' => '#f28c00', 'sleeve' => '#f28c00']],
        'trikot-weiss-blau' => ['#2b2f36', ['len' => 'long', 'body' => self::WHITE, 'arm' => self::WHITE, 'collar' => '#1f4fa3', 'cuff' => '#1f4fa3', 'sleeve' => '#1f4fa3']],
        'trikot-schaerpe-streifen' => [self::LIGHT, ['body' => self::RED, 'arm' => self::BLACK, 'collar' => self::BLACK, 'stripes' => self::BLACK, 'sash' => self::WHITE]],
        'trikot-rot-schaerpe' => [self::LIGHT, ['body' => self::RED, 'arm' => self::RED, 'collar' => self::WHITE, 'cuff' => self::WHITE, 'sash' => self::WHITE]],
        'trikot-gelb-winkel' => [self::NIGHT, ['body' => '#f6d51f', 'arm' => '#f6d51f', 'collar' => '#1f4fa3',
            'extra' => '<polygon points="19,31 45,21 45,29 19,39" fill="#1f4fa3"/><polygon points="19,40 45,30 45,36 19,46" fill="#fff"/>']],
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
        $decoded = Images::decode($bytes, self::MAX_BYTES, self::MAX_PIXELS);
        if ($decoded['error'] !== null) return ['jpeg' => null, 'error' => $decoded['error'] === 'size' ? self::TOO_BIG : self::NOT_A_PHOTO];
        $img = $decoded['image'];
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

    public static function svg(string $motif, string $class = 'app-avatar'): string {
        [$background, $drawing] = self::DRAWINGS[$motif] ?? [self::JERSEYS[$motif][0], self::jersey(self::JERSEYS[$motif][1])];
        return '<svg class="' . e($class) . '" data-motiv="' . e($motif) . '" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
            . '<circle cx="32" cy="32" r="32" fill="' . $background . '"/>' . $drawing . '</svg>';
    }

    /** A football shirt on the 64 x 64 canvas: sleeves, body and collar, with the pattern drawn on top of the body only. */
    private static function jersey(array $j): string {
        $long = ($j['len'] ?? 'short') === 'long';
        $arm = $j['arm'];
        $edge = '#000';
        $left = $long ? '22,12 10,17 6,47 14,48 19,27 19,15' : '22,12 12,18 8,29 16,32 19,27 19,15';
        $right = $long ? '42,12 54,17 58,47 50,48 45,27 45,15' : '42,12 52,18 56,29 48,32 45,27 45,15';
        $svg = '<g stroke="' . $edge . '" stroke-opacity=".19" stroke-width=".8" stroke-linejoin="round"><polygon points="' . $left . '" fill="' . $arm . '"/><polygon points="' . $right . '" fill="' . $arm . '"/>'
            . '<rect x="19" y="13" width="26" height="41" rx="1.5" fill="' . $j['body'] . '"/></g>';
        if (isset($j['stripes'])) {
            foreach ([1, 3] as $i) $svg .= '<rect x="' . (19 + $i * 6.5) . '" y="13" width="6.5" height="41" fill="' . $j['stripes'] . '"/>';
        }
        if (isset($j['pin'])) $svg .= '<path d="M23 15v39M27.5 15v39M32 15v39M36.5 15v39M41 15v39" stroke="' . $j['pin'] . '" stroke-width=".9"/>';
        if (isset($j['sash'])) $svg .= '<polygon points="19,40 19,51 45,27 45,16" fill="' . $j['sash'] . '"/>';
        if (isset($j['extra'])) $svg .= $j['extra'];
        if (isset($j['sleeve'])) {
            $svg .= '<g stroke="' . $j['sleeve'] . '" stroke-width="1.8"><path d="M14.5 16L10 47.5M17.5 14.5L13 47.7M49.5 16L54 47.5M46.5 14.5L51 47.7"/></g>';
        }
        if (isset($j['cuff'])) {
            $svg .= '<g stroke="' . $j['cuff'] . '" stroke-width="3.2">' . ($long ? '<path d="M6 46.5L14 47.5M58 46.5L50 47.5"/>' : '<path d="M8 28.5L16 31.5M56 28.5L48 31.5"/>') . '</g>';
        }
        $svg .= ($j['v'] ?? false)
            ? '<path d="M26 12L32 22L38 12L35.5 11.5L32 17L28.5 11.5Z" fill="' . $j['collar'] . '"/>'
            : '<path d="M25.5 12.5Q32 21 38.5 12.5L36 11Q32 16 28 11Z" fill="' . $j['collar'] . '"/>';
        return $svg;
    }

    public static function initials(array $m): string {
        $first = fn (string $s) => mb_strtoupper(mb_substr(trim($s), 0, 1, 'UTF-8'), 'UTF-8');
        return $first((string) $m['first_name']) . $first((string) $m['last_name']);
    }
}
