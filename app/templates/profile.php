<?php namespace Edg; defined('EDG_APP') || exit; ?>
<section class="section"><div class="wrap wrap--schmal">
  <div class="app-kopf"><?= self::partial('avatar', ['member' => $m, 'avatar' => $avatar]) ?><h1>Meine Daten</h1></div>
  <p class="app-einleitung">Mitglied seit <?= e(substr($m['joined_on'], 0, 4)) ?> &middot; Aktuelle Vorgabe <?= e(hcpi($m['hcpi_tenths'])) ?></p>
  <?php
  // A note sits in the card that was changed (the redirect points at its anchor), never at the top of the page.
  $gespeichert = static fn (string $bereich): string => $savedSection === $bereich
      ? '<p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Gespeichert.</p>' : '';
  ?>
  <?php if ($errors): ?>
    <div class="meldung meldung--fehler" role="alert"><p><span aria-hidden="true">&#9888;</span> Nicht gespeichert:</p><ul>
      <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach ?>
    </ul></div>
  <?php endif ?>

  <form class="app-karte" method="post" action="?r=profile-save" id="daten">
    <?= $csrfField ?>
    <input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
    <h2>Name und Telefon</h2>
    <?= $gespeichert('daten') ?>
    <div class="feld"><label for="first_name">Vorname</label><input type="text" id="first_name" name="first_name" required maxlength="60" autocomplete="given-name" value="<?= e($form['first_name']) ?>"></div>
    <div class="feld"><label for="last_name">Nachname</label><input type="text" id="last_name" name="last_name" required maxlength="60" autocomplete="family-name" value="<?= e($form['last_name']) ?>"></div>
    <div class="feld"><label for="phone">Telefon (freiwillig)</label><input type="tel" id="phone" name="phone" maxlength="40" autocomplete="tel" value="<?= e($form['phone']) ?>"></div>
    <button class="btn btn--primary" type="submit">Änderungen speichern</button>
  </form>

  <form class="app-karte" method="post" action="?r=profile-email" id="mailadresse">
    <?= $csrfField ?>
    <h2>E-Mail-Adresse</h2>
    <?php if ($mailSent): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#9993;</span> Ist die Adresse frei, ist jetzt eine E-Mail dorthin unterwegs. Bis Sie sie bestätigen, gilt die bisherige.</p><?php endif ?>
    <p class="app-einleitung">Ihr Zugang ist <strong><?= e($m['email']) ?></strong>.</p>
    <div class="feld">
      <label for="email">Neue E-Mail-Adresse</label>
      <input type="email" id="email" name="email" required aria-describedby="email-hilfe">
      <p class="hilfe" id="email-hilfe">Wir schicken einen Link an die neue Adresse. Erst wenn Sie ihn dort bestätigen, wird umgestellt.</p>
    </div>
    <div class="feld">
      <label for="email_current_password">Ihr Passwort (zur Sicherheit)</label>
      <input type="password" id="email_current_password" name="current_password" required autocomplete="current-password">
    </div>
    <button class="btn btn--ghost" type="submit">Bestätigungslink anfordern</button>
  </form>

  <form class="app-karte" method="post" action="?r=profile-colors" id="darstellung">
    <?= $csrfField ?>
    <?= $gespeichert('darstellung') ?>
    <fieldset class="app-rollen">
      <legend><h2>Darstellung</h2></legend>
      <p class="hilfe">Gilt im Mitgliederbereich, sobald Sie angemeldet sind.</p>
      <?php foreach (MemberRepo::COLOR_PROFILES as $key => $label): ?>
        <label class="schalter app-profil"><input type="radio" name="profil" value="<?= e($key) ?>"<?= $m['color_profile'] === $key ? ' checked' : '' ?>>
          <span class="schalter__text"><strong><?= e($label) ?></strong></span>
          <span class="app-profil__punkte app-profil__punkte--<?= e($key) ?>" aria-hidden="true"><i></i><i></i><i></i></span></label>
      <?php endforeach ?>
    </fieldset>
    <button class="btn btn--primary" type="submit">Darstellung speichern</button>
  </form>

  <div class="app-karte" id="avatar">
    <?= $gespeichert('avatar') ?>
    <form method="post" action="?r=profile-avatar">
      <?= $csrfField ?>
      <fieldset class="app-rollen">
        <legend><h2>Mein Avatar</h2></legend>
        <p class="hilfe">Ein Motiv, das neben Ihrem Namen erscheint. Sehen kann es im Prototyp nur Ihr eigenes Konto.</p>
        <?php foreach (Avatars::GROUPS as $group => $keys): ?>
        <h3 class="app-motive__gruppe"><?= e($group) ?></h3>
        <div class="app-motive">
        <?php foreach ($keys as $key): ?>
          <label class="app-motiv"><input type="radio" name="motiv" value="<?= e($key) ?>"<?= ($avatar['motif'] ?? '') === $key ? ' checked' : '' ?>>
            <?= Avatars::svg($key, 'app-motiv__bild') ?><span><?= e(Avatars::MOTIFS[$key]) ?></span></label>
        <?php endforeach ?>
        </div>
        <?php endforeach ?>
      </fieldset>
      <button class="btn btn--primary" type="submit">Motiv speichern</button>
    </form>
    <?php if ($photosSupported): ?>
    <form method="post" action="?r=profile-photo" enctype="multipart/form-data" class="app-unterformular">
      <?= $csrfField ?>
      <h3>Oder ein eigenes Foto</h3>
      <ol class="app-schritte">
        <li>Foto auswählen: auf „Datei auswählen“ tippen und ein Bild aussuchen.</li>
        <li>Danach auf „Foto hochladen“ klicken. Erst dann ist es gespeichert.</li>
      </ol>
      <div class="feld">
        <label for="foto">Foto (JPG oder PNG)</label>
        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png" required aria-describedby="foto-hilfe">
        <p class="hilfe" id="foto-hilfe">Höchstens 5 MB. Das Bild wird gedreht, quadratisch zugeschnitten und verkleinert; Standort und andere Angaben aus dem Foto werden entfernt. Prototyp: bitte nur Testbilder ohne Personen.</p>
      </div>
      <button class="btn btn--ghost" type="submit">Foto hochladen</button>
    </form>
    <?php endif ?>
    <?php if ($avatar): ?>
    <form method="post" action="?r=profile-avatar-remove" class="app-knoepfe">
      <?= $csrfField ?><button class="btn btn--ghost" type="submit">Avatar entfernen</button>
    </form>
    <?php endif ?>
  </div>

  <form class="app-karte" method="post" action="?r=profile-password" id="passwort">
    <?= $csrfField ?>
    <h2>Passwort ändern</h2>
    <?php if ($passwordChanged): ?><p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> Ihr Passwort ist geändert. Auf anderen Geräten sind Sie jetzt abgemeldet.</p><?php endif ?>
    <input type="hidden" name="username" value="<?= e($m['email']) ?>" autocomplete="username">
    <div class="feld">
      <label for="current_password">Bisheriges Passwort</label>
      <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
    </div>
    <div class="feld">
      <label for="new_password">Neues Passwort</label>
      <input type="password" id="new_password" name="password" required minlength="12" autocomplete="new-password" aria-describedby="new-password-hilfe">
      <p class="hilfe" id="new-password-hilfe">Mindestens 12 Zeichen. Tipp: ein kurzer Satz, zum Beispiel drei Wörter. Bitte kein Passwort verwenden, das Sie woanders nutzen.</p>
    </div>
    <div class="feld">
      <label for="new_password_repeat">Neues Passwort wiederholen</label>
      <input type="password" id="new_password_repeat" name="password_repeat" required autocomplete="new-password">
    </div>
    <button class="btn btn--ghost" type="submit">Passwort ändern</button>
  </form>

  <div class="app-karte">
    <h2>Vorgabenverlauf</h2>
    <?php if ($history): ?>
    <div class="table-scroll" role="region" tabindex="0" aria-label="Meine Vorgabenentwicklung, seitlich scrollbar">
      <table class="app-verlauf">
        <thead><tr><th scope="col">Gültig ab</th><th scope="col">Vorgabe</th><th scope="col">Anlass</th><th scope="col">Entwicklung</th></tr></thead>
        <tbody>
        <?php foreach ($history as $i => $h):
          $before = $history[$i + 1]['hcpi_tenths'] ?? null;
          // a lower handicap is the better one
          if ($before === null) [$class, $sign, $word] = ['badge--running', '&#9679;', 'Erster Eintrag'];
          elseif ($h['hcpi_tenths'] < $before) [$class, $sign, $word] = ['badge--done', '&#9660;', 'Verbessert'];
          elseif ($h['hcpi_tenths'] > $before) [$class, $sign, $word] = ['badge--open', '&#9650;', 'Erhöht'];
          else [$class, $sign, $word] = ['badge--running', '&#9654;', 'Unverändert']; ?>
          <tr><td><?= e(germanDate($h['valid_from'])) ?></td><td><?= e(hcpi($h['hcpi_tenths'])) ?></td><td><?= e($h['occasion']) ?></td>
              <td><span class="badge <?= $class ?>"><span aria-hidden="true"><?= $sign ?></span> <?= e($word) ?></span></td></tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
    <?php else: ?><p>Noch keine Vorgabe eingetragen.</p><?php endif ?>
  </div>

  <div class="app-karte" id="einwilligungen">
    <h2>Meine Einwilligungen</h2>
    <?= $gespeichert('einwilligungen') ?>
    <p>Sie entscheiden, was der Verein mit Ihren Daten tun darf. Jede Zustimmung können Sie hier zurücknehmen.</p>
    <p class="hilfe">Die Beschreibungen sind ein Entwurf und noch nicht juristisch geprüft.</p>
    <ul class="app-einwilligungen">
    <?php foreach (MemberRepo::CONSENTS as $kind => $label):
      $event = $consents[$kind] ?? null; $given = $event && $event['action'] === 'erteilt'; ?>
      <li data-consent="<?= e($kind) ?>">
        <span class="app-einwilligungen__text"><strong><?= e($label) ?></strong><br>
          <?= e(MemberRepo::CONSENT_TEXTS[$kind]) ?><br>
          <?php if (!$event): ?><span aria-hidden="true">&#8211;</span> Noch nicht zugestimmt
          <?php elseif ($given): ?><span aria-hidden="true">&#10003;</span> Zugestimmt am <?= e(localDate((int) $event['at'])) ?>
          <?php else: ?><span aria-hidden="true">&#10007;</span> Zurückgenommen am <?= e(localDate((int) $event['at'])) ?><?php endif ?>
        </span>
        <form method="post" action="?r=profile-consent">
          <?= $csrfField ?><input type="hidden" name="kind" value="<?= e($kind) ?>">
          <input type="hidden" name="action" value="<?= $given ? 'widerrufen' : 'erteilt' ?>">
          <button class="btn btn--ghost" type="submit"><?= $given ? 'Zurücknehmen' : 'Zustimmen' ?><span class="sr-only">: <?= e($label) ?></span></button>
        </form>
      </li>
    <?php endforeach ?>
    </ul>
  </div>

  <form class="app-karte" method="post" action="?r=profile-export">
    <?= $csrfField ?>
    <h2>Meine Daten herunterladen</h2>
    <p>Eine lesbare Datei mit dem, was über Sie gespeichert ist (Artikel 15 DSGVO, Begleittext noch Entwurf).</p>
    <p class="app-knoepfe"><button class="btn btn--ghost" type="submit">Datei herunterladen</button></p>
  </form>

  <form class="app-karte" method="post" action="?r=logout-all">
    <?= $csrfField ?>
    <h2>Anmeldungen beenden</h2>
    <p>Beendet die Anmeldung auf allen Geräten und macht offene Links ungültig.</p>
    <p class="app-knoepfe"><button class="btn btn--ghost" type="submit">Überall abmelden</button></p>
  </form>
</div></section>
