<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Writing and reviewing posts. Which post somebody may open is decided by Posts::maySee and Posts::mayEdit. */
final class PostPages {
    private const ACTIONS = ['speichern', 'vorschau', 'einreichen', 'veroeffentlichen'];
    private const DONE = ['gespeichert' => 'Gespeichert.', 'eingereicht' => 'Ihr Beitrag wartet jetzt auf die Freigabe.',
        'veroeffentlicht' => 'Der Beitrag ist veröffentlicht.', 'abgelehnt' => 'Der Beitrag wurde abgelehnt.', 'offline' => 'Der Beitrag ist nicht mehr öffentlich.',
        'geloescht' => 'Der Beitrag ist gelöscht.'];
    private const INCOMPLETE = 'Bitte bei jedem Foto eine Bildbeschreibung angeben und das Einverständnis bestätigen.';
    private const CONFLICT = 'Der Beitrag wurde inzwischen geändert. Nichts ist gespeichert. Unten steht der gespeicherte Stand, im Formular Ihr Text. Wenn Sie jetzt speichern, ersetzt Ihr Text den gespeicherten.';
    private const CHANGED = 'Der Beitrag wurde inzwischen geändert. Bitte prüfen Sie den aktuellen Stand.';

    private static function target(Context $c): ?array {
        $id = $c->request->param('id');
        $post = preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->posts->find((int) $id) : null;
        return $post && Posts::maySee($c->member, $post) ? $post : null;
    }

    private static function notFound(Context $c): Response {
        return $c->message(404, 'Nicht gefunden', 'Diesen Beitrag gibt es nicht.');
    }

    private static function done(Context $c): ?string { return self::DONE[$c->request->param('ok')] ?? null; }

    public static function list(Context $c): Response {
        $publisher = Permissions::allows($c->member, 'posts.publish');
        return $c->page('posts', 'Beiträge', [
            'done' => self::done($c), 'publisher' => $publisher,
            'waiting' => $publisher ? $c->app->posts->waiting() : [],
            'own' => $c->app->posts->ofAuthor((int) $c->member['id']),
            'all' => $publisher ? $c->app->posts->reviewable() : [],
        ]);
    }

    private static function emptyForm(): array {
        return ['title' => '', 'body' => '', 'video_url' => '', 'tournament_id' => '', 'version' => 0, 'form_token' => bin2hex(random_bytes(16))];
    }

    private static function formOf(array $post): array {
        return ['title' => $post['title'], 'body' => $post['body'], 'video_url' => (string) $post['video_url'],
            'tournament_id' => (string) $post['tournament_id'], 'version' => (int) $post['version']];
    }

    private static function form(Context $c, ?array $post, array $f, array $errors = [], int $status = 200, array $typed = [], ?array $stored = null): Response {
        $choices = $c->app->posts->tournamentChoices($c->member);
        // a stored tournament stays selectable even when its window is over
        if ($post && $post['tournament_id'] !== null && !in_array($post['tournament_id'], array_column($choices, 'id'))) {
            $stored = $c->app->tournaments->find((int) $post['tournament_id']);
            if ($stored) $choices[] = $stored;
        }
        $photos = $post ? $c->app->media->ofPost((int) $post['id']) : [];
        // after an error the fields show what was typed, not what is stored
        foreach ($photos as &$photo) {
            if (isset($typed[$photo['id']])) $photo = ['alt' => $typed[$photo['id']]['alt'], 'ticked' => $typed[$photo['id']]['consent']] + $photo;
        }
        unset($photo);
        return $c->page('post-edit', $post ? 'Beitrag bearbeiten' : 'Beitrag schreiben', [
            'stored' => $stored, 'maxMb' => (int) floor(Media::maxBytes() / 1048576),
            'photos' => $photos, 'uploadPossible' => $c->app->photosSupported() && count($photos) < Media::MAX_PER_POST,
            'photosSupported' => $c->app->photosSupported(),
            'post' => $post, 'f' => $f, 'errors' => $errors, 'tournaments' => $choices,
            'publisher' => Permissions::allows($c->member, 'posts.publish'),
            'saved' => $c->request->param('ok') === '1',
        ], $status);
    }

    public static function editForm(Context $c): Response {
        if ($c->request->param('id') === '') return self::form($c, null, self::emptyForm());
        $post = self::target($c);
        if (!$post || !Posts::mayEdit($c->member, $post)) return self::notFound($c);
        return self::form($c, $post, self::formOf($post));
    }

