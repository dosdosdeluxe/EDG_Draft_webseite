<?php
function postForm(array $over = []): array {
    return $over + ['title' => 'Ausflug nach Kronberg', 'body' => "Ein schöner Tag.\n\nAlle waren da.", 'video_url' => '', 'tournament_id' => '', 'version' => '0'];
}
/** Sends the post form; for an existing post the stored version is used unless one is given. */
function savePost(World $w, Browser $b, string $aktion, array $over = [], int $id = 0) {
    if ($id && !isset($over['version'])) $over['version'] = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
    $b->refreshCsrf();
    return $b->post('post-save', postForm($over) + ['aktion' => $aktion], $id ? ['id' => $id] : []);
}
function newPost(World $w, Browser $b, string $aktion = 'speichern', array $over = []): int {
    $res = savePost($w, $b, $aktion, $over);
    same(302, $res->status, "new post with $aktion");
    return (int) $w->value('SELECT MAX(id) FROM posts');
}
function review(World $w, Browser $b, int $id, string $aktion, string $grund = '', ?string $version = null) {
    $b->refreshCsrf();
    return $b->post('post-review', ['aktion' => $aktion, 'grund' => $grund,
        'version' => $version ?? (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id])], ['id' => $id]);
}
function postStatus(World $w, int $id): string { return $w->value('SELECT status FROM posts WHERE id = ?', [$id]); }
/** A tournament on 2027-04-10 organized by the given member. */
function organizedTournament(World $w, string $email = MEMBER, string $play = '2027-04-10'): int {
    $id = $w->app->tournaments->save(null, 0, ['name' => "Turnier $play", 'play_date' => $play, 'end_date' => '', 'venue' => 'Platz',
        'format' => '', 'capacity' => '12', 'deadline_on' => $play, 'remind' => false, 'status' => 'offen']);
    $w->app->tournaments->setOrganizer($id, (int) $w->member($email)['id'], true);
    return $id;
}

test('an editor publishes directly', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    same(200, $b->get('post-edit')->status);
    $id = newPost($w, $b, 'veroeffentlichen');
    $p = $w->row('SELECT * FROM posts WHERE id = ?', [$id]);
    same(['veroeffentlicht', (int) $w->member(EDITOR)['id']], [$p['status'], (int) $p['author_id']]);
    same($w->now, (int) $p['published_at']);
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'post_publish'"));
});

test('an organizer can only submit, and only inside the window', function () {
    $w = (new World())->withoutSeedPosts();
    $t = organizedTournament($w);
    foreach (['2027-04-02 12:00:00' => 403, '2027-04-03 00:00:00' => 200, '2027-04-17 23:59:00' => 200, '2027-04-18 00:00:00' => 403] as $when => $status) {
        $w->now = berlin($when);
        same($status, $w->browser()->loginAs(MEMBER)->get('post-edit')->status, $when);
    }
    $w->now = berlin('2027-04-11 12:00:00');
    $b = $w->browser()->loginAs(MEMBER);
    contains('Zur Freigabe senden', $b->get('post-edit')->body);
    lacks('value="veroeffentlichen"', $b->get('post-edit')->body);
    same(403, savePost($w, $b, 'veroeffentlichen', ['tournament_id' => (string) $t])->status);
    same(422, savePost($w, $b, 'einreichen')->status, 'no tournament');
    $other = organizedTournament($w, MEMBER2);
    same(422, savePost($w, $b, 'einreichen', ['tournament_id' => (string) $other])->status, 'someone else\'s tournament');
    same(0, (int) $w->value('SELECT COUNT(*) FROM posts'));
    $id = newPost($w, $b, 'einreichen', ['tournament_id' => (string) $t]);
    same('wartet', postStatus($w, $id));
    same($w->now, (int) $w->value('SELECT submitted_at FROM posts WHERE id = ?', [$id]));
});

