<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Mitglieder-Anmeldung</h1>
  <?php if ($changed): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Ihre E-Mail-Adresse ist geändert. Melden Sie sich mit der neuen Adresse an.</p><?php endif ?>
  <?php if ($loggedOut): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Sie sind abgemeldet.</p><?php endif ?>
  <p class="app-einleitung">Melden Sie sich mit Ihrer E-Mail-Adresse und Ihrem Passwort an.</p>
  <?php if ($error): ?><p class="meldung meldung--fehler" id="anmelde-fehler" role="alert"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p><?php endif ?>
  <form class="app-karte" method="post" action="?r=login">
    <?= $csrfField ?>
    <div class="feld">
      <label for="email">E-Mail-Adresse</label>
      <input type="email" id="email" name="email" required autocomplete="username" value="<?= e($email) ?>"<?= $error ? ' aria-describedby="anmelde-fehler"' : '' ?>>
    </div>
    <div class="feld">
      <label for="password">Passwort</label>
      <input type="password" id="password" name="password" required autocomplete="current-password"<?= $error ? ' aria-describedby="anmelde-fehler"' : '' ?>>
    </div>
    <button class="btn btn--primary app-breit" type="submit">Anmelden</button>
    <p class="app-knoepfe"><a href="?r=password-forgot">Passwort vergessen?</a></p>
    <p class="hilfe">Noch kein Passwort? Über „Passwort vergessen?“ legen Sie eins fest.</p>
  </form>
  <p class="app-knoepfe"><a href="?r=postfach">Testpostfach öffnen</a> (nur im Prototyp)</p>
</div></section>