    private static function tournamentError(Context $c, ?array $post, string $chosen): ?string {
        $publisher = Permissions::allows($c->member, 'posts.publish');
        if ($chosen === '') return $publisher ? null : 'Bitte wählen Sie Ihr Turnier.';
        if ($post && $chosen === (string) $post['tournament_id']) return null;
        $ids = array_map('strval', array_column($c->app->posts->tournamentChoices($c->member), 'id'));
        return in_array($chosen, $ids, true) ? null : 'Bitte wählen Sie eines der angebotenen Turniere.';
    }

    public static function save(Context $c): Response {
        $post = null;
        if ($c->request->param('id') !== '') {
            $post = self::target($c);
            if (!$post) return self::notFound($c);
            // e.g. handed in from another window meanwhile: what was typed must not vanish
            if (!Posts::mayEdit($c->member, $post)) return self::locked($c);
        }
        $action = $c->request->input('aktion');
        $remove = preg_match('/^foto-entfernen-([1-9]\d{0,9})$/', $action, $match) ? (int) $match[1] : null;
        if (!in_array($action, self::ACTIONS, true)) $action = 'speichern';
        if ($action === 'veroeffentlichen' && !Permissions::allows($c->member, 'posts.publish')) {
            return $c->message(403, 'Kein Zugriff', 'Veröffentlichen dürfen nur Redakteure.');
        }
        $f = [
            'title' => trim($c->request->input('title')),
            'body' => trim(str_replace(["\r\n", "\r"], "\n", $c->request->input('body'))),
            'video_url' => trim($c->request->input('video_url')),
            'tournament_id' => $c->request->input('tournament_id'),
            'version' => (int) $c->request->input('version'),
            'form_token' => $c->request->input('form_token'),
        ];
        $errors = Posts::errors($f);
        $problem = self::tournamentError($c, $post, $f['tournament_id']);
        if ($problem !== null) $errors[] = $problem;
        // only photos that hang on this post, whatever ids the form names
        $alts = $c->request->inputMap('alt');
        $ticks = $c->request->inputMap('einverstanden');
        $typed = [];
        foreach ($post ? $c->app->media->ofPost((int) $post['id']) : [] as $m) {
            if (!isset($alts[$m['id']])) continue;
            $alt = trim($alts[$m['id']]);
            if (mb_strlen($alt, 'UTF-8') > 300 || preg_match('/^(?:[^\p{C}]|\x{200D})*$/u', $alt) !== 1 || ($alt !== '' && preg_match('/[^\p{C}\p{Z}]/u', $alt) !== 1)) {
                $errors[] = 'Eine Bildbeschreibung ist eine Zeile mit höchstens 300 Zeichen.';
            }
            $typed[$m['id']] = ['alt' => $alt, 'consent' => ($ticks[$m['id']] ?? '') === '1'];
        }
        if ($errors) return self::form($c, $post, $f, array_unique($errors), 422, $typed);

        $incomplete = false;
        $removed = null;
        $repeated = null;
        $id = $c->app->db->transaction(function () use ($c, $post, $f, $action, $remove, $typed, &$incomplete, &$removed, &$repeated) {
            $posts = $c->app->posts;
            $id = $post ? (int) $post['id'] : null;
            // the same form of a new post sent again (double click, back button): the first one made the post, this one does nothing
            if (!$post && ($token = Posts::token($f)) !== null && ($known = $posts->idOfToken((int) $c->member['id'], $token)) !== null) {
                $repeated = $known;
                return $known;
            }
            // the status is only moved from what the person saw, so check it before anything is written
            if ($post && (int) $post['version'] !== $f['version']) return null;
            if ($post && $action === 'einreichen' && !in_array($post['status'], ['entwurf', 'abgelehnt'], true)) return null;
            if ($post && $action === 'veroeffentlichen' && $post['status'] === 'veroeffentlicht') return null;
            $id = $posts->save($id, $f['version'], $c->member, $f);
            if ($id === 'stale') return null;
            foreach ($typed as $mediaId => $fields) $c->app->media->describe($mediaId, $fields['alt'], $fields['consent'], (int) $c->member['id']);
            if ($remove !== null) $removed = $c->app->media->detach($id, $remove);
            // what was typed stays saved, only the step to the next stage waits for the photos
            if (in_array($action, ['einreichen', 'veroeffentlichen'], true) && $c->app->media->incomplete($id) > 0) {
                $incomplete = true;
                return $id;
            }
            $version = (int) $posts->find($id)['version'];
            if ($action === 'einreichen') $posts->submit($id, $version);
            if ($action === 'veroeffentlichen') {
                $posts->publish($id, $version, (int) $c->member['id']);
                $c->app->audit->log('post_publish', (int) $c->member['id'], null, "Beitrag $id");
            }
            return $id;
        });
        if ($removed !== null) {
            $c->app->media->removeFiles($removed);
            $c->app->audit->log('media_delete', (int) $c->member['id'], null, "Foto {$removed['id']}");
        }
        if ($repeated !== null) {
            // to the form if the person may still change the post, otherwise to the list
            return Response::redirect(Posts::mayEdit($c->member, $c->app->posts->find($repeated)) ? "?r=post-edit&id=$repeated&ok=1" : '?r=posts');
        }
        if ($id === null) return self::conflict($c, (int) $post['id'], $f, $typed);
        if ($incomplete) return self::reopen($c, $id, self::INCOMPLETE);
        if ($c->request->input('aktion') === 'foto') {
            $problem = self::upload($c, $id);
            if ($problem !== null) return self::reopen($c, $id, $problem);
        }
        if ($action === 'einreichen') return Response::redirect('?r=posts&ok=eingereicht');
        if ($action === 'veroeffentlichen') return Response::redirect('?r=posts&ok=veroeffentlicht');
        if ($action === 'vorschau') return Response::redirect("?r=post-preview&id=$id");
        return Response::redirect("?r=post-edit&id=$id&ok=1");
    }

