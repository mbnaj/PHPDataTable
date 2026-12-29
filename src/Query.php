<?php

namespace Mbnaj\DataTable;

// Reading: one page of the list, or one row
trait Query
{
	/** $q: page, size, sort, dir, search, filters [name => [op, value]]. Anything unknown is ignored. */
	public function rows(array $q): array
	{
		$size = in_array($q['size'] ?? null, self::SIZES, true) ? $q['size'] : $this->size;
		$page = max(1, is_int($q['page'] ?? null) ? $q['page'] : 1);
		[$from, $binds, $base, $baseBinds] = $this->source($q);
		$total = $this->db->query("select count(*) n $base", $baseBinds);
		$found = $from === $base ? $total : $this->db->query("select count(*) n $from", $binds);
		$rows = $total && $found ? $this->read($from, $binds, $q, $size, ($page - 1) * $size) : false;
		if ($rows === false) {
			return $this->no('failed') + ['total' => 0, 'found' => 0, 'rows' => []];
		}
		$sums = array_filter($this->columns, fn($c) => $c['sum']);
		if ($sums && $rows) {
			$values = $this->db->query('select ' . implode(', ', array_map(fn($c) => "sum($c[sql]) as " . $this->db->quote($c['name']), $sums)) . " $from", $binds)[0] ?? [];
			$sums = array_map(fn($c) => [$c['title'], (string) ($values[$c['name']] ?? '')], array_values($sums));
		}
		return ['ok' => true, 'total' => (int) $total[0]['n'], 'found' => (int) $found[0]['n'], 'rows' => array_map(fn($row) => $this->cells($row), $rows), 'sums' => $rows ? array_values($sums) : []];
	}

	/** A row as the database has it, or null; also null when it is outside the fixed condition */
	public function row(string $id): ?array
	{
		$where = [...$this->where, $this->own($this->key) . '=?'];
		$row = $this->db->query('select t.* from ' . $this->db->quote($this->table) . ' t ' . implode(' ', $this->joins) . ' where ' . implode(' and ', $where), [...$this->binds, $id])[0] ?? null;
		return $row ? $this->flags($row) : null;
	}

	/** What a mode shows of a row: values for its inputs, texts for the rest, and the buttons it has. For "add" the row is copied. */
	public function open(string $mode, string $id): array
	{
		$row = in_array($mode, self::MODES, true) ? $this->row($id) : null;
		if (!$row || !($mode === 'add' ? $this->allow['copy'] : $this->can($mode, $row))) {
			return $this->no($row ? 'not_allowed' : 'gone');
		}
		$values = $texts = [];
		foreach ($this->fields[$mode] ?? [] as $name => $f) {
			$value = $row[$name] ?? null;
			if ($mode === 'view' || in_array($f['type'], ['label', 'lookup', 'image'], true)) {
				$texts[$name] = $this->shown($f, $value, $row);
			}
			if ($mode !== 'view' && $f['type'] !== 'label') {
				$values[$name] = $f['type'] === 'password' ? '' : $value;
			}
		}
		return ['ok' => true, 'values' => $values, 'texts' => $texts, 'can' => $this->cans($row)];
	}

	/** Suggestions for a field that searches */
	public function lookup(string $mode, string $name, string $term): array
	{
		$f = $this->fields[$mode][$name] ?? null;
		$action = str_starts_with($mode, 'act-') ? substr($mode, 4) : null;
		if (!$f || !$f['lookup'] || !($action === null ? $this->allow[$mode] ?? false : isset($this->actions[$action]))) {
			return $this->no('not_allowed');
		}
		return ['ok' => true, 'items' => array_map(fn($i) => [(string) $i[0], (string) $i[1]], array_slice($f['lookup'](mb_substr(trim($term), 0, 100), ''), 0, 20))];
	}

	private function shown(array $f, mixed $value, array $row): string
	{
		return (string) match (true) {
			(bool) $f['show'] => $f['show']($value, $row),
			$f['type'] === 'password' => '',
			$f['type'] === 'image' => $this->pictureUrl($f['name'], $value),
			$f['type'] === 'lookup' => (string) $value === '' ? '' : $f['lookup']('', (string) $value)[0][1] ?? $value,
			$f['type'] === 'choices' => (string) $value === '' ? '' : implode(', ', array_map(fn($v) => $f['options'][$v] ?? $v, explode(',', (string) $value))),
			default => $f['options'][$value ?? ''] ?? $value,
		};
	}

	private function read(string $from, array $binds, array $q, int $limit, int $offset): array|false
	{
		$sort = $q['sort'] ?? null;
		[$name, $dir] = is_string($sort) && ($this->columns[$sort]['sort'] ?? false) ? [$sort, ($q['dir'] ?? '') === 'desc' ? 'desc' : 'asc'] : ($this->order ?: [$this->key, 'desc']);
		$order = ($this->columns[$name]['sql'] ?? $this->own($name)) . " $dir" . ($name === $this->key ? '' : ', ' . $this->own($this->key) . " $dir");
		$columns = implode('', array_map(fn($c) => ", $c[sql] as " . $this->db->quote("dt_$c[name]"), $this->columns));
		$rows = $this->db->query("select t.*$columns $from order by $order " . $this->db->limit($limit, $offset), $binds);
		return is_array($rows) ? array_map($this->flags(...), $rows) : false;
	}

