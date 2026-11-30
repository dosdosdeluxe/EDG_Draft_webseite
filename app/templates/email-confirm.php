<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Neue Adresse bestätigen</h1>
  <p class="app-einleitung">Diese Adresse soll der neue Zugang zum Mitgliederbereich werden:</p>
  <p class="app-konto"><strong><?= e($address) ?></strong></p>
  <p>Danach werden alle Anmeldungen beendet. Haben Sie nichts angefordert, dann schließen Sie diese Seite.</p>
  <form class="app-karte" method="post" action="?r=email-confirm">
    <?= $csrfField ?>
    <input type="hidden" name="t" value="<?= e($token) ?>">
    <button class="btn btn--primary app-breit" type="submit">Adresse bestätigen</button>
  </form>
</div></section>
