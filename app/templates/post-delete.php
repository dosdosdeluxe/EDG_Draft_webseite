<?php namespace Edg; defined('EDG_APP') || exit;
$id = (int) $post['id'];
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=post-edit&amp;id=<?= $id ?>">Zurück zum Beitrag</a></p>
  <h1>Beitrag löschen?</h1>
  <div class="meldung meldung--warnung" role="alert">
    <p><span aria-hidden="true">&#9888;</span> Der Beitrag „<?= e($post['title']) ?>“ wird endgültig gelöscht<?= $photoCount > 0 ? ', ' . (int) $photoCount . ' ' . ($photoCount === 1 ? 'Foto' : 'Fotos') . ' dazu, sofern kein anderer Beitrag sie nutzt' : '' ?>. Das lässt sich nicht rückgängig machen.</p>
  </div>
  <form class="app-karte" method="post" action="?r=post-delete&amp;id=<?= $id ?>">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $post['version'] ?>">
    <p class="app-knoepfe">
      <button class="btn btn--primary" type="submit">Ja, endgültig löschen</button>
      <a class="btn btn--ghost" href="?r=post-edit&amp;id=<?= $id ?>">Nein, behalten</a>
    </p>
  </form>
</div></section>
