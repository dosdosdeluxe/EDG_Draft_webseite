<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <div class="app-kopf"><?= self::partial('avatar', ['member' => $me, 'avatar' => $avatar]) ?><h1>Guten Tag, <?= e(trim($me['first_name'] . ' ' . $me['last_name'])) ?></h1></div>
  <?php if ($passwordSet): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Ihr Passwort ist gespeichert. Sie sind angemeldet.</p><?php endif ?>
  <p class="app-einleitung">Sie sind angemeldet als <strong><?= e($me['email']) ?></strong>. Ihre Rollen: <?= e(Permissions::label($me)) ?>.</p>
  <?php if (Permissions::allows($me, 'admin.area')): ?>
    <p class="app-knoepfe"><a class="btn btn--primary" href="?r=admin">Zur Verwaltung</a></p>
  <?php endif ?>
  <p class="app-knoepfe"><a class="btn btn--ghost" href="?r=news">Aktuelles lesen</a></p>
  <p class="app-knoepfe"><a class="btn btn--ghost" href="?r=profile">Meine Daten und Einwilligungen</a></p>
  <h2 class="app-zwischen">Anmeldungen beenden</h2>
  <p>Haben Sie sich auf einem fremden Gerät angemeldet, beenden Sie hier alle Anmeldungen.</p>
  <form method="post" action="?r=logout-all" class="app-knoepfe">
    <?= $csrfField ?><button class="btn btn--ghost" type="submit">Überall abmelden</button>
  </form>
</div></section>
