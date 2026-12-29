<?php

namespace Mbnaj\DataTable;

/**
 * A table of the database as a page: list, search, filters, view/add/edit with their own fields, inline changes, actions, linked tables, export.
 * The page describes it once and prints run(), which also answers the Ajax calls of the page (?dt=…).
 * ?mode=view|edit&id=5 or ?mode=add (GET or POST) shows one record as a page of its own; from the list it opens as openAs() says.
 * Several tables on a page need an id each, and their links also t=<id>.
 *
 *   echo DataTable::make('tblfaqs', bootstrap: 3)
 *       ->allow(add: true, edit: true, delete: true)
 *       ->column('question', 'Question', search: true)
 *       ->field('question', 'Question', required: true, max: 250)
 *       ->run();
 *
 * Names and SQL come from the page only, never from a request. The table itself is called t in SQL.
 * PHPDataTable, https://github.com/mbnaj/PHPDataTable, (c) 2026 mbnaj, MIT License
 * It needs nothing of the project but what setup() gets. Look: resources/styles/, chosen by theme(). Texts: resources/language/. For browsers: assets/.
 */
class DataTable
{
	use Setup, Query, Form, Upload, Export, View;

	const SIZES = [10, 25, 50, 100, 250, 500, 1000];
	const TYPES = ['text', 'textarea', 'editor', 'number', 'select', 'switch', 'date', 'datetime', 'email', 'url', 'color', 'password', 'lookup', 'choices', 'image', 'label'];
	const MODES = ['add', 'edit', 'view'];
	const OPERATORS = ['text' => ['has', 'is', 'starts'], 'number' => ['is', 'min', 'max'], 'date' => ['is', 'min', 'max'], 'select' => ['is'], 'period' => ['between']];
	const HOOKS = ['beforeSave', 'afterSave', 'beforeDelete', 'afterDelete', 'done'];

	private Database $db;
	private string $table;
	private string $key;
	private int $bootstrap;
	private string $id;
	private array $texts; // of the language of the visitor
	private string $theme = 'default';
	private bool $themed = false; // the page chose the theme itself
	private string $title = '';
	private array $columns = [];
	private array $filters = [];
	private array $fields = []; // [mode => [name => field]]; the form of an action is the mode "act-<name>"
	private array $scope = [];
	private array $tabs = [];
	private array $children = [];
	private array $fixed = []; // values that every saved row gets
	private string $parent = '';
	private array $open = ['add' => 'modal', 'edit' => 'modal', 'view' => 'modal'];
	private array $actions = [];
	private array $hooks = [];
	private array $only = [];
	private array $joins = [];
	private array $where = [];
	private array $binds = [];
	private array $order = [];
	private int $size = 10;
	private array $allow = ['add' => false, 'edit' => false, 'delete' => false, 'export' => false, 'view' => false, 'copy' => false];

	/** $id: a name of its own when a page has several tables */
	public static function make(string $table, string $key = 'id', int $bootstrap = 3, string $id = 'dt'): self
	{
		if (!isset(self::BOOTSTRAP[$bootstrap])) {
			throw new \InvalidArgumentException("Bootstrap $bootstrap is not known");
		}
		$t = new self();
		$t->db = new Database(self::given('db'), self::given('driver'));
		$t->table = self::name($table);
		$t->key = self::name($key);
		$t->bootstrap = $bootstrap;
		$t->id = self::name($id);
		$t->texts = self::words();
		return $t;
	}

	/**
	 * A query on any database that setup() takes: PDO, CodeIgniter or your own. For the options of a select, lookups and actions.
	 * The rows, true when the statement has none, false on an error.
	 */
	public static function query(object $db, string $sql, array $values = []): array|bool
	{
		return (new Database($db))->query($sql, $values);
	}

	/** The names of the themes: the files of resources/styles/ without base.css, and those of the project */
	public static function themes(): array
	{
		return array_values(array_unique(array_diff(array_map(fn($file) => basename($file, '.css'), array_merge(...array_map(fn($folder) => glob("$folder/*.css") ?: [], self::styleFolders()))), ['base'])));
	}

	private static function styleFolders(): array
	{
		return array_filter([self::$setup['styles'] ?? '', __DIR__ . '/../resources/styles']);
	}

