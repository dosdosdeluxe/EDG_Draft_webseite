<?php namespace Edg; defined('EDG_APP') || exit;
$id = (int) $post['id'];
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=posts">Zurück zu den Beiträgen</a></p>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht ausgeführt:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <p class="app-einleitung">Vorschau. Stand: <?= e(Posts::STATUS[$post['status']]) ?>. Von <?= e($post['first_name'] . ' ' . $post['last_name']) ?><?= $tournament ? ' &middot; ' . e($tournament['name']) : '' ?></p>
  <article class="app-karte app-beitrag">
    <h1><?= e($post['title']) ?></h1>
    <?= self::partial('post-text', ['post' => $post]) ?>
    <?= self::partial('post-photos', ['photos' => $photos]) ?>
  </article>
  <?php if ($editable): ?><p class="app-knoepfe"><a class="btn btn--ghost" href="?r=post-edit&amp;id=<?= $id ?>">Bearbeiten</a></p><?php endif ?>
  <?php if ($publisher && $post['status'] === 'wartet'): ?>
    <h2 class="app-zwischen">Freigabe</h2>
    <form method="post" action="?r=post-review&amp;id=<?= $id ?>" class="app-knoepfe">
      <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $post['version'] ?>">
      <button class="btn btn--primary" type="submit" name="aktion" value="freigeben">Freigeben und veröffentlichen</button>
    </form>
    <form method="post" action="?r=post-review&amp;id=<?= $id ?>" class="app-karte">
      <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $post['version'] ?>">
      <div class="feld"><label for="grund">Begründung, falls Sie ablehnen</label><textarea id="grund" name="grund" required maxlength="500" rows="4"></textarea></div>
      <button class="btn btn--ghost" type="submit" name="aktion" value="ablehnen">Ablehnen</button>
    </form>
  <?php endif ?>
  <?php if ($publisher && $post['status'] === 'veroeffentlicht'): ?>
    <h2 class="app-zwischen">Zurückziehen</h2>
    <form method="post" action="?r=post-review&amp;id=<?= $id ?>" class="app-knoepfe">
      <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $post['version'] ?>">
      <p>Der Beitrag ist danach nicht mehr öffentlich und wieder ein Entwurf.</p>
      <button class="btn btn--ghost" type="submit" name="aktion" value="offline">Offline nehmen</button>
    </form>
  <?php endif ?>
</div></section>
