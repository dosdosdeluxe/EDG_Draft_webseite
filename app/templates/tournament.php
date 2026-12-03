<?php namespace Edg; defined('EDG_APP') || exit;
$id = (int) $t['id'];
$cancelled = $t['status'] === 'abgesagt';
$played = $today > ($t['end_date'] ?? $t['play_date']);
$counts = array_count_values(array_column($entries, 'state'));
?>
<section class="section"><div class="wrap">
  <p><a href="?r=tournaments">Zurück zu den Turnieren</a></p>
  <h1><?= e($t['name']) ?></h1>
  <?php if ($saved): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Gespeichert.</p><?php endif ?>
  <?php if ($invited !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#9993;</span> <?= (int) $invited ?> Einladungen verschickt.</p><?php endif ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <p class="app-einleitung"><?= e(germanDate($t['play_date'])) ?><?= $t['end_date'] ? ' bis ' . e(germanDate($t['end_date'])) : '' ?> &middot; <?= e($t['venue']) ?><?= $t['format'] !== '' ? ' &middot; ' . e($t['format']) : '' ?></p>
  <p>Anmeldeschluss <?= e(germanDate($t['deadline_on'])) ?> &middot; <?= e(Tournaments::STATUS[$t['status']]) ?></p>
  <ul class="app-zahlen">
    <li><strong><?= (int) ($counts['platz'] ?? 0) ?> von <?= (int) $t['capacity'] ?></strong> Plätzen vergeben</li>
    <li><strong><?= (int) ($counts['warteliste'] ?? 0) ?></strong> auf der Warteliste</li>
  </ul>
  <?php if (!$cancelled): ?>
    <p class="app-knoepfe"><a class="btn btn--ghost" href="?r=tournament-edit&amp;id=<?= $id ?>">Bearbeiten</a></p>
  <?php endif ?>

  <?php if ($t['status'] === 'offen'): ?>
  <h2 class="app-zwischen">Einladung und Erinnerung</h2>
  <p>Die Einladung geht an alle aktiven Mitglieder, die Rundmails zugestimmt haben und noch nicht angemeldet oder eingeladen sind. Anmelden kann sich jedes aktive Mitglied, auch ohne Einladung.</p>
  <p><span aria-hidden="true">&#9719;</span> <?= e($reminder) ?></p>
  <div class="app-knoepfe">
    <form method="post" action="?r=tournament-invite&amp;id=<?= $id ?>"><?= $csrfField ?><button class="btn btn--primary" type="submit">Einladungen verschicken</button></form>
    <?php if ($t['remind'] && $t['reminded_at'] === null): ?>
    <form method="post" action="?r=tournament-remind&amp;id=<?= $id ?>"><?= $csrfField ?><button class="btn btn--ghost" type="submit">Erinnerung jetzt senden</button></form>
    <?php endif ?>
  </div>
  <?php endif ?>

  <h2 class="app-zwischen">Anmeldungen</h2>
  <?php if (!$entries): ?><p>Noch keine Anmeldungen.</p><?php else: ?>
  <div class="table-scroll" role="region" tabindex="0" aria-label="Anmeldungen, seitlich scrollbar">
    <table class="app-tabelle">
      <thead><tr><th scope="col">Name</th><th scope="col">Stand</th><th scope="col">Angemeldet am</th><th scope="col">Abmelden</th></tr></thead>
      <tbody>
      <?php foreach ($entries as $en): ?>
        <tr data-entry="<?= (int) $en['member_id'] ?>"><td><?= e($en['last_name']) ?>, <?= e($en['first_name']) ?></td>
          <td><?= e(Entries::STATE[$en['state']]) ?><?= $en['state'] === 'warteliste' ? ' (Nummer ' . (int) $en['seq'] . ')' : '' ?></td>
          <td><?= $en['registered_at'] ? e(localDate((int) $en['registered_at'], 'd.m.Y, H:i')) . ' Uhr' : '–' ?></td>
          <td><?php if (!$cancelled && !$played && in_array($en['state'], ['platz', 'warteliste'], true)): ?>
            <form method="post" action="?r=tournament-entry-remove&amp;id=<?= $id ?>"><?= $csrfField ?><input type="hidden" name="member" value="<?= (int) $en['member_id'] ?>">
              <button class="btn btn--ghost" type="submit">Entfernen<span class="sr-only">: <?= e($en['last_name']) ?></span></button></form>
          <?php else: ?>–<?php endif ?></td></tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <form method="post" action="?r=tournament-flights&amp;id=<?= $id ?>" class="app-knoepfe">
    <?= $csrfField ?><button class="btn btn--primary" type="submit">Flights einteilen</button>
    <span class="hilfe">Öffnet das Starterlisten-Tool mit allen, die einen Platz haben. Die Einteilung wird nur in diesem Browser gespeichert.</span>
  </form>
  <form method="post" action="?r=tournament-csv&amp;id=<?= $id ?>" class="app-knoepfe">
    <?= $csrfField ?><button class="btn btn--ghost" type="submit">Starterliste als CSV herunterladen</button>
    <span class="hilfe">Alle mit Platz, nach Vorgabe sortiert, zum Import ins Starterlisten-Tool.</span>
  </form>
  <?php endif ?>

  <h2 class="app-zwischen">Veranstalter</h2>
  <p class="hilfe">Veranstalter dürfen ab Schritt 6 Beiträge schreiben, vom 7. Tag vor bis zum 7. Tag nach dem Turnier.</p>
  <?php if ($organizers): ?>
  <ul class="app-einwilligungen">
    <?php foreach ($organizers as $o): ?>
      <li><span><?= e($o['last_name']) ?>, <?= e($o['first_name']) ?></span>
        <form method="post" action="?r=tournament-organizers&amp;id=<?= $id ?>"><?= $csrfField ?>
          <input type="hidden" name="member" value="<?= (int) $o['id'] ?>"><input type="hidden" name="action" value="remove">
          <button class="btn btn--ghost" type="submit">Entfernen<span class="sr-only">: <?= e($o['last_name']) ?></span></button></form></li>
    <?php endforeach ?>
  </ul>
  <?php else: ?><p>Noch kein Veranstalter eingetragen.</p><?php endif ?>
  <?php if (!$cancelled): ?>
  <form class="app-filter" method="post" action="?r=tournament-organizers&amp;id=<?= $id ?>">
    <?= $csrfField ?><input type="hidden" name="action" value="add">
    <div class="feld"><label for="organizer">Veranstalter hinzufügen</label><select id="organizer" name="member">
      <?php foreach ($candidates as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['last_name']) ?>, <?= e($m['first_name']) ?></option><?php endforeach ?>
    </select></div>
    <button class="btn btn--ghost" type="submit">Hinzufügen</button>
  </form>

  <?php if (!$played): ?>
  <h2 class="app-zwischen">Turnier absagen</h2>
  <form method="post" action="?r=tournament-cancel&amp;id=<?= $id ?>" class="app-knoepfe">
    <?= $csrfField ?>
    <p>Alle mit Platz oder auf der Warteliste bekommen eine Nachricht. Das lässt sich nicht rückgängig machen.</p>
    <button class="btn btn--ghost" type="submit">Turnier absagen</button>
  </form>
  <?php endif ?>
  <?php endif ?>
</div></section>
