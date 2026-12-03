<?php namespace Edg; defined('EDG_APP') || exit;
$action = $entry ? '?r=archive-save&amp;id=' . (int) $entry['id'] : '?r=archive-save';
$hasPhoto = $entry && $entry['media_id'] !== null;
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=archive">Zurück zum Archiv</a></p>
  <h1><?= $entry ? 'Archiveintrag bearbeiten' : 'Archiveintrag hinzufügen' ?></h1>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <form class="app-karte" method="post" action="<?= $action ?>" enctype="multipart/form-data">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $f['version'] ?>">
    <?php if (!$entry): ?><input type="hidden" name="form_token" value="<?= e($f['form_token']) ?>"><?php endif ?>
    <fieldset class="app-rollen"><legend><h2>Kapitel</h2></legend>
      <?php foreach (Archive::CHAPTERS as $key => $label): ?>
        <label class="schalter"><input type="radio" name="chapter" value="<?= e($key) ?>"<?= $f['chapter'] === $key ? ' checked' : '' ?>><span class="schalter__text"><strong><?= e($label) ?></strong></span></label>
      <?php endforeach ?>
    </fieldset>
    <div class="feld"><label for="year">Jahr</label><input type="text" inputmode="numeric" id="year" name="year" maxlength="4" required value="<?= e($f['year']) ?>" aria-describedby="year-hinweis">
      <span class="hilfe" id="year-hinweis">Vierstellig, zum Beispiel <?= (int) $lastYear ?>.</span></div>
    <div class="feld"><label for="event">Event (nur Hall of Fame)</label><input type="text" id="event" name="event" maxlength="100" value="<?= e($f['event']) ?>" aria-describedby="event-hinweis">
      <span class="hilfe" id="event-hinweis">Zum Beispiel Clubmeisterschaft oder Eagle Tour. Bei Ehrenträgern bleibt das Feld leer.</span></div>
    <div class="feld"><label for="title">Titel oder Ehrung</label><input type="text" id="title" name="title" maxlength="100" required value="<?= e($f['title']) ?>" aria-describedby="title-hinweis">
      <span class="hilfe" id="title-hinweis">Zum Beispiel Clubmeister, Sieger Netto oder Ehrenmitglied.</span></div>
    <div class="feld"><label for="name">Name</label><input type="text" id="name" name="name" maxlength="100" required value="<?= e($f['name']) ?>" aria-describedby="name-hinweis">
      <span class="hilfe" id="name-hinweis">So, wie er im Archiv stehen soll. Auch ehemalige Mitglieder sind möglich.</span></div>
    <div class="feld"><label for="link">Link zu Fotos (freiwillig)</label><input type="text" inputmode="url" id="link" name="link" maxlength="300" spellcheck="false" value="<?= e($f['link']) ?>" aria-describedby="link-hinweis">
      <span class="hilfe" id="link-hinweis">Beginnt mit https://, zum Beispiel ein Ordner auf einem geteilten Laufwerk des Vereins. Der Link wird nur angezeigt, nicht eingebettet. Bitte den Ordner nicht für „jeden mit dem Link“ freigeben.</span></div>

    <h2 class="app-zwischen">Foto (freiwillig)</h2>
    <?php if ($hasPhoto): ?>
      <img src="?r=media&amp;id=<?= (int) $entry['media_id'] ?>&amp;klein=1" alt="Vorschau des Fotos"<?= Media::sizeAttributes($entry, true) ?>>
      <label class="schalter"><input type="checkbox" name="foto_entfernen" value="1"><span class="schalter__text"><strong>Foto entfernen</strong></span></label>
    <?php endif ?>
    <?php if ($photosSupported): ?>
      <div class="feld"><label for="foto"><?= $hasPhoto ? 'Anderes Foto hochladen' : 'Foto hochladen' ?> (JPG oder PNG, höchstens <?= (int) $maxMb ?> MB)</label>
        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png" aria-describedby="foto-hinweis">
        <span class="hilfe" id="foto-hinweis">Ein Foto je Eintrag, weitere Bilder bitte über den Link. Es wird verkleinert und gedreht, Standortangaben werden entfernt.</span></div>
    <?php else: ?>
      <p class="hilfe">Fotos kann dieser Server gerade nicht verarbeiten.</p>
    <?php endif ?>
    <div class="feld"><label for="alt">Bildbeschreibung für blinde Besucher</label>
      <input type="text" id="alt" name="alt" maxlength="300" lang="de" spellcheck="true" value="<?= e($f['alt']) ?>"></div>
    <label class="schalter"><input type="checkbox" name="einverstanden" value="1"<?= $f['consent'] ? ' checked' : '' ?>><span class="schalter__text"><strong>Alle erkennbaren Personen sind mit der Veröffentlichung im Mitgliederbereich einverstanden</strong><span>Ohne Beschreibung und Einverständnis sehen Mitglieder das Foto nicht.</span></span></label>
    <p class="app-knoepfe"><button class="btn btn--primary" type="submit">Eintrag speichern</button></p>
  </form>
</div></section>
