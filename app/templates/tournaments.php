<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap">
  <p><a href="?r=admin">Zurück zur Verwaltung</a></p>
  <h1>Turniere</h1>
  <p class="app-knoepfe"><a class="btn btn--primary" href="?r=tournament-edit">Neues Turnier anlegen</a></p>
  <?php if (!$tournaments): ?><p>Noch kein Turnier angelegt.</p><?php else: ?>
  <div class="table-scroll" role="region" tabindex="0" aria-label="Turniere, seitlich scrollbar">
    <table class="app-tabelle">
      <thead><tr><th scope="col">Spieltag</th><th scope="col">Turnier</th><th scope="col">Platz</th><th scope="col">Plätze</th><th scope="col">Anmeldeschluss</th><th scope="col">Stand</th></tr></thead>
      <tbody>
      <?php foreach ($tournaments as $t): ?>
        <tr>
          <td><?= e(germanDate($t['play_date'])) ?></td>
          <td><a href="?r=tournament&amp;id=<?= (int) $t['id'] ?>"><?= e($t['name']) ?></a></td>
          <td><?= e($t['venue']) ?></td>
          <td><?= (int) $t['capacity'] ?></td>
          <td><?= e(germanDate($t['deadline_on'])) ?></td>
          <td><?= e($t['play_date'] < $today && $t['status'] !== 'abgesagt' ? 'Gespielt' : Tournaments::STATUS[$t['status']]) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php endif ?>
</div></section>
