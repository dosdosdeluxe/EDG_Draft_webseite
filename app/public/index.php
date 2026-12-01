<?php
// Single entry point. Pages are chosen with ?r=, so no mod_rewrite is needed.
declare(strict_types=1);

define('EDG_APP', true);
ini_set('display_errors', '0');

// private-path.php exists only on the server. It returns the folder with config.php.
$pathFile = __DIR__ . '/private-path.php';
$private = is_file($pathFile) ? require $pathFile : null;
if (!is_string($private) || !is_file("$private/config.php")) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Der Mitgliederbereich ist noch nicht eingerichtet.');
}

try {
    require __DIR__ . '/intern/src/bootstrap.php';
    $app = new Edg\App(require "$private/config.php");
    $method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
    $route = $_GET['r'] ?? 'home';
    // only files that really came with this request
    // failed uploads keep their error code (too big), the others must really have come with this request
    $files = array_filter($_FILES, fn ($f) => is_array($f) && is_int($f['error'] ?? null)
        && ($f['error'] !== UPLOAD_ERR_OK || (is_string($f['tmp_name'] ?? null) && is_uploaded_file($f['tmp_name']))));
    $response = (new Edg\Router($app))->handle(new Edg\Request(
        $method, is_string($route) ? $route : '', $_GET, $_POST, $_COOKIE, $_SERVER + ['SAPI' => PHP_SAPI], $files
    ));
} catch (Throwable $e) {
    error_log('edg: ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Es ist ein Fehler aufgetreten.');
}

http_response_code($response->status);
foreach ($response->headers as $name => $value) header("$name: $value");
foreach ($response->cookies as $cookie) {
    setcookie($cookie['name'], $cookie['value'], array_intersect_key($cookie, array_flip(['expires', 'path', 'secure', 'httponly', 'samesite'])));
}
echo $response->body;

if ($response->after) {
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    foreach ($response->after as $task) {
        try { $task(); }
        catch (Throwable $e) { error_log('edg after response: ' . $e->getMessage()); }
    }
}
