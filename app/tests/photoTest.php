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
    same('?r=profile&ok=1', location(uploadPhoto($b, jpegWithExif(40, 20, 6))));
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
