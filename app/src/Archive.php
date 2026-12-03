<?php
namespace Edg;
defined('EDG_APP') || exit;

/**
 * The archive of the members area: "Hall of Fame" and honours. Winners and honoured persons are
 * free text, many are former members. Only logged-in members see it.
 */
final class Archive {
    public const CHAPTERS = ['hall_of_fame' => 'Hall of Fame', 'ehrentraeger' => 'Ehrenträger'];
    public const FIRST_YEAR = 1900;
    private const FIELDS = ['chapter', 'year', 'event', 'title', 'name', 'link'];

    private App $app;
    public function __construct(App $app) { $this->app = $app; }

    /** @return string[] what is wrong with the typed values */
    public static function errors(array $f, int $lastYear): array {
        $line = fn (string $v, int $max): bool => preg_match('/^[^\p{C}]+$/u', $v) === 1 && mb_strlen($v, 'UTF-8') <= $max;
        $errors = [];
        if (!isset(self::CHAPTERS[$f['chapter']])) $errors[] = 'Bitte ein Kapitel wählen.';
        if (preg_match('/^\d{4}$/', $f['year']) !== 1 || (int) $f['year'] < self::FIRST_YEAR || (int) $f['year'] > $lastYear) {
            $errors[] = 'Bitte ein Jahr zwischen ' . self::FIRST_YEAR . " und $lastYear angeben.";
        }
        if ($f['chapter'] === 'hall_of_fame' && !$line($f['event'], 100)) $errors[] = 'Bitte das Event angeben (höchstens 100 Zeichen).';
        if (!$line($f['title'], 100)) $errors[] = 'Bitte Titel oder Ehrung angeben (höchstens 100 Zeichen).';
        if (!$line($f['name'], 100)) $errors[] = 'Bitte den Namen angeben (höchstens 100 Zeichen).';
        if ($f['link'] !== '' && !Posts::isWebLink($f['link'])) $errors[] = 'Der Link muss eine vollständige Adresse sein, die mit https:// beginnt.';
        return $errors;
    }

    public function find(int $id): ?array {
        return $this->app->db->one('SELECT a.*, m.width, m.height, m.alt, m.consent_at FROM archive_entries a LEFT JOIN media m ON m.id = a.media_id WHERE a.id = ?', [$id]);
    }

    public function stored(string $token): bool {
        return (bool) $this->app->db->value('SELECT 1 FROM archive_entries WHERE form_token = ?', [$token]);
    }

    /** @return array<string,array<int,array[]>> chapter => year => entries, newest year first */
    public function byChapter(): array {
        $rows = $this->app->db->all('SELECT a.*, m.width, m.height, m.alt, m.consent_at FROM archive_entries a
            LEFT JOIN media m ON m.id = a.media_id ORDER BY a.year DESC, a.event, a.title, a.name');
        $chapters = [];
        foreach ($rows as $row) $chapters[$row['chapter']][(int) $row['year']][] = $row;
        return $chapters;
    }

    /** The values as they are stored: honours have no event. */
    private static function columns(array $f): array {
        if ($f['chapter'] !== 'hall_of_fame') $f['event'] = '';
        return array_map(fn (string $name) => $name === 'year' ? (int) $f[$name] : $f[$name], self::FIELDS);
    }

    /** Inside a transaction. */
    public function create(array $f, int $by, string $token): int {
        $now = $this->app->now();
        $this->app->db->exec('INSERT INTO archive_entries (' . implode(', ', self::FIELDS) . ', created_by, created_at, updated_at, form_token)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge(self::columns($f), [$by, $now, $now, $token]));
        return $this->app->db->lastId();
    }

    /** Inside a transaction. False: somebody else changed or removed the entry since the form was opened. */
    public function update(int $id, int $version, array $f): bool {
        $set = implode(', ', array_map(fn ($name) => "$name = ?", self::FIELDS));
        return $this->app->db->exec("UPDATE archive_entries SET $set, updated_at = ?, version = version + 1 WHERE id = ? AND version = ?",
            array_merge(self::columns($f), [$this->app->now(), $id, $version])) === 1;
    }

    /** Inside a transaction. */
    public function setPhoto(int $id, ?int $mediaId): void {
        $this->app->db->exec('UPDATE archive_entries SET media_id = ? WHERE id = ?', [$mediaId, $id]);
    }

    /** Inside a transaction. False: changed or removed meanwhile. */
    public function delete(int $id, int $version): bool {
        return $this->app->db->exec('DELETE FROM archive_entries WHERE id = ? AND version = ?', [$id, $version]) === 1;
    }
}
