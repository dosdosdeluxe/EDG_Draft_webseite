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
  <form class="app-karte" method="post" action="<?= $action ?>">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $f['version'] ?>">
    <div class="feld"><label for="title">Überschrift</label><input type="text" id="title" name="title" required maxlength="120" value="<?= e($f['title']) ?>"></div>
    <div class="feld"><label for="body">Ihr Text</label>
      <textarea id="body" name="body" required maxlength="20000" rows="12" aria-describedby="body-hinweis"><?= e($f['body']) ?></textarea>
      <span class="hilfe" id="body-hinweis">Nichts wird automatisch gespeichert. Speichern Sie zwischendurch. Eine Leerzeile beginnt einen neuen Absatz.</span></div>
    <div class="feld"><label for="tournament_id">Turnier<?= $publisher ? ' (freiwillig)' : '' ?></label><select id="tournament_id" name="tournament_id">
      <option value=""><?= $publisher ? 'Kein Turnier' : 'Bitte wählen' ?></option>
      <?php foreach ($tournaments as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (string) $t['id'] === (string) $f['tournament_id'] ? ' selected' : '' ?>><?= e($t['name']) ?> (<?= e(germanDate($t['play_date'])) ?>)</option><?php endforeach ?>
    </select></div>
    <div class="feld"><label for="video_url">Link zu einem Video (freiwillig)</label>
      <input type="text" inputmode="url" id="video_url" name="video_url" maxlength="300" value="<?= e($f['video_url']) ?>" aria-describedby="video-hinweis">
      <span class="hilfe" id="video-hinweis">Beginnt mit https://. Der Link wird nur angezeigt, nicht eingebettet.</span></div>
    <?php // the first button is the one the Enter key presses, so it must be the harmless one ?>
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
</div></section>
