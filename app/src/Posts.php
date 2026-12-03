<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * Posts of the club: who may see and change one, and how it moves from draft to published.
 * Every change of status is one UPDATE that names the version it was made on.
 */
final class Posts {
    public const STATUS = ['entwurf' => 'Entwurf', 'wartet' => 'Wartet auf Freigabe', 'veroeffentlicht' => 'Veröffentlicht', 'abgelehnt' => 'Abgelehnt'];
    private const REMIND_AFTER = 48 * 3600;
    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    private const SELECT = 'SELECT p.*, m.first_name, m.last_name FROM posts p JOIN members m ON m.id = p.author_id';

    public function find(int $id): ?array { return $this->app->db->one(self::SELECT . ' WHERE p.id = ?', [$id]); }

    public function waiting(): array { return $this->app->db->all(self::SELECT . " WHERE p.status = 'wartet' ORDER BY p.submitted_at, p.id"); }

    public function ofAuthor(int $id): array { return $this->app->db->all(self::SELECT . ' WHERE p.author_id = ? ORDER BY p.updated_at DESC, p.id DESC', [$id]); }

    /** Everything a publisher may see apart from drafts nobody has published yet. */
    public function reviewable(): array {
        return $this->app->db->all(self::SELECT . " WHERE p.status <> 'entwurf' OR p.published_at IS NOT NULL ORDER BY p.updated_at DESC, p.id DESC");
    }

    public function published(int $limit, int $offset): array {
        // LIMIT and OFFSET go in as numbers: a bound text would not do
        return $this->app->db->all(self::SELECT . " WHERE p.status = 'veroeffentlicht' ORDER BY p.published_at DESC, p.id DESC LIMIT " . $limit . ' OFFSET ' . $offset);
    }

    public function countPublished(): int { return (int) $this->app->db->value("SELECT COUNT(*) FROM posts WHERE status = 'veroeffentlicht'"); }

    /** "Andreas B.": the public page names nobody in full. */
    public static function authorName(array $post): string { return $post['first_name'] . ' ' . mb_substr($post['last_name'], 0, 1, 'UTF-8') . '.'; }

    public static function teaser(string $body): string {
        $text = preg_replace('/\s+/u', ' ', $body);
        return mb_strlen($text, 'UTF-8') > 200 ? rtrim(mb_substr($text, 0, 200, 'UTF-8')) . ' …' : $text;
    }

    /** Rejections reach the author by mail, unless the person has left the club. */
    public function rejectionMail(array $post, string $reason): ?int {
        $author = $this->app->members->find((int) $post['author_id']);
        if (!$author || $author['status'] === 'ausgetreten') return null;
        $author['organizes'] = $this->app->tournaments->organizerWindowOpen((int) $author['id'], $this->app->now());
        $next = Permissions::allows($author, 'posts.write') ? 'Sie können ihn ändern und erneut einreichen: '
            : 'Ändern können Sie ihn nicht mehr, weil Ihre Zeit als Veranstalter vorbei ist. Bitte wenden Sie sich an die Redaktion. Ihre Beiträge sehen Sie hier: ';
        return $this->app->mailer->queue('post_rejected', (int) $author['id'], $author['email'], 'Ihr Beitrag wurde nicht freigegeben',
            "Guten Tag {$author['first_name']},\n\nIhr Beitrag „{$post['title']}“ wurde nicht freigegeben.\n\nBegründung:\n$reason\n\n"
            . $next . $this->app->config->baseUrl() . "?r=posts\n");
    }

