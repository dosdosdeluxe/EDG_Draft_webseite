<?php
/** A post of the editor with one described photo, still a draft. @return array{0:int,1:int} post and media id */
function postWithPhoto(World $w, Browser $b): array {
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    savePost($w, $b, 'speichern', described($w, $id), $id);
    return [$id, (int) photosOf($w, $id)[0]['id']];
}
function photoStatus(Browser $b, int $media): int { return $b->get('media', ['id' => $media])->status; }

test('only published posts are public', function () {
    $w = (new World())->withoutSeedPosts();
    $b = $w->browser()->loginAs(EDITOR);
    $ids = [];
    foreach (['entwurf', 'wartet', 'abgelehnt', 'veroeffentlicht'] as $status) {
        $ids[$status] = newPost($w, $b, 'speichern', ['title' => "Titel $status"]);
        $w->app->db->exec('UPDATE posts SET status = ?, published_at = ? WHERE id = ?', [$status, $status === 'veroeffentlicht' ? $w->now : null, $ids[$status]]);
    }
    $anon = $w->browser();
    $list = $anon->get('news');
    same(200, $list->status);
    foreach ($ids as $status => $id) {
        $public = $status === 'veroeffentlicht';
        same($public, strpos($list->body, "Titel $status") !== false, $status);
        same($public ? 200 : 404, $anon->get('news-post', ['id' => $id])->status, $status);
    }
    foreach (['', 'abc', '999999'] as $bad) same(404, $anon->get('news-post', ['id' => $bad])->status);
});

test('a photo is public only while its post is', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    [$id, $media] = postWithPhoto($w, $editor);
    $anon = $w->browser();
    foreach (['entwurf', 'wartet', 'abgelehnt'] as $status) {
        $w->app->db->exec('UPDATE posts SET status = ? WHERE id = ?', [$status, $id]);
        same(404, photoStatus($anon, $media), $status);
    }
    $w->app->db->exec("UPDATE posts SET status = 'entwurf' WHERE id = ?", [$id]);
    same(200, photoStatus($editor, $media), 'uploader');
    same(200, photoStatus($w->browser()->loginAs(ADMIN), $media), 'publisher');
    foreach ([MEMBER, BOARD] as $other) same(404, photoStatus($w->browser()->loginAs($other), $media), $other);
    $editor->refreshCsrf();
    savePost($w, $editor, 'veroeffentlichen', described($w, $id), $id);
    $res = $anon->get('media', ['id' => $media]);
    same([200, 'image/jpeg'], [$res->status, $res->headers['Content-Type']]);
    contains('no-store', $res->headers['Cache-Control']);
    same(IMAGETYPE_JPEG, getimagesizefromstring($res->body)[2]);
    $thumb = $anon->get('media', ['id' => $media, 'klein' => '1']);
    same(200, $thumb->status);
    same(file_get_contents($w->app->media->path(photosOf($w, $id)[0], true)), $thumb->body);
    $editor->refreshCsrf();
    review($w, $editor, $id, 'offline');
    same(404, photoStatus($anon, $media), 'offline');
});

test('a new undescribed photo on a published post stays hidden', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    [$id, $first] = postWithPhoto($w, $b);
    savePost($w, $b, 'veroeffentlichen', described($w, $id), $id);
    addPhoto($w, $b, $id, null, described($w, $id));
    $new = (int) photosOf($w, $id)[1]['id'];
    $anon = $w->browser();
    same([200, 404], [photoStatus($anon, $first), photoStatus($anon, $new)]);
    foreach (['news' => [], 'news-post' => ['id' => $id]] as $route => $query) lacks("r=media&amp;id=$new", $anon->get($route, $query)->body, $route);
    contains("r=media&amp;id=$first", $anon->get('news-post', ['id' => $id])->body);
    // a description without consent is not enough either
    $w->app->db->exec("UPDATE media SET alt = 'Nur Text' WHERE id = ?", [$new]);
    same(404, photoStatus($anon, $new));
    savePost($w, $b, 'speichern', described($w, $id), $id);
    same(200, photoStatus($anon, $new));
    contains("r=media&amp;id=$new", $anon->get('news-post', ['id' => $id])->body);
});

