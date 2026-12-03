<?php namespace Edg; defined('EDG_APP') || exit;
$id = (int) $entry['id'];
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=archive">Zurück zum Archiv</a></p>
  <h1>Eintrag löschen?</h1>
  <div class="meldung meldung--warnung" role="alert">
    <p><span aria-hidden="true">&#9888;</span> „<?= e(($entry['event'] !== '' ? $entry['event'] . ': ' : '') . $entry['title']) ?>, <?= e($entry['name']) ?> (<?= (int) $entry['year'] ?>)“ wird endgültig gelöscht<?= $entry['media_id'] !== null ? ', das Foto dazu ebenfalls' : '' ?>. Das lässt sich nicht rückgängig machen.</p>
  </div>
  <form class="app-karte" method="post" action="?r=archive-delete&amp;id=<?= $id ?>">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $entry['version'] ?>">
    <button class="btn btn--primary" type="submit">Ja, Eintrag löschen</button>
  </form>
</div></section>