test('after the window the own list stays readable, editing does not', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $id = newPost($w, $w->browser()->loginAs(MEMBER), 'speichern', ['tournament_id' => (string) $t]);
    $w->now = berlin('2027-05-01 12:00:00');
    $b = $w->browser()->loginAs(MEMBER);
    $list = $b->get('posts');
    same(200, $list->status);
    contains('Ausflug nach Kronberg', $list->body);
    lacks('r=post-edit', $list->body);
    contains('href="?r=posts"', $b->get('home')->body, 'link stays for the own list');
    same(403, $b->get('post-edit', ['id' => $id])->status);
    lacks('href="?r=posts"', $w->browser()->loginAs(MEMBER2)->get('home')->body);
});

test('a submitted post is locked for its author', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $b = $w->browser()->loginAs(MEMBER);
    $id = newPost($w, $b, 'einreichen', ['tournament_id' => (string) $t]);
    $before = $w->row('SELECT * FROM posts WHERE id = ?', [$id]);
    $res = savePost($w, $b, 'speichern', ['title' => 'Heimlich geändert', 'body' => 'Mein später Zusatz', 'tournament_id' => (string) $t], $id);
    same(409, $res->status);
    contains('Mein später Zusatz', $res->body, 'the typed text can still be copied');
    lacks('r=post-save', $res->body, 'but nothing to send it with');
    same(404, $b->get('post-edit', ['id' => $id])->status);
    same(200, $b->get('post-preview', ['id' => $id])->status, 'reading is fine');
    same($before, $w->row('SELECT * FROM posts WHERE id = ?', [$id]));
});

test('drafts of others are hidden, also from publishers; a post taken offline stays reachable', function () {
    $w = (new World())->withoutSeedPosts();
    $admin = $w->browser()->loginAs(ADMIN);
    $id = newPost($w, $admin);
    $editor = $w->browser()->loginAs(EDITOR);
    same(404, $editor->get('post-edit', ['id' => $id])->status);
    same(404, $editor->get('post-preview', ['id' => $id])->status);
    same(404, review($w, $editor, $id, 'freigeben')->status);
    lacks('Ausflug', $editor->get('posts')->body);
    $admin->refreshCsrf();
    savePost($w, $admin, 'veroeffentlichen', [], $id);
    same(302, review($w, $editor, $id, 'offline')->status);
    same('entwurf', postStatus($w, $id));
    same(200, $editor->get('post-edit', ['id' => $id])->status);
    contains('Ausflug', $editor->get('posts')->body);
});

test('reject needs a reason, resubmitting resets reason and reminder', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $b = $w->browser()->loginAs(MEMBER);
    $id = newPost($w, $b, 'einreichen', ['tournament_id' => (string) $t]);
    $editor = $w->browser()->loginAs(EDITOR);
    same(422, review($w, $editor, $id, 'ablehnen', '   ')->status);
    same(422, review($w, $editor, $id, 'ablehnen', str_repeat('x', 501))->status);
    same('wartet', postStatus($w, $id));
    same(302, review($w, $editor, $id, 'ablehnen', 'Bitte ohne Spitznamen.')->status);
    same('abgelehnt', postStatus($w, $id));
    contains('Bitte ohne Spitznamen.', $b->get('post-edit', ['id' => $id])->body);
    $w->app->db->exec('UPDATE posts SET reminded_at = 5');
    $w->wait(3600);
    same(302, savePost($w, $b, 'einreichen', ['tournament_id' => (string) $t], $id)->status);
    $p = $w->row('SELECT * FROM posts WHERE id = ?', [$id]);
    same(['wartet', null, null, $w->now], [$p['status'], $p['reject_reason'], $p['reminded_at'], (int) $p['submitted_at']]);
    $editor->refreshCsrf();
    same(302, review($w, $editor, $id, 'freigeben')->status);
    same('veroeffentlicht', postStatus($w, $id));
    same((int) $w->member(EDITOR)['id'], (int) $w->value('SELECT reviewed_by FROM posts WHERE id = ?', [$id]));
});

