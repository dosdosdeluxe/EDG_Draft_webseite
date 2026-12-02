<?php namespace Edg; defined('EDG_APP') || exit;
$myId = (int) $me['id'];
?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Matchplay</h1>
  <?php if ($done !== null): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> <?= e($done) ?></p><?php endif ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <?php if (!$matches): ?>
    <p>Sie sind gerade nicht in einer Partie eingetragen. Die Paarungen trägt der Spielführer ein.</p>
  <?php endif ?>
  <?php foreach ($matches as $m):
      $id = (int) $m['id'];
      $opponent = Matchplay::name($m, (int) $m['player_a'] === $myId ? 'b' : 'a');
      $bothSet = $m['player_a'] !== null && $m['player_b'] !== null;
      $iReported = (int) $m['reported_by'] === $myId;
  ?>
    <article class="app-karte">
      <h2><?= e($m['season_name']) ?>: <?= e(Matchplay::roundOf($m)) ?></h2>
      <p>Sie spielen gegen <strong><?= e($opponent) ?></strong>. Stand: <?= e(Matchplay::STATUS[$m['status']]) ?>.</p>
      <?php if (!$bothSet): ?>
        <p>Der Gegner steht noch nicht fest.</p>
      <?php elseif ($m['status'] === 'offen'): ?>
        <h3>Ergebnis melden</h3>
        <p class="hilfe">Ihr Gegner bekommt danach Gelegenheit, es zu bestätigen. Erst nach der Freigabe durch den Spielführer steht es im Turnierbaum.</p>
        <form method="post" action="?r=matchplay-report&amp;id=<?= $id ?>">
          <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
          <div class="feld"><label for="winner-<?= $id ?>">Wer hat gewonnen?</label>
            <select id="winner-<?= $id ?>" name="winner">
              <option value="<?= (int) $m['player_a'] ?>"><?= e(Matchplay::name($m, 'a')) ?></option>
              <option value="<?= (int) $m['player_b'] ?>"><?= e(Matchplay::name($m, 'b')) ?></option>
            </select></div>
          <?= self::partial('matchplay-result', ['key' => "report-$id", 'f' => Matchplay::fields(null)]) ?>
          <p class="app-knoepfe"><button class="btn btn--primary" type="submit">Ergebnis melden</button></p>
        </form>
      <?php elseif ($m['status'] === 'gemeldet' && $iReported): ?>
        <p>Sie haben gemeldet: <strong><?= e(Matchplay::name($m, 'w')) ?> gewinnt <?= e($m['result']) ?></strong>. Jetzt muss Ihr Gegner es bestätigen.</p>
      <?php elseif ($m['status'] === 'gemeldet'): ?>
        <p><?= e($opponent) ?> meldet: <strong><?= e(Matchplay::name($m, 'w')) ?> gewinnt <?= e($m['result']) ?></strong>. Stimmt das?</p>
        <form method="post" action="?r=matchplay-confirm&amp;id=<?= $id ?>" class="app-knoepfe">
          <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
          <button class="btn btn--primary" type="submit" name="aktion" value="bestaetigen">Ja, das stimmt</button>
        </form>
        <form method="post" action="?r=matchplay-confirm&amp;id=<?= $id ?>" class="app-karte">
          <?= $csrfField ?><input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
          <div class="feld"><label for="grund-<?= $id ?>">Wenn nicht: Was war anders?</label>
            <textarea id="grund-<?= $id ?>" name="grund" rows="3" maxlength="300"></textarea></div>
          <button class="btn btn--ghost" type="submit" name="aktion" value="widersprechen">Nein, ich widerspreche</button>
        </form>
      <?php elseif ($m['status'] === 'bestaetigt'): ?>
        <p>Ergebnis: <strong><?= e(Matchplay::name($m, 'w')) ?> gewinnt <?= e($m['result']) ?></strong>. Beide haben bestätigt, es wartet auf die Freigabe.</p>
      <?php elseif ($m['status'] === 'strittig'): ?>
        <p>Gemeldet wurde: <?= e(Matchplay::name($m, 'w')) ?> gewinnt <?= e($m['result']) ?>.</p>
        <p><strong>Widerspruch:</strong> <?= e($m['dispute_reason']) ?></p>
        <p>Der Spielführer entscheidet.</p>
      <?php else: ?>
        <p>Ergebnis: <strong><?= e(Matchplay::name($m, 'w')) ?> gewinnt <?= e($m['result']) ?></strong>.</p>
      <?php endif ?>
    </article>
  <?php endforeach ?>
</div></section>
