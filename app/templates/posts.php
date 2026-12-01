<?php namespace Edg; defined('EDG_APP') || exit;
$mayWrite = Permissions::allows($me, 'posts.write');
$table = function (array $rows, string $label, bool $withAuthor) use ($me): void { ?>
  <div class="table-scroll" role="region" tabindex="0" aria-label="<?= e($label) ?>, seitlich scrollbar">
    <table class="app-tabelle">
      <thead><tr><th scope="col">Beitrag</th><?php if ($withAuthor): ?><th scope="col">Von</th><?php endif ?><th scope="col">Stand</th><th scope="col">Zuletzt geändert</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $p): ?>
        <tr>
          <td><?php if (Posts::mayEdit($me, $p)): ?><a href="?r=<?= $p['status'] === 'wartet' && (int) $p['author_id'] !== (int) $me['id'] ? 'post-preview' : 'post-edit' ?>&amp;id=<?= (int) $p['id'] ?>"><?= e($p['title']) ?></a>
            <?php elseif (Permissions::allows($me, 'posts.write')): ?><a href="?r=post-preview&amp;id=<?= (int) $p['id'] ?>"><?= e($p['title']) ?></a>
            <?php else: ?><?= e($p['title']) ?><?php endif ?></td>
          <?php if ($withAuthor): ?><td><?= e($p['first_name'] . ' ' . $p['last_name']) ?></td><?php endif ?>
          <td><?= e(Posts::STATUS[$p['status']]) ?></td>
          <td><?= e(localDate((int) $p['updated_at'], 'd.m.Y, H:i')) ?> Uhr</td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
<?php }; ?>
<section class="section"><div class="wrap">
  <h1>Beiträge</h1>
  <?php if ($done !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> <?= e($done) ?></p><?php endif ?>
  <?php if ($mayWrite): ?><p class="app-knoepfe"><a class="btn btn--primary" href="?r=post-edit">Beitrag schreiben</a><?php if ($publisher): ?> <a class="btn btn--ghost" href="?r=media-library">Medienbibliothek</a><?php endif ?></p><?php endif ?>
  <?php if ($publisher): ?>
    <h2 class="app-zwischen">Wartet auf Freigabe</h2>
    <?php if ($waiting): $table($waiting, 'Wartende Beiträge', true); else: ?><p>Gerade wartet kein Beitrag.</p><?php endif ?>
  <?php endif ?>
  <h2 class="app-zwischen">Meine Beiträge</h2>
  <?php if ($own): $table($own, 'Meine Beiträge', false); else: ?><p>Sie haben noch keinen Beitrag geschrieben.</p><?php endif ?>
  <?php if (!$mayWrite && $own): ?><p class="hilfe">Schreiben und ändern können Sie gerade nicht: Veranstalter dürfen das 7 Tage vor bis 7 Tage nach ihrem Turnier.</p><?php endif ?>
  <?php if ($publisher): ?>
    <h2 class="app-zwischen">Alle Beiträge</h2>
    <?php if ($all): $table($all, 'Alle Beiträge', true); else: ?><p>Noch keine eingereichten oder veröffentlichten Beiträge.</p><?php endif ?>
  <?php endif ?>
</div></section>
