<?php namespace Edg; defined('EDG_APP') || exit;
$id = (int) $m['id'];
$locked = $identityEditable ? '' : ' readonly aria-describedby="rechte-hinweis"';
?>
<section class="section"><div class="wrap wrap--schmal">
  <p><a href="?r=members">Zurück zur Mitgliederliste</a></p>
  <h1><?= e(trim($m['first_name'] . ' ' . $m['last_name'])) ?></h1>
  <p><?= self::partial('status', ['status' => $m['status']]) ?> Rollen: <?= e(Permissions::label($m)) ?> &middot; Vorgabe <?= e(hcpi($m['hcpi_tenths'])) ?></p>
  <?php if ($saved): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Gespeichert.</p><?php endif ?>
  <?php if ($invited): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#9993;</span> Einladung verschickt.</p><?php endif ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>

  <form class="app-karte" method="post" action="?r=member-save&amp;id=<?= $id ?>">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
    <h2>Stammdaten</h2>
    <?php if (!$identityEditable): ?><p class="hilfe" id="rechte-hinweis">E-Mail-Adresse und Status ändert hier nur, wer alle Rechte dieses Mitglieds hat und mehr, sonst ein Admin.</p><?php endif ?>
    <div class="feld"><label for="first_name">Vorname</label><input type="text" id="first_name" name="first_name" required maxlength="60" value="<?= e($form['first_name']) ?>"></div>
    <div class="feld"><label for="last_name">Nachname</label><input type="text" id="last_name" name="last_name" required maxlength="60" value="<?= e($form['last_name']) ?>"></div>
    <div class="feld"><label for="email">E-Mail-Adresse (Zugang)</label><input type="email" id="email" name="email" required value="<?= e($form['email']) ?>"<?= $locked ?>></div>
    <div class="feld"><label for="phone">Telefon</label><input type="tel" id="phone" name="phone" maxlength="40" value="<?= e($form['phone']) ?>"></div>
    <div class="feld"><label for="member_no">Mitgliedsnummer (optional)</label><input type="text" id="member_no" name="member_no" maxlength="20" value="<?= e($form['member_no'] ?? '') ?>" aria-describedby="member-no-hinweis"><span class="hilfe" id="member-no-hinweis">Vereinsnummer, eindeutig. Leer lassen, wenn es keine gibt.</span></div>
    <div class="feld"><label for="joined_on">Eintrittsdatum</label><input type="date" id="joined_on" name="joined_on" required value="<?= e($form['joined_on']) ?>"></div>
    <div class="feld"><label for="m-status">Status</label>
      <?php if ($identityEditable): ?>
        <select id="m-status" name="status">
          <?php foreach (MemberRepo::STATUS as $key => $label): ?><option value="<?= e($key) ?>"<?= $form['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
        </select>
      <?php else: ?>
        <input type="hidden" name="status" value="<?= e($m['status']) ?>">
        <input type="text" id="m-status" value="<?= e(MemberRepo::STATUS[$m['status']]) ?>" readonly aria-describedby="rechte-hinweis">
      <?php endif ?>
    </div>
    <button class="btn btn--primary" type="submit">Speichern</button>
  </form>

  <div class="app-karte">
    <h2>Zugang</h2>
    <p>
    <?php if ($access['state'] === 'left'): ?><span aria-hidden="true">&#10007;</span> Ausgetreten: kein Zugang
    <?php elseif ($access['state'] === 'password'): ?><span aria-hidden="true">&#10003;</span> Passwort festgelegt am <?= e(localDate($access['at'])) ?>
    <?php elseif ($access['state'] === 'invited'): ?><span aria-hidden="true">&#9993;</span> Eingeladen am <?= e(localDate($access['at'])) ?>, Link gültig bis <?= e(localDate($access['until'])) ?>
    <?php elseif ($access['state'] === 'expired'): ?><span aria-hidden="true">&#9888;</span> Einladung vom <?= e(localDate($access['at'])) ?> abgelaufen
    <?php else: ?><span aria-hidden="true">&#8211;</span> Noch kein Passwort, nicht eingeladen<?php endif ?>
    </p>
    <?php if (in_array($access['state'], ['none', 'invited', 'expired'], true)): ?>
    <form method="post" action="?r=member-invite&amp;id=<?= $id ?>" class="app-knoepfe">
      <?= $csrfField ?>
      <button class="btn btn--ghost" type="submit"><?= $access['state'] === 'invited' ? 'Einladung erneut senden' : 'Einladung senden' ?></button>
      <?php if ($access['state'] === 'invited'): ?><span class="hilfe">Der bisherige Link wird damit ungültig.</span><?php endif ?>
    </form>
    <?php endif ?>
  </div>

  <?php if ($mayAssignRoles): ?>
  <form class="app-karte" method="post" action="?r=member-role&amp;id=<?= $id ?>">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
    <fieldset class="app-rollen">
      <legend><h2>Rollen (Mitglied ist jeder)</h2></legend>
      <?php foreach (Permissions::EXTRA_ROLES as $key): ?>
        <label class="schalter"><input type="checkbox" name="roles[]" value="<?= e($key) ?>"<?= in_array($key, $m['roles'], true) ? ' checked' : '' ?>><span class="schalter__text"><strong><?= e(Permissions::ROLES[$key]) ?></strong></span></label>
      <?php endforeach ?>
    </fieldset>
    <button class="btn btn--primary" type="submit">Rollen speichern</button>
  </form>
  <?php endif ?>

  <div class="app-karte">
    <h2>Vorgabe</h2>
    <?php if ($history): ?>
    <div class="table-scroll" role="region" tabindex="0" aria-label="Vorgabenverlauf, seitlich scrollbar">
      <table class="app-verlauf">
        <thead><tr><th scope="col">Gültig ab</th><th scope="col">Vorgabe</th><th scope="col">Anlass</th></tr></thead>
        <tbody><?php foreach ($history as $h): ?><tr><td><?= e(germanDate($h['valid_from'])) ?></td><td><?= e(hcpi($h['hcpi_tenths'])) ?></td><td><?= e($h['occasion']) ?></td></tr><?php endforeach ?></tbody>
      </table>
    </div>
    <?php else: ?><p>Noch keine Vorgabe eingetragen.</p><?php endif ?>
    <form method="post" action="?r=member-handicap&amp;id=<?= $id ?>" class="app-unterformular">
      <?= $csrfField ?>
      <h3>Neue Vorgabe eintragen</h3>
      <div class="feld"><label for="hcpi">Vorgabe</label><input type="text" id="hcpi" name="hcpi" required inputmode="decimal" maxlength="5"></div>
      <div class="feld"><label for="valid_from">Gültig ab</label><input type="date" id="valid_from" name="valid_from" required max="<?= e($today) ?>" value="<?= e($today) ?>"></div>
      <div class="feld"><label for="occasion">Anlass</label><input type="text" id="occasion" name="occasion" required maxlength="100"></div>
      <button class="btn btn--primary" type="submit">Eintragen</button>
    </form>
  </div>

  <div class="app-karte">
    <h2>Einwilligungen</h2>
    <p class="hilfe">Zustimmen kann nur das Mitglied selbst. Hier lässt sich ein Widerruf eintragen.</p>
    <ul class="app-einwilligungen">
    <?php foreach (MemberRepo::CONSENTS as $kind => $label): $event = $consents[$kind] ?? null; ?>
      <li>
        <span><strong><?= e($label) ?></strong><br>
        <?php if (!$event): ?><span aria-hidden="true">&#8211;</span> nie erteilt
        <?php elseif ($event['action'] === 'erteilt'): ?><span aria-hidden="true">&#10003;</span> erteilt am <?= e(localDate((int) $event['at'])) ?>
        <?php else: ?><span aria-hidden="true">&#10007;</span> widerrufen am <?= e(localDate((int) $event['at'])) ?><?php endif ?></span>
        <?php if ($event && $event['action'] === 'erteilt'): ?>
          <form method="post" action="?r=member-consent-revoke&amp;id=<?= $id ?>">
            <?= $csrfField ?><input type="hidden" name="kind" value="<?= e($kind) ?>">
            <button class="btn btn--ghost" type="submit">Widerruf eintragen<span class="sr-only">: <?= e($label) ?></span></button>
          </form>
        <?php endif ?>
      </li>
    <?php endforeach ?>
    </ul>
  </div>

  <?php if ($mayExportData): ?>
  <form method="post" action="?r=member-export&amp;id=<?= $id ?>" class="app-karte">
    <?= $csrfField ?>
    <h2>Datenauskunft</h2>
    <p>Lädt alles herunter, was zu diesem Mitglied gespeichert ist.</p>
    <button class="btn btn--ghost" type="submit">Daten exportieren</button>
  </form>
  <?php endif ?>

  <?php if ($mayEndSessions): ?>
  <form method="post" action="?r=member-sessions-end&amp;id=<?= $id ?>" class="app-karte">
    <?= $csrfField ?>
    <h2>Anmeldungen</h2>
    <p>Meldet dieses Mitglied auf allen Geräten ab und macht offene Links zum Festlegen des Passworts ungültig.</p>
    <button class="btn btn--ghost" type="submit">Alle Anmeldungen beenden</button>
  </form>
  <?php endif ?>
</div></section>
