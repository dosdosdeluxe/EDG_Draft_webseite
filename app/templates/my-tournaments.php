<?php namespace Edg; defined('EDG_APP') || exit;
?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Turniere</h1>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> <?= e($errors[0]) ?></p></div>
  <?php endif ?>
  <?php if (!$tournaments): ?><p class="app-einleitung">Zurzeit ist kein Turnier offen für Anmeldungen.</p><?php endif ?>
  <?php foreach ($tournaments as $t): $free = max(0, (int) $t['capacity'] - (int) $t['placed']); ?>
    <article class="app-karte" data-tournament="<?= (int) $t['id'] ?>" id="turnier-<?= (int) $t['id'] ?>">
      <h2><?= e($t['name']) ?></h2>
      <?php if ($ok !== '' && $okTournament === (int) $t['id']): ?>
        <p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span>
        <?php if ($ok === 'abgesagt'): ?> Ihre Absage für <?= e($t['name']) ?> ist gespeichert.
        <?php elseif ($ok === 'warteliste'): ?> Ihre Anmeldung für <?= e($t['name']) ?> ist gespeichert. Sie stehen auf der Warteliste.
        <?php else: ?> Ihre Anmeldung für <?= e($t['name']) ?> am <?= e(germanDate($t['play_date'])) ?> ist gespeichert.<?php endif ?></p>
      <?php endif ?>
      <p><?= e(germanDate($t['play_date'])) ?><?= $t['end_date'] ? ' bis ' . e(germanDate($t['end_date'])) : '' ?> &middot; <?= e($t['venue']) ?><?= $t['format'] !== '' ? ' &middot; ' . e($t['format']) : '' ?></p>
      <p class="hilfe">Anmeldeschluss <?= e(germanDate($t['deadline_on'])) ?>. <?= $free > 0 ? "Noch $free von " . (int) $t['capacity'] . ' Plätzen frei.' : 'Alle Plätze vergeben, neue Anmeldungen kommen auf die Warteliste.' ?></p>
      <p>
      <?php if ($t['my_state'] === 'platz'): ?><span aria-hidden="true">&#10003;</span> Sie haben einen Platz.
      <?php elseif ($t['my_state'] === 'warteliste'): ?><span aria-hidden="true">&#9679;</span> Sie stehen auf der Warteliste (Nummer <?= (int) $t['waiting_position'] ?>).
      <?php elseif ($t['my_state'] === 'eingeladen'): ?><span aria-hidden="true">&#9993;</span> Sie sind eingeladen.
      <?php elseif ($t['my_state'] === 'abgesagt'): ?><span aria-hidden="true">&#10007;</span> Sie haben abgesagt.
      <?php else: ?><span aria-hidden="true">&#8211;</span> Nicht angemeldet.<?php endif ?>
      </p>
      <?php if (in_array($t['my_state'], ['platz', 'warteliste'], true)): ?>
        <?php if ($today < $t['play_date']): ?>
        <form method="post" action="?r=tournament-leave" class="app-knoepfe"><?= $csrfField ?><input type="hidden" name="t" value="<?= (int) $t['id'] ?>">
          <button class="btn btn--ghost" type="submit">Absagen<span class="sr-only">: <?= e($t['name']) ?></span></button></form>
        <?php endif ?>
      <?php elseif ($active && $today <= $t['deadline_on']): ?>
        <form method="post" action="?r=tournament-join" class="app-knoepfe"><?= $csrfField ?><input type="hidden" name="t" value="<?= (int) $t['id'] ?>">
          <button class="btn btn--primary" type="submit">Anmelden<span class="sr-only">: <?= e($t['name']) ?></span></button></form>
      <?php endif ?>
    </article>
  <?php endforeach ?>
</div></section>