test('a stale version changes nothing', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $id = newPost($w, $w->browser()->loginAs(MEMBER), 'einreichen', ['tournament_id' => (string) $t]);
    $editor = $w->browser()->loginAs(EDITOR);
    $seen = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
    same(302, savePost($w, $w->browser()->loginAs(ADMIN), 'speichern', ['title' => 'Inzwischen anders', 'tournament_id' => (string) $t], $id)->status);
    foreach (['freigeben', 'ablehnen'] as $aktion) {
        $res = review($w, $editor, $id, $aktion, 'Grund', $seen);
        same(409, $res->status, $aktion);
        contains('inzwischen geändert', $res->body);
    }
    same(409, savePost($w, $editor, 'speichern', ['title' => 'Überschrieben', 'version' => $seen], $id)->status);
    same(['wartet', 'Inzwischen anders'], [postStatus($w, $id), $w->value('SELECT title FROM posts WHERE id = ?', [$id])]);
});

test('a published post cannot be saved into an invalid state', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b, 'veroeffentlichen');
    same(422, savePost($w, $b, 'speichern', ['title' => ' '], $id)->status);
    same(302, savePost($w, $b, 'speichern', ['title' => 'Neuer Titel'], $id)->status);
    same(['veroeffentlicht', 'Neuer Titel'], [postStatus($w, $id), $w->value('SELECT title FROM posts WHERE id = ?', [$id])]);
});

test('post fields are checked', function () {
    foreach (['https://youtu.be/abc', 'https://example.org/v?id=1&x=2', ''] as $url) {
        same([], Edg\Posts::errors(postForm(['video_url' => $url])), "good '$url'");
    }
    foreach (['http://youtu.be/abc', 'javascript:alert(1)', 'https://a@b.de/x', 'https://a:b@c.de/', 'https:///x', 'https://youtu.be/a b',
              "https://youtu.be/a\nb", 'https://' . str_repeat('a', 300) . '.de/', 'youtu.be/abc'] as $url) {
        same(1, count(Edg\Posts::errors(postForm(['video_url' => $url]))), "bad '$url'");
    }
    foreach ([['title' => ''], ['title' => str_repeat('ä', 121)], ['title' => "zwei\nZeilen"], ['body' => ''], ['body' => str_repeat('a', 20001)], ['body' => "a\x00b"]] as $bad) {
        same(1, count(Edg\Posts::errors(postForm($bad))), json_encode($bad));
    }
    same([], Edg\Posts::errors(postForm(['title' => str_repeat('ä', 120), 'body' => str_repeat('a', 20000)])));
});

test('line breaks are normalised and title and body are escaped', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b, 'speichern', ['title' => '<script>t</script>', 'body' => "<script>b</script>\r\n\r\nzwei"]);
    same("<script>b</script>\n\nzwei", $w->value('SELECT body FROM posts WHERE id = ?', [$id]));
    foreach (['posts', 'post-edit', 'post-preview'] as $route) lacks('<script', $b->get($route, ['id' => $id])->body, $route);
    $res = savePost($w, $b, 'vorschau', [], $id);
    same("?r=post-preview&id=$id", location($res));
});

test('the own posts are part of the data export', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    newPost($w, $b, 'veroeffentlichen', ['title' => 'MEINBEITRAG']);
    $b->refreshCsrf();
    $html = $b->post('profile-export')->body;
    contains('MEINBEITRAG', $html);
    contains('Veröffentlicht', $html);
    lacks('MEINBEITRAG', ownExport($w, MEMBER)->body);
});

