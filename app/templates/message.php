<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1><?= e($heading) ?></h1>
  <p class="app-einleitung"><?= e($text) ?></p>
  <p class="app-knoepfe"><a class="btn btn--primary" href="?r=<?= $me ? 'home' : 'login' ?>"><?= $me ? 'Zu meinem Bereich' : 'Zur Anmeldung' ?></a></p>
</div></section>