    /**
     * Somebody saved in between. The form keeps what was typed and shows the stored text next to it;
     * it carries the new version, so saving again overwrites knowingly.
     */
    private static function conflict(Context $c, int $id, array $f, array $typed): Response {
        $stored = $c->app->posts->find($id);
        if (!Posts::mayEdit($c->member, $stored)) return self::locked($c);
        $f['version'] = (int) $stored['version'];
        return self::form($c, $stored, $f, [self::CONFLICT], 409, $typed, $stored);
    }

    /** The post can no longer be changed by this person: show the typed text for copying. */
    private static function locked(Context $c): Response {
        return $c->page('post-locked', 'Nicht gespeichert', [
            'title' => $c->request->input('title'), 'body' => $c->request->input('body'),
        ], 409);
    }

    /** The form again for a post that is already saved, so that sending it twice creates nothing new. */
    private static function reopen(Context $c, int $id, string $problem): Response {
        $post = $c->app->posts->find($id);
        $c->request->query['id'] = (string) $id;
        return self::form($c, $post, self::formOf($post), [$problem], 422);
    }

    private static function upload(Context $c, int $postId): ?string {
        if (!$c->app->photosSupported()) return 'Fotos kann dieser Server gerade nicht verarbeiten. Ihr Text ist gespeichert.';
        if ($c->request->fileTooBig('foto', Media::MAX_BYTES)) return Media::tooBig(Media::maxBytes());
        $bytes = $c->request->fileContents('foto', Media::MAX_BYTES);
        if ($bytes === null || $bytes === '') return 'Bitte ein Foto auswählen.';
        return $c->app->media->add($postId, (int) $c->member['id'], $bytes);
    }

    private static function show(Context $c, array $post, array $errors = [], int $status = 200): Response {
        return $c->page('post-preview', 'Vorschau', [
            'post' => $post, 'errors' => $errors, 'photos' => $c->app->media->ofPost((int) $post['id']),
            'tournament' => $post['tournament_id'] === null ? null : $c->app->tournaments->find((int) $post['tournament_id']),
            'publisher' => Permissions::allows($c->member, 'posts.publish'),
            'editable' => Posts::mayEdit($c->member, $post),
        ], $status);
    }

    private static function cannotDelete(Context $c): Response {
        return $c->message(409, 'Nicht gelöscht', 'Dieser Beitrag kann nicht gelöscht werden. Ein Beitrag, der auf Freigabe wartet oder veröffentlicht ist, muss erst abgelehnt oder offline genommen werden. Was schon einmal veröffentlicht war, löscht nur die Redaktion.');
    }

    public static function deleteForm(Context $c): Response {
        $post = self::target($c);
        if (!$post) return self::notFound($c);
        if (!Posts::mayDelete($c->member, $post)) return self::cannotDelete($c);
        return $c->page('post-delete', 'Beitrag löschen', ['post' => $post, 'photoCount' => count($c->app->media->ofPost((int) $post['id']))]);
    }

