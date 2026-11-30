<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Fast geschafft</h1>
  <p class="app-einleitung">Dieser Link meldet Sie mit diesem Konto an:</p>
  <p class="app-konto"><strong><?= e($account) ?></strong></p>
  <p>Ist das nicht Ihre Adresse, dann schließen Sie diese Seite.</p>
  <form class="app-karte" method="post" action="?r=login-link">
    <?= $csrfField ?>
    <input type="hidden" name="t" value="<?= e($token) ?>">
    <button class="btn btn--primary app-breit" type="submit">Jetzt anmelden</button>
  </form>
</div></section>
