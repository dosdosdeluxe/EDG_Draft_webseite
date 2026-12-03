<?php namespace Edg; defined('EDG_APP') || exit; ?>
<p class="vorschau-band"><strong>Prototyp: nur erfundene Daten.</strong> Bitte keine echten Namen, Adressen oder Telefonnummern eintragen.</p>
<?php if ($me): ?>
<nav class="app-nav" aria-label="Mitgliederbereich">
  <div class="wrap app-nav__zeile">
    <a href="?r=home">Mein Bereich</a>
    <a href="?r=news">Aktuelles</a>
    <a href="?r=matchplay">Turnierbaum</a>
    <a href="?r=profile">Meine Daten</a>
    <a href="?r=my-tournaments">Turniere</a>
    <a href="?r=archive">Archiv</a>
    <?php if (!empty($me['has_matches'])): ?><a href="?r=my-matchplay">Matchplay</a><?php endif ?>
    <?php if (Permissions::allows($me, 'posts.write') || !empty($me['has_posts'])): ?><a href="?r=posts">Beiträge</a><?php endif ?>
    <?php if (Permissions::allows($me, 'admin.area')): ?><a href="?r=admin">Verwaltung</a><?php endif ?>
    <form method="post" action="?r=logout"><?= $csrfField ?><button class="btn btn--ghost" type="submit">Abmelden</button></form>
  </div>
</nav>
<?php endif ?>
<?= $content ?>
