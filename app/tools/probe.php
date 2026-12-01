<?php
// Servertest (Etappe 0). Hochladen, EINMAL aufrufen, Ausgabe kopieren, SOFORT LÖSCHEN.
// Gehört nie in ein Paket und zeigt keine Zugangsdaten.
header('Content-Type: text/plain; charset=UTF-8');
header('X-Robots-Tag: noindex');

function line(string $label, $value): void { echo str_pad($label, 26), is_bool($value) ? ($value ? 'ja' : 'nein') : $value, "\n"; }

line('PHP', PHP_VERSION);
line('SAPI', PHP_SAPI);
foreach (['pdo_sqlite', 'mbstring', 'filter', 'hash', 'json', 'openssl'] as $name) line("Erweiterung $name", extension_loaded($name));
line('REMOTE_USER gesetzt', ($_SERVER['REMOTE_USER'] ?? '') !== '');
line('REDIRECT_REMOTE_USER', ($_SERVER['REDIRECT_REMOTE_USER'] ?? '') !== '');
line('fastcgi_finish_request', function_exists('fastcgi_finish_request'));
line('mail()', function_exists('mail'));
// Schritt 4 (Fotos) und 7 (KI-Korrektur)
line('GD', extension_loaded('gd'));
line('JPEG lesen und schreiben', function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'));
line('PNG lesen', function_exists('imagecreatefrompng'));
line('EXIF', function_exists('exif_read_data'));
line('file_uploads', (bool) ini_get('file_uploads'));
line('upload_max_filesize', ini_get('upload_max_filesize'));
line('post_max_size', ini_get('post_max_size'));
$toBytes = function (string $v): int { $n = (int) $v; $u = strtolower(substr(trim($v), -1)); return $u === 'g' ? $n << 30 : ($u === 'm' ? $n << 20 : ($u === 'k' ? $n << 10 : $n)); };
line('Upload bis 5 MB möglich', min($toBytes((string) ini_get('upload_max_filesize')), $toBytes((string) ini_get('post_max_size'))) >= 5 * 1024 * 1024 + 65536);
line('Upload bis 15 MB möglich', min($toBytes((string) ini_get('upload_max_filesize')), $toBytes((string) ini_get('post_max_size'))) >= 15 * 1024 * 1024 + 65536);
// Schritt 6: Fotos von Beiträgen liegen neben der Datenbank; der Wert gilt für das Laufwerk, nicht zwingend für den Tarif
$free = function_exists('disk_free_space') ? @disk_free_space(__DIR__) : false;
line('freier Speicher (Laufwerk)', $free === false ? 'unbekannt' : round($free / 1073741824, 1) . ' GB');
line('GD gebündelt', defined('GD_BUNDLED') && GD_BUNDLED ? 'ja' : 'nein (Speicher der Bilder zählt nicht zum memory_limit)');
line('max_execution_time', ini_get('max_execution_time'));
line('memory_limit', ini_get('memory_limit'));
line('memory_limit änderbar', @ini_set('memory_limit', '256M') !== false ? 'ja (' . ini_get('memory_limit') . ')' : 'nein');
line('cURL', extension_loaded('curl'));
$tls = @stream_socket_client('tls://api.anthropic.com:443', $errno, $errstr, 5);
line('HTTPS nach außen', $tls ? 'ja' : "nein ($errstr)");
if ($tls) fclose($tls);
line('Ordner dieser Datei', __DIR__);
line('DOCUMENT_ROOT', $_SERVER['DOCUMENT_ROOT'] ?? '(leer)');
line('open_basedir', ini_get('open_basedir') ?: '(keine Einschränkung)');

// Gibt es oberhalb einen beschreibbaren Ordner? Nur prüfen, nichts liegen lassen.
$writable = null;
$dir = __DIR__;
for ($level = 1; $level <= 5; $level++) {
    $dir = dirname($dir);
    $ok = @is_dir($dir) && @is_writable($dir);
    line("beschreibbar, $level höher", ($ok ? 'ja   ' : 'nein ') . $dir);
    if ($ok) $writable = $dir; // der höchste liegt am sichersten außerhalb der Webordner
    if ($dir === dirname($dir)) break;
}

if (extension_loaded('pdo_sqlite')) {
    $file = ($writable ?? __DIR__) . '/.ht-probe-' . bin2hex(random_bytes(6)) . '.sqlite';
    try {
        $open = function () use ($file): PDO {
            $db = new PDO('sqlite:' . $file);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->exec('PRAGMA busy_timeout = 0');
            return $db;
        };
        $first = $open();
        line('SQLite', $first->query('SELECT sqlite_version()')->fetchColumn());
        $first->exec('CREATE TABLE t (x)');
        $first->exec('BEGIN IMMEDIATE');
        $first->exec('INSERT INTO t VALUES (1)');
        $second = $open();
        $blocked = false;
        try { $second->exec('BEGIN IMMEDIATE'); $second->exec('ROLLBACK'); }
        catch (PDOException $e) { $blocked = stripos($e->getMessage(), 'locked') !== false; }
        $first->exec('COMMIT');
        line('Sperre greift', $blocked);
        line('Testdatenbank in', dirname($file));
    } catch (Throwable $e) {
        line('SQLite-Test Fehler', $e->getMessage());
    } finally {
        $first = $second = null;
        @unlink($file);
        line('Testdatei entfernt', !file_exists($file));
    }
}
echo "\nJETZT probe.php VOM SERVER LÖSCHEN.\n";
