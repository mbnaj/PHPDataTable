<?php
// Small helpers of the tests
use Mbnaj\DataTable\Database;

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'); // refusals on purpose
spl_autoload_register(function (string $class) {
	if (str_starts_with($class, 'Mbnaj\\DataTable\\') && is_file($file = dirname(__DIR__) . '/src/' . strtr(substr($class, 16), '\\', '/') . '.php')) {
		require $file;
	}
});
$_SERVER += ['REQUEST_URI' => '/test', 'REQUEST_METHOD' => 'GET'];
$_SESSION = [];
$GLOBALS['passed'] = $GLOBALS['failed'] = 0;

function test(string $name, callable $do): void
{
	try {
		$do();
		$GLOBALS['passed']++;
		echo "  ok    $name\n";
	} catch (Throwable $e) {
		$GLOBALS['failed']++;
		echo "  FAIL  $name\n        " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
	}
}

function same(mixed $expected, mixed $actual, string $why = ''): void
{
	if ($expected !== $actual) {
		throw new Exception("$why expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
	}
}

function ok(mixed $true, string $why = 'expected a true value'): void
{
	if (!$true) {
		throw new Exception($why);
	}
}

/** SQLite has no fixed decimals: amounts are compared as amounts */
function money(mixed $value): string
{
	return number_format((float) $value, 2, '.', '');
}

/** An object like the databases of small frameworks: rows as arrays, no PDO. DT_WRAP=1 runs the tests through it. */
final class OwnDatabase
{
	public function __construct(private PDO $pdo)
	{
	}

	public function query(string $sql, array $values = []): array|bool
	{
		$r = $this->pdo->prepare($sql);
		$r->execute($values);
		return $r->columnCount() ? $r->fetchAll(PDO::FETCH_ASSOC) : true;
	}

	public function insertID(): string
	{
		return $this->pdo->lastInsertId();
	}

	public function transBegin(): bool
	{
		return $this->pdo->beginTransaction();
	}

	public function transCommit(): bool
	{
		return $this->pdo->commit();
	}

	public function transRollback(): bool
	{
		return $this->pdo->rollBack();
	}
}

function test_db(): object
{
	$pdo = new PDO(getenv('DT_DSN') ?: 'sqlite::memory:', getenv('DT_USER') ?: null, getenv('DT_PASSWORD') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
	$wrap = (bool) getenv('DT_WRAP');
	$db = new class($pdo, $wrap ? new OwnDatabase($pdo) : $pdo, $wrap ? $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) : '') {
		public Database $db;

		public function __construct(public PDO $pdo, public object $raw, public string $declared)
		{
			$this->db = new Database($raw, $declared);
		}

		public function query(string $sql, array $values = []): array|bool
		{
			return $this->db->query($sql, $values);
		}

		public function busy(): bool
		{
			return $this->pdo->inTransaction();
		}
	};
	make_tables($db);
	return $db;
}

/** New tables; those of an earlier test are dropped */
function make_tables(object $db): void
{
	[$id, $time, $more] = ['mysql' => ['int auto_increment primary key', 'datetime', ' engine=innodb default charset=utf8mb4'], 'pgsql' => ['serial primary key', 'timestamp', ''], 'sqlite' => ['integer primary key autoincrement', 'datetime', '']][$db->db->driver];
	foreach (['tbldt', 'tbldt_kinds'] as $table) {
		$db->pdo->exec("drop table if exists $table");
	}
	$db->pdo->exec("create table tbldt (id $id, name varchar(60) not null, kind varchar(10) null, price decimal(8,2) not null default 0, sortkey int not null default 0, active smallint not null default 1, body text null, made $time null)$more");
	$db->pdo->exec("create table tbldt_kinds (kind varchar(10) primary key, label varchar(30))$more");
	$db->pdo->exec("insert into tbldt_kinds values ('a','Alpha'),('b','Beta')");
}
