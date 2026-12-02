<?php namespace Edg; defined('EDG_APP') || exit;
// Names: with the consent of the player "Rolf N.", otherwise only initials. Only released results are shown.
$name = fn (array $m, string $slot): string => Matchplay::publicName($m, $slot, $slot === 'w'
    ? !empty($consent[(int) $m['winner_id']]) : ($m['player_' . $slot] !== null && !empty($consent[(int) $m['player_' . $slot]])));
$byRound = [];
foreach ($matches as $m) $byRound[(int) $m['round']][] = $m;
?>
<section class="section"><div class="wrap wrap--schmal">
  <h1>Matchplay<?= $season ? ' ' . e((string) $season['year']) : '' ?></h1>
  <?php if (!$season): ?>
    <p>Es gibt noch keine Saison. Der Turnierbaum erscheint, sobald der Spielführer ihn angelegt hat.</p>
  <?php else: ?>
    <p class="app-einleitung"><?= e($season['name']) ?>. Mann gegen Mann im K.-o.-System. Ergebnisse stehen hier, sobald sie freigegeben sind.</p>
    <?php if (count($seasons) > 1): ?>
      <p>Weitere Saisons:
        <?php foreach ($seasons as $s): if ((int) $s['id'] === (int) $season['id']) continue; ?><a href="?r=matchplay&amp;saison=<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a> <?php endforeach ?>
      </p>
    <?php endif ?>
    <?php foreach ($byRound as $round => $list): $roundName = Matchplay::roundName((int) $season['size'], $round); ?>
      <h2 class="app-zwischen"><?= e($roundName) ?></h2>
      <div class="table-scroll" role="region" tabindex="0" aria-label="<?= e($roundName) ?>, seitlich scrollbar">
        <table class="app-tabelle">
          <thead><tr><th scope="col">Partie</th><th scope="col">Spieler</th><th scope="col">Stand</th></tr></thead>
          <tbody>
          <?php foreach ($list as $m):
              $bothKnown = $m['player_a'] !== null && $m['player_b'] !== null;
              $public = Matchplay::isPublic($m, $now);
              if ($public) $state = $name($m, 'w') . ' gewinnt ' . $m['result'];
              elseif (in_array($m['status'], ['gemeldet', 'bestaetigt', 'strittig'], true)) $state = 'wartet auf Freigabe';
              else $state = $bothKnown ? 'noch nicht gespielt' : 'folgt';
          ?>
            <tr>
              <td><?= (int) $m['position'] ?></td>
              <td><?= e($name($m, 'a')) ?> gegen <?= e($name($m, 'b')) ?></td>
              <td><?= e($state) ?></td>
            </tr>
          <?php endforeach ?>
          </tbody>
        </table>
      </div>
    <?php endforeach ?>
  <?php endif ?>
</div></section>
