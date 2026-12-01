<?php namespace Edg; defined('EDG_APP') || exit; ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Meine Daten – Eagle Golfers Dribbdebach e.V.</title>
<style>
  body { font: 16px/1.5 system-ui, sans-serif; margin: 24px; color: #111827; background: #fff; }
  .scroll { overflow-x: auto; }
  table { border-collapse: collapse; margin-bottom: 24px; }
  th, td { border: 1px solid #9ca3af; padding: 6px 10px; text-align: left; vertical-align: top; }
  td { white-space: pre-wrap; }
</style>
</head>
<body>
<h1>Gespeicherte Daten</h1>
<p>Stand <?= e($date) ?>. Prototyp mit erfundenen Daten.</p>
<p><strong>Entwurf:</strong> Der Begleittext zur Auskunft nach Artikel 15 DSGVO ist noch nicht juristisch geprüft. Angaben zu Zwecken, Empfängern, Speicherdauer und Ihren Rechten fehlen noch.</p>
<p>Zum Schutz sind Anmeldeschlüssel nicht enthalten, und in E-Mail-Texten wurden Links und Codes entfernt. Andere Personen werden nicht namentlich genannt. Zähler zum Schutz vor Missbrauch (nur verschlüsselt, höchstens einen Tag gespeichert) fehlen ebenfalls.</p>
<?php foreach ($sections as $section): ?>
<h2><?= e($section['title']) ?></h2>
<div class="scroll">
<table>
  <tr><?php foreach ($section['labels'] as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach ?></tr>
  <?php foreach ($section['rows'] as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= e($cell) ?></td><?php endforeach ?></tr>
  <?php endforeach ?>
  <?php if (!$section['rows']): ?><tr><td colspan="<?= count($section['labels']) ?>">Keine Einträge.</td></tr><?php endif ?>
</table>
</div>
<?php endforeach ?>
<?php if ($photoWithheld): ?>
<h2>Foto</h2>
<p>Ein eigenes Foto ist gespeichert. Es steht nur im Export, den das Mitglied selbst herunterlädt.</p>
<?php endif ?>
<?php if ($photo !== null): ?>
<h2>Ihr Foto</h2>
<img src="data:image/jpeg;base64,<?= e($photo) ?>" alt="Ihr Avatar-Foto" width="256" height="256">
<?php endif ?>
</body>
</html>
