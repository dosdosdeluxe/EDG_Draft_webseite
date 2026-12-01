<?php
/** Uploads one photo to an existing post through the post form. */
function addPhoto(World $w, Browser $b, int $id, ?string $bytes = null, array $over = []) {
    $b->refreshCsrf();
    $p = $w->row('SELECT * FROM posts WHERE id = ?', [$id]);
    $fields = $over + ['title' => $p['title'], 'body' => $p['body'], 'video_url' => '', 'tournament_id' => (string) $p['tournament_id'],
        'version' => (string) $p['version'], 'aktion' => 'foto'];
    return $b->upload('post-save', 'foto', $bytes ?? jpegWithExif(40, 20, 1), $fields, ['id' => $id]);
}
function photosOf(World $w, int $post): array {
    return $w->rows('SELECT m.* FROM post_media pm JOIN media m ON m.id = pm.media_id WHERE pm.post_id = ? ORDER BY pm.position', [$post]);
}
/** Description and consent fields for all photos of a post. */
function described(World $w, int $post, string $alt = 'Vier am Abschlag', bool $consent = true): array {
    $fields = ['alt' => [], 'einverstanden' => []];
    foreach (photosOf($w, $post) as $m) {
        $fields['alt'][$m['id']] = $alt;
        if ($consent) $fields['einverstanden'][$m['id']] = '1';
    }
    return $fields;
}
function mediaFiles(World $w): array { return glob($w->app->media->dir() . '/.ht-*.jpg') ?: []; }

test('a photo is turned, scaled and stripped', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    same("?r=post-edit&id=$id&ok=1", location(addPhoto($w, $b, $id, jpegWithExif(3200, 1600, 6))));
    [$m] = photosOf($w, $id);
    same([800, 1600], [(int) $m['width'], (int) $m['height']]);
    $total = 0;
    foreach ([false => [800, 1600], true => [200, 400]] as $thumb => $size) {
        $bytes = file_get_contents($w->app->media->path($m, (bool) $thumb));
        $info = getimagesizefromstring($bytes);
        same([$size[0], $size[1], IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
        same(false, strpos($bytes, 'Exif'), 'no EXIF');
        same(false, strpos($bytes, 'GEHEIM'), 'no comment');
        $total += strlen($bytes);
    }
    same($total, (int) $m['bytes']);
});

test('small photos are not enlarged', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    [$m] = photosOf($w, $id);
    same([40, 20], [(int) $m['width'], (int) $m['height']]);
    same([40, 20], array_slice(getimagesize($w->app->media->path($m, true)), 0, 2));
});

test('files are protected on disk', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    contains('Require all denied', file_get_contents($w->app->media->dir() . '/.htaccess'));
    same(2, count(mediaFiles($w)));
    foreach (mediaFiles($w) as $f) yes((bool) preg_match('/^\.ht-[0-9a-f]{32}(-klein)?\.jpg$/', basename($f)), basename($f));
    same(dirname($w->config['db_path']) . '/.ht-edg-media', $w->app->media->dir());
});

test('submitting needs description and consent for every photo', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $b = $w->browser()->loginAs(MEMBER);
    $id = newPost($w, $b, 'speichern', ['tournament_id' => (string) $t]);
    addPhoto($w, $b, $id);
    foreach (['no text' => described($w, $id, ''), 'only spaces' => described($w, $id, '   '), 'no tick' => described($w, $id, 'Gruppe', false)] as $case => $fields) {
        $res = savePost($w, $b, 'einreichen', $fields + ['tournament_id' => (string) $t, 'title' => "Titel $case"], $id);
        same(422, $res->status, $case);
        contains('Bildbeschreibung angeben und das Einverständnis', $res->body);
        same('entwurf', postStatus($w, $id), $case);
        same("Titel $case", $w->value('SELECT title FROM posts WHERE id = ?', [$id]), 'the text is kept');
    }
    same(302, savePost($w, $b, 'einreichen', described($w, $id) + ['tournament_id' => (string) $t], $id)->status);
    same('wartet', postStatus($w, $id));
    $w->app->db->exec('UPDATE media SET consent_at = NULL');
    $editor = $w->browser()->loginAs(EDITOR);
    same(422, review($w, $editor, $id, 'freigeben')->status);
    same('wartet', postStatus($w, $id));
});

test('publishing directly needs complete photos too, also for a new post', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    same(422, savePost($w, $b, 'veroeffentlichen', [], $id)->status);
    same('entwurf', postStatus($w, $id));
    same(302, savePost($w, $b, 'veroeffentlichen', described($w, $id), $id)->status);
});

