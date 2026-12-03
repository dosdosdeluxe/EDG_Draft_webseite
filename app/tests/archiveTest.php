<?php
// The archive of the members area: "Hall of Fame" and "Ehrenträger".

function archiveForm(array $over = []): array {
    return array_replace(['chapter' => 'hall_of_fame', 'year' => '2018', 'event' => 'Clubmeisterschaft', 'title' => 'Clubmeister',
        'name' => 'Erika Muster', 'link' => '', 'alt' => '', 'version' => '0'], $over);
}
/** Opens the form first like a person, so that the token for double clicks is the real one. */
function saveEntry(Browser $b, array $over = [], ?int $id = null, ?string $photo = null): Edg\Response {
    $page = $b->get('archive-edit', $id ? ['id' => $id] : [])->body;
    preg_match('/name="form_token" value="([^"]*)"/', $page, $m);
    $fields = archiveForm($over) + ['form_token' => $m[1] ?? ''];
    $query = $id ? ['id' => $id] : [];
    return $photo === null ? $b->post('archive-save', $fields, $query) : $b->upload('archive-save', 'foto', $photo, $fields, $query);
}
function lastEntry(World $w): array { return $w->row('SELECT * FROM archive_entries ORDER BY id DESC LIMIT 1') ?? throw new Failure('no entry'); }

test('the editor adds entries to both chapters, members see them newest first', function () {
    $w = new World();
    $member = $w->browser()->loginAs(MEMBER);
    $empty = $member->get('archive')->body;
    same(200, $member->get('archive')->status);
    same(2, substr_count($empty, 'Noch keine Einträge'));
    lacks('r=archive-edit', $empty);
    contains('href="?r=archive"', $empty, 'menu');

    $editor = $w->browser()->loginAs(EDITOR);
    same('?r=archive&ok=1', location(saveEntry($editor, ['year' => '2017', 'name' => 'Alt Sieger'])));
    same('?r=archive&ok=1', location(saveEntry($editor, ['year' => '2019', 'name' => 'Neu Sieger'])));
    same('?r=archive&ok=1', location(saveEntry($editor, ['chapter' => 'ehrentraeger', 'year' => '2015', 'event' => 'wird verworfen', 'title' => 'Ehrenmitglied', 'name' => 'Otto Ehre'])));
    same('', lastEntry($w)['event'], 'honours have no event');

    $page = $member->get('archive')->body;
    lacks('Noch keine Einträge', $page);
    yes(strpos($page, 'Neu Sieger') < strpos($page, 'Alt Sieger'), 'newest year first');
    yes(strpos($page, 'id="hall-of-fame"') < strpos($page, 'Alt Sieger') && strpos($page, 'Alt Sieger') < strpos($page, 'id="ehrentraeger"'), 'hall of fame before honours');
    yes(strpos($page, 'id="ehrentraeger"') < strpos($page, 'Otto Ehre'), 'honour in its chapter');
    contains('Clubmeisterschaft', $page);
    contains('Ehrenmitglied', $page);
    lacks('r=archive-edit', $page);
    contains('r=archive-edit', $editor->get('archive')->body);
});

test('an entry with wrong input is not stored and keeps what was typed', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    foreach ([['year' => ''], ['year' => '1899'], ['year' => '2999'], ['event' => ''], ['title' => ''], ['name' => ''], ['name' => str_repeat('x', 101)],
              ['link' => 'http://example.org/fotos'], ['link' => 'javascript:alert(1)'], ['chapter' => 'anderes']] as $wrong) {
        $res = saveEntry($editor, $wrong + ['title' => 'Behalten']);
        same(422, $res->status, key($wrong) . '=' . current($wrong));
        if (key($wrong) !== 'title') contains('value="Behalten"', $res->body);
    }
    same(0, (int) $w->value('SELECT COUNT(*) FROM archive_entries'));
});

test('names are shown as text and the drive link opens as a link, never embedded', function () {
    $w = new World();
    saveEntry($w->browser()->loginAs(EDITOR), ['name' => '<script>alert(1)</script>', 'link' => 'https://example.org/fotos?a=1&b=2']);
    $page = $w->browser()->loginAs(MEMBER)->get('archive')->body;
    lacks('<script>alert', $page);
    contains('&lt;script&gt;', $page);
    contains('href="https://example.org/fotos?a=1&amp;b=2" rel="noopener noreferrer"', $page);
    contains('externer Link', $page);
    lacks('<iframe', $page);
});

test('sending the form twice stores one entry', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    preg_match('/name="form_token" value="([^"]+)"/', $editor->get('archive-edit')->body, $m);
    $fields = archiveForm() + ['form_token' => $m[1]];
    same('?r=archive&ok=1', location($editor->post('archive-save', $fields)));
    same('?r=archive&ok=1', location($editor->post('archive-save', $fields)));
    same(1, (int) $w->value('SELECT COUNT(*) FROM archive_entries'));
});

