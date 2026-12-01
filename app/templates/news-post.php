<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=news">Zurück zu Aktuelles</a></p>
  <article class="app-beitrag">
    <h1><?= e($post['title']) ?></h1>
    <p class="hilfe"><?= e(localDate((int) $post['published_at'])) ?> &middot; <?= e(Posts::authorName($post)) ?></p>
    <?= self::partial('post-text', ['post' => $post]) ?>
    <?= self::partial('post-photos', ['photos' => $photos]) ?>
  </article>
</div></section>
