<?php

namespace Mbnaj\DataTable;

// Writing: every way checks the permission, the row and the values, and runs in a transaction
trait Form
{
	private const TEXT_BYTES = 65535; // a TEXT column cuts longer texts without a word

	/** Adds a row ($id null) or changes one. Returns ok, msg, id and errors [field => text]. A field that is not sent stays as it is. */
	public function save(?string $id, array $in): array
	{
		return $this->write($id, $in);
	}

	/** Changes one value in the list; its column must have edit and its field checks the value */
	public function set(string $id, string $name, string $value): array
	{
		if (!($this->columns[$name]['edit'] ?? false) || !isset($this->fields['edit'][$name])) {
			return $this->no('not_allowed');
		}
		$r = $this->write($id, [$name => $value]);
		return isset($r['errors'][$name]) ? $this->no($r['errors'][$name]) : $r;
	}

	/** Deletes all the given rows or none */
	public function delete(array $ids): array
	{
		$gone = [];
		$r = $this->each('delete', $ids, function (array $row) use (&$gone) {
			$gone[] = $row;
			$refusal = isset($this->hooks['beforeDelete']) ? $this->hooks['beforeDelete']($row) : null;
			if (is_string($refusal)) {
				return $refusal;
			}
			if (!$this->db->query("delete from {$this->db->quote($this->table)} where {$this->db->quote($this->key)}=?", [$row[$this->key]])) {
				return 'failed';
			}
			if (isset($this->hooks['afterDelete'])) {
				$this->hooks['afterDelete']($row);
			}
			return null;
		});
		$r['ok'] && $this->dropPictures($gone);
		return $r;
	}

	/** Runs an action of the page. $in: the fields of its window; $key: from the window, so that sending it twice can be noticed */
	public function act(string $name, array $ids, array $in = [], string $key = ''): array
	{
		$action = $this->actions[$name] ?? null;
		if (!$action || !$action['run'] || (count($ids) > 1 && !$action['many'])) {
			return $this->no('not_allowed');
		}
		[$values, $errors] = $this->values($in, null, "act-$name");
		if ($errors) {
			return $this->no('check_fields', $errors);
		}
		$key = $key !== '' ? $key : bin2hex(random_bytes(16));
		return $this->each($name, $ids, fn(array $row) => $action['run']($row, $values, md5("$key:$name:{$row[$this->key]}")), $action['many']);
	}

	private function write(?string $id, array $in): array
	{
		if (!$this->allow[$id === null ? 'add' : 'edit']) {
			return $this->no('not_allowed');
		}
		$old = $values = null;
		$r = $this->inside(function () use (&$id, $in, &$old, &$values) {
			$old = $id === null ? null : $this->row($id);
			if ($id !== null && (!$old || !$this->can('edit', $old))) {
				return $this->no($old ? 'not_allowed' : 'gone');
			}
			[$values, $errors] = $this->values($in, $old, $old ? 'edit' : 'add');
			if ($errors) {
				return $this->no('check_fields', $errors);
			}
			if (isset($this->hooks['beforeSave'])) {
				$values = $this->hooks['beforeSave']($values, $old);
				if (is_string($values)) {
					return $this->no($values);
				}
			}
			$values = $this->fixed + $values;
			$names = array_map(fn($n) => $this->db->quote(self::name($n)), array_keys($values));
			if ($old) {
				$done = !$values || $this->db->query("update {$this->db->quote($this->table)} set " . implode(', ', array_map(fn($n) => "$n=?", $names)) . " where {$this->db->quote($this->key)}=?", [...array_values($values), $id]);
			} else {
				$id = $this->db->insert($this->table, $values, $this->key);
				$done = $id !== null;
			}
			if (!$done) {
				return $this->no('failed');
			}
			if (isset($this->hooks['afterSave'])) {
				$this->hooks['afterSave']($id, $values, $old);
			}
			return ['ok' => true, 'msg' => $this->text('saved'), 'id' => $id];
		});
		if ($r['ok'] && $old) {
			$this->dropPictures([$old]);
		}
		if ($r['ok'] && isset($this->hooks['done'])) {
			try {
				$this->hooks['done']($id, $values, $old);
			} catch (\Throwable $e) {
				error_log("DataTable $this->table: " . $e->getMessage()); // the row is saved
			}
		}
		return $r;
	}

	private function each(string $action, array $ids, callable $do, bool $together = true): array
	{
		$ids = array_values(array_unique(array_filter($ids, fn($id) => is_int($id) || (is_string($id) && $id !== '' && strlen($id) <= 64))));
		if (!$ids || count($ids) > max(self::SIZES)) {
			return $this->no('nothing_selected');
		}
		return $this->inside(function () use ($action, $ids, $do) {
			foreach ($ids as $id) {
				$row = $this->row((string) $id);
				$refusal = !$row ? 'gone' : ($this->can($action, $row) ? $do($row) : 'not_allowed');
				if (is_string($refusal)) {
					return $this->no($refusal);
				}
			}
			return ['ok' => true, 'msg' => $this->text($action === 'delete' ? 'deleted' : 'done'), 'count' => count($ids)];
		}, $together);
	}

	private function inside(callable $do, bool $together = true): array
	{
		$together && $this->db->transBegin();
		try {
			$r = $do();
			if ($together && $r['ok'] && !$this->db->transCommit()) {
				$r = $this->no('failed');
			}
		} catch (\Throwable $e) {
			error_log("DataTable $this->table: " . $e->getMessage());
			$r = $this->no('failed');
		}
		if ($together && !$r['ok']) {
			$this->db->transRollback();
		}
		return $r;
	}

