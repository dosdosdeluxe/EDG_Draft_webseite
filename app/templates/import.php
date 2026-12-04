<?php namespace Edg; defined('EDG_APP') || exit;
$labels = ['neu' => ['badge--done', '&#10003;', 'neu'], 'vorhanden' => ['badge--running', '&#9679;', 'schon vorhanden'], 'fehler' => ['badge--open', '&#10007;', 'Fehler']];
$counts = $rows === null ? [] : array_count_values(array_column($rows, 'state'));
?>
<section class="section"><div class="wrap">
  <p><a href="?r=admin">Zurück zur Verwaltung</a></p>
  <h1>Mitglieder importieren</h1>
  <?php if ($created !== null): ?>
    <p class="meldung meldung--ok" role="status"><span aria-hidden="true">&#10003;</span> <?= (int) $created ?> Mitglieder angelegt.</p>
    <p class="app-knoepfe"><a class="btn btn--primary" href="?r=members-invite">Jetzt einladen</a></p>
  <?php endif ?>
  <?php if ($rows === null): ?>
    <p class="app-einleitung">Laden Sie die Mitgliederliste als CSV-Datei hoch. In Excel: „Speichern unter“ und „CSV UTF-8“ wählen. Pflichtspalten: Vorname, Nachname, E-Mail. Rollen werden nicht übernommen.</p>
    <?php if ($error): ?><p class="meldung meldung--fehler" role="alert"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p><?php endif ?>
    <form class="app-karte" method="post" action="?r=members-import" enctype="multipart/form-data">
      <?= $csrfField ?>
      <div class="feld">
        <label for="datei">CSV-Datei</label>
        <input type="file" id="datei" name="datei" accept=".csv,text/csv" required>
        <p class="hilfe">Höchstens 1 MB und 2000 Zeilen. Erkannte Spalten: Vorname, Nachname, E-Mail, Telefon, Eintrittsjahr oder Eintrittsdatum, Status, Handicap.</p>
      </div>
      <button class="btn btn--primary" type="submit">Datei prüfen</button>
    </form>
  <?php else: ?>
    <ul class="app-zahlen">
      <li><strong><?= (int) ($counts['neu'] ?? 0) ?></strong> neu</li>
      <li><strong><?= (int) ($counts['vorhanden'] ?? 0) ?></strong> schon vorhanden</li>
      <li><strong><?= (int) ($counts['fehler'] ?? 0) ?></strong> mit Fehler</li>
    </ul>
    <div class="table-scroll" role="region" tabindex="0" aria-label="Geprüfte Zeilen der Datei, seitlich scrollbar">
      <table class="app-tabelle">
        <thead><tr><th scope="col">Zeile</th><th scope="col">Ergebnis</th><th scope="col">Name</th><th scope="col">E-Mail</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): [$class, $sign, $word] = $labels[$r['state']]; ?>
          <tr><td>Zeile <?= (int) $r['line'] ?></td>
              <td><span class="badge <?= $class ?>"><span aria-hidden="true"><?= $sign ?></span> <?= e($word) ?></span><?php if ($r['problem'] !== ''): ?><br><?= e($r['problem']) ?><?php endif ?></td>
              <td><?= e(trim($r['last_name'] . ', ' . $r['first_name'], ', ')) ?></td><td><?= e($r['email']) ?></td></tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
    <div class="app-knoepfe">
      <?php if (($counts['neu'] ?? 0) > 0): ?>
        <form method="post" action="?r=members-import-apply"><?= $csrfField ?><input type="hidden" name="batch" value="<?= (int) $batch ?>">
          <button class="btn btn--primary" type="submit"><?= (int) $counts['neu'] === 1 ? '1 Mitglied anlegen' : (int) $counts['neu'] . ' Mitglieder anlegen' ?></button></form>
      <?php else: ?><p>Es gibt keine neuen Mitglieder in dieser Datei.</p><?php endif ?>
      <a href="?r=members-import">Andere Datei hochladen</a>
    </div>
  <?php endif ?>
</div></section>
