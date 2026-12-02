<?php namespace Edg; defined('EDG_APP') || exit;
$tiles = [
    ['members.manage', 'members', 'Mitglieder', 'Stammdaten, Vorgaben, Einwilligungen und Zugang.'],
    ['members.import', 'members-import', 'Mitglieder importieren', 'Die Mitgliederliste als CSV-Datei aus Excel übernehmen.'],
    ['members.manage', 'members-invite', 'Einladungen verschicken', 'An alle ohne Passwort und ohne gültige Einladung.'],
    ['tournaments.manage', 'tournaments', 'Turniere', 'Anlegen, einladen, Anmeldungen und Warteliste, Starterliste.'],
    ['tournaments.manage', 'matchplay-admin', 'Matchplay', 'Saison anlegen, Paarungen eintragen, Ergebnisse freigeben.'],
    ['members.message', 'message-new', 'Nachricht an Mitglieder', 'Rundmail an alle, die zugestimmt haben, mit Link zum Abbestellen.'],
];
?>
<section class="section"><div class="wrap">
  <h1>Verwaltung</h1>
  <?php if ($sentTo !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#9993;</span> Die Nachricht ging an <?= (int) $sentTo ?> Mitglieder.</p><?php endif ?>
  <?php if (Permissions::allows($me, 'members.manage')): ?>
  <h2 class="app-zwischen">Was wartet</h2>
  <ul class="app-zahlen">
    <li><strong><?= (int) $withoutAccess ?></strong> Mitglieder ohne Passwort und ohne Einladung</li>
    <li><strong><?= (int) $openInvites ?></strong> offene Einladungen</li>
  </ul>
  <?php endif ?>
  <h2 class="app-zwischen">Bereiche</h2>
  <div class="cards">
    <?php foreach ($tiles as [$right, $route, $title, $text]): if (!Permissions::allows($me, $right)) continue; ?>
      <a class="card" href="?r=<?= e($route) ?>"><h3><?= e($title) ?></h3><p><?= e($text) ?></p></a>
    <?php endforeach ?>
  </div>
</div></section>
