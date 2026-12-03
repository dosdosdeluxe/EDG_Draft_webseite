<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * Photos of posts and of the archive. The files lie next to the database and only leave the server through PHP.
 * The folder has its own .htaccess and every file name starts with ".ht-", because the app's
 * rule for "^\.ht" looks at file names only, not at folders.
 */
final class Media {
    public const MAX_BYTES = 15 * 1024 * 1024;
    public const MAX_PIXELS = 25000000;
    public const MAX_PER_POST = 10;
    public const LONG_EDGE = 1600;
    public const THUMB_EDGE = 400;
    public const NOT_A_PHOTO = 'Bitte ein Foto im Format JPG oder PNG wählen.';
    public const PER_DAY = 40;
    public const TOO_OFTEN = 'Sie haben heute schon sehr viele Fotos hochgeladen. Bitte versuchen Sie es morgen wieder.';
    public const LOCKED = 'Der Beitrag wurde inzwischen eingereicht oder veröffentlicht. Das Foto wurde nicht hinzugefügt.';
    public const TOO_MANY = 'Ein Beitrag darf höchstens 10 Fotos haben.';
    private const DENY = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";

    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    /** The biggest photo that really arrives: our limit or what php.ini lets through. 0 there means no limit. */
    public static function limit(string $uploadMax, string $postMax): int {
        $limits = [self::MAX_BYTES];
        if (Request::iniBytes($uploadMax) > 0) $limits[] = Request::iniBytes($uploadMax);
        // the rest of the form needs room too
        if (Request::iniBytes($postMax) > 0) $limits[] = Request::iniBytes($postMax) - 65536;
        return max(0, min($limits));
    }

    public static function maxBytes(): int { return self::limit((string) ini_get('upload_max_filesize'), (string) ini_get('post_max_size')); }

    public static function tooBig(int $limit): string {
        return 'Das Foto ist zu groß (höchstens ' . (int) floor($limit / 1048576) . ' MB und 25 Megapixel).';
    }

    /** Counts every attempt, so that removing photos does not make room for endless processing. */
    private function allowedToday(int $memberId): bool {
        return $this->app->db->transaction(function () use ($memberId): bool {
            $limits = [[$this->app->rateLimit->bucket('photo', (string) $memberId), self::PER_DAY, 86400]];
            if (!$this->app->rateLimit->isFree($limits)) return false;
            $this->app->rateLimit->record($limits);
            return true;
        });
    }

    public function dir(): string { return dirname($this->app->config->dbPath()) . '/.ht-edg-media'; }

    public function path(array $media, bool $thumb): string { return $this->dir() . '/.ht-' . $media['file'] . ($thumb ? '-klein' : '') . '.jpg'; }

    public function ofPost(int $postId): array {
        return $this->app->db->all('SELECT m.* FROM post_media pm JOIN media m ON m.id = pm.media_id WHERE pm.post_id = ? ORDER BY pm.position, m.id', [$postId]);
    }

    private function count(int $postId): int { return (int) $this->app->db->value('SELECT COUNT(*) FROM post_media WHERE post_id = ?', [$postId]); }

    /** Photos that may not be published yet: no description or no confirmed consent. */
    public function incomplete(int $postId): int {
        return count(array_filter($this->ofPost($postId), fn ($m) => !self::isComplete($m)));
    }

    public static function isComplete(array $media): bool { return trim($media['alt']) !== '' && $media['consent_at'] !== null; }

    /** What the public sees of a post: only photos with a description and a confirmed consent. */
    public function publicPhotos(int $postId): array { return array_values(array_filter($this->ofPost($postId), [self::class, 'isComplete'])); }

