<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=admin">Zurück zur Verwaltung</a></p>
  <h1>Nachricht an Mitglieder</h1>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht verschickt:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <?php if ($preview): ?>
    <p class="app-einleitung">Die Nachricht geht an <?= (int) $count ?> Mitglieder. Unter jeder Nachricht steht ein Link zum Abbestellen.</p>
    <article class="app-karte app-mail">
      <h2><?= e($form['subject']) ?></h2>
      <div class="app-mail__text"><?= e($form['body']) ?></div>
    </article>
    <form method="post" action="?r=message-send" class="app-knoepfe">
      <?= $csrfField ?>
      <input type="hidden" name="subject" value="<?= e($form['subject']) ?>">
      <input type="hidden" name="body" value="<?= e($form['body']) ?>">
      <input type="hidden" name="ruhende" value="<?= $form['ruhende'] ? '1' : '' ?>">
      <button class="btn btn--primary" type="submit">Jetzt an <?= (int) $count ?> Mitglieder senden</button>
    </form>
  <?php endif ?>
  <form class="app-karte" method="post" action="?r=message-new">
    <?= $csrfField ?>
    <p class="hilfe">Die Nachricht geht nur an Mitglieder, die Rundmails zugestimmt haben.</p>
    <div class="feld"><label for="subject">Betreff</label><input type="text" id="subject" name="subject" required maxlength="150" value="<?= e($form['subject']) ?>"></div>
    <div class="feld"><label for="body">Text</label><textarea id="body" name="body" required maxlength="10000" rows="10"><?= e($form['body']) ?></textarea></div>
    <label class="schalter"><input type="checkbox" name="ruhende" value="1"<?= $form['ruhende'] ? ' checked' : '' ?>><span class="schalter__text"><strong>Auch ruhende Mitglieder</strong></span></label>
    <p class="app-knoepfe"><button class="btn btn--ghost" type="submit">Vorschau zeigen</button></p>
  </form>
</div></section>
