<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Testpostfach</h1>
  <p class="app-einleitung">Im Prototyp werden E-Mails hier abgelegt, statt sie zu verschicken. Sie bleiben 7 Tage.</p>
  <?php if (!$mails): ?><p class="app-karte">Das Postfach ist leer.</p><?php endif ?>
  <?php
  // only our own links become clickable, everything else stays text
  $linkStart = preg_quote(e($baseUrl . '?r='), '~') . '(?:(?:password-set|email-confirm)&amp;t=|unsubscribe&amp;m=\d+&amp;k=)';
  foreach ($mails as $mail): ?>
    <article class="app-karte app-mail">
      <h2><?= e($mail['subject']) ?></h2>
      <p class="app-mail__meta">An <?= e($mail['recipient']) ?> &middot; <?= e(localDate((int) $mail['created_at'], 'd.m.Y, H:i')) ?> Uhr</p>
      <div class="app-mail__text"><?= preg_replace("~{$linkStart}[A-Za-z0-9_-]+~", '<a href="$0">$0</a>', e($mail['body'])) ?></div>
    </article>
  <?php endforeach ?>
  <p class="app-knoepfe"><a href="?r=login">Zur Anmeldung</a></p>
</div></section>
