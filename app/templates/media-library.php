<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap">
  <p><a href="?r=posts">Zurück zu den Beiträgen</a></p>
  <h1>Medienbibliothek</h1>
  <?php if ($deleted): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Das Foto ist gelöscht.</p><?php endif ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gelöscht:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <p class="app-einleitung"><?= count($media) ?> <?= count($media) === 1 ? 'Foto' : 'Fotos' ?>, zusammen <?= e(number_format($used / 1048576, 1, ',', '.')) ?> MB.</p>
  <?php if (!$media): ?><p>Noch keine Fotos.</p><?php endif ?>
  <div class="cards">
    <?php foreach ($media as $m): $mid = (int) $m['id']; $uses = (int) $m['uses']; ?>
      <article class="card app-foto">
        <h2>Foto <?= $mid ?></h2>
        <img src="?r=media&amp;id=<?= $mid ?>&amp;klein=1" alt="<?= e(trim($m['alt']) !== '' ? $m['alt'] : 'Foto ' . $mid . ' ohne Beschreibung') ?>" loading="lazy"<?= Media::sizeAttributes($m, true) ?>>
        <p><?= trim($m['alt']) !== '' ? e($m['alt']) : '<span aria-hidden="true">&#9888;</span> Beschreibung fehlt' ?></p>
        <p><?= $m['consent_at'] !== null ? '<span aria-hidden="true">&#10003;</span> Einverständnis bestätigt' : '<span aria-hidden="true">&#9888;</span> Einverständnis fehlt' ?></p>
        <p class="hilfe">Hochgeladen von <?= e($m['first_name'] . ' ' . $m['last_name']) ?> am <?= e(localDate((int) $m['created_at'])) ?></p>
        <?php if ($uses > 0): ?><p>In <?= $uses ?> <?= $uses === 1 ? 'Beitrag' : 'Beiträgen' ?> verwendet</p><?php endif ?>
        <?php if ((int) $m['archive_uses'] > 0): ?><p>Im Archiv verwendet</p><?php endif ?>
        <?php if ($uses === 0 && (int) $m['archive_uses'] === 0): ?>
          <p>Nirgends verwendet</p>
          <form method="post" action="?r=media-delete&amp;id=<?= $mid ?>"><?= $csrfField ?><button class="btn btn--ghost" type="submit">Endgültig löschen<span class="sr-only">: Foto <?= $mid ?></span></button></form>
        <?php endif ?>
      </article>
    <?php endforeach ?>
  </div>
</div></section>
