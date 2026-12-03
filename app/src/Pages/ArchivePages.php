<?php
namespace Edg;
defined('EDG_APP') || exit;

/** The archive: every logged-in member reads it, the editors (right posts.publish) keep it. */
final class ArchivePages {
    private const DONE = ['1' => 'Gespeichert.', 'geloescht' => 'Der Eintrag ist gelöscht.'];
    private const CONFLICT = 'Der Eintrag wurde inzwischen geändert. Nichts ist gespeichert. Im Formular steht Ihre Eingabe. Wenn Sie jetzt speichern, ersetzt sie den gespeicherten Stand.';

    private static function target(Context $c): ?array {
        $id = $c->request->param('id');
        return preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->archive->find((int) $id) : null;
    }

    private static function notFound(Context $c): Response {
        return $c->message(404, 'Nicht gefunden', 'Diesen Archiveintrag gibt es nicht.');
    }

    private static function lastYear(Context $c): int { return (int) substr($c->app->today(), 0, 4); }

    public static function list(Context $c): Response {
        return $c->page('archive', 'Archiv', [
            'chapters' => $c->app->archive->byChapter(),
            'editor' => Permissions::allows($c->member, 'posts.publish'),
            'done' => self::DONE[$c->request->param('ok')] ?? null,
        ]);
    }

    public static function editForm(Context $c): Response {
        if ($c->request->param('id') === '') {
            return self::form($c, null, ['chapter' => 'hall_of_fame', 'year' => '', 'event' => '', 'title' => '', 'name' => '', 'link' => '',
                'version' => 0, 'form_token' => bin2hex(random_bytes(16)), 'alt' => '', 'consent' => false]);
        }
        $entry = self::target($c);
        return $entry ? self::form($c, $entry, self::formOf($entry)) : self::notFound($c);
    }

    private static function formOf(array $entry): array {
        return ['chapter' => $entry['chapter'], 'year' => (string) $entry['year'], 'event' => $entry['event'], 'title' => $entry['title'],
            'name' => $entry['name'], 'link' => $entry['link'], 'version' => (int) $entry['version'], 'form_token' => '',
            'alt' => (string) $entry['alt'], 'consent' => $entry['consent_at'] !== null];
    }

    private static function form(Context $c, ?array $entry, array $f, array $errors = [], int $status = 200): Response {
        return $c->page('archive-edit', $entry ? 'Archiveintrag bearbeiten' : 'Archiveintrag hinzufügen', [
            'entry' => $entry, 'f' => $f, 'errors' => $errors, 'lastYear' => self::lastYear($c),
            'photosSupported' => $c->app->photosSupported(), 'maxMb' => (int) floor(Media::maxBytes() / 1048576),
        ], $status);
    }

