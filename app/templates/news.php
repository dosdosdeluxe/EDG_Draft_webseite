<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Aktuelles</h1>
  <?php if (!$posts): ?><p>Noch keine Beiträge.</p><?php endif ?>
  <?php foreach ($posts as $post): $photo = $post['photo']; ?>
    <article class="app-karte app-beitrag">
      <h2><a href="?r=news-post&amp;id=<?= (int) $post['id'] ?>"><?= e($post['title']) ?></a></h2>
      <p class="hilfe"><?= e(localDate((int) $post['published_at'])) ?> &middot; <?= e(Posts::authorName($post)) ?></p>
      <?php if ($photo): ?>
        <img src="?r=media&amp;id=<?= (int) $photo['id'] ?>&amp;klein=1" alt="<?= e($photo['alt']) ?>" loading="lazy"<?= Media::sizeAttributes($photo, true) ?>>
      <?php endif ?>
      <p><?= e(Posts::teaser($post['body'])) ?></p>
    </article>
  <?php endforeach ?>
  <?php if ($pages > 1): ?>
    <nav class="app-knoepfe" aria-label="Seiten">
      <?php if ($page > 1): ?><a class="btn btn--ghost" href="?r=news&amp;seite=<?= $page - 1 ?>">Neuere Beiträge</a><?php endif ?>
      <span>Seite <?= (int) $page ?> von <?= (int) $pages ?></span>
      <?php if ($page < $pages): ?><a class="btn btn--ghost" href="?r=news&amp;seite=<?= $page + 1 ?>">Ältere Beiträge</a><?php endif ?>
    </nav>
  <?php endif ?>
</div></section>
