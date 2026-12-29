<?php
/**
 * php tests/run.php          every tests/*_test.php, each in a process of its own
 * Without settings the tests use SQLite in memory. For another EMPTY database (its tables tbldt and tbldt_kinds are dropped):
 *   DT_DSN="mysql:host=127.0.0.1;dbname=dt_test;charset=utf8mb4" DT_USER=root DT_PASSWORD= php tests/run.php
 *   DT_DSN="pgsql:host=127.0.0.1;dbname=dt_test" DT_USER=postgres php tests/run.php
 */
if (($argv[1] ?? '') === '--file') {
	require __DIR__ . '/lib.php';
	require $argv[2];
	echo "  {$GLOBALS['passed']} passed, {$GLOBALS['failed']} failed\n";
	exit($GLOBALS['failed'] || !$GLOBALS['passed'] ? 1 : 0);
}
$bad = 0;
foreach (glob(__DIR__ . '/*_test.php') as $file) {
	echo basename($file), "\n";
	$options = array_merge(...array_map(fn($x) => ['-d', "extension=$x"], array_filter(explode(',', getenv('DT_EXTENSIONS') ?: ''))));
	$p = proc_open([PHP_BINARY, ...$options, __FILE__, '--file', $file], [1 => STDOUT, 2 => STDERR], $pipes);
	$bad += proc_close($p) ? 1 : 0;
}
echo $bad ? "$bad file(s) with failures\n" : "All tests passed\n";
exit($bad ? 1 : 0);
