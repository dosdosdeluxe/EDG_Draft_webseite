<?php namespace Edg; defined('EDG_APP') || exit;
foreach ($photos as $photo): ?>
  <figure class="app-bild">
    <img src="?r=media&amp;id=<?= (int) $photo['id'] ?>" alt="<?= e($photo['alt']) ?>" loading="lazy"<?= Media::sizeAttributes($photo, false) ?>>
    <?php if (!Media::isComplete($photo)): ?><figcaption><span aria-hidden="true">&#9888;</span> Noch nicht öffentlich: Beschreibung oder Einverständnis fehlt.</figcaption><?php endif ?>
  </figure>
<?php endforeach ?>
