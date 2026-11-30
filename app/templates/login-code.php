<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Schauen Sie in Ihr Postfach</h1>
  <p class="app-einleitung">Wenn die Adresse dem Verein vorliegt, ist jetzt eine E-Mail unterwegs. Tippen Sie auf den Link darin oder geben Sie hier den sechsstelligen Code ein.</p>
  <form class="app-karte" method="post" action="?r=login-code">
    <?= $csrfField ?>
    <div class="feld">
      <label for="code">Zahlencode aus der E-Mail</label>
      <input type="text" id="code" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="11"<?= $error ? ' aria-invalid="true" aria-describedby="code-fehler"' : '' ?>>
      <?php if ($error): ?><p class="fehler" id="code-fehler" role="alert"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p><?php endif ?>
    </div>
    <button class="btn btn--primary app-breit" type="submit">Anmelden</button>
  </form>
  <p class="app-knoepfe"><a href="?r=login">Neue E-Mail anfordern</a> <a href="?r=postfach">Testpostfach öffnen</a></p>
</div></section>