test('a stale save keeps everything the person typed', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b, 'veroeffentlichen');
    addPhoto($w, $b, $id);
    $media = photosOf($w, $id)[0]['id'];
    $seen = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
    same(302, savePost($w, $w->browser()->loginAs(ADMIN), 'speichern', ['title' => 'Stand der anderen Person'], $id)->status);
    $res = savePost($w, $b, 'speichern', ['body' => 'Mein langer neuer Bericht', 'version' => $seen, 'alt' => [$media => 'Getippte Beschreibung']], $id);
    same(409, $res->status);
    foreach (['inzwischen geändert', 'Mein langer neuer Bericht', 'Getippte Beschreibung', 'Stand der anderen Person'] as $part) contains($part, $res->body);
    contains('r=post-save', $res->body, 'can be saved after reading the other version');
    $now = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
    contains('name="version" value="' . $now . '"', $res->body);
    same(['Stand der anderen Person', ''], [$w->value('SELECT title FROM posts WHERE id = ?', [$id]), photosOf($w, $id)[0]['alt']], 'nothing written');
});

test('a title may hold emoji with a joiner but no text direction tricks', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    foreach (["Team \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", "Birdie \u{1F3CC}\u{FE0F}\u{200D}\u{2642}\u{FE0F}", "Sieg \u{1F3C6}\u{1F1E9}\u{1F1EA}"] as $title) {
        same(302, savePost($w, $b, 'speichern', ['title' => $title])->status, $title);
    }
    foreach (["abc\u{202E}def", "ab\u{200B}cd", "ab\u{0007}cd", "ab\ncd"] as $title) {
        same(422, savePost($w, $b, 'speichern', ['title' => $title])->status, bin2hex($title));
    }
});

test('sending the form of a new post twice creates one post', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    preg_match('/name="form_token" value="([a-f0-9]{32})"/', $b->get('post-edit')->body, $m);
    yes(isset($m[1]), 'the form carries a token');
    $first = savePost($w, $b, 'speichern', ['form_token' => $m[1]]);
    $second = savePost($w, $b, 'speichern', ['form_token' => $m[1], 'title' => 'Zweiter Versuch']);
    same(302, $first->status);
    same(302, $second->status);
    same(1, (int) $w->value('SELECT COUNT(*) FROM posts WHERE title LIKE ?', ['%Kronberg%']), 'one post');
    same(0, (int) $w->value('SELECT COUNT(*) FROM posts WHERE title = ?', ['Zweiter Versuch']), 'the second one adds nothing');
    same(location($first), location($second), 'both open the same post');
    // a form opened later is a new post
    preg_match('/name="form_token" value="([a-f0-9]{32})"/', $b->get('post-edit')->body, $n);
    yes($n[1] !== $m[1], 'a fresh token for a fresh form');
    savePost($w, $b, 'speichern', ['form_token' => $n[1], 'title' => 'Ein anderer Beitrag']);
    same(1, (int) $w->value('SELECT COUNT(*) FROM posts WHERE title = ?', ['Ein anderer Beitrag']));
});

test('the token of somebody else does not open their post', function () {
    $w = new World();
    $a = $w->browser()->loginAs(EDITOR);
    preg_match('/name="form_token" value="([a-f0-9]{32})"/', $a->get('post-edit')->body, $m);
    savePost($w, $a, 'speichern', ['form_token' => $m[1]]);
    $other = $w->browser()->loginAs(MEMBER);
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $other = $w->browser()->loginAs(MEMBER);
    same(302, savePost($w, $other, 'speichern', ['form_token' => $m[1], 'tournament_id' => (string) $t, 'title' => 'Eigener Text'])->status);
    same(1, (int) $w->value('SELECT COUNT(*) FROM posts WHERE title = ?', ['Eigener Text']), 'own post is created');
});

