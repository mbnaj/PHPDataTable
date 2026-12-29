<?php

namespace Mbnaj\DataTable;

/**
 * The database of the project behind one set of calls: PDO, CodeIgniter 4 or 3, or any object with query(sql, values) that returns rows.
 * Everything that differs between the kinds of SQL is here.
 */
final class Database
{
	private const DRIVERS = ['mysql' => 'mysql', 'mysqli' => 'mysql', 'mariadb' => 'mysql', 'pgsql' => 'pgsql', 'postgre' => 'pgsql', 'sqlite' => 'sqlite', 'sqlite3' => 'sqlite',
		'sqlsrv' => 'sqlsrv', 'dblib' => 'sqlsrv'];

	/** mysql, pgsql, sqlite or sqlsrv */
	public readonly string $driver;
	private bool $began = false; // PDO: the transaction is ours, not one of the page

	/** $driver: only for an object that does not tell it; without it such an object is MySQL */
	public function __construct(private object $db, string $driver = '')
	{
		$name = $driver ?: match (true) {
			$db instanceof \PDO => $db->getAttribute(\PDO::ATTR_DRIVER_NAME),
			method_exists($db, 'getPlatform') => $db->getPlatform(), // CodeIgniter 4 and others
			default => $db->dbdriver ?? 'mysql',
		};
		$this->driver = self::DRIVERS[strtolower($name)] ?? throw new \InvalidArgumentException("Database $name is not supported");
	}

	/** The rows, true when the statement has none, false on an error */
	public function query(string $sql, array $values = []): array|bool
	{
		try {
			if ($this->db instanceof \PDO) {
				$r = $this->db->prepare($sql);
				if (!$r || !$r->execute($values)) {
					error_log('DataTable: ' . (($r ?: $this->db)->errorInfo()[2] ?? 'the query failed'));
					return false;
				}
				return $r->columnCount() ? $r->fetchAll(\PDO::FETCH_ASSOC) : true;
			}
			$r = $this->db->query($sql, $values);
		} catch (\Exception $e) {
			error_log('DataTable: ' . $e->getMessage());
			return false;
		}
		return is_object($r) ? (method_exists($r, 'getResultArray') ? $r->getResultArray() : $r->result_array()) : $r;
	}

	/** Adds a row; returns its key, or null on an error */
	public function insert(string $table, array $values, string $key): ?string
	{
		$sql = 'insert into ' . $this->quote($table) . ($values
			? ' (' . implode(', ', array_map($this->quote(...), array_keys($values))) . ') values (' . implode(', ', array_fill(0, count($values), '?')) . ')'
			: ($this->driver === 'mysql' ? ' () values ()' : ' default values'));
		$r = $this->query($sql . ($this->driver === 'pgsql' ? ' returning ' . $this->quote($key) : ''), array_values($values));
		if (!$r) {
			return null;
		}
		return (string) (is_array($r) ? $r[0][$key] : $values[$key] ?? ($this->db instanceof \PDO ? $this->db->lastInsertId() : $this->call('insertID', 'insert_id')));
	}

	public function quote(string $name): string
	{
		return match ($this->driver) {
			'mysql' => "`$name`",
			'sqlsrv' => "[$name]",
			default => "\"$name\"",
		};
	}

	/** Stands behind "order by" */
	public function limit(int $size, int $offset): string
	{
		return $this->driver === 'sqlsrv' ? "offset $offset rows fetch next $size rows only" : "limit $size offset $offset";
	}

	/** A condition for a pattern made with escape(); capital letters do not matter, as far as the database knows them */
	public function like(string $sql): string
	{
		return ($this->driver === 'pgsql' ? "cast($sql as text) ilike ?" : "$sql like ?") . " escape '!'";
	}

	/** The text as it is typed, inside a pattern */
	public function escape(string $text): string
	{
		return strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_'] + ($this->driver === 'sqlsrv' ? ['[' => '!['] : []));
	}

	/** An expression that is compared with a text: PostgreSQL does not compare a number with "abc" */
	public function text(string $sql): string
	{
		return $this->driver === 'pgsql' ? "cast($sql as text)" : $sql;
	}

	/** The place of a number: in SQLite a text is greater than every number */
	public function number(): string
	{
		return $this->driver === 'sqlite' ? 'cast(? as numeric)' : '?';
	}

	public function transBegin(): void
	{
		if ($this->db instanceof \PDO) {
			$this->began = !$this->db->inTransaction() && $this->db->beginTransaction();
			return;
		}
		$this->call('transBegin', 'trans_begin');
	}

	public function transCommit(): bool
	{
		if ($this->db instanceof \PDO) {
			return !$this->began || $this->db->commit();
		}
		return (bool) $this->call('transCommit', 'trans_commit');
	}

	public function transRollback(): void
	{
		if ($this->db instanceof \PDO) {
			$this->db->inTransaction() && $this->db->rollBack(); // also one of the page: half a change must not be kept
			return;
		}
		$this->call('transRollback', 'trans_rollback');
	}

	private function call(string $name, string $old): mixed
	{
		return $this->db->{method_exists($this->db, $name) ? $name : $old}();
	}
}