test('removing the tick clears who and when, keeping it keeps both', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    savePost($w, $b, 'speichern', described($w, $id), $id);
    [$m] = photosOf($w, $id);
    same([(int) $w->member(EDITOR)['id'], $w->now, 'Vier am Abschlag'], [(int) $m['consent_by'], (int) $m['consent_at'], $m['alt']]);
    $first = $w->now;
    $w->wait(60);
    $admin = $w->browser()->loginAs(ADMIN);
    savePost($w, $b, 'veroeffentlichen', described($w, $id), $id);
    same(302, savePost($w, $admin, 'speichern', described($w, $id), $id)->status);
    same([(int) $w->member(EDITOR)['id'], $first], [(int) photosOf($w, $id)[0]['consent_by'], (int) photosOf($w, $id)[0]['consent_at']]);
    savePost($w, $admin, 'speichern', described($w, $id, 'Neu', false), $id);
    same([null, null], [photosOf($w, $id)[0]['consent_by'], photosOf($w, $id)[0]['consent_at']]);
});

test('descriptions are one line of at most 300 characters', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    same(422, savePost($w, $b, 'speichern', described($w, $id, str_repeat('ä', 301)), $id)->status);
    same(422, savePost($w, $b, 'speichern', described($w, $id, "zwei\nZeilen"), $id)->status);
    same(302, savePost($w, $b, 'speichern', described($w, $id, str_repeat('ä', 300)), $id)->status);
});

test('the eleventh photo is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    for ($i = 0; $i < 10; $i++) same(302, addPhoto($w, $b, $id)->status);
    $res = addPhoto($w, $b, $id);
    same(422, $res->status);
    contains('höchstens 10 Fotos', $res->body);
    same(10, count(photosOf($w, $id)));
    same(20, count(mediaFiles($w)));
    lacks('type="file"', $res->body);
});

test('a refused upload keeps the text', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $res = savePost($w, $b, 'speichern');
    $id = (int) $w->value('SELECT MAX(id) FROM posts');
    foreach (['not an image' => 'Hallo Welt', 'broken' => "\xFF\xD8\xFF kaputt"] as $case => $bytes) {
        $res = addPhoto($w, $b, $id, $bytes, ['title' => "Bleibt $case"]);
        same(422, $res->status, $case);
        contains('Format JPG oder PNG', $res->body);
        contains("Bleibt $case", $res->body);
        same("Bleibt $case", $w->value('SELECT title FROM posts WHERE id = ?', [$id]));
    }
    $b->refreshCsrf();
    $res = $b->uploadFailed('post-save', 'foto', UPLOAD_ERR_INI_SIZE, postForm(['aktion' => 'foto', 'title' => 'Neu angelegt']));
    same(422, $res->status);
    contains('zu groß', $res->body);
    $new = (int) $w->value('SELECT MAX(id) FROM posts');
    same('Neu angelegt', $w->value('SELECT title FROM posts WHERE id = ?', [$new]));
    contains("r=post-save&amp;id=$new", $res->body, 'sending again must not create a second post');
    same([0, []], [(int) $w->value('SELECT COUNT(*) FROM media'), mediaFiles($w)]);
});

test('a photo can be uploaded together with a new post', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $b->refreshCsrf();
    $res = $b->upload('post-save', 'foto', jpegWithExif(40, 20, 1), postForm(['aktion' => 'foto']));
    $id = (int) $w->value('SELECT MAX(id) FROM posts');
    same("?r=post-edit&id=$id&ok=1", location($res));
    same(1, count(photosOf($w, $id)));
});

test('removing a photo deletes it and its files', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    addPhoto($w, $b, $id);
    [$first, $second] = photosOf($w, $id);
    same(302, savePost($w, $b, "foto-entfernen-{$first['id']}", [], $id)->status);
    same([$second['id']], array_column(photosOf($w, $id), 'id'));
    same([1, 2], [(int) $w->value('SELECT COUNT(*) FROM media'), count(mediaFiles($w))]);
});

test('a photo that another post still uses survives the removal', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $one = newPost($w, $b);
    $two = newPost($w, $b);
    addPhoto($w, $b, $one);
    $m = photosOf($w, $one)[0]['id'];
    $w->app->db->exec('INSERT INTO post_media (post_id, media_id, position) VALUES (?, ?, 1)', [$two, $m]);
    savePost($w, $b, "foto-entfernen-$m", [], $one);
    same([1, 2], [(int) $w->value('SELECT COUNT(*) FROM media'), count(mediaFiles($w))]);
});