test('a repeated form does not touch the post it already made', function () {
    $w = new World();
    $author = $w->browser()->loginAs(MEMBER);
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $author = $w->browser()->loginAs(MEMBER);
    preg_match('/name="form_token" value="([a-f0-9]{32})"/', $author->get('post-edit')->body, $m);
    same(302, savePost($w, $author, 'einreichen', ['form_token' => $m[1], 'tournament_id' => (string) $t])->status);
    $id = (int) $w->value('SELECT MAX(id) FROM posts');
    same('wartet', postStatus($w, $id));
    same(302, review($w, $w->browser()->loginAs(EDITOR), $id, 'ablehnen', 'Bitte kürzen')->status);
    same('abgelehnt', postStatus($w, $id));
    $version = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
    // back button, send again
    $again = savePost($w, $author, 'einreichen', ['form_token' => $m[1], 'tournament_id' => (string) $t]);
    same(302, $again->status);
    same("?r=post-edit&id=$id&ok=1", location($again));
    same(['abgelehnt', 'Bitte kürzen', $version], [postStatus($w, $id), $w->value('SELECT reject_reason FROM posts WHERE id = ?', [$id]), (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id])]);
});

test('a title or description of invisible characters is refused', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    foreach (["\u{200D}", "\u{200D}\u{200D}", " \u{200D} "] as $title) same(422, savePost($w, $b, 'speichern', ['title' => $title])->status, bin2hex($title));
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    same(422, savePost($w, $b, 'speichern', described($w, $id, "\u{200D}"), $id)->status);
});

test('a token with a trailing line break is not stored', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $token = str_repeat('a', 32);
    savePost($w, $b, 'speichern', ['form_token' => $token . "\n"]);
    same(null, $w->value('SELECT form_token FROM posts WHERE id = (SELECT MAX(id) FROM posts)'));
});

test('a repeated form of a post that is already handed in leads to the list, not to an error', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $author = $w->browser()->loginAs(MEMBER);
    preg_match('/name="form_token" value="([a-f0-9]{32})"/', $author->get('post-edit')->body, $m);
    $first = savePost($w, $author, 'einreichen', ['form_token' => $m[1], 'tournament_id' => (string) $t]);
    $second = savePost($w, $author, 'einreichen', ['form_token' => $m[1], 'tournament_id' => (string) $t]);
    same('?r=posts&ok=eingereicht', location($first));
    same(302, $second->status);
    same('?r=posts', location($second));
});

test('the text fields of a post use the spell check of the browser in German, the link does not', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    $html = $b->get('post-edit', ['id' => $id])->body;
    foreach (['title', 'body'] as $field) {
        yes(preg_match('/<(?:input|textarea)\b[^>]*\bid="' . $field . '"[^>]*>/', $html, $m) === 1, $field);
        contains('spellcheck="true"', $m[0], $field);
        contains('lang="de"', $m[0], $field);
    }
    yes(preg_match('/<input\b[^>]*\bid="alt-\d+"[^>]*>/', $html, $m) === 1, 'description');
    contains('spellcheck="true"', $m[0], 'description');
    yes(preg_match('/<input\b[^>]*\bid="video_url"[^>]*>/', $html, $m) === 1, 'link');
    contains('spellcheck="false"', $m[0], 'link');
});

function deletePost(World $w, Browser $b, int $id, ?string $version = null) {
    $b->refreshCsrf();
    return $b->post('post-delete', ['version' => $version ?? (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id])], ['id' => $id]);
}

test('an author deletes an own draft after a confirmation page, photos go with it', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    addPhoto($w, $b, $id);
    $confirm = $b->get('post-delete', ['id' => $id]);
    same(200, $confirm->status);
    contains('Ausflug nach Kronberg', $confirm->body);
    contains('1 Foto', $confirm->body);
    same($id, (int) $w->value('SELECT id FROM posts WHERE id = ?', [$id]), 'the confirmation page deletes nothing');
    $res = deletePost($w, $b, $id);
    same('?r=posts&ok=geloescht', location($res));
    same(null, $w->value('SELECT id FROM posts WHERE id = ?', [$id]));
    same(0, (int) $w->value('SELECT COUNT(*) FROM media'));
    same([], mediaFiles($w), 'no file left');
    same(1, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE action = 'post_delete'"));
    contains('gelöscht', $b->get('posts', ['ok' => 'geloescht'])->body);
});