    public static function delete(Context $c): Response {
        $post = self::target($c);
        if (!$post) return self::notFound($c);
        if (!Posts::mayDelete($c->member, $post)) return self::cannotDelete($c);
        $version = (int) $c->request->input('version');
        $removed = [];
        $deleted = $c->app->db->transaction(function () use ($c, $post, $version, &$removed): bool {
            $id = (int) $post['id'];
            // judged again on what is stored now
            $fresh = $c->app->posts->find($id);
            if (!$fresh || (int) $fresh['version'] !== $version || !Posts::mayDelete($c->member, $fresh)) return false;
            foreach ($c->app->media->ofPost($id) as $photo) {
                $gone = $c->app->media->detach($id, (int) $photo['id']);
                if ($gone !== null) $removed[] = $gone;
            }
            $c->app->db->exec('DELETE FROM posts WHERE id = ?', [$id]);
            $c->app->audit->log('post_delete', (int) $c->member['id'], (int) $fresh['author_id'], "Beitrag $id");
            return true;
        });
        if (!$deleted) {
            $now = $c->app->posts->find((int) $post['id']);
            return $now && (int) $now['version'] !== $version && Posts::mayDelete($c->member, $now)
                ? $c->message(409, 'Nicht gelöscht', 'Der Beitrag wurde inzwischen geändert. Nichts ist gelöscht. Bitte prüfen Sie den aktuellen Stand.')
                : self::cannotDelete($c);
        }
        // files go after the commit: a row without a file would be broken, a file without a row is invisible
        foreach ($removed as $photo) $c->app->media->removeFiles($photo);
        return Response::redirect('?r=posts&ok=geloescht');
    }

    public static function preview(Context $c): Response {
        $post = self::target($c);
        return $post ? self::show($c, $post) : self::notFound($c);
    }

    public static function review(Context $c): Response {
        $post = self::target($c);
        if (!$post) return self::notFound($c);
        $action = $c->request->input('aktion');
        $version = (int) $c->request->input('version');
        $reason = trim(str_replace(["\r\n", "\r"], "\n", $c->request->input('grund')));
        $by = (int) $c->member['id'];
        $from = ['freigeben' => 'wartet', 'ablehnen' => 'wartet', 'offline' => 'veroeffentlicht'];
        if (!isset($from[$action])) return $c->message(404, 'Nicht gefunden', 'Diese Aktion gibt es nicht.');
        if ($version !== (int) $post['version'] || $post['status'] !== $from[$action]) return self::show($c, $post, [self::CHANGED], 409);
        if ($action === 'ablehnen') {
            $length = mb_strlen($reason, 'UTF-8');
            if ($length < 1 || $length > 500 || preg_match('/^[^\x00-\x08\x0b\x0c\x0e-\x1f\x7f]*$/u', $reason) !== 1) {
                return self::show($c, $post, ['Bitte begründen Sie die Ablehnung (höchstens 500 Zeichen).'], 422);
            }
        }
        $incomplete = false;
        $mail = null;
        $moved = $c->app->db->transaction(function () use ($c, $post, $action, $version, $reason, $by, &$incomplete, &$mail): bool {
            $posts = $c->app->posts;
            $id = (int) $post['id'];
            if ($action === 'freigeben' && $c->app->media->incomplete($id) > 0) {
                $incomplete = true;
                return false;
            }
            if ($action === 'freigeben') $moved = $posts->publish($id, $version, $by);
            elseif ($action === 'ablehnen') $moved = $posts->reject($id, $version, $by, $reason);
            else $moved = $posts->takeOffline($id, $version, $by);
            $log = ['freigeben' => 'post_publish', 'ablehnen' => 'post_reject', 'offline' => 'post_offline'][$action];
            if ($moved) $c->app->audit->log($log, $by, (int) $post['author_id'], "Beitrag $id");
            if ($moved && $action === 'ablehnen') $mail = $c->app->posts->rejectionMail($post, $reason);
            return $moved;
        });
        if ($incomplete) return self::show($c, $post, [self::INCOMPLETE], 422);
        if (!$moved) return self::show($c, $c->app->posts->find((int) $post['id']), [self::CHANGED], 409);
        $response = Response::redirect('?r=posts&ok=' . ['freigeben' => 'veroeffentlicht', 'ablehnen' => 'abgelehnt', 'offline' => 'offline'][$action]);
        if ($mail !== null) $response->after[] = fn () => $c->app->mailer->deliver($mail);
        return $response;
    }
}