	/** A switch is "1" or "0", also when PostgreSQL says t, f, true or false; a float (SQLite) is a text, as the other databases give it */
	private function flags(array $row): array
	{
		foreach ($row as $name => $value) {
			if (is_bool($value) || (($value === 't' || $value === 'f') && $this->isSwitch(str_starts_with($name, 'dt_') ? substr($name, 3) : $name))) {
				$row[$name] = $value === true || $value === 't' ? '1' : '0';
			} elseif (is_float($value)) {
				$row[$name] = (string) $value;
			}
		}
		return $row;
	}

	private function isSwitch(string $name): bool
	{
		foreach ([$this->columns, ...array_values($this->fields)] as $all) {
			if (($all[$name]['type'] ?? '') === 'switch') {
				return true;
			}
		}
		return false;
	}

	/** [from … where of the request, its values, the same without search and filters, its values] */
	private function source(array $q): array
	{
		$base = 'from ' . $this->db->quote($this->table) . ' t ' . implode(' ', $this->joins) . ' where ' . implode(' and ', $this->where ?: ['1=1']);
		$more = [];
		$binds = $this->binds;
		$search = is_string($q['search'] ?? null) ? mb_substr(trim($q['search']), 0, 200) : '';
		$columns = array_filter($this->columns, fn($c) => $c['search']);
		if ($search !== '' && $columns) {
			$more[] = '(' . implode(' or ', array_map(fn($c) => $this->db->like($c['sql']), $columns)) . ')';
			array_push($binds, ...array_fill(0, count($columns), '%' . $this->db->escape($search) . '%'));
		}
		foreach (is_array($q['filters'] ?? null) ? $q['filters'] : [] as $name => $f) {
			$condition = isset($this->filters[$name]) && is_array($f) ? $this->condition($this->filters[$name], $f['op'] ?? '', $f['value'] ?? '') : null;
			if ($condition) {
				$more[] = $condition[0];
				array_push($binds, ...$condition[1]);
			}
		}
		return [implode(' and ', [$base, ...$more]), $binds, $base, $this->binds];
	}

	/** [SQL, values] or null when the operator or the value does not fit */
	private function condition(array $filter, mixed $op, mixed $value): ?array
	{
		$value = is_scalar($value) ? trim((string) $value) : '';
		if ($value === '' || !in_array($op, self::OPERATORS[$filter['type']], true)) {
			return null;
		}
		$sql = $filter['sql'];
		switch ($filter['type']) {
			case 'select':
				return isset($filter['options'][$value]) ? ["$sql=?", [$value]] : null;
			case 'number':
				return is_numeric($value) ? [$sql . ['is' => '=', 'min' => '>=', 'max' => '<='][$op] . $this->db->number(), [$value]] : null;
			case 'period':
				$parts = [];
				$dates = explode('|', $value);
				if (self::isDate($dates[0])) {
					$parts["$sql>=?"] = $dates[0];
				}
				if (self::isDate($dates[1] ?? '')) {
					$parts["$sql<?"] = date('Y-m-d', strtotime("$dates[1] +1 day"));
				}
				return $parts ? ['(' . implode(' and ', array_keys($parts)) . ')', array_values($parts)] : null;
			case 'date': // whole days, also when the column has a time
				if (!self::isDate($value)) {
					return null;
				}
				$next = date('Y-m-d', strtotime("$value +1 day"));
				return ['is' => ["($sql>=? and $sql<?)", [$value, $next]], 'min' => ["$sql>=?", [$value]], 'max' => ["$sql<?", [$next]]][$op];
		}
		return $op === 'is' ? [$this->db->text($sql) . '=?', [$value]] : [$this->db->like($sql), [($op === 'has' ? '%' : '') . $this->db->escape($value) . '%']];
	}

	/** What the browser gets of a row: its columns, _id, and _can with the buttons it has */
	private function cells(array $row): array
	{
		$cells = ['_id' => $row[$this->key], '_can' => $this->cans($row)];
		foreach ($this->columns as $name => $c) {
			$cells[$name] = match (true) {
				(bool) $c['show'] => (string) $c['show']($row["dt_$name"], $row),
				$c['type'] === 'image' => $this->pictureUrl($name, $row["dt_$name"]),
				default => $row["dt_$name"],
			};
		}
		return $cells;
	}

	private function cans(array $row): array
	{
		return array_values(array_filter(['view', 'edit', 'delete', ...array_keys($this->actions)], fn($a) => $this->can($a, $row)));
	}

	private function can(string $action, array $row): bool
	{
		$when = $this->actions[$action]['when'] ?? $this->only[$action] ?? null;
		return (isset($this->actions[$action]) || $this->allow[$action]) && (!$when || $when($row));
	}

	private static function isDate(string $value): bool
	{
		return preg_match('/^(\d{4})-(\d\d)-(\d\d)\z/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
	}
}
