<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <?php if ($done): ?>
    <h1>Abbestellt</h1>
    <p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Sie bekommen keine Rundmails mehr. Zustimmen können Sie jederzeit wieder unter „Meine Daten“.</p>
  <?php else: ?>
    <h1>Keine Rundmails mehr?</h1>
    <p class="app-einleitung">Mit einem Klick bestellen Sie die Rundmails des Vereins ab. Mitteilungen zu Ihrem Zugang und zu Turnieren, für die Sie angemeldet sind, bekommen Sie weiter.</p>
    <form class="app-karte" method="post" action="?r=unsubscribe">
      <?= $csrfField ?>
      <input type="hidden" name="m" value="<?= e($m) ?>">
      <input type="hidden" name="k" value="<?= e($k) ?>">
      <button class="btn btn--primary app-breit" type="submit">Rundmails abbestellen</button>
    </form>
  <?php endif ?>
</div></section>