test('a member can upload 40 photos a day, removing does not reset that', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    for ($i = 0; $i < 40; $i++) {
        same(302, addPhoto($w, $b, $id)->status, "upload $i");
        savePost($w, $b, 'foto-entfernen-' . photosOf($w, $id)[0]['id'], [], $id);
    }
    $res = addPhoto($w, $b, $id);
    same(422, $res->status);
    contains('heute schon sehr viele Fotos', $res->body);
    same([], mediaFiles($w));
    $other = $w->browser()->loginAs(ADMIN);
    same(302, addPhoto($w, $other, newPost($w, $other))->status, 'only that member is stopped');
    $w->wait(86401);
    same(302, addPhoto($w, $w->browser()->loginAs(EDITOR), $id)->status);
});

test('the named photo limit is what the server really accepts', function () {
    same(15 * 1024 * 1024, Edg\Media::limit('64M', '64M'));
    same(8 * 1024 * 1024 - 65536, Edg\Media::limit('64M', '8M'));
    same(2 * 1024 * 1024, Edg\Media::limit('2M', '8M'));
    same(15 * 1024 * 1024, Edg\Media::limit('0', '0'), '0 means no limit');
    contains('höchstens 7 MB', Edg\Media::tooBig(Edg\Media::limit('64M', '8M')));
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    $mb = (int) floor(Edg\Media::maxBytes() / 1048576);
    contains("höchstens $mb MB", $b->get('post-edit', ['id' => $id])->body);
    contains('Speichern Sie Ihren Text, bevor Sie ein Foto hochladen', $b->get('post-edit', ['id' => $id])->body);
});

test('a form over the server limit says that the text was not saved', function () {
    $w = new World();
    $w->browser()->loginAs(EDITOR);
    $b = $w->browser(['CONTENT_LENGTH' => '99999999999'])->loginAs(EDITOR);
    $res = $b->post('post-save', [], [], '');
    $empty = (new Edg\Router($w->app))->handle(new Edg\Request('POST', 'post-save', [], [], $b->cookies,
        ['REMOTE_USER' => 'd', 'REMOTE_ADDR' => '10.0.0.1', 'CONTENT_LENGTH' => '99999999999']));
    same(413, $empty->status);
    contains('Ihr Text wurde nicht gespeichert', $empty->body);
});
test('photo ids of other posts are ignored', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $mine = newPost($w, $b);
    $other = newPost($w, $b);
    addPhoto($w, $b, $other);
    [$foreign] = photosOf($w, $other);
    savePost($w, $b, 'speichern', ['alt' => [$foreign['id'] => 'gekapert'], 'einverstanden' => [$foreign['id'] => '1']], $mine);
    savePost($w, $b, "foto-entfernen-{$foreign['id']}", [], $mine);
    same([['', null]], array_map(fn ($m) => [$m['alt'], $m['consent_at']], photosOf($w, $other)));
});

test('the Enter key saves and never removes a photo', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    $page = $b->get('post-edit', ['id' => $id])->body;
    $form = substr($page, strpos($page, 'r=post-save'));
    yes((bool) preg_match('/<button[^>]*>/', $form, $m), 'a button');
    contains('value="speichern"', $m[0]);
    contains('enctype="multipart/form-data"', $page);
    contains('Alle erkennbaren Personen sind mit der Veröffentlichung einverstanden', $page);
});

test('without photo tools text still works', function () {
    $w = new World();
    $w->app->photoSupport = false;
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    lacks('type="file"', $b->get('post-edit', ['id' => $id])->body);
    $res = addPhoto($w, $b, $id, null, ['title' => 'Trotzdem gespeichert']);
    same(422, $res->status);
    same(['Trotzdem gespeichert', 0], [$w->value('SELECT title FROM posts WHERE id = ?', [$id]), (int) $w->value('SELECT COUNT(*) FROM media')]);
});

