<?php
namespace Edg;
defined('EDG_APP') || exit;

/** Writing and reviewing posts. Which post somebody may open is decided by Posts::maySee and Posts::mayEdit. */
final class PostPages {
    private const ACTIONS = ['speichern', 'vorschau', 'einreichen', 'veroeffentlichen'];
    private const DONE = ['gespeichert' => 'Gespeichert.', 'eingereicht' => 'Ihr Beitrag wartet jetzt auf die Freigabe.',
        'veroeffentlicht' => 'Der Beitrag ist veröffentlicht.', 'abgelehnt' => 'Der Beitrag wurde abgelehnt.', 'offline' => 'Der Beitrag ist nicht mehr öffentlich.'];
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
        return ['title' => '', 'body' => '', 'video_url' => '', 'tournament_id' => '', 'version' => 0];
    }

    private static function formOf(array $post): array {
        return ['title' => $post['title'], 'body' => $post['body'], 'video_url' => (string) $post['video_url'],
            'tournament_id' => (string) $post['tournament_id'], 'version' => (int) $post['version']];
    }

    private static function form(Context $c, ?array $post, array $f, array $errors = [], int $status = 200): Response {
        $choices = $c->app->posts->tournamentChoices($c->member);
        // a stored tournament stays selectable even when its window is over
        if ($post && $post['tournament_id'] !== null && !in_array($post['tournament_id'], array_column($choices, 'id'))) {
            $stored = $c->app->tournaments->find((int) $post['tournament_id']);
            if ($stored) $choices[] = $stored;
        }
        return $c->page('post-edit', $post ? 'Beitrag bearbeiten' : 'Beitrag schreiben', [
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
            if (!$post || !Posts::mayEdit($c->member, $post)) return self::notFound($c);
        }
        $action = $c->request->input('aktion');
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
        ];
        $errors = Posts::errors($f);
        $problem = self::tournamentError($c, $post, $f['tournament_id']);
        if ($problem !== null) $errors[] = $problem;
        if ($errors) return self::form($c, $post, $f, $errors, 422);

        $id = $c->app->db->transaction(function () use ($c, $post, $f, $action) {
            $posts = $c->app->posts;
            $id = $post ? (int) $post['id'] : null;
            // the status is only moved from what the person saw, so check it before anything is written
            if ($post && (int) $post['version'] !== $f['version']) return null;
            if ($post && $action === 'einreichen' && !in_array($post['status'], ['entwurf', 'abgelehnt'], true)) return null;
            if ($post && $action === 'veroeffentlichen' && $post['status'] === 'veroeffentlicht') return null;
            $id = $posts->save($id, $f['version'], $c->member, $f);
            if ($id === 'stale') return null;
            $version = (int) $posts->find($id)['version'];
            if ($action === 'einreichen') $posts->submit($id, $version);
            if ($action === 'veroeffentlichen') {
                $posts->publish($id, $version, (int) $c->member['id']);
                $c->app->audit->log('post_publish', (int) $c->member['id'], null, "Beitrag $id");
            }
            return $id;
        });
        if ($id === null) return self::show($c, $c->app->posts->find((int) $post['id']), [self::CHANGED], 409);
        if ($action === 'einreichen') return Response::redirect('?r=posts&ok=eingereicht');
        if ($action === 'veroeffentlichen') return Response::redirect('?r=posts&ok=veroeffentlicht');
        if ($action === 'vorschau') return Response::redirect("?r=post-preview&id=$id");
        return Response::redirect("?r=post-edit&id=$id&ok=1");
    }

    private static function show(Context $c, array $post, array $errors = [], int $status = 200): Response {
        return $c->page('post-preview', 'Vorschau', [
            'post' => $post, 'errors' => $errors,
            'tournament' => $post['tournament_id'] === null ? null : $c->app->tournaments->find((int) $post['tournament_id']),
            'publisher' => Permissions::allows($c->member, 'posts.publish'),
            'editable' => Posts::mayEdit($c->member, $post),
        ], $status);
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
        $moved = $c->app->db->transaction(function () use ($c, $post, $action, $version, $reason, $by): bool {
            $posts = $c->app->posts;
            $id = (int) $post['id'];
            if ($action === 'freigeben') $moved = $posts->publish($id, $version, $by);
            elseif ($action === 'ablehnen') $moved = $posts->reject($id, $version, $by, $reason);
            else $moved = $posts->takeOffline($id, $version, $by);
            $log = ['freigeben' => 'post_publish', 'ablehnen' => 'post_reject', 'offline' => 'post_offline'][$action];
            if ($moved) $c->app->audit->log($log, $by, (int) $post['author_id'], "Beitrag $id");
            return $moved;
        });
        if (!$moved) return self::show($c, $c->app->posts->find((int) $post['id']), [self::CHANGED], 409);
        return Response::redirect('?r=posts&ok=' . ['freigeben' => 'veroeffentlicht', 'ablehnen' => 'abgelehnt', 'offline' => 'offline'][$action]);
    }
}