test('only what is not public yet can be deleted', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    foreach (['wartet', 'veroeffentlicht'] as $status) {
        $id = newPost($w, $b);
        $w->app->db->exec('UPDATE posts SET status = ? WHERE id = ?', [$status, $id]);
        same(409, $b->get('post-delete', ['id' => $id])->status, "$status page");
        same(409, deletePost($w, $b, $id)->status, "$status delete");
        same($id, (int) $w->value('SELECT id FROM posts WHERE id = ?', [$id]), "$status stays");
    }
    $rejected = newPost($w, $b);
    $w->app->db->exec("UPDATE posts SET status = 'abgelehnt' WHERE id = ?", [$rejected]);
    same(302, deletePost($w, $b, $rejected)->status);
    same(null, $w->value('SELECT id FROM posts WHERE id = ?', [$rejected]));
});

test('who may delete: the author a draft, an editor others, but a once published post only the editors', function () {
    $w = new World();
    $t = organizedTournament($w);
    $w->now = berlin('2027-04-11 12:00:00');
    $author = $w->browser()->loginAs(MEMBER);
    $editor = $w->browser()->loginAs(EDITOR);
    organizedTournament($w, MEMBER2);
    $other = $w->browser()->loginAs(MEMBER2);
    $id = newPost($w, $author, 'speichern', ['tournament_id' => (string) $t]);
    same(404, deletePost($w, $other, $id)->status, 'someone else');
    same(404, $editor->get('post-delete', ['id' => $id])->status, 'a draft nobody has published stays unseen by editors');
    same($id, (int) $w->value('SELECT id FROM posts WHERE id = ?', [$id]));
    // taken offline once: the author may no longer delete
    $w->app->db->exec("UPDATE posts SET published_at = 5 WHERE id = ?", [$id]);
    same(409, deletePost($w, $author, $id)->status, 'published once');
    $w->app->db->exec("UPDATE posts SET status = 'abgelehnt' WHERE id = ?", [$id]);
    $b = $w->browser()->loginAs(EDITOR);
    same(302, deletePost($w, $b, $id)->status, 'editor deletes a rejected post of another');
    same(null, $w->value('SELECT id FROM posts WHERE id = ?', [$id]));
});

test('a post changed meanwhile is not deleted', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    $seen = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
    savePost($w, $b, 'speichern', ['title' => 'Inzwischen geändert'], $id);
    same(409, deletePost($w, $b, $id, $seen)->status);
    same($id, (int) $w->value('SELECT id FROM posts WHERE id = ?', [$id]));
});

test('a photo that another post still uses survives the deletion of one post', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $one = newPost($w, $b);
    addPhoto($w, $b, $one);
    $two = newPost($w, $b);
    [$m] = photosOf($w, $one);
    $w->app->db->exec('INSERT INTO post_media (post_id, media_id, position) VALUES (?, ?, 1)', [$two, $m['id']]);
    same(302, deletePost($w, $b, $one)->status);
    same(1, (int) $w->value('SELECT COUNT(*) FROM media'));
    same(1, count(photosOf($w, $two)));
    same(2, count(mediaFiles($w)));
});

test('the delete link shows only where deleting is possible', function () {
    $w = new World();
    $b = $w->browser()->loginAs(EDITOR);
    $id = newPost($w, $b);
    contains("r=post-delete&amp;id=$id", $b->get('post-edit', ['id' => $id])->body);
    $w->app->db->exec("UPDATE posts SET status = 'veroeffentlicht' WHERE id = ?", [$id]);
    lacks('r=post-delete', $b->get('post-edit', ['id' => $id])->body);
    contains('Nichts ist gelöscht', (function () use ($w, $b) {
        $id = newPost($w, $b);
        $seen = (string) $w->value('SELECT version FROM posts WHERE id = ?', [$id]);
        savePost($w, $b, 'speichern', ['title' => 'Neu'], $id);
        return deletePost($w, $b, $id, $seen)->body;
    })());
});