test('the library lists every photo with its use and the space taken', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b, 'speichern', ['title' => 'Bildertitel']);
    addPhoto($w, $b, $id);
    addPhoto($w, $b, $id);
    [$one, $two] = photosOf($w, $id);
    savePost($w, $b, 'speichern', ['alt' => [$one['id'] => 'Vier am Abschlag']], $id);
    $w->app->db->exec('DELETE FROM post_media WHERE media_id = ?', [$two['id']]);
    $rows = $w->app->media->library();
    same([[(int) $two['id'], 0], [(int) $one['id'], 1]], array_map(fn ($m) => [(int) $m['id'], (int) $m['uses']], $rows));
    $sum = 0;
    foreach (mediaFiles($w) as $f) $sum += filesize($f);
    same($sum, $w->app->media->usedBytes());
    $html = $b->get('media-library')->body;
    contains('Vier am Abschlag', $html);
    contains('Beschreibung fehlt', $html);
    contains('Nirgends verwendet', $html);
    contains('2 Fotos, zusammen', $html);
    $w->app->db->exec('DELETE FROM post_media WHERE media_id = ?', [$one['id']]);
    $b->refreshCsrf();
    $b->post('media-delete', [], ['id' => $two['id']]);
    contains('1 Foto, zusammen', $b->get('media-library')->body);
});

test('used photos cannot be deleted', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    [$m] = photosOf($w, $id);
    $b->get('media-library');
    $res = $b->post('media-delete', [], ['id' => $m['id']]);
    same(422, $res->status);
    contains('wird noch verwendet', $res->body);
    same([1, 2], [(int) $w->value('SELECT COUNT(*) FROM media'), count(mediaFiles($w))]);
});

test('deleting removes both files and is logged', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    [$m] = photosOf($w, $id);
    $w->app->db->exec('DELETE FROM post_media WHERE media_id = ?', [$m['id']]);
    $b->get('media-library');
    same('?r=media-library&ok=1', location($b->post('media-delete', [], ['id' => $m['id']])));
    same([0, []], [(int) $w->value('SELECT COUNT(*) FROM media'), mediaFiles($w)]);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'media_delete'"));
    same(404, $b->post('media-delete', [], ['id' => $m['id']])->status);
});

test('the author sees a photo that an editor added to the post', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $author = $w->browser()->loginAs(MEMBER);
    $id = newPost($w, $author, 'einreichen', ['tournament_id' => (string) $t]);
    $editor = $w->browser()->loginAs(EDITOR);
    addPhoto($w, $editor, $id);
    [$m] = photosOf($w, $id);
    same(200, photoStatus($editor, (int) $m['id']));
    same(200, photoStatus($author, (int) $m['id']), 'the author of the post');
    same(404, photoStatus($w->browser()->loginAs(MEMBER2), (int) $m['id']), 'another member');
    same(404, photoStatus($w->browser(), (int) $m['id']), 'anonymous');
});

test('no photo is added to a post that its author may no longer change', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $author = $w->browser()->loginAs(MEMBER);
    $id = newPost($w, $author, 'speichern', ['tournament_id' => (string) $t]);
    $authorId = (int) $w->member(MEMBER)['id'];
    // handed in from another window while this upload was on its way
    $w->app->posts->submit($id, (int) $w->value('SELECT version FROM posts WHERE id = ?', [$id]));
    same('wartet', postStatus($w, $id));
    $problem = $w->app->media->add($id, $authorId, jpegWithExif(40, 20, 1));
    yes($problem !== null, 'refused');
    same(0, count(photosOf($w, $id)), 'no photo on the post');
    same(0, (int) $w->value('SELECT COUNT(*) FROM media'), 'no row');
    same([], mediaFiles($w), 'no file left');
    // an editor still may
    same(null, $w->app->media->add($id, (int) $w->member(EDITOR)['id'], jpegWithExif(40, 20, 1)));
    same(1, count(photosOf($w, $id)));
});

test('a description may hold emoji with a joiner', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    $alt = "Team \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";
    same(302, savePost($w, $b, 'speichern', described($w, $id, $alt), $id)->status);
    same($alt, photosOf($w, $id)[0]['alt']);
});

test('sending the form of a new post with a photo twice adds the photo once', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    preg_match('/name="form_token" value="([a-f0-9]{32})"/', $b->get('post-edit')->body, $m);
    $before = (int) $w->value('SELECT COUNT(*) FROM posts');
    for ($i = 0; $i < 2; $i++) {
        $b->refreshCsrf();
        $b->upload('post-save', 'foto', jpegWithExif(40, 20, 1), postForm(['form_token' => $m[1]]) + ['aktion' => 'foto']);
    }
    same($before + 1, (int) $w->value('SELECT COUNT(*) FROM posts'));
    same(1, (int) $w->value('SELECT COUNT(*) FROM media'));
    same(2, count(mediaFiles($w)), 'picture and preview');
});
