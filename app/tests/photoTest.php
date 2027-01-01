<?php
/** Left half red, right half blue, with an EXIF orientation and a comment that must not survive. */
function jpegWithExif(int $width, int $height, int $orientation, string $comment = 'GEHEIM-GPS-50.1'): string {
    $img = imagecreatetruecolor($width, $height);
    imagefilledrectangle($img, 0, 0, intdiv($width, 2) - 1, $height - 1, imagecolorallocate($img, 255, 0, 0));
    imagefilledrectangle($img, intdiv($width, 2), 0, $width - 1, $height - 1, imagecolorallocate($img, 0, 0, 255));
    ob_start(); imagejpeg($img, null, 95); $jpeg = ob_get_clean();
    $tiff = 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $orientation, 0) . pack('V', 0);
    $app1 = "Exif\0\0" . $tiff;
    $segments = "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . "\xFF\xFE" . pack('n', strlen($comment) + 2) . $comment;
    return substr($jpeg, 0, 2) . $segments . substr($jpeg, 2);
}
function uploadPhoto(Browser $b, string $bytes) {
    $b->refreshCsrf();
    return $b->upload('profile-photo', 'foto', $bytes);
}
function storedPhoto(World $w, string $email): ?string {
    return $w->value('SELECT image FROM member_avatars WHERE member_id = ?', [$w->member($email)['id']]);
}
function rgbAt($img, int $x, int $y): array {
    $c = imagecolorat($img, $x, $y);
    return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
}

test('a photo is turned upright, cut to a square and stored as a small JPEG without metadata', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    same('?r=profile&ok=avatar#avatar', location(uploadPhoto($b, jpegWithExif(40, 20, 6))));
    $blob = storedPhoto($w, MEMBER);
    $info = getimagesizefromstring($blob);
    same([256, 256, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
    same(false, strpos($blob, 'Exif'), 'no EXIF');
    same(false, strpos($blob, 'GEHEIM'), 'no comment');
    $img = imagecreatefromstring($blob);
    [$r1, , $b1] = rgbAt($img, 40, 40);
    [$r2, , $b2] = rgbAt($img, 40, 216);
    yes($r1 > 200 && $b1 < 60, 'top is red after turning');
    yes($b2 > 200 && $r2 < 60, 'bottom is blue after turning');
});

test('transparent parts of a PNG become white', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $png = imagecreatetruecolor(20, 20);
    imagealphablending($png, false);
    imagesavealpha($png, true);
    imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
    ob_start(); imagepng($png); $bytes = ob_get_clean();
    same(302, uploadPhoto($b, $bytes)->status);
    [$r, $g, $bl] = rgbAt(imagecreatefromstring(storedPhoto($w, MEMBER)), 128, 128);
    yes($r > 240 && $g > 240 && $bl > 240, "white, got $r $g $bl");
});

test('other files and oversized photos are refused and nothing is stored', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $gif = imagecreatetruecolor(10, 10);
    ob_start(); imagegif($gif); $gifBytes = ob_get_clean();
    foreach (['Hallo Welt', $gifBytes, '<svg xmlns="http://www.w3.org/2000/svg"/>'] as $bad) {
        $res = uploadPhoto($b, $bad);
        same(422, $res->status);
        contains('Bitte ein Foto im Format JPG oder PNG wählen.', $res->body);
    }
    $huge = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 6000, 5000) . "\x08\x02\x00\x00\x00" . pack('N', 0);
    foreach ([$huge, jpegWithExif(20, 20, 1) . str_repeat("\0", 5 * 1024 * 1024)] as $big) {
        $res = uploadPhoto($b, $big);
        same(422, $res->status);
        contains('Das Foto ist zu groß (höchstens 5 MB und 25 Megapixel).', $res->body);
    }
    same(0, (int) $w->value('SELECT COUNT(*) FROM member_avatars'));
});

test('the photo is delivered only to its owner', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    uploadPhoto($b, jpegWithExif(30, 30, 1));
    $res = $b->get('avatar');
    same(200, $res->status);
    same('image/jpeg', $res->headers['Content-Type']);
    same(storedPhoto($w, MEMBER), $res->body);
    same(404, $w->browser()->loginAs(MEMBER2)->get('avatar', ['id' => $w->member(MEMBER)['id']])->status);
    same(302, $w->browser()->get('avatar')->status);
    contains('<img class="app-avatar" src="?r=avatar&amp;v=', $b->get('profile')->body);
});

