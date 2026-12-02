<?php namespace Edg; defined('EDG_APP') || exit;
$decide = function (array $m, string $label) use ($csrfField): void {
    $id = (int) $m['id'];
    $f = Matchplay::fields($m['result']); ?>
  <form method="post" action="?r=matchplay-decide&amp;id=<?= $id ?>" class="app-karte">
    <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
    <div class="feld"><label for="dw-<?= $id ?>">Sieger</label>
      <select id="dw-<?= $id ?>" name="winner">
        <?php foreach (['a', 'b'] as $slot): $pid = (int) $m['player_' . $slot]; ?>
          <option value="<?= $pid ?>"<?= (int) $m['winner_id'] === $pid ? ' selected' : '' ?>><?= e(Matchplay::name($m, $slot)) ?></option>
        <?php endforeach ?>
      </select></div>
    <?= \Edg\View::partial('matchplay-result', ['key' => "decide-$id", 'f' => $f]) ?>
    <p class="app-knoepfe">
      <button class="btn btn--primary" type="submit" name="aktion" value="freigeben"><?= e($label) ?></button>
      <?php if ($m['status'] !== 'offen'): ?><button class="btn btn--ghost" type="submit" name="aktion" value="zurueckweisen">Zurückweisen, die Partie wird wieder offen</button><?php endif ?>
    </p>
  </form>
<?php };
$byRound = [];
foreach ($matches as $m) $byRound[(int) $m['round']][] = $m;
?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Matchplay</h1>
  <?php if ($done !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> <?= e($done) ?></p><?php endif ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>

  <h2 class="app-zwischen">Wartet auf Freigabe</h2>
  <?php if (!$waiting): ?><p>Gerade wartet kein Ergebnis.</p><?php endif ?>
  <?php foreach ($waiting as $m): ?>
    <article class="app-karte">
      <h3><?= e($m['season_name']) ?>: <?= e(Matchplay::roundOf($m)) ?>, <?= e(Matchplay::name($m, 'a')) ?> gegen <?= e(Matchplay::name($m, 'b')) ?></h3>
      <p>Gemeldet: <strong><?= e(Matchplay::name($m, 'w')) ?> gewinnt <?= e($m['result']) ?></strong>. Stand: <?= e(Matchplay::STATUS[$m['status']]) ?>.</p>
      <?php if ($m['status'] === 'strittig'): ?><p><strong>Widerspruch:</strong> <?= e($m['dispute_reason']) ?></p><?php endif ?>
      <?php $decide($m, $m['status'] === 'strittig' ? 'Entscheiden und freigeben' : 'Freigeben') ?>
    </article>
  <?php endforeach ?>

  <h2 class="app-zwischen">Saison</h2>
  <?php if ($seasons): ?>
    <p>Saisons:
      <?php foreach ($seasons as $s): ?>
        <?php if ($season && (int) $s['id'] === (int) $season['id']): ?><strong><?= e($s['name']) ?></strong><?php else: ?><a href="?r=matchplay-admin&amp;saison=<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a><?php endif ?>
      <?php endforeach ?>
    </p>
  <?php endif ?>

  <?php if ($season): ?>
    <h3><?= e($season['name']) ?> (<?= (int) $season['size'] ?> Spieler)</h3>
    <?php foreach ($byRound as $round => $list): ?>
      <h4><?= e(Matchplay::roundName((int) $season['size'], $round)) ?></h4>
      <div class="table-scroll" role="region" tabindex="0" aria-label="<?= e(Matchplay::roundName((int) $season['size'], $round)) ?>, seitlich scrollbar">
        <table class="app-tabelle">
          <thead><tr><th scope="col">Partie</th><th scope="col">Spieler</th><th scope="col">Stand</th><th scope="col">Ergebnis</th></tr></thead>
          <tbody>
          <?php foreach ($list as $m): ?>
            <tr>
              <td><?= (int) $m['position'] ?></td>
              <td><?= e(Matchplay::name($m, 'a')) ?> gegen <?= e(Matchplay::name($m, 'b')) ?></td>
              <td><?= e(Matchplay::STATUS[$m['status']]) ?></td>
              <td><?= $m['status'] === 'freigegeben' ? e(Matchplay::name($m, 'w') . ' gewinnt ' . $m['result']) : '–' ?></td>
            </tr>
          <?php endforeach ?>
          </tbody>
        </table>
      </div>
      <?php foreach ($list as $m): $id = (int) $m['id']; ?>
        <?php if ($round === 1 && $m['status'] === 'offen'): ?>
          <form method="post" action="?r=matchplay-pairing&amp;id=<?= $id ?>" class="app-karte">
            <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
            <h5>Partie <?= (int) $m['position'] ?>: Spieler eintragen</h5>
            <?php foreach (['a' => 'Erster Spieler', 'b' => 'Zweiter Spieler'] as $slot => $label): ?>
              <div class="feld"><label for="p<?= $slot ?>-<?= $id ?>"><?= e($label) ?></label>
                <select id="p<?= $slot ?>-<?= $id ?>" name="player_<?= $slot ?>">
                  <option value="">Bitte wählen</option>
                  <?php foreach ($players as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) $m['player_' . $slot] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['first_name'] . ' ' . $p['last_name']) ?></option><?php endforeach ?>
                </select></div>
            <?php endforeach ?>
            <p class="app-knoepfe"><button class="btn btn--ghost" type="submit">Paarung speichern</button></p>
          </form>
        <?php endif ?>
        <?php if ($m['status'] === 'offen' && $m['player_a'] !== null && $m['player_b'] !== null): ?>
          <details class="app-karte"><summary>Partie <?= (int) $m['position'] ?>: Ergebnis selbst eintragen und freigeben</summary>
            <?php $decide($m, 'Eintragen und freigeben') ?>
          </details>
        <?php endif ?>
        <?php if ($m['status'] === 'freigegeben'): ?>
          <details class="app-karte"><summary>Partie <?= (int) $m['position'] ?>: Ergebnis korrigieren oder Freigabe zurücknehmen</summary>
            <p class="hilfe">Ein anderer Sieger oder das Zurücknehmen geht nur, solange die nächste Partie noch nicht begonnen hat. Ist dort schon etwas gemeldet oder freigegeben, ändern Sie zuerst dort, von der letzten Runde nach vorn.</p>
            <form method="post" action="?r=matchplay-decide&amp;id=<?= $id ?>">
              <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
              <div class="feld"><label for="cw-<?= $id ?>">Sieger</label>
                <select id="cw-<?= $id ?>" name="winner">
                  <?php foreach (['a', 'b'] as $slot): $pid = (int) $m['player_' . $slot]; ?>
                    <option value="<?= $pid ?>"<?= (int) $m['winner_id'] === $pid ? ' selected' : '' ?>><?= e(Matchplay::name($m, $slot)) ?></option>
                  <?php endforeach ?>
                </select></div>
              <?= View::partial('matchplay-result', ['key' => "correct-$id", 'f' => Matchplay::fields($m['result'])]) ?>
              <p class="app-knoepfe">
                <button class="btn btn--primary" type="submit" name="aktion" value="korrigieren">Korrektur speichern</button>
                <button class="btn btn--ghost" type="submit" name="aktion" value="zuruecknehmen">Freigabe zurücknehmen</button>
              </p>
            </form>
          </details>
        <?php endif ?>
      <?php endforeach ?>
    <?php endforeach ?>
  <?php endif ?>

  <h3>Neue Saison</h3>
  <form class="app-karte" method="post" action="?r=matchplay-season">
    <?= $csrfField ?>
    <div class="feld"><label for="year">Jahr</label><input type="text" inputmode="numeric" id="year" name="year" maxlength="4" required value="<?= e($typed['year'] ?? (string) ($year + 1)) ?>"></div>
    <div class="feld"><label for="name">Name</label><input type="text" id="name" name="name" maxlength="60" required value="<?= e($typed['name'] ?? '') ?>"></div>
    <div class="feld"><label for="size">Zahl der Spieler</label>
      <select id="size" name="size"><?php foreach (Matchplay::SIZES as $n): ?><option value="<?= $n ?>"<?= (string) ($typed['size'] ?? '8') === (string) $n ? ' selected' : '' ?>><?= $n ?> Spieler</option><?php endforeach ?></select></div>
    <p class="app-knoepfe"><button class="btn btn--primary" type="submit">Saison anlegen</button></p>
  </form>
</div></section>
