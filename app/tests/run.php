<?php
// Dependency-free test runner:  node skripte/php.mjs app/tests/run.php [filter]
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line): bool {
    throw new ErrorException($msg, 0, $no, $file, $line);
});

$GLOBALS['tests'] = [];
function test(string $name, callable $fn): void { $GLOBALS['tests'][] = [$name, $fn]; }

final class Failure extends Exception {}
function same($expected, $actual, string $what = ''): void {
    if ($expected !== $actual) throw new Failure(trim($what . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
}
function yes($value, string $what = 'expected true'): void { if (!$value) throw new Failure($what); }
function contains(string $needle, string $hay, string $what = ''): void {
    if (strpos($hay, $needle) === false) throw new Failure(trim($what . " missing '$needle'"));
}
function lacks(string $needle, string $hay, string $what = ''): void {
    if (strpos($hay, $needle) !== false) throw new Failure(trim($what . " must not contain '$needle'"));
}

require __DIR__ . '/support.php';
foreach (glob(__DIR__ . '/*Test.php') as $file) require $file;

$filter = $argv[1] ?? '';
$failed = 0; $run = 0;
foreach ($GLOBALS['tests'] as [$name, $fn]) {
    if ($filter !== '' && stripos($name, $filter) === false) continue;
    $run++;
    try { $fn(); }
    catch (Throwable $e) {
        $failed++;
        echo "FAIL $name\n     " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
echo ($run - $failed) . "/$run passed on PHP " . PHP_VERSION . "\n";
exit($failed === 0 && $run > 0 ? 0 : 1);
