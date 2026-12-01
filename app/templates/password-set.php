<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Passwort festlegen</h1>
  <p class="app-einleitung">Sie legen das Passwort für dieses Konto fest:</p>
  <p class="app-konto"><strong><?= e($account) ?></strong></p>
  <p>Ist das nicht Ihre Adresse, dann schließen Sie diese Seite.</p>
  <form class="app-karte" method="post" action="?r=password-set">
    <?= $csrfField ?>
    <input type="hidden" name="t" value="<?= e($token) ?>">
    <div class="feld">
      <label for="username">E-Mail-Adresse</label>
      <input type="email" id="username" name="username" value="<?= e($account) ?>" readonly autocomplete="username">
    </div>
    <div class="feld">
      <label for="password">Neues Passwort</label>
      <input type="password" id="password" name="password" required minlength="12" autocomplete="new-password" aria-describedby="password-hilfe<?= $error ? ' password-fehler' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?>>
      <?php if ($error): ?><p class="fehler" id="password-fehler" role="alert"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p><?php endif ?>
      <p class="hilfe" id="password-hilfe">Mindestens 12 Zeichen. Tipp: ein kurzer Satz, zum Beispiel drei Wörter. Bitte kein Passwort verwenden, das Sie woanders nutzen.</p>
    </div>
    <div class="feld">
      <label for="password_repeat">Neues Passwort wiederholen</label>
      <input type="password" id="password_repeat" name="password_repeat" required autocomplete="new-password">
    </div>
    <button class="btn btn--primary app-breit" type="submit">Passwort speichern und anmelden</button>
  </form>
</div></section>