	/** [values to write, errors] */
	private function values(array $in, ?array $old, string $mode): array
	{
		$values = $errors = [];
		foreach ($this->fields[$mode] ?? [] as $name => $f) {
			if ($f['readonly'] || $f['type'] === 'label' || ($old && !array_key_exists($name, $in))) {
				continue;
			}
			$sent = array_key_exists($name, $in);
			$value = $sent ? $in[$name] : $f['default'];
			$value = is_bool($value) ? (string) (int) $value : (is_scalar($value) || $value === null ? (string) $value : null);
			if ($old && $value !== null && array_key_exists($name, $old) && $value === (string) $old[$name]) {
				continue; // nobody changed it: an old value, also an empty one, may break newer rules
			}
			$error = $value === null ? 'wrong_value' : $this->problem($f, $value);
			if ($error) {
				$errors[$name] = $error;
			} elseif ($value !== '' || $sent) {
				// an empty number, date or choice is no value; an empty text is a text
				$values[$name] = $value !== '' || in_array($f['type'], ['text', 'textarea', 'editor', 'email', 'url', 'color', 'password', 'choices', 'image'], true) ? $value : $f['default'];
			}
			if (!$error && $f['unique'] && ($values[$name] ?? '') !== ''
				&& $this->isTaken($name, $value, $old)) {
				$errors[$name] = $this->text('not_unique');
			}
		}
		return [$values, $errors];
	}

	private function isTaken(string $name, string $value, ?array $old): bool
	{
		$sql = "select count(*) n from {$this->db->quote($this->table)} where {$this->db->quote($name)}=?" . ($old ? " and {$this->db->quote($this->key)}<>?" : '');
		return (bool) ($this->db->query($sql, [$value, ...($old ? [$old[$this->key]] : [])])[0]['n'] ?? 1); // unknown: rather refused than twice
	}

	/** Cleans the value; returns the text of the error or null */
	private function problem(array $f, string &$value): ?string
	{
		if (!in_array($f['type'], ['textarea', 'editor', 'password'], true)) {
			$value = trim($value);
		}
		$empty = $f['type'] === 'editor' ? trim(html_entity_decode(strip_tags($value, '<img><iframe><video><table><hr>'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\r\n\u{A0}") === '' : trim($value) === '';
		if ($empty) {
			$value = '';
			return $f['required'] ? $this->text('required') : null;
		}
		$length = in_array($f['type'], ['number', 'select', 'switch', 'date', 'datetime', 'lookup', 'choices', 'image'], true) ? null : mb_strlen($value);
		$decimals = strlen(rtrim(substr(strrchr(number_format($f['step'], 6, '.', ''), '.'), 1), '0'));
		return match (true) {
			!mb_check_encoding($value, 'UTF-8') => $this->text('wrong_value'),
			$length !== null && $f['max'] !== null && $length > $f['max'] => sprintf($this->text('too_long'), $f['max']),
			$length !== null && strlen($value) > self::TEXT_BYTES && $f['max'] === null => sprintf($this->text('too_long'), self::TEXT_BYTES),
			$f['type'] === 'number' && !preg_match('/^-?\d{1,15}' . ($decimals ? "(\.\d{1,$decimals})?" : '') . '\z/', $value) => $this->text('wrong_number'),
			$f['type'] === 'number' && $f['min'] !== null && $value < $f['min'] => sprintf($this->text('too_small'), $f['min']),
			$f['type'] === 'number' && $f['max'] !== null && $value > $f['max'] => sprintf($this->text('too_great'), $f['max']),
			$f['type'] === 'select' && !isset($f['options'][$value]),
			$f['type'] === 'choices' && !self::isList($value, $f['options']),
			$f['type'] === 'image' && !(preg_match('/^\w[\w.-]*\.(jpe?g|png|webp|gif)\z/i', $value) && is_file("{$f['folder'][0]}/$value")),
			$f['type'] === 'lookup' && !$f['lookup']('', $value),
			$f['type'] === 'password' && $f['min'] !== null && mb_strlen($value) < $f['min'],
			$f['type'] === 'switch' && !in_array($value, ['0', '1'], true),
			$f['type'] === 'date' && !self::isDate($value),
			$f['type'] === 'datetime' && !self::isTime($value),
			$f['type'] === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL),
			$f['type'] === 'url' && !preg_match('~^https?://[^\s<>"]+\z~i', $value),
			$f['type'] === 'color' && !preg_match('/^#[0-9a-f]{6}\z/i', $value),
			$f['pattern'] !== '' && !preg_match($f['pattern'], $value) => $this->text('wrong_value'),
			default => null,
		};
	}

	/** Known options only; the list gets each once, in the order of the options */
	private static function isList(string &$value, array $options): bool
	{
		$chosen = explode(',', $value);
		$known = array_values(array_intersect(array_map('strval', array_keys($options)), $chosen));
		$value = implode(',', $known);
		return !array_diff($chosen, $known);
	}

	/** "2026-01-31T10:00" of the browser becomes "2026-01-31 10:00:00" */
	private static function isTime(string &$value): bool
	{
		if (!preg_match('/^(\S{10})[T ]((?:[01]\d|2[0-3]):[0-5]\d)(:[0-5]\d)?\z/', $value, $m) || !self::isDate($m[1])) {
			return false;
		}
		$value = "$m[1] $m[2]" . ($m[3] ?? ':00');
		return true;
	}
}
