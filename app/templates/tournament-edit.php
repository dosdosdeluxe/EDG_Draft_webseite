<?php namespace Edg; defined('EDG_APP') || exit;
$action = $t ? '?r=tournament-save&amp;id=' . (int) $t['id'] : '?r=tournament-save';
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="<?= $t ? '?r=tournament&amp;id=' . (int) $t['id'] : '?r=tournaments' ?>">Zurück</a></p>
  <h1><?= $t ? 'Turnier bearbeiten' : 'Neues Turnier' ?></h1>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <form class="app-karte" method="post" action="<?= $action ?>">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $f['version'] ?>">
    <div class="feld"><label for="name">Name</label><input type="text" id="name" name="name" required maxlength="100" value="<?= e($f['name']) ?>"></div>
    <div class="feld"><label for="play_date">Spieltag</label><input type="date" id="play_date" name="play_date" required value="<?= e($f['play_date']) ?>"></div>
    <div class="feld"><label for="end_date">Letzter Spieltag (nur bei mehrtägigen Turnieren)</label><input type="date" id="end_date" name="end_date" value="<?= e($f['end_date']) ?>"></div>
    <div class="feld"><label for="venue">Platz</label><input type="text" id="venue" name="venue" required maxlength="100" value="<?= e($f['venue']) ?>"></div>
    <div class="feld"><label for="format">Format (freiwillig)</label><input type="text" id="format" name="format" maxlength="60" value="<?= e($f['format']) ?>"></div>
    <div class="feld"><label for="capacity">Plätze</label><input type="number" id="capacity" name="capacity" required min="1" max="999" value="<?= e($f['capacity']) ?>"></div>
    <div class="feld"><label for="deadline_on">Anmeldeschluss</label><input type="date" id="deadline_on" name="deadline_on" required value="<?= e($f['deadline_on']) ?>"></div>
    <label class="schalter"><input type="checkbox" name="remind" value="1"<?= $f['remind'] ? ' checked' : '' ?>><span class="schalter__text"><strong>Zwei Tage vor Anmeldeschluss erinnern</strong><span>Nur an Eingeladene, die noch nicht geantwortet haben.</span></span></label>
    <div class="feld" style="margin-top:22px"><label for="status">Stand</label><select id="status" name="status">
      <option value="entwurf"<?= $f['status'] === 'entwurf' ? ' selected' : '' ?>>Entwurf (für Mitglieder unsichtbar)</option>
      <option value="offen"<?= $f['status'] === 'offen' ? ' selected' : '' ?>>Offen für Anmeldungen</option>
    </select></div>
    <button class="btn btn--primary" type="submit">Turnier speichern</button>
  </form>
</div></section>