	/** The look: a name of themes(). The name may come from the settings of the site, so an unknown one means "default". A linked table looks like its parent. */
	public function theme(string $name): self
	{
		$name = strtolower($name);
		$this->theme = in_array($name, self::themes(), true) ? $name : 'default';
		$this->themed = true;
		return $this;
	}

	public function title(string $title): self
	{
		$this->title = $title;
		return $this;
	}

	/** What this visitor may do here; everything is off until the page allows it */
	public function allow(bool $add = false, bool $edit = false, bool $delete = false, bool $export = false, bool $view = false, bool $copy = true): self
	{
		$copy = $copy && $add;
		$this->allow = compact('add', 'edit', 'delete', 'export', 'view', 'copy');
		return $this;
	}

	/** A condition for one row: only('delete', fn(array $row) => $row['fixed'] == 0) */
	public function only(string $action, callable $when): self
	{
		$this->only[$action] = $when;
		return $this;
	}

	public function join(string $sql): self
	{
		$this->joins[] = $sql;
		return $this;
	}

	/** A fixed condition; rows outside it do not exist for this table */
	public function where(string $sql, array $binds = []): self
	{
		$this->where[] = "($sql)";
		array_push($this->binds, ...$binds);
		return $this;
	}

	/** The first order and the rows of a page */
	public function orderBy(string $column, string $direction = 'asc', int $size = 10): self
	{
		$this->order = [self::name($column), $direction === 'desc' ? 'desc' : 'asc'];
		$this->size = in_array($size, self::SIZES, true) ? $size : 10;
		return $this;
	}

	/**
	 * A column of the list. type: text, number, select (words of $options), switch, date, image (small, its field knows the folder).
	 * sql: another expression. edit: may be changed in the list (its field checks the value).
	 * show: fn($value, array $row): string, a text, or HTML when html is true. hidden: off until the visitor shows it. align: start, center or end instead of the way of the theme. export: false leaves it out of files;
	 * the file has the plain value of an HTML column. sum: the sum of all found rows stands under the list.
	 */
	public function column(string $name, string $title, string $type = 'text', ?string $sql = null, bool $sort = true, bool $search = false, bool $edit = false, array $options = [],
		?callable $show = null, bool $html = false, bool $hidden = false, string $width = '', bool $export = true, string $align = '', bool $sum = false): self
	{
		$sql ??= $this->own($name);
		$options = $options ?: ($type === 'switch' ? $this->yesNo() : []);
		$this->columns[self::name($name)] = compact('name', 'title', 'type', 'sql', 'sort', 'search', 'edit', 'options', 'show', 'html', 'hidden', 'width', 'export', 'align', 'sum');
		return $this;
	}

	/** type: text, number, date, period (from … until), select */
	public function filter(string $name, string $title, string $type = 'text', array $options = [], ?string $sql = null): self
	{
		if (!isset(self::OPERATORS[$type]) || ($type === 'select' && !$options)) {
			throw new \InvalidArgumentException("Filter $name: type or options");
		}
		$sql ??= $this->own($name);
		$this->filters[self::name($name)] = compact('name', 'title', 'type', 'options', 'sql');
		return $this;
	}

	/** modal: a window over the list; page: the record has a page of its own */
	public function openAs(string $how, string ...$modes): self
	{
		foreach ($modes ?: self::MODES as $mode) {
			if (!in_array($how, ['modal', 'page'], true) || !isset($this->open[$mode])) {
				throw new \InvalidArgumentException("openAs $how $mode");
			}
			$this->open[$mode] = $how;
		}
		return $this;
	}

	/** The fields and linked tables that follow stand under this tab. actions: names of actions whose buttons it shows. */
	public function tab(string $title, string $icon = '', array $actions = []): self
	{
		$this->tabs[] = compact('title', 'icon', 'actions');
		return $this;
	}

