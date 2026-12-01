<?php
namespace Edg;
defined('EDG_APP') || exit;

/** "Aktuelles": readable without logging in. Shows only published posts and their complete photos. */
final class NewsPages {
    private const PER_PAGE = 10;

    private static function id(Context $c): ?int {
        $id = $c->request->param('id');
        return preg_match('/^[1-9]\d{0,9}$/', $id) ? (int) $id : null;
    }

    private static function notFound(Context $c): Response {
        return $c->publicPage('message', 'Nicht gefunden', ['heading' => 'Nicht gefunden', 'text' => 'Diese Seite gibt es nicht.'], 404);
    }

    public static function list(Context $c): Response {
        $pages = max(1, (int) ceil($c->app->posts->countPublished() / self::PER_PAGE));
        $asked = $c->request->param('seite');
        $page = preg_match('/^[1-9]\d{0,5}$/', $asked) ? min((int) $asked, $pages) : 1;
        $posts = $c->app->posts->published(self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        foreach ($posts as &$post) {
            $post['photo'] = $c->app->media->publicPhotos((int) $post['id'])[0] ?? null;
        }
        unset($post);
        return $c->publicPage('news', 'Aktuelles', ['posts' => $posts, 'page' => $page, 'pages' => $pages]);
    }

    public static function post(Context $c): Response {
        $id = self::id($c);
        $post = $id === null ? null : $c->app->posts->find($id);
        if (!$post || $post['status'] !== 'veroeffentlicht') return self::notFound($c);
        return $c->publicPage('news-post', $post['title'], ['post' => $post, 'photos' => $c->app->media->publicPhotos($id)]);
    }

    public static function photo(Context $c): Response {
        $id = self::id($c);
        $media = $id === null ? null : $c->app->media->visibleTo($id, $c->member);
        $file = $media ? $c->app->media->path($media, $c->request->param('klein') === '1') : null;
        $jpeg = $file !== null && is_file($file) ? file_get_contents($file) : false;
        if ($jpeg === false) return self::notFound($c);
        // no-store like every page: a photo taken offline must be gone at once
        return new Response(200, $jpeg, ['Content-Type' => 'image/jpeg']);
    }
}