test('a missing file or an unknown photo is 404', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    [$id, $media] = postWithPhoto($w, $b);
    savePost($w, $b, 'veroeffentlichen', described($w, $id), $id);
    unlink($w->app->media->path(photosOf($w, $id)[0], false));
    same(404, photoStatus($w->browser(), $media));
    foreach (['', 'abc', '999999', '../1'] as $bad) same(404, $w->browser()->get('media', ['id' => $bad])->status, $bad);
});

test('anonymous visitors get no cookie and write nothing', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    [$id, $media] = postWithPhoto($w, $b);
    savePost($w, $b, 'veroeffentlichen', described($w, $id), $id);
    $before = $w->dump();
    foreach (['news' => [], 'news-post' => ['id' => $id], 'media' => ['id' => $media]] as $route => $query) {
        $res = $w->browser()->get($route, $query);
        same(200, $res->status, $route);
        same([], $res->cookies, $route);
        lacks('name="csrf"', $res->body, $route);
        lacks('<script', $res->body, $route);
    }
    same($before, $w->dump());
    contains('r=logout', $b->get('news')->body, 'members keep their navigation');
});

test('the author is shortened and the text is laid out safely', function () {
    $w = new World();
    $w->app->db->exec("UPDATE members SET last_name = 'Öztürk' WHERE email = ?", [EDITOR]);
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b, 'veroeffentlichen', ['title' => '<b>Titel</b>', 'body' => "Erster <i>Absatz</i>\nzweite Zeile\n\nNeuer Absatz", 'video_url' => 'https://youtu.be/abc?a=1&b=2']);
    $first = $w->member(EDITOR)['first_name'];
    foreach (['news' => [], 'news-post' => ['id' => $id]] as $route => $query) {
        $html = $w->browser()->get($route, $query)->body;
        contains("$first Ö.", $html, $route);
        foreach (['Öztürk', EDITOR, '<b>Titel', '<i>'] as $hidden) lacks($hidden, $html, "$route $hidden");
    }
    $html = $w->browser()->get('news-post', ['id' => $id])->body;
    contains("zweite Zeile", $html);
    contains('<p>Neuer Absatz</p>', $html);
    contains('href="https://youtu.be/abc?a=1&amp;b=2" rel="noopener noreferrer">Video ansehen (youtu.be)', $html);
});

test('eleven posts make two pages, newest first', function () {
    $w = (new World())->withoutSeedPosts();
    contains('Noch keine Beiträge.', $w->browser()->get('news')->body);
    $b = $w->browser()->loginAs(EDITOR);
    for ($i = 1; $i <= 11; $i++) { $w->wait(60); newPost($w, $b, 'veroeffentlichen', ['title' => "Nummer $i."]); }
    $anon = $w->browser();
    $one = $anon->get('news')->body;
    contains('Nummer 11.', $one);
    lacks('Nummer 1.', $one);
    yes(strpos($one, 'Nummer 11.') < strpos($one, 'Nummer 10.'), 'newest first');
    contains('r=news&amp;seite=2', $one);
    $two = $anon->get('news', ['seite' => '2'])->body;
    contains('Nummer 1.', $two);
    lacks('Nummer 2.', $two);
    foreach (['abc', '0', '999', '-1', ''] as $bad) same(200, $anon->get('news', ['seite' => $bad])->status, "page '$bad'");
});

test('the editing pages show the photos', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    [$id, $media] = postWithPhoto($w, $b);
    contains("r=media&amp;id=$media&amp;klein=1", $b->get('post-edit', ['id' => $id])->body);
    contains("r=media&amp;id=$media", $b->get('post-preview', ['id' => $id])->body);
    contains('href="?r=news"', $b->get('home')->body);
});