    /**
     * The photo if this person may load it: anybody once it is complete and on a published post,
     * otherwise only who uploaded it, who may publish and the author of the post.
     */
    public function visibleTo(int $mediaId, ?array $member): ?array {
        $media = $this->app->db->one('SELECT * FROM media WHERE id = ?', [$mediaId]);
        if (!$media) return null;
        if (self::isComplete($media) && $this->app->db->value("SELECT 1 FROM post_media pm JOIN posts p ON p.id = pm.post_id
            WHERE pm.media_id = ? AND p.status = 'veroeffentlicht' LIMIT 1", [$mediaId])) return $media;
        if ($member === null) return null;
        // photos of the archive: every member who is logged in
        if (self::isComplete($media) && $this->app->db->value('SELECT 1 FROM archive_entries WHERE media_id = ? LIMIT 1', [$mediaId])) return $media;
        if ((int) $media['uploaded_by'] === (int) $member['id'] || Permissions::allows($member, 'posts.publish')) return $media;
        // the author of a post sees what an editor added to it
        return $this->app->db->value('SELECT 1 FROM post_media pm JOIN posts p ON p.id = pm.post_id WHERE pm.media_id = ? AND p.author_id = ? LIMIT 1',
            [$mediaId, (int) $member['id']]) ? $media : null;
    }

    /** width and height of the stored picture or of its preview, so that the page does not jump while loading */
    public static function sizeAttributes(array $media, bool $thumb): string {
        $scale = $thumb ? min(1, self::THUMB_EDGE / max(1, (int) $media['width'], (int) $media['height'])) : 1;
        return ' width="' . (int) round($media['width'] * $scale) . '" height="' . (int) round($media['height'] * $scale) . '"';
    }

    /** All photos, newest first, with the number of posts that use each. */
    public function library(): array {
        return $this->app->db->all('SELECT me.*, m.first_name, m.last_name, (SELECT COUNT(*) FROM post_media pm WHERE pm.media_id = me.id) AS uses,
            (SELECT COUNT(*) FROM archive_entries a WHERE a.media_id = me.id) AS archive_uses
            FROM media me JOIN members m ON m.id = me.uploaded_by ORDER BY me.id DESC');
    }

    public function usedBytes(): int { return (int) $this->app->db->value('SELECT COALESCE(SUM(bytes), 0) FROM media'); }

    /** @return ?bool null: no such photo; false: still used by a post or the archive */
    public function delete(int $id): ?bool {
        [$result, $media] = $this->app->db->transaction(function () use ($id): array {
            $media = $this->app->db->one('SELECT * FROM media WHERE id = ?', [$id]);
            if (!$media) return [null, null];
            if ($this->inUse($id)) return [false, null];
            $this->app->db->exec('DELETE FROM media WHERE id = ?', [$id]);
            return [true, $media];
        });
        // files go after the row: a file without a row is invisible, a row without a file is broken
        if ($media) $this->removeFiles($media);
        return $result;
    }

    /** Processes and stores a photo for a post. Returns what is wrong, or null. */
    public function add(int $postId, int $by, string $bytes): ?string {
        if (!$this->app->posts->mayEditNow($by, $postId)) return self::LOCKED;
        if ($this->count($postId) >= self::MAX_PER_POST) return self::TOO_MANY;
        ['error' => $error, 'photo' => $photo] = $this->process($by, $bytes);
        if ($error !== null) return $error;
        try {
            $problem = $this->app->db->transaction(function () use ($postId, $by, $photo): ?string {
                // checked again: another upload may have been faster, or the post was handed in meanwhile
                if (!$this->app->posts->mayEditNow($by, $postId)) return self::LOCKED;
                if ($this->count($postId) >= self::MAX_PER_POST) return self::TOO_MANY;
                $id = $this->insert($photo, $by);
                $this->app->db->exec('INSERT INTO post_media (post_id, media_id, position) VALUES (?, ?, (SELECT COALESCE(MAX(position), 0) + 1 FROM post_media WHERE post_id = ?))',
                    [$postId, $id, $postId]);
                return null;
            });
        } catch (\Throwable $e) {
            $this->removeFiles($photo);
            throw $e;
        }
        if ($problem !== null) $this->removeFiles($photo);
        return $problem;
    }

    /**
     * Checks, shrinks and turns a photo and writes its two files. The row follows with insert(); the
     * caller removes the files again if that fails.
     * @return array{error:?string,photo:?array{file:string,width:int,height:int,bytes:int}}
     */
    public function process(int $by, string $bytes): array {
        if (!$this->allowedToday($by)) return ['error' => self::TOO_OFTEN, 'photo' => null];
        $decoded = Images::decode($bytes, self::MAX_BYTES, self::MAX_PIXELS);
        if ($decoded['error'] !== null) return ['error' => $decoded['error'] === 'size' ? self::tooBig(self::maxBytes()) : self::NOT_A_PHOTO, 'photo' => null];
        $large = Images::fit($decoded['image'], self::LONG_EDGE);
        $images = [false => Images::jpeg($large), true => Images::jpeg(Images::fit($large, self::THUMB_EDGE))];

        $photo = ['file' => bin2hex(random_bytes(16)), 'width' => imagesx($large), 'height' => imagesy($large), 'bytes' => strlen($images[0]) + strlen($images[1])];
        $this->prepareDir();
        try {
            foreach ($images as $thumb => $jpeg) {
                if (file_put_contents($this->path($photo, (bool) $thumb), $jpeg) !== strlen($jpeg)) throw new \RuntimeException('media: file not written');
            }
        } catch (\Throwable $e) {
            $this->removeFiles($photo);
            throw $e;
        }
        return ['error' => null, 'photo' => $photo];
    }

    /** The row of a processed photo, inside the caller's transaction. */
    public function insert(array $photo, int $by): int {
        $this->app->db->exec('INSERT INTO media (uploaded_by, file, width, height, bytes, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$by, $photo['file'], $photo['width'], $photo['height'], $photo['bytes'], $this->app->now()]);
        return $this->app->db->lastId();
    }

    /** Used by a post or an archive entry. */
    private function inUse(int $mediaId): bool {
        return (bool) $this->app->db->value('SELECT 1 FROM post_media WHERE media_id = ? UNION ALL SELECT 1 FROM archive_entries WHERE media_id = ? LIMIT 1', [$mediaId, $mediaId]);
    }

    /**
     * Deletes the row of a photo nothing uses any more. Call inside a transaction.
     * @return ?array the deleted photo; its files go with removeFiles() after the commit
     */
    public function deleteIfUnused(int $mediaId): ?array {
        if ($this->inUse($mediaId)) return null;
        $media = $this->app->db->one('SELECT * FROM media WHERE id = ?', [$mediaId]);
        $this->app->db->exec('DELETE FROM media WHERE id = ?', [$mediaId]);
        return $media;
    }

    private function prepareDir(): void {
        $dir = $this->dir();
        if (!is_dir($dir) && !mkdir($dir, 0750) && !is_dir($dir)) throw new \RuntimeException('media: folder not created');
        if (!is_file("$dir/.htaccess") && file_put_contents("$dir/.htaccess", self::DENY) === false) throw new \RuntimeException('media: folder not protected');
    }

    public function removeFiles(array $media): void {
        foreach ([false, true] as $thumb) {
            if (is_file($this->path($media, $thumb))) unlink($this->path($media, $thumb));
        }
    }

    /** Removing the tick forgets who confirmed and when; a tick that stays keeps both. */
    public function describe(int $mediaId, string $alt, bool $consent, int $by): void {
        // decided here: PDO binds every parameter as text, and SQLite finds '1' = 1 false
        if ($consent) {
            $this->app->db->exec('UPDATE media SET alt = ?, consent_by = CASE WHEN consent_at IS NULL THEN ? ELSE consent_by END,
                consent_at = COALESCE(consent_at, ?) WHERE id = ?', [$alt, $by, $this->app->now(), $mediaId]);
        } else {
            $this->app->db->exec('UPDATE media SET alt = ?, consent_by = NULL, consent_at = NULL WHERE id = ?', [$alt, $mediaId]);
        }
    }

    /**
     * Takes a photo off a post and deletes it when nothing else uses it: whoever removes a photo,
     * for instance after a consent was withdrawn, expects it to be gone. Call inside a transaction.
     * @return ?array the deleted photo; its files go with removeFiles() after the commit
     */
    public function detach(int $postId, int $mediaId): ?array {
        if ($this->app->db->exec('DELETE FROM post_media WHERE post_id = ? AND media_id = ?', [$postId, $mediaId]) !== 1) return null;
        return $this->deleteIfUnused($mediaId);
    }
}