	/**
	 * A field. in: the modes that have it; the same name may be described again for another mode.
	 * max: characters of a text, or the greatest number. step 0.01 allows two decimals.
	 * view shows every type as text. label: a text only, never saved. show: fn($value, array $row): string for view and label, HTML when html is true.
	 * choices: any number of the options, saved as a list: 1,4,7.
	 * image: a picture in a folder of its own, the column has the name of the file. folder: [path, its address], or a function instead of the address:
	 * fn(string $file): string. width: a wider picture is made smaller. The library deletes a picture that it saved when no row has it any more.
	 * wide: the field takes the whole line.
	 * lookup: searches while typing; lookup: fn(string $term, string $id): [[id, text], …], only that one when $id is not empty.
	 */
	public function field(string $name, string $title, string $type = 'text', bool $required = false, int|float|null $min = null, int|float|null $max = null, float $step = 1,
		array $options = [], mixed $default = null, bool $unique = false, bool $readonly = false, string $help = '', string $pattern = '', bool $ltr = false,
		?callable $show = null, bool $html = false, ?callable $lookup = null, array $in = self::MODES, array $folder = [], int $width = self::PICTURE_WIDTH, bool $wide = false): self
	{
		if (!in_array($type, self::TYPES, true) || (in_array($type, ['select', 'choices'], true) && !$options) || ($type === 'lookup' && !$lookup) || ($type === 'image' && count($folder) !== 2) || array_diff($in, self::MODES)) {
			throw new \InvalidArgumentException("Field $name: type, options, folder or modes");
		}
		$options = $options ?: ($type === 'switch' ? $this->yesNo() : []);
		$tab = max(0, count($this->tabs) - 1);
		foreach ($this->scope ?: $in as $mode) {
			$this->fields[$mode][self::name($name)] = compact('name', 'title', 'type', 'required', 'min', 'max', 'step', 'options', 'default', 'unique', 'readonly', 'help', 'pattern', 'ltr', 'show', 'html', 'lookup', 'folder', 'width', 'wide', 'tab');
		}
		return $this;
	}

	/**
	 * A button of a row. $run(array $row, array $values, string $key) returns null, or the reason why not.
	 * many: also for selected rows, all or none in one transaction; any other action has to care for its own transactions.
	 * ask: a question or an explanation first. fields: fn(DataTable $form) that adds the fields of its window. $key is the same when the same window is sent twice.
	 * menu: stands in the "more" menu of the row. url: a link instead of $run, {id} is the key of the row.
	 */
	public function action(string $name, string $title, string $icon, ?callable $run = null, ?callable $when = null, bool $many = false, string $ask = '',
		?callable $fields = null, bool $menu = false, string $url = '', bool $danger = false): self
	{
		if (!$run && $url === '') {
			throw new \InvalidArgumentException("Action $name does nothing");
		}
		$this->actions[self::name($name)] = compact('name', 'title', 'icon', 'run', 'when', 'many', 'ask', 'menu', 'url', 'danger');
		if ($fields) {
			$this->scope = ["act-$name"];
			$fields($this);
			$this->scope = [];
		}
		return $this;
	}

	/**
	 * A table linked by a foreign key: shown with a record in view and edit, only with the rows of that record. $make(array $row) gives a DataTable with
	 * its own columns, fields and permissions. New rows get the key of the record. A linked table has no linked tables itself.
	 */
	public function child(string $id, string $title, string $foreignKey, callable $make): self
	{
		$tab = max(0, count($this->tabs) - 1);
		$this->children[self::name($id)] = ['title' => $title, 'key' => self::name($foreignKey), 'make' => $make, 'tab' => $tab];
		return $this;
	}

	/** The linked table of one record, or null when this visitor may not open the record */
	public function childOf(string $name, string $id): ?self
	{
		$child = $this->children[$name] ?? null;
		$row = $child ? $this->row($id) : null;
		if (!$row || !($this->can('view', $row) || $this->can('edit', $row))) {
			return null;
		}
		$t = $child['make']($row);
		$t->id = $name;
		$t->bootstrap = $this->bootstrap;
		$t->parent = $id;
		$t->theme = $t->themed ? $t->theme : $this->theme;
		$t->fixed = [$child['key'] => $id];
		return $t->where($t->own($child['key']) . '=?', [$id]);
	}

