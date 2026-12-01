<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=members">Zurück zur Mitgliederliste</a></p>
  <h1>Einladungen verschicken</h1>
  <?php if (!$candidates): ?>
    <p class="app-einleitung">Zurzeit gibt es niemanden einzuladen.</p>
  <?php else: ?>
    <p class="app-einleitung"><?= count($candidates) ?> Mitglieder bekommen eine Einladung: alle aktiven und ruhenden ohne Passwort und ohne gültige Einladung. Der Link darin gilt 14 Tage.</p>
    <ul class="app-karte">
      <?php foreach ($candidates as $m): ?><li><?= e($m['last_name']) ?>, <?= e($m['first_name']) ?></li><?php endforeach ?>
    </ul>
    <form method="post" action="?r=members-invite" class="app-knoepfe">
      <?= $csrfField ?><button class="btn btn--primary" type="submit"><?= count($candidates) ?> Einladungen verschicken</button>
    </form>
  <?php endif ?>
</div></section>