    public static function save(Context $c): Response {
        $entry = null;
        if ($c->request->param('id') !== '') {
            $entry = self::target($c);
            if (!$entry) return self::notFound($c);
        }
        $f = ['chapter' => $c->request->input('chapter'), 'version' => (int) $c->request->input('version'),
            'alt' => trim($c->request->input('alt')), 'consent' => $c->request->input('einverstanden') === '1'];
        foreach (['year', 'event', 'title', 'name', 'link'] as $name) $f[$name] = trim($c->request->input($name));
        $token = $c->request->input('form_token');
        $f['form_token'] = preg_match('/^[0-9a-f]{32}$/', $token) ? $token : bin2hex(random_bytes(16));
        $by = (int) $c->member['id'];

        $errors = Archive::errors($f, self::lastYear($c));
        if (mb_strlen($f['alt'], 'UTF-8') > 300 || preg_match('/^(?:[^\p{C}]|\x{200D})*$/u', $f['alt']) !== 1) {
            $errors[] = 'Die Bildbeschreibung ist eine Zeile mit höchstens 300 Zeichen.';
        }
        $bytes = null;
        if ($c->request->fileTooBig('foto', Media::MAX_BYTES)) {
            $errors[] = Media::tooBig(Media::maxBytes());
        } else {
            $bytes = $c->request->fileContents('foto', Media::MAX_BYTES);
            if ($bytes === '') $errors[] = 'Die gewählte Datei ist leer.';
            if ($bytes !== null && $bytes !== '' && !$c->app->photosSupported()) $errors[] = 'Fotos kann dieser Server gerade nicht verarbeiten.';
        }
        if ($errors) return self::form($c, $entry, $f, array_values(array_unique($errors)), 422);

        // the same new entry sent again (double click, back button): the first one is stored, this one does nothing
        if (!$entry && $c->app->archive->stored($f['form_token'])) return Response::redirect('?r=archive&ok=1');
        if ($entry && (int) $entry['version'] !== $f['version']) return self::form($c, $entry, ['version' => (int) $entry['version']] + $f, [self::CONFLICT], 409);

        $photo = null;
        if ($bytes !== null) {
            ['error' => $problem, 'photo' => $photo] = $c->app->media->process($by, $bytes);
            if ($problem !== null) return self::form($c, $entry, $f, [$problem], 422);
        }
        $removed = null;
        try {
            $id = $c->app->db->transaction(function () use ($c, $entry, $f, $photo, $by, &$removed) {
                $archive = $c->app->archive;
                if (!$entry) {
                    if ($archive->stored($f['form_token'])) return 'repeated';
                    $id = $archive->create($f, $by, $f['form_token']);
                } else {
                    $id = (int) $entry['id'];
                    if (!$archive->update($id, $f['version'], $f)) return null;
                }
                $old = $entry && $entry['media_id'] !== null ? (int) $entry['media_id'] : null;
                $current = $old;
                if ($photo !== null) {
                    $current = $c->app->media->insert($photo, $by);
                    $archive->setPhoto($id, $current);
                } elseif ($old !== null && $c->request->input('foto_entfernen') === '1') {
                    $current = null;
                    $archive->setPhoto($id, null);
                }
                if ($old !== null && $current !== $old) $removed = $c->app->media->deleteIfUnused($old);
                if ($current !== null) $c->app->media->describe($current, $f['alt'], $f['consent'], $by);
                $c->app->audit->log($entry ? 'archive_change' : 'archive_add', $by, null, "Archiveintrag $id");
                return $id;
            });
        } catch (\Throwable $e) {
            if ($photo !== null) $c->app->media->removeFiles($photo);
            throw $e;
        }
        if (($id === null || $id === 'repeated') && $photo !== null) $c->app->media->removeFiles($photo);
        if ($id === 'repeated') return Response::redirect('?r=archive&ok=1');
        if ($id === null) {
            $fresh = $c->app->archive->find((int) $entry['id']);
            if (!$fresh) return self::notFound($c);
            return self::form($c, $fresh, ['version' => (int) $fresh['version']] + $f, [self::CONFLICT], 409);
        }
        if ($removed !== null) {
            $c->app->media->removeFiles($removed);
            $c->app->audit->log('media_delete', $by, null, "Foto {$removed['id']}");
        }
        return Response::redirect('?r=archive&ok=1');
    }

    public static function deleteForm(Context $c): Response {
        $entry = self::target($c);
        return $entry ? $c->page('archive-delete', 'Archiveintrag löschen', ['entry' => $entry]) : self::notFound($c);
    }

    public static function delete(Context $c): Response {
        $entry = self::target($c);
        if (!$entry) return self::notFound($c);
        $removed = null;
        $deleted = $c->app->db->transaction(function () use ($c, $entry, &$removed): bool {
            if (!$c->app->archive->delete((int) $entry['id'], (int) $c->request->input('version'))) return false;
            if ($entry['media_id'] !== null) $removed = $c->app->media->deleteIfUnused((int) $entry['media_id']);
            $c->app->audit->log('archive_delete', (int) $c->member['id'], null, "Archiveintrag {$entry['id']}");
            return true;
        });
        if (!$deleted) return $c->message(409, 'Nicht gelöscht', 'Der Eintrag wurde inzwischen geändert. Bitte prüfen Sie den aktuellen Stand und löschen Sie dann noch einmal.');
        if ($removed !== null) $c->app->media->removeFiles($removed);
        return Response::redirect('?r=archive&ok=geloescht');
    }
}
