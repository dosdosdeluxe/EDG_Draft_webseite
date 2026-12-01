<?php namespace Edg; defined('EDG_APP') || exit;
// plain text: blank lines separate paragraphs, single line breaks stay
foreach (preg_split('/\n{2,}/', $post['body']) as $paragraph): ?>
  <p><?= nl2br(e($paragraph), false) ?></p>
<?php endforeach ?>
<?php if ($post['video_url'] !== null): ?>
  <p><a href="<?= e($post['video_url']) ?>" rel="noopener noreferrer">Video ansehen (<?= e((string) parse_url($post['video_url'], PHP_URL_HOST)) ?>)</a></p>
<?php endif ?>
