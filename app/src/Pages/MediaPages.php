<?php
namespace Edg;
defined('EDG_APP') || exit;

/** All photos of all posts, for those who may publish. */
final class MediaPages {
    private static function show(Context $c, array $errors = [], int $status = 200): Response {
        return $c->page('media-library', 'Medienbibliothek', [
            'media' => $c->app->media->library(), 'used' => $c->app->media->usedBytes(),
            'errors' => $errors, 'deleted' => $c->request->param('ok') === '1',
        ], $status);
    }

    public static function library(Context $c): Response { return self::show($c); }

    public static function delete(Context $c): Response {
        $id = $c->request->param('id');
        $result = preg_match('/^[1-9]\d{0,9}$/', $id) ? $c->app->media->delete((int) $id) : null;
        if ($result === null) return $c->message(404, 'Nicht gefunden', 'Dieses Foto gibt es nicht.');
        if (!$result) return self::show($c, ['Das Foto wird noch verwendet. Entfernen Sie es zuerst aus dem Beitrag oder dem Archiveintrag.'], 422);
        $c->app->audit->log('media_delete', (int) $c->member['id'], null, "Foto $id");
        return Response::redirect('?r=media-library&ok=1');
    }
}
