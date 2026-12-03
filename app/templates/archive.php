<?php namespace Edg; defined('EDG_APP') || exit;
$anchors = ['hall_of_fame' => 'hall-of-fame', 'ehrentraeger' => 'ehrentraeger'];
?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Archiv</h1>
  <p class="app-einleitung">Siege, Titel und Ehrungen aus der Geschichte des Vereins. Nur für Mitglieder sichtbar.</p>
  <?php if ($done !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> <?= e($done) ?></p><?php endif ?>
  <nav aria-label="Kapitel des Archivs"><p class="app-knoepfe">
    <?php foreach (Archive::CHAPTERS as $key => $label): ?><a href="#<?= $anchors[$key] ?>"><?= e($label) ?></a><?php endforeach ?>
  </p></nav>
  <?php if ($editor): ?><p class="app-knoepfe"><a class="btn btn--primary" href="?r=archive-edit">Eintrag hinzufügen</a></p><?php endif ?>

  <?php foreach (Archive::CHAPTERS as $key => $label): ?>
    <h2 class="app-zwischen" id="<?= $anchors[$key] ?>"><?= e($label) ?></h2>
    <?php if (empty($chapters[$key])): ?><p>Noch keine Einträge.</p><?php endif ?>
    <?php foreach ($chapters[$key] ?? [] as $year => $entries): ?>
      <h3><?= (int) $year ?></h3>
      <ul class="app-archiv">
        <?php foreach ($entries as $a): $id = (int) $a['id']; $complete = $a['media_id'] !== null && trim((string) $a['alt']) !== '' && $a['consent_at'] !== null; ?>
          <li>
            <p><strong><?= e($a['event'] !== '' ? $a['event'] . ': ' . $a['title'] : $a['title']) ?></strong><br><?= e($a['name']) ?></p>
            <?php if ($complete): ?>
              <a href="?r=media&amp;id=<?= (int) $a['media_id'] ?>"><img src="?r=media&amp;id=<?= (int) $a['media_id'] ?>&amp;klein=1" alt="<?= e($a['alt']) ?>" loading="lazy"<?= Media::sizeAttributes($a, true) ?>></a>
            <?php elseif ($a['media_id'] !== null && $editor): ?>
              <p class="hilfe"><span aria-hidden="true">&#9888;</span> Foto noch nicht sichtbar: Bildbeschreibung oder Einverständnis fehlt.</p>
            <?php endif ?>
            <?php if ($a['link'] !== ''): ?>
              <p><a href="<?= e($a['link']) ?>" rel="noopener noreferrer">Fotos ansehen<span class="sr-only">: <?= e($a['title'] . ', ' . $year) ?></span> (externer Link)</a></p>
            <?php endif ?>
            <?php if ($editor): ?>
              <p class="app-knoepfe"><a href="?r=archive-edit&amp;id=<?= $id ?>">Bearbeiten<span class="sr-only">: <?= e($a['title'] . ', ' . $a['name']) ?></span></a>
                <a href="?r=archive-delete&amp;id=<?= $id ?>">Löschen<span class="sr-only">: <?= e($a['title'] . ', ' . $a['name']) ?></span></a></p>
            <?php endif ?>
          </li>
        <?php endforeach ?>
      </ul>
    <?php endforeach ?>
  <?php endforeach ?>
</div></section>