test('picking a motif replaces the photo, and the export carries the photo as picture', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    uploadPhoto($b, jpegWithExif(30, 30, 1));
    $b->refreshCsrf();
    contains('<img src="data:image/jpeg;base64,', $b->post('profile-export')->body);
    pickMotif($b, 'golfball');
    same(null, storedPhoto($w, MEMBER));
});

test('without GD or EXIF there is no upload', function () {
    $w = new World();
    $w->app->photoSupport = false;
    $b = $w->browser()->loginAs(MEMBER);
    lacks('name="foto"', $b->get('profile')->body);
    same(404, uploadPhoto($b, jpegWithExif(30, 30, 1))->status);
});

/** From the review: the PHP header reader sees 16 x 16, the JPEG decoder the large size. */
function lyingJpeg(int $width, int $height): string {
    $img = imagecreatetruecolor(16, 16);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
    ob_start(); imagejpeg($img, null, 90); $j = ob_get_clean();
    $sof = null; $rest = ''; $i = 2;
    while ($i < strlen($j)) {
        $m = ord($j[$i + 1]);
        if ($m === 0xDA) { $rest .= substr($j, $i); break; }
        $len = unpack('n', substr($j, $i + 2, 2))[1];
        $s = substr($j, $i, $len + 2);
        if ($m === 0xC0) $sof = $s; elseif ($m !== 0xE0) $rest .= $s;
        $i += $len + 2;
    }
    $big = substr($sof, 0, 5) . pack('nn', $height, $width) . substr($sof, 9);
    $decoy = substr($sof, 0, 5) . pack('nn', 16, 16) . substr($sof, 9);
    return "\xFF\xD8\xFF\xD0" . pack('n', strlen($big) + 6) . $big . "\xFF\xFE" . pack('n', strlen($decoy) + 2) . $decoy . $rest;
}

test('review: a JPEG whose header lies about its size is refused before decoding', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    $res = uploadPhoto($b, lyingJpeg(600, 400));
    same(422, $res->status);
    contains('Bitte ein Foto im Format JPG oder PNG wählen.', $res->body);
    same(0, (int) $w->value('SELECT COUNT(*) FROM member_avatars'));
});

test('review: uploads refused by the server limits say too big', function () {
    $w = new World();
    $b = $w->browser()->loginAs(BOARD);
    $b->refreshCsrf();
    $res = $b->uploadFailed('profile-photo', 'foto', UPLOAD_ERR_INI_SIZE);
    same(422, $res->status);
    contains('Das Foto ist zu groß (höchstens 5 MB und 25 Megapixel).', $res->body);
    $b->get('members-import');
    $res = $b->uploadFailed('members-import', 'datei', UPLOAD_ERR_FORM_SIZE);
    same(422, $res->status);
    contains('Die Datei ist zu groß (höchstens 1 MB und 2000 Zeilen).', $res->body);
    $server = ['REMOTE_USER' => 'dev', 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_ORIGIN' => 'http://127.0.0.1:8081', 'CONTENT_LENGTH' => '99999999999'];
    $res = (new Edg\Router($w->app))->handle(new Edg\Request('POST', 'profile-photo', [], [], $b->cookies, $server));
    same(413, $res->status);
    contains('Die Datei ist zu groß für den Server.', $res->body);
});

test('review: the export made by an admin does not contain the photo of the member', function () {
    $w = new World();
    uploadPhoto($w->browser()->loginAs(MEMBER), jpegWithExif(30, 30, 1));
    $admin = $w->browser()->loginAs(ADMIN);
    $admin->get('member', ['id' => $w->member(MEMBER)['id']]);
    $html = $admin->post('member-export', [], ['id' => $w->member(MEMBER)['id']])->body;
    lacks('data:image/jpeg', $html);
    contains('Ein eigenes Foto ist gespeichert. Es steht nur im Export, den das Mitglied selbst herunterlädt.', $html);
});

test('review: the photo is not kept in the browser cache and uploads are limited', function () {
    $w = new World();
    $b = $w->browser()->loginAs(MEMBER);
    uploadPhoto($b, jpegWithExif(30, 30, 1));
    contains('no-store', $b->get('avatar')->headers['Cache-Control']);
    for ($i = 0; $i < 9; $i++) uploadPhoto($b, jpegWithExif(30, 30, 1));
    $res = uploadPhoto($b, jpegWithExif(30, 30, 1));
    same(429, $res->status);
    contains('Zu viele Fotos in kurzer Zeit. Bitte versuchen Sie es in einer Stunde noch einmal.', $res->body);
});
