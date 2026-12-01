<?php namespace Edg; defined('EDG_APP') || exit;
$status = $post['status'] ?? 'entwurf';
$draft = $status === 'entwurf' || $status === 'abgelehnt';
$action = $post ? '?r=post-save&amp;id=' . (int) $post['id'] : '?r=post-save';
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=posts">Zurück zu den Beiträgen</a></p>
  <h1><?= $post ? 'Beitrag bearbeiten' : 'Beitrag schreiben' ?></h1>
  <?php if ($post): ?><p class="app-einleitung">Stand: <?= e(Posts::STATUS[$status]) ?></p><?php endif ?>
  <?php if ($saved): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Gespeichert.</p><?php endif ?>
  <?php if ($status === 'abgelehnt' && $post['reject_reason'] !== null): ?>
    <div class="meldung meldung--warnung"><p><strong>Nicht freigegeben:</strong> <?= e($post['reject_reason']) ?></p></div>
  <?php endif ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Bitte prüfen:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>
  <?php if ($stored): ?>
    <details class="app-karte app-beitrag" open><summary>Gespeicherter Stand der anderen Änderung</summary>
      <h2><?= e($stored['title']) ?></h2>
      <?= self::partial('post-text', ['post' => $stored]) ?>
    </details>
  <?php endif ?>
  <form class="app-karte" method="post" action="<?= $action ?>" enctype="multipart/form-data">
    <?= $csrfField ?>
    <?php // the Enter key presses the first button of a form: it must save, never remove a photo ?>
    <button class="sr-only" type="submit" name="aktion" value="speichern" tabindex="-1" aria-hidden="true">Speichern</button>
    <input type="hidden" name="version" value="<?= (int) $f['version'] ?>">
    <?php if (!$post): ?><input type="hidden" name="form_token" value="<?= e($f['form_token']) ?>"><?php endif ?>
    <div class="feld"><label for="title">Überschrift</label><input type="text" id="title" name="title" required maxlength="120" lang="de" spellcheck="true" value="<?= e($f['title']) ?>"></div>
    <div class="feld"><label for="body">Ihr Text</label>
      <textarea id="body" name="body" required maxlength="20000" rows="12" lang="de" spellcheck="true" aria-describedby="body-hinweis"><?= e($f['body']) ?></textarea>
      <span class="hilfe" id="body-hinweis">Nichts wird automatisch gespeichert. Speichern Sie zwischendurch. Eine Leerzeile beginnt einen neuen Absatz.</span></div>
    <div class="feld"><label for="tournament_id">Turnier<?= $publisher ? ' (freiwillig)' : '' ?></label><select id="tournament_id" name="tournament_id">
      <option value=""><?= $publisher ? 'Kein Turnier' : 'Bitte wählen' ?></option>
      <?php foreach ($tournaments as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (string) $t['id'] === (string) $f['tournament_id'] ? ' selected' : '' ?>><?= e($t['name']) ?> (<?= e(germanDate($t['play_date'])) ?>)</option><?php endforeach ?>
    </select></div>
    <div class="feld"><label for="video_url">Link zu einem Video (freiwillig)</label>
      <input type="text" inputmode="url" id="video_url" name="video_url" maxlength="300" spellcheck="false" value="<?= e($f['video_url']) ?>" aria-describedby="video-hinweis">
      <span class="hilfe" id="video-hinweis">Beginnt mit https://. Der Link wird nur angezeigt, nicht eingebettet.</span></div>
    <h2 class="app-zwischen">Fotos</h2>
    <?php foreach ($photos as $number => $photo): $mid = (int) $photo['id']; ?>
      <fieldset class="app-foto">
        <legend>Foto <?= $number + 1 ?></legend>
        <img src="?r=media&amp;id=<?= $mid ?>&amp;klein=1" alt="Vorschau von Foto <?= $number + 1 ?>"<?= Media::sizeAttributes($photo, true) ?>>
        <div class="feld"><label for="alt-<?= $mid ?>">Bildbeschreibung für blinde Besucher</label>
          <input type="text" id="alt-<?= $mid ?>" name="alt[<?= $mid ?>]" maxlength="300" lang="de" spellcheck="true" value="<?= e($photo['alt']) ?>"></div>
        <label class="schalter"><input type="checkbox" name="einverstanden[<?= $mid ?>]" value="1"<?= ($photo['ticked'] ?? $photo['consent_at'] !== null) ? ' checked' : '' ?>><span class="schalter__text"><strong>Alle erkennbaren Personen sind mit der Veröffentlichung einverstanden</strong></span></label>
        <p class="app-knoepfe"><button class="btn btn--ghost" type="submit" name="aktion" value="foto-entfernen-<?= $mid ?>">Foto löschen<span class="sr-only">: Foto <?= $number + 1 ?></span></button></p>
      </fieldset>
    <?php endforeach ?>
    <?php if ($uploadPossible): ?>
      <div class="feld"><label for="foto">Foto hinzufügen (JPG oder PNG, höchstens <?= (int) $maxMb ?> MB)</label>
        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png" aria-describedby="foto-hinweis">
        <span class="hilfe" id="foto-hinweis">Speichern Sie Ihren Text, bevor Sie ein Foto hochladen: Ist die Datei zu groß für den Server, geht sonst das Getippte verloren. Ein Foto nach dem anderen. Es wird verkleinert und gedreht, Standortangaben werden entfernt. Ein Foto wird erst öffentlich, wenn Beschreibung und Einverständnis da sind.</span></div>
      <p class="app-knoepfe"><button class="btn btn--ghost" type="submit" name="aktion" value="foto">Foto hochladen</button></p>
    <?php elseif (!$photosSupported): ?>
      <p class="hilfe">Fotos kann dieser Server gerade nicht verarbeiten.</p>
    <?php else: ?>
      <p class="hilfe">Ein Beitrag darf höchstens 10 Fotos haben.</p>
    <?php endif ?>
    <p class="app-knoepfe">
      <button class="btn btn--ghost" type="submit" name="aktion" value="speichern"><?= $draft ? 'Als Entwurf speichern' : 'Speichern' ?></button>
      <button class="btn btn--ghost" type="submit" name="aktion" value="vorschau">Speichern und Vorschau</button>
      <?php if ($publisher && $status !== 'veroeffentlicht'): ?>
        <button class="btn btn--primary" type="submit" name="aktion" value="veroeffentlichen">Veröffentlichen</button>
      <?php elseif (!$publisher && $draft): ?>
        <button class="btn btn--primary" type="submit" name="aktion" value="einreichen">Zur Freigabe senden</button>
      <?php endif ?>
    </p>
  </form>
  <?php if ($post && Posts::mayDelete($me, $post)): ?>
    <p class="app-knoepfe"><a class="btn btn--ghost" href="?r=post-delete&amp;id=<?= (int) $post['id'] ?>">Beitrag löschen</a></p>
  <?php endif ?>
</div></section>
