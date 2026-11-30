<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Mitglieder-Anmeldung</h1>
  <?php if ($changed): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Ihre E-Mail-Adresse ist geändert. Melden Sie sich mit der neuen Adresse an.</p><?php endif ?>
  <?php if ($loggedOut): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Sie sind abgemeldet.</p><?php endif ?>
  <p class="app-einleitung">Sie brauchen kein Passwort. Geben Sie Ihre E-Mail-Adresse ein, wir schicken Ihnen einen Link zum Anmelden.</p>
  <form class="app-karte" method="post" action="?r=login">
    <?= $csrfField ?>
    <div class="feld">
      <label for="email">Ihre E-Mail-Adresse</label>
      <input type="email" id="email" name="email" required autocomplete="email" aria-describedby="email-hilfe<?= $error ? ' email-fehler' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?>>
      <?php if ($error): ?><p class="fehler" id="email-fehler" role="alert"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p><?php endif ?>
      <p class="hilfe" id="email-hilfe">Die Adresse, die dem Verein vorliegt.</p>
    </div>
    <button class="btn btn--primary app-breit" type="submit">Anmeldelink anfordern</button>
  </form>
  <p class="app-knoepfe"><a href="?r=postfach">Testpostfach öffnen</a> (nur im Prototyp)</p>
</div></section>
