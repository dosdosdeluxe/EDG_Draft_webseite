<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap">
  <h1>Mitgliederverwaltung</h1>
  <?php if ($admins < 2): ?><p class="meldung meldung--warnung" role="status"><span aria-hidden="true">&#9888;</span> Achtung: Es gibt nur ein Admin-Konto. Geht der Zugang verloren, kann niemand mehr Rollen vergeben.</p><?php endif ?>
  <?php if ($invitedCount !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#9993;</span> <?= (int) $invitedCount ?> Einladungen verschickt.</p><?php endif ?>
  <ul class="app-zahlen">
    <li><strong><?= (int) $total ?></strong> Mitglieder gesamt</li>
    <li><strong><?= (int) ($counts['aktiv'] ?? 0) ?></strong> aktiv</li>
    <li><strong><?= (int) ($counts['ruhend'] ?? 0) ?></strong> ruhend</li>
    <li><strong><?= (int) ($counts['ausgetreten'] ?? 0) ?></strong> ausgetreten</li>
  </ul>

  <form class="app-filter" method="get" action="">
    <input type="hidden" name="r" value="members">
    <div class="feld"><label for="q">Suchen</label><input type="search" id="q" name="q" value="<?= e($filter['q']) ?>" placeholder="Name oder E-Mail"></div>
    <div class="feld"><label for="status">Status</label><select id="status" name="status">
      <option value="">Alle</option>
      <?php foreach (MemberRepo::STATUS as $key => $label): ?><option value="<?= e($key) ?>"<?= $filter['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="feld"><label for="band">Vorgabe</label><select id="band" name="band">
      <option value="">Alle</option>
      <?php foreach (MemberRepo::BANDS as $key => $label): ?><option value="<?= e($key) ?>"<?= $filter['band'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select></div>
    <div class="feld"><label for="gespielt">Turniere <?= e($year) ?></label><select id="gespielt" name="gespielt">
      <option value="">Alle</option>
      <option value="nein"<?= $filter['gespielt'] === 'nein' ? ' selected' : '' ?>>Noch nicht gespielt</option>
    </select></div>
    <button class="btn btn--primary" type="submit">Filtern</button>
  </form>

  <p role="status"><?= count($members) ?> von <?= (int) $total ?> Mitgliedern angezeigt. <?php if (array_filter($filter)): ?><a href="?r=members">Filter zurücksetzen</a><?php endif ?></p>

  <div class="table-scroll" role="region" tabindex="0" aria-label="Mitgliederliste, seitlich scrollbar">
    <table class="app-tabelle">
      <thead><tr><th scope="col">Name</th><th scope="col">Vorgabe</th><th scope="col">E-Mail</th><th scope="col">Mitglied seit</th><th scope="col">Rolle</th><th scope="col">Status</th><th scope="col">Turniere <?= e($year) ?></th></tr></thead>
      <tbody>
      <?php foreach ($members as $m): ?>
        <tr data-member="<?= (int) $m['id'] ?>">
          <td><a href="?r=member&amp;id=<?= (int) $m['id'] ?>"><?= e($m['last_name']) ?>, <?= e($m['first_name']) ?></a></td>
          <td><?= e(hcpi($m['hcpi_tenths'])) ?></td>
          <td><?= e($m['email']) ?></td>
          <td><?= e(substr($m['joined_on'], 0, 4)) ?></td>
          <td><?= e(Permissions::label($m)) ?></td>
          <td><?= self::partial('status', ['status' => $m['status']]) ?></td>
          <td class="gespielt"><?= (int) $m['played'] ?></td>
        </tr>
      <?php endforeach ?>
      <?php if (!$members): ?><tr><td colspan="7">Kein Mitglied passt zu diesem Filter.</td></tr><?php endif ?>
      </tbody>
    </table>
  </div>

  <form method="post" action="?r=members-csv" class="app-knoepfe">
    <?= $csrfField ?><button class="btn btn--ghost" type="submit">Alle als CSV herunterladen</button>
    <a class="btn btn--ghost" href="?r=members-invite">Einladungen verschicken</a>
  </form>
</div></section>
