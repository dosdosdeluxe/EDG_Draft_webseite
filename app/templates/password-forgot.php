<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Passwort vergessen</h1>
  <?php if ($sent): ?>
    <p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#9993;</span> Wenn die Adresse dem Verein vorliegt, ist jetzt eine E-Mail unterwegs. Der Link darin gilt 60 Minuten.</p>
  <?php else: ?>
    <p class="app-einleitung">Geben Sie Ihre E-Mail-Adresse ein. Wir schicken Ihnen einen Link, mit dem Sie ein neues Passwort festlegen.</p>
  <?php endif ?>
  <form class="app-karte" method="post" action="?r=password-forgot">
    <?= $csrfField ?>
    <div class="feld">
      <label for="email">Ihre E-Mail-Adresse</label>
      <input type="email" id="email" name="email" required autocomplete="username"<?= $error ? ' aria-invalid="true" aria-describedby="email-fehler"' : '' ?>>
      <?php if ($error): ?><p class="fehler" id="email-fehler" role="alert"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p><?php endif ?>
    </div>
    <button class="btn btn--primary app-breit" type="submit">Link anfordern</button>
  </form>
  <p class="app-knoepfe"><a href="?r=login">Zur Anmeldung</a> <a href="?r=postfach">Testpostfach öffnen</a></p>
</div></section>
