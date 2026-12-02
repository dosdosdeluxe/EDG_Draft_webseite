<?php namespace Edg; defined('EDG_APP') || exit;
// $key: makes the field ids unique when several forms stand on one page; $f: the values shown
$types = ['nm' => 'Mit Löchern Vorsprung, zum Beispiel 3&2', 'up' => 'Nach 18 Löchern, 1 oder 2 auf', 'extra' => 'Im Stechen, 19. Loch oder später'];
?>
<div class="feld"><label for="rt-<?= e($key) ?>">Art des Ergebnisses</label>
  <select id="rt-<?= e($key) ?>" name="result_type">
    <?php foreach ($types as $value => $label): ?><option value="<?= e($value) ?>"<?= $f['result_type'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
  </select></div>
<fieldset class="app-foto">
  <legend>Zahlen zur gewählten Art</legend>
  <div class="feld"><label for="n-<?= e($key) ?>">Löcher Vorsprung (nur bei „Mit Löchern Vorsprung“)</label>
    <select id="n-<?= e($key) ?>" name="n"><?php for ($i = 2; $i <= 10; $i++): ?><option value="<?= $i ?>"<?= (string) $i === (string) $f['n'] ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select></div>
  <div class="feld"><label for="m-<?= e($key) ?>">Löcher, die noch zu spielen waren (nur dort)</label>
    <select id="m-<?= e($key) ?>" name="m"><?php for ($i = 1; $i <= 9; $i++): ?><option value="<?= $i ?>"<?= (string) $i === (string) $f['m'] ? ' selected' : '' ?>><?= $i ?></option><?php endfor ?></select></div>
  <div class="feld"><label for="up-<?= e($key) ?>">Auf (nur bei „Nach 18 Löchern“)</label>
    <select id="up-<?= e($key) ?>" name="up"><?php foreach ([1, 2] as $i): ?><option value="<?= $i ?>"<?= (string) $i === (string) $f['up'] ? ' selected' : '' ?>><?= $i ?> auf</option><?php endforeach ?></select></div>
  <div class="feld"><label for="hole-<?= e($key) ?>">Loch des Sieges (nur bei „Im Stechen“)</label>
    <select id="hole-<?= e($key) ?>" name="hole"><?php for ($i = 19; $i <= 36; $i++): ?><option value="<?= $i ?>"<?= (string) $i === (string) $f['hole'] ? ' selected' : '' ?>><?= $i ?>. Loch</option><?php endfor ?></select></div>
</fieldset>
