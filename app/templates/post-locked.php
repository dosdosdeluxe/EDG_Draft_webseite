<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Nicht gespeichert</h1>
  <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Der Beitrag wurde inzwischen geändert oder schon eingereicht. Sie können ihn gerade nicht mehr ändern.</p></div>
  <p>Hier steht, was Sie zuletzt geschrieben haben. Kopieren Sie es, wenn Sie es behalten möchten.</p>
  <div class="app-karte">
    <div class="feld"><label for="locked-title">Überschrift</label><input type="text" id="locked-title" readonly value="<?= e($title) ?>"></div>
    <div class="feld"><label for="locked-body">Ihr Text</label><textarea id="locked-body" readonly rows="12"><?= e($body) ?></textarea></div>
  </div>
  <p class="app-knoepfe"><a class="btn btn--primary" href="?r=posts">Zu den Beiträgen</a></p>
</div></section>