test('a change by somebody else in between is not overwritten', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    saveEntry($editor);
    $id = (int) lastEntry($w)['id'];
    same('?r=archive&ok=1', location(saveEntry($editor, ['name' => 'Erste Änderung', 'version' => '1'], $id)));
    $res = saveEntry($editor, ['name' => 'Alter Stand', 'version' => '1'], $id);
    same(409, $res->status);
    contains('value="Alter Stand"', $res->body);
    contains('name="version" value="2"', $res->body);
    same('Erste Änderung', lastEntry($w)['name']);
});

test('a photo is shown to members only with description and consent, never to visitors', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    same('?r=archive&ok=1', location(saveEntry($editor, [], null, jpegWithExif(40, 30, 1))));
    $media = (int) lastEntry($w)['media_id'];
    yes($media > 0, 'photo stored');
    $member = $w->browser()->loginAs(MEMBER);
    lacks("r=media&amp;id=$media", $member->get('archive')->body);
    same(404, $member->get('media', ['id' => $media])->status);
    contains('Foto noch nicht sichtbar', $editor->get('archive')->body);

    $id = (int) lastEntry($w)['id'];
    saveEntry($editor, ['alt' => 'Siegerehrung am Grün', 'einverstanden' => '1', 'version' => '1'], $id);
    $page = $member->get('archive')->body;
    contains("r=media&amp;id=$media", $page);
    contains('alt="Siegerehrung am Grün"', $page);
    same(200, $member->get('media', ['id' => $media])->status);
    same(404, $w->browser()->get('media', ['id' => $media])->status, 'visitor');
    same('?r=login', location($w->browser()->get('archive')));
});

test('a photo of the archive is counted in the library, cannot be deleted there and goes with its entry', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    saveEntry($editor, ['alt' => 'Pokal', 'einverstanden' => '1'], null, jpegWithExif(40, 30, 1));
    $entry = lastEntry($w);
    $media = $w->row('SELECT * FROM media WHERE id = ?', [$entry['media_id']]);
    $library = $editor->get('media-library')->body;
    contains('Im Archiv verwendet', $library);
    lacks('r=media-delete&amp;id=' . $media['id'], $library);
    same(false, $w->app->media->delete((int) $media['id']));

    // replacing removes the old file, removing the entry removes the last one
    $old = $w->app->media->path($media, false);
    saveEntry($editor, ['alt' => 'Neu', 'einverstanden' => '1', 'version' => '1'], (int) $entry['id'], jpegWithExif(30, 30, 1));
    yes(!is_file($old), 'old file gone');
    same(1, (int) $w->value('SELECT COUNT(*) FROM media'));
    $new = $w->row('SELECT * FROM media');
    $path = $w->app->media->path($new, false);
    yes(is_file($path), 'new file there');
    contains('Eintrag löschen', $editor->get('archive-delete', ['id' => $entry['id']])->body);
    same('?r=archive&ok=geloescht', location($editor->post('archive-delete', ['version' => '2'], ['id' => $entry['id']])));
    same([0, 0], [(int) $w->value('SELECT COUNT(*) FROM archive_entries'), (int) $w->value('SELECT COUNT(*) FROM media')]);
    yes(!is_file($path), 'file gone');
});

test('the photo can be taken off an entry, a wrong file stores nothing', function () {
    $w = new World();
    $editor = $w->browser()->loginAs(EDITOR);
    $res = saveEntry($editor, [], null, 'kein Bild');
    same(422, $res->status);
    contains('JPG oder PNG', $res->body);
    same([0, 0], [(int) $w->value('SELECT COUNT(*) FROM archive_entries'), (int) $w->value('SELECT COUNT(*) FROM media')]);

    saveEntry($editor, [], null, jpegWithExif(40, 30, 1));
    $id = (int) lastEntry($w)['id'];
    saveEntry($editor, ['foto_entfernen' => '1', 'version' => '1'], $id);
    same(null, lastEntry($w)['media_id']);
    same(0, (int) $w->value('SELECT COUNT(*) FROM media'));
});

test('the editor finds the own archive entries in the data export, the audit log names no winner', function () {
    $w = new World();
    saveEntry($w->browser()->loginAs(EDITOR), ['name' => 'Exportierte Person']);
    $export = ownExport($w, EDITOR)->body;
    contains('Archiveinträge', $export);
    contains('Exportierte Person', $export);
    contains('Hall of Fame', $export);
    contains('Archiveintrag angelegt', $export);
    same(0, (int) $w->value("SELECT COUNT(*) FROM audit_log WHERE details LIKE '%Exportierte%'"));
});