    /** Runs on every form sent: tells editors about posts that have waited for 48 hours, once per post. No cron needed. */
    public function sendDueReminders(): array {
        $mails = [];
        $due = $this->app->db->all("SELECT * FROM posts WHERE status = 'wartet' AND reminded_at IS NULL AND submitted_at <= ?", [$this->app->now() - self::REMIND_AFTER]);
        foreach ($due as $post) {
            $mails = array_merge($mails, $this->app->db->transaction(function () use ($post): array {
                $recipients = $this->app->db->all("SELECT * FROM members WHERE status <> 'ausgetreten'
                    AND id IN (SELECT member_id FROM member_roles WHERE role IN ('redakteur','admin')) ORDER BY id");
                // not used up while nobody can receive it
                if (!$recipients) return [];
                if ($this->app->db->exec("UPDATE posts SET reminded_at = ? WHERE id = ? AND reminded_at IS NULL AND status = 'wartet'", [$this->app->now(), $post['id']]) !== 1) return [];
                return array_map(fn (array $m) => $this->app->mailer->queue('post_reminder', (int) $m['id'], $m['email'], 'Ein Beitrag wartet auf Freigabe',
                    "Guten Tag {$m['first_name']},\n\nder Beitrag „{$post['title']}“ wartet seit mehr als 48 Stunden auf die Freigabe.\n\n"
                    . $this->app->config->baseUrl() . "?r=posts\n"), $recipients);
            }));
        }
        return $mails;
    }

    public function hasPosts(int $memberId): bool { return (bool) $this->app->db->value('SELECT 1 FROM posts WHERE author_id = ? LIMIT 1', [$memberId]); }

    /** Own posts, and for publishers all others except drafts nobody has published yet. */
    public static function maySee(array $member, array $post): bool {
        if ((int) $post['author_id'] === (int) $member['id']) return true;
        return Permissions::allows($member, 'posts.publish') && ($post['status'] !== 'entwurf' || $post['published_at'] !== null);
    }

    /** Authors without the right to publish may not change a post after handing it in. */
    public static function mayEdit(array $member, array $post): bool {
        if (!self::maySee($member, $post)) return false;
        if (Permissions::allows($member, 'posts.publish')) return true;
        return Permissions::allows($member, 'posts.write') && in_array($post['status'], ['entwurf', 'abgelehnt'], true);
    }

    /** Whether this member may change the post right now, judged on what is stored. */
    public function mayEditNow(int $memberId, int $postId): bool {
        $member = $this->app->members->find($memberId);
        $post = $this->find($postId);
        if (!$member || !$post) return false;
        $member['organizes'] = $this->app->tournaments->organizerWindowOpen($memberId, $this->app->now());
        return self::mayEdit($member, $post);
    }

    /** Only what is not public and not waiting can be deleted; once published, only the editors do it. */
    public static function mayDelete(array $member, array $post): bool {
        if (!self::mayEdit($member, $post) || !in_array($post['status'], ['entwurf', 'abgelehnt'], true)) return false;
        return $post['published_at'] === null || Permissions::allows($member, 'posts.publish');
    }

    /** @return string[] problems with title, text and video link */
    public static function errors(array $f): array {
        $errors = [];
        $title = trim($f['title']);
        // the joiner of emoji is allowed, but a title of nothing visible is not
        if (preg_match('/^(?:[^\p{C}]|\x{200D}){1,120}$/u', $title) !== 1 || preg_match('/[^\p{C}\p{Z}]/u', $title) !== 1) $errors[] = 'Bitte eine Überschrift angeben (eine Zeile, höchstens 120 Zeichen).';
        $length = mb_strlen($f['body'], 'UTF-8');
        if (trim($f['body']) === '' || $length > 20000 || preg_match('/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]*$/u', $f['body']) !== 1) {
            $errors[] = 'Bitte einen Text angeben (höchstens 20.000 Zeichen).';
        }
        if ($f['video_url'] !== '' && !self::isWebLink($f['video_url'])) {
            $errors[] = 'Der Video-Link muss eine vollständige Adresse sein, die mit https:// beginnt.';
        }
        return $errors;
    }

    /** A full https address without user data; for video links and the links of the archive. */
    public static function isWebLink(string $url): bool {
        if (strlen($url) > 300 || strncmp($url, 'https://', 8) !== 0 || preg_match('/^[^\p{Z}\p{C}\\\\"<>]+$/u', $url) !== 1) return false;
        $parts = parse_url($url);
        return is_array($parts) && ($parts['host'] ?? '') !== '' && !isset($parts['user']) && !isset($parts['pass']);
    }

    /** Tournaments the form offers: all for publishers, otherwise those the member may write about now. */
    public function tournamentChoices(array $member): array {
        if (Permissions::allows($member, 'posts.publish')) {
            return array_values(array_filter($this->app->tournaments->all(), fn ($t) => $t['status'] !== 'abgesagt'));
        }
        return $this->app->tournaments->openForOrganizer((int) $member['id'], $this->app->now());
    }

    /** The token of the form of a new post, or null if there is none or it is not one of ours. */
    public static function token(array $f): ?string {
        $token = (string) ($f['form_token'] ?? '');
        return preg_match('/^[a-f0-9]{32}\z/', $token) === 1 ? $token : null;
    }

    /** The post that the form with this token already made for this member. */
    public function idOfToken(int $memberId, string $token): ?int {
        $id = $this->app->db->value('SELECT id FROM posts WHERE author_id = ? AND form_token = ?', [$memberId, $token]);
        return $id === null || $id === false ? null : (int) $id;
    }

    /** @return int|string the id, or 'stale' if somebody saved in the meantime */
    public function save(?int $id, int $version, array $member, array $f) {
        $db = $this->app->db;
        $values = [$f['tournament_id'] === '' ? null : (int) $f['tournament_id'], trim($f['title']), $f['body'], $f['video_url'] === '' ? null : $f['video_url'], $this->app->now()];
        if ($id === null) {
            $token = self::token($f);
            // the same form sent twice: the first one made the post
            if ($token !== null && ($known = $this->idOfToken((int) $member['id'], $token)) !== null) return $known;
            $values[] = $token;
            $db->exec("INSERT INTO posts (tournament_id, title, body, video_url, updated_at, form_token, created_at, author_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'entwurf')",
                array_merge($values, [$this->app->now(), (int) $member['id']]));
            return $db->lastId();
        }
        $changed = $db->exec('UPDATE posts SET tournament_id = ?, title = ?, body = ?, video_url = ?, updated_at = ?, version = version + 1 WHERE id = ? AND version = ?',
            array_merge($values, [$id, $version]));
        return $changed === 1 ? $id : 'stale';
    }

    /** One status change on a known version; false if the post is no longer what the person saw. */
    private function move(int $id, int $version, array $from, string $set, array $params): bool {
        $marks = implode(',', array_fill(0, count($from), '?'));
        return $this->app->db->exec("UPDATE posts SET $set, updated_at = ?, version = version + 1 WHERE id = ? AND version = ? AND status IN ($marks)",
            array_merge($params, [$this->app->now(), $id, $version], $from)) === 1;
    }

    public function submit(int $id, int $version): bool {
        return $this->move($id, $version, ['entwurf', 'abgelehnt'], "status = 'wartet', submitted_at = ?, reminded_at = NULL, reject_reason = NULL", [$this->app->now()]);
    }

    public function publish(int $id, int $version, int $by): bool {
        return $this->move($id, $version, ['entwurf', 'wartet', 'abgelehnt'],
            "status = 'veroeffentlicht', reviewed_by = ?, published_at = COALESCE(published_at, ?), reject_reason = NULL", [$by, $this->app->now()]);
    }

    public function reject(int $id, int $version, int $by, string $reason): bool {
        return $this->move($id, $version, ['wartet'], "status = 'abgelehnt', reviewed_by = ?, reject_reason = ?", [$by, $reason]);
    }

    public function takeOffline(int $id, int $version, int $by): bool {
        return $this->move($id, $version, ['veroeffentlicht'], "status = 'entwurf', reviewed_by = ?", [$by]);
    }
}