	/**
	 * beforeSave(array $values, ?array $old): the values to save, or a text that refuses them
	 * afterSave(string $id, array $values, ?array $old), beforeDelete(array $row): null or a text that refuses it, afterDelete(array $row)
	 * They run inside the transaction: an exception undoes everything. done(string $id, array $values, ?array $old) runs after it: mails and other slow work.
	 * $values has only what changed and is a field of the mode.
	 */
	public function on(string $hook, callable $do): self
	{
		if (!in_array($hook, self::HOOKS, true)) {
			throw new \InvalidArgumentException("No hook $hook");
		}
		$this->hooks[$hook] = $do;
		return $this;
	}

	/** The HTML of the table. When the request is one of its Ajax calls, answers it and stops. */
	public function run(): string
	{
		$op = self::sent('dt');
		$t = self::sent('t');
		if ($op !== '' && isset($this->children[$t])) {
			$child = $this->childOf($t, self::sent('parent'));
			$child ? $child->run() : $this->answer($this->no('gone'));
		}
		if ($op === '' || $t !== $this->id) {
			$mode = self::sent('mode');
			return $op === '' && $this->parent === '' && $mode !== '' && ($t === '' || $t === $this->id) ? $this->page($mode, self::sent('id')) : $this->render();
		}
		$json = fn(string $name) => is_array($v = json_decode(self::sent($name), true)) ? $v : [];
		$id = self::sent('id');
		switch ($op) {
			case 'rows':
				$this->answer($this->rows($json('q')));
			case 'row':
				$this->answer($this->open(self::sent('mode'), $id));
			case 'lookup':
				$this->answer($this->lookup(self::sent('mode'), self::sent('name'), self::sent('term')));
			case 'child':
				self::$assets = ['base', $this->theme]; // the page has them
				$child = $this->childOf(self::sent('name'), $id);
				$this->answer($child ? ['ok' => true, 'html' => $child->render()] : $this->no('gone'));
			case 'export':
				$this->allow['export'] ? $this->download(self::sent('type'), $json('q')) : $this->answer($this->no('not_allowed'), 403);
		}
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			$this->answer($op === 'token' ? ['ok' => true, 'token' => self::given('token')] : $this->no('failed'), $op === 'token' ? 200 : 405);
		}
		if (!hash_equals(self::code(), self::sent(self::codeField()))) { // logged in again in another window: the form gets the new code and keeps its text
			$this->answer($this->no('expired') + ['csrf' => self::code()], 403);
		}
		$this->answer(match ($op) {
			'save' => $this->save($id === '' ? null : $id, $json('values')),
			'set' => $this->set($id, self::sent('name'), self::sent('value')),
			'delete' => $this->delete($json('ids')),
			'act' => $this->act(self::sent('name'), $json('ids'), $json('values'), self::sent('key')),
			'picture' => is_uploaded_file($_FILES['file']['tmp_name'] ?? '') ? $this->picture($_FILES['file']['tmp_name'], (int) $_FILES['file']['size'], self::sent('mode'), self::sent('name')) : $this->no('picture_big'),
			default => $this->no('failed'),
		});
	}

	private function answer(array $data, int $status = 200): never
	{
		if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token = self::given('token')) {
			$data += ['token' => $token];
		}
		$this->send($status, ['Content-Type' => 'application/json; charset=utf-8'], json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function send(int $status, array $headers, string $body): never
	{
		while (ob_get_level()) {
			ob_end_clean();
		}
		$headers += ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];
		if ($send = self::given('send')) {
			$send($status, $headers, $body);
		} else {
			http_response_code($status);
			foreach ($headers as $name => $value) {
				header("$name: $value");
			}
			echo $body;
		}
		exit;
	}

	/** A column of the table itself, for SQL */
	private function own(string $name): string
	{
		return 't.' . $this->db->quote(self::name($name));
	}

	/** A refusal: the name of a text, or the text itself */
	private function no(string $text, array $errors = []): array
	{
		return ['ok' => false, 'msg' => $this->text($text)] + ($errors ? ['errors' => $errors] : []);
	}

	private function text(string $name): string
	{
		return $this->texts[$name] ?? $name;
	}

	private function yesNo(): array
	{
		return [1 => $this->text('yes'), 0 => $this->text('no')];
	}

	private static function name(string $name): string
	{
		return preg_match('/^\w{1,64}\z/', $name) ? $name : throw new \InvalidArgumentException("Not a name: $name");
	}
}
