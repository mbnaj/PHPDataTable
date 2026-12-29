<?php

namespace Mbnaj\DataTable;

// The HTML of the table. Everything that differs between the versions of Bootstrap is in BOOTSTRAP and in modal() of DataTable.js.
trait View
{
	private const BOOTSTRAP = [
		3 => ['data' => 'data-', 'style' => 'dataTables.bootstrap.min', 'button' => 'btn btn-default', 'select' => 'form-control', 'close' => ['close', '&times;']],
		5 => ['data' => 'data-bs-', 'style' => 'dataTables.bootstrap5.min', 'button' => 'btn btn-outline-secondary', 'select' => 'form-select', 'close' => ['btn-close', '']],
	];

	private static array $assets = []; // the styles that this answer has already

	private function render(string $problem = ''): string
	{
		$b = self::BOOTSTRAP[$this->bootstrap];
		$t = array_map(self::esc(...), $this->texts);
		$box = $this->id;
		$tools = '';
		if (array_filter($this->columns, fn($c) => $c['search'])) {
			$tools .= "<label class=\"dt-search\"><i class=\"fa fa-search\" aria-hidden=\"true\"></i><input type=\"search\" class=\"form-control\" data-dt=\"search\" placeholder=\"$t[search]\" aria-label=\"$t[search]\"></label>";
		}
		if ($this->filters) {
			$tools .= "<button type=\"button\" class=\"$b[button]\" data-dt=\"filters\" aria-expanded=\"false\" aria-controls=\"$box-filters\"><i class=\"fa fa-filter\" aria-hidden=\"true\"></i> $t[filters]</button>";
		}
		$tools .= $this->menu('fa-columns', $t['columns'], implode('', array_map(fn($c) => '<li><label class="dt-check"><input type="checkbox" data-column="' . $c['name'] . '"> ' . self::esc($c['title']) . '</label></li>', $this->columns)), 'columns');
		if ($this->allow['export']) {
			$tools .= $this->menu('fa-download', $t['export'], implode('', array_map(fn($type) => "<li><button type=\"button\" class=\"dropdown-item\" data-export=\"$type\">" . strtoupper($type) . '</button></li>', ['xlsx', 'csv'])))
				. "<button type=\"button\" class=\"$b[button]\" data-dt=\"print\"><i class=\"fa fa-print\" aria-hidden=\"true\"></i> $t[print]</button>";
		}
		$add = $this->allow['add'] ? '<a class="btn btn-primary" data-dt="add" href="' . self::esc($this->address('add')) . "\"><i class=\"fa fa-plus\" aria-hidden=\"true\"></i> $t[add]</a>" : '';
		$many = $this->allow['delete'] ? "<button type=\"button\" class=\"btn btn-danger\" data-many=\"delete\"><i class=\"fa fa-trash-o\" aria-hidden=\"true\"></i> $t[delete]</button>" : '';
		foreach (array_filter($this->actions, fn($a) => $a['many'] && $a['run']) as $a) {
			$many .= "<button type=\"button\" class=\"$b[button]\" data-many=\"$a[name]\"><i class=\"fa fa-" . self::esc($a['icon']) . '" aria-hidden="true"></i> ' . self::esc($a['title']) . '</button>';
		}
		$heads = ($many ? "<th class=\"dt-pick\"><input type=\"checkbox\" data-dt=\"all\" aria-label=\"$t[select_all]\"></th>" : '')
			. implode('', array_map(fn($c) => '<th' . ($c['width'] ? ' style="width:' . self::esc($c['width']) . '"' : '') . '>' . self::esc($c['title']) . '</th>', $this->columns))
			. ($this->buttons() ? "<th class=\"dt-actions\">$t[actions]</th>" : '');
		$html = $this->box($this->config((bool) $many))
			. ($problem !== '' ? '<div class="dt-error-top" role="alert">' . self::esc($problem) . '</div>' : '')
			. '<div class="dt-head">' . ($this->title !== '' ? '<h1>' . self::esc($this->title) . '</h1>' : '') . "$add</div>"
			. "<div class=\"dt-card\"><div class=\"dt-tools\">$tools</div>" . $this->filterPanel($b, $t) . '<div class="dt-chips" hidden></div>'
			. ($many ? "<div class=\"dt-many\" hidden><b><span data-dt=\"count\"></span> $t[selected]</b>$many<button type=\"button\" class=\"btn btn-link\" data-dt=\"unselect\">$t[unselect]</button></div>" : '')
			. "<table class=\"table dt-table\"><thead><tr>$heads</tr></thead><tbody></tbody></table><div class=\"dt-sums\" hidden></div></div>"
			. '<div class="dt-note" role="status" aria-live="polite" hidden></div>'
			. implode('', array_map(fn($mode) => $this->open[$mode] === 'modal' ? $this->formWindow($mode, $b, $t) : '', self::MODES))
			. $this->actionWindows($b, $t) . $this->askWindow($b, $t) . '</div>';
		return $this->assets($b) . $html;
	}

	/** One record, or a new one, without the list */
	public function page(string $mode, string $id): string
	{
		$b = self::BOOTSTRAP[$this->bootstrap];
		$t = array_map(self::esc(...), $this->texts);
		if ($mode === 'add' ? !$this->allow['add'] : !($r = $this->open($mode, $id))['ok']) {
			return $this->render($r['msg'] ?? $this->text('not_allowed'));
		}
		$back = self::esc($this->address());
		return $this->assets($b) . $this->box($this->config(false) + ['page' => ['mode' => $mode, 'id' => $id]])
			. '<div class="dt-head">' . ($this->title !== '' ? '<h1>' . self::esc($this->title) . '</h1>' : '') . "<a class=\"$b[button]\" data-dt=\"back\" href=\"$back\"><i class=\"fa fa-list\" aria-hidden=\"true\"></i> $t[back]</a></div>"
			. "<div class=\"dt-card dt-window dt-page\" id=\"$this->id-form-$mode\"><div class=\"modal-header\"><h2 class=\"modal-title\">" . $this->heading($mode, $t) . '</h2></div>'
			. "<div class=\"modal-body\">" . $this->body($mode, $b, $t) . '</div><div class="modal-footer">' . $this->foot($mode, $b, $t, "<a class=\"$b[button]\" data-dt=\"back\" href=\"$back\">$t[cancel]</a>") . '</div></div>'
			. '<div class="dt-note" role="status" aria-live="polite" hidden></div>' . $this->actionWindows($b, $t) . $this->askWindow($b, $t) . '</div>';
	}

	private function box(array $config): string
	{
		return "<div class=\"dt dt-$this->theme dt-bs$this->bootstrap\" id=\"$this->id\" dir=\"" . ($this->rightToLeft() ? 'rtl' : 'ltr') . '" data-config="' . self::esc(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '">';
	}

	/** The address of the list, or of one record; the other values of the address stay */
	private function address(string $mode = '', string $id = ''): string
	{
		parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $q);
		$q = array_diff_key($q, array_flip(['mode', 'id', 't', 'dt', 'name', 'parent']));
		if ($mode !== '') {
			$q += ['mode' => $mode] + ($id === '' ? [] : ['id' => $id]) + ($this->id === 'dt' ? [] : ['t' => $this->id]);
		}
		return parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) . ($q ? '?' . http_build_query($q) : '');
	}

	private function menu(string $icon, string $title, string $items, string $name = ''): string
	{
		$b = self::BOOTSTRAP[$this->bootstrap];
		return "<div class=\"dropdown\"><button type=\"button\" class=\"$b[button] dropdown-toggle\" $b[data]toggle=\"dropdown\" aria-expanded=\"false\"><i class=\"fa $icon\" aria-hidden=\"true\"></i> $title" . ($this->bootstrap === 3 ? ' <span class="caret"></span>' : '') . '</button><ul class="dropdown-menu"' . ($name ? " data-dt=\"$name\"" : '') . ">$items</ul></div>";
	}

	private function filterPanel(array $b, array $t): string
	{
		if (!$this->filters) {
			return '';
		}
		$html = '';
		foreach ($this->filters as $f) {
			$id = "$this->id-filter-$f[name]";
			$html .= "<div class=\"dt-filter\" data-filter=\"$f[name]\"><label for=\"$id\">" . self::esc($f['title']) . '</label><div>';
			if ($f['type'] === 'period') {
				$html .= "<input type=\"date\" class=\"form-control\" id=\"$id\" aria-label=\"" . self::esc($f['title']) . " $t[from]\"><input type=\"date\" class=\"form-control\" aria-label=\"" . self::esc($f['title']) . " $t[until]\">";
			} elseif ($f['type'] === 'select') {
				$html .= "<select class=\"$b[select]\" id=\"$id\" data-op=\"is\"><option value=\"\">$t[any]</option>" . $this->options($f['options']) . '</select>';
			} else {
				$html .= "<select class=\"$b[select] dt-op\" aria-label=\"$t[filters]\">" . implode('', array_map(fn($op) => "<option value=\"$op\">$t[$op]</option>", self::OPERATORS[$f['type']])) . '</select>'
					. "<input class=\"form-control\" id=\"$id\" type=\"" . ['text' => 'text', 'number' => 'number', 'date' => 'date'][$f['type']] . '"' . ($f['type'] === 'number' ? ' step="any"' : '') . '>';
			}
			$html .= '</div></div>';
		}
		return "<form class=\"dt-filters\" id=\"$this->id-filters\" hidden>$html<div class=\"dt-filter-end\"><button type=\"submit\" class=\"btn btn-primary\">$t[apply]</button><button type=\"button\" class=\"btn btn-link\" data-dt=\"clear\">$t[clear]</button></div></form>";
	}

	private function formWindow(string $mode, array $b, array $t): string
	{
		if (!$this->allow[$mode] || !$this->hasBody($mode)) {
			return '';
		}
		return $this->window("form-$mode", $this->heading($mode, $t), $this->body($mode, $b, $t), $this->foot($mode, $b, $t, "<button type=\"button\" class=\"$b[button]\" {$b['data']}dismiss=\"modal\">" . $t[$mode === 'view' ? 'close' : 'cancel'] . '</button>'), $b, $t, 'modal-lg');
	}

	private function actionWindows(array $b, array $t): string
	{
		$html = '';
		foreach ($this->actions as $a) {
			$mode = "act-$a[name]";
			if (isset($this->fields[$mode])) {
				$kind = $a['danger'] ? 'btn-danger' : 'btn-primary';
				$html .= $this->window("form-$mode", self::esc($a['title']), ($a['ask'] !== '' ? '<p class="dt-ask-note">' . self::esc($a['ask']) . '</p>' : '') . $this->body($mode, $b, $t),
					"<div class=\"dt-end\"><button type=\"submit\" form=\"$this->id-fields-$mode\" class=\"btn $kind\">" . self::esc($a['title']) . "</button><button type=\"button\" class=\"$b[button]\" {$b['data']}dismiss=\"modal\">$t[cancel]</button></div>", $b, $t);
			}
		}
		return $html;
	}

	private function hasBody(string $mode): bool
	{
		return !empty($this->fields[$mode]) || ($mode !== 'add' && $this->children);
	}

	private function heading(string $mode, array $t): string
	{
		return $t[['add' => 'new_title', 'edit' => 'edit_title', 'view' => 'view_title'][$mode]];
	}

	/** The fields stand in a <form> of their own; linked tables stand beside it, because they have forms too */
	private function body(string $mode, array $b, array $t): string
	{
		$fields = [];
		foreach ($this->fields[$mode] ?? [] as $f) {
			$fields[$f['tab']] = ($fields[$f['tab']] ?? '') . $this->input($f, $mode, $b, $t);
		}
		$children = [];
		foreach (in_array($mode, ['edit', 'view'], true) ? $this->children : [] as $name => $c) {
			$children[$c['tab']][$name] = self::esc($c['title']);
		}
		$action = str_starts_with($mode, 'act-');
		$tabs = $action ? [] : array_filter($this->tabs, fn($i) => isset($fields[$i]) || isset($children[$i]), ARRAY_FILTER_USE_KEY);
		$bar = '';
		if (count($tabs) > 1) {
			foreach ($tabs as $i => $tab) {
				$bar .= "<button type=\"button\" role=\"tab\" id=\"$this->id-tab-$mode-$i\" data-tab=\"$i\" aria-selected=\"false\">" . ($tab['icon'] !== '' ? '<i class="fa fa-' . self::esc($tab['icon']) . '" aria-hidden="true"></i> ' : '') . self::esc($tab['title']) . '<span class="dt-tab-errors" hidden></span></button>';
			}
			$bar = "<div class=\"dt-tabs\" role=\"tablist\">$bar</div>";
		}
		$pane = fn(int $i, string $html, string $class = '') => "<div class=\"$class\" data-pane=\"$i\"" . ($bar ? " role=\"tabpanel\" aria-labelledby=\"$this->id-tab-$mode-$i\"" : '') . ">$html</div>";
		$html = '';
		foreach ($fields as $i => $inputs) {
			$html .= $pane($i, $inputs, 'dt-fields');
		}
		$form = "<form class=\"dt-form\" id=\"$this->id-fields-$mode\" novalidate autocomplete=\"off\"><div class=\"dt-error-top\" role=\"alert\" hidden></div>$html</form>";
		$rest = '';
		foreach ($action || $mode === 'add' ? [] : $this->tabs as $i => $tab) {
			$buttons = '';
			foreach (array_intersect_key($this->actions, array_flip($tab['actions'])) as $a) {
				$buttons .= "<button type=\"button\" class=\"$b[button]\" data-act=\"$a[name]\"><i class=\"fa fa-" . self::esc($a['icon']) . '" aria-hidden="true"></i> ' . self::esc($a['title']) . '</button>';
			}
			$rest .= $buttons ? $pane($i, $buttons, 'dt-tab-actions') : '';
		}
		foreach ($children as $i => $list) {
			$pills = '';
			foreach (count($list) > 1 ? $list : [] as $name => $title) {
				$pills .= "<button type=\"button\" data-show=\"$name\" aria-pressed=\"false\">$title</button>";
			}
			$rest .= $pane($i, ($pills ? "<div class=\"dt-pills\">$pills</div>" : '') . implode('', array_map(fn($name) => "<div class=\"dt-child\" data-child=\"$name\" hidden></div>", array_keys($list))));
		}
		return $bar . $form . $rest;
	}

	private function foot(string $mode, array $b, array $t, string $leave): string
	{
		$more = $mode !== 'add' && array_filter($this->actions, fn($a) => $a['menu']) ? "<button type=\"button\" class=\"$b[button] dt-end-side\" data-dt=\"more\" aria-haspopup=\"menu\"><i class=\"fa fa-ellipsis-h\" aria-hidden=\"true\"></i> $t[more]</button>" : '';
		$main = $mode === 'view' ? ($this->allow['edit'] ? "<button type=\"button\" class=\"btn btn-primary\" data-dt=\"to-edit\"><i class=\"fa fa-pencil\" aria-hidden=\"true\"></i> $t[edit]</button>" : '')
			: "<button type=\"submit\" form=\"$this->id-fields-$mode\" class=\"btn btn-primary\">$t[save]</button>";
		return ($mode === 'view' ? '' : "<div class=\"dt-unsaved\" role=\"alert\" hidden><b>$t[unsaved]</b><button type=\"button\" class=\"btn btn-danger\" data-dt=\"discard\">$t[discard]</button><button type=\"button\" class=\"$b[button]\" data-dt=\"stay\">$t[stay]</button></div>")
			. "<div class=\"dt-end\">$main$leave$more</div>";
	}

	private function askWindow(array $b, array $t): string
	{
		return $this->window('ask', $t['confirm'], "<p class=\"dt-question\"></p><p class=\"dt-ask-note\">$t[delete_note]</p><div class=\"dt-error-top\" role=\"alert\" hidden></div>",
			"<div class=\"dt-end\"><button type=\"button\" class=\"btn btn-danger\" data-dt=\"yes\"></button><button type=\"button\" class=\"$b[button]\" {$b['data']}dismiss=\"modal\">$t[cancel]</button></div>", $b, $t);
	}

	private function window(string $name, string $title, string $body, string $foot, array $b, array $t, string $size = ''): string
	{
		return "<div class=\"modal fade dt-window\" id=\"$this->id-$name\" tabindex=\"-1\" role=\"dialog\" aria-labelledby=\"$this->id-$name-title\"><div class=\"modal-dialog $size\" role=\"document\"><div class=\"modal-content\">"
			. "<div class=\"modal-header\"><h2 class=\"modal-title\" id=\"$this->id-$name-title\">$title</h2><button type=\"button\" class=\"{$b['close'][0]}\" {$b['data']}dismiss=\"modal\" aria-label=\"$t[close]\">{$b['close'][1]}</button></div>"
			. "<div class=\"modal-body\">$body</div><div class=\"modal-footer\">$foot</div></div></div></div>";
	}

	private function input(array $f, string $mode, array $b, array $t): string
	{
		$id = "$this->id-$mode-$f[name]";
		$text = $mode === 'view' || $f['type'] === 'label';
		$wide = $f['wide'] || in_array($f['type'], ['textarea', 'editor', 'choices', 'image'], true) || (!$text && $f['type'] === 'text' && ($f['max'] === null || $f['max'] > 100));
		$help = $f['help'] !== '' ? '<small>' . self::esc($f['help']) . '</small>' : '';
		if ($text) {
			return '<div class="dt-field' . ($wide ? ' is-wide' : '') . "\" data-field=\"$f[name]\"><span class=\"dt-name\">" . self::esc($f['title']) . "</span><div class=\"dt-text\" data-text=\"$f[name]\"" . ($f['ltr'] ? ' dir="ltr"' : ' dir="auto"') . "></div>$help</div>";
		}
		if ($f['type'] === 'choices') { // a group of boxes; the script joins them to a list
			$boxes = implode('', array_map(fn($value, $title) => "<label><input type=\"checkbox\" name=\"$f[name]\" value=\"" . self::esc((string) $value) . "\" aria-describedby=\"$id-error\"> <span dir=\"auto\">" . self::esc((string) $title) . '</span></label>', array_keys($f['options']), $f['options']));
			return "<div class=\"dt-field is-wide\" data-field=\"$f[name]\"><span class=\"dt-name\" id=\"$id-name\">" . self::esc($f['title']) . ($f['required'] ? ' <span class="dt-star" aria-hidden="true">*</span>' : '')
				. "</span><div class=\"dt-choices\" role=\"group\" aria-labelledby=\"$id-name\">$boxes</div>$help<div class=\"dt-error\" id=\"$id-error\" hidden></div></div>";
		}
		if ($f['type'] === 'image') {
			return "<div class=\"dt-field is-wide\" data-field=\"$f[name]\"><label for=\"$id-file\">" . self::esc($f['title']) . ($f['required'] ? ' <span class="dt-star" aria-hidden="true">*</span>' : '') . "</label><div class=\"dt-image\"><input type=\"hidden\" id=\"$id\" name=\"$f[name]\"><img alt=\"\" hidden>"
				. "<input type=\"file\" class=\"form-control\" id=\"$id-file\" data-image=\"$f[name]\" accept=\"image/jpeg,image/png,image/webp,image/gif\" aria-describedby=\"$id-error\"><button type=\"button\" class=\"$b[button]\" data-image-off=\"$f[name]\" hidden><i class=\"fa fa-times\" aria-hidden=\"true\"></i> $t[picture_remove]</button></div>$help<div class=\"dt-error\" id=\"$id-error\" hidden></div></div>";
		}
		$more = "id=\"$id\" name=\"$f[name]\" aria-describedby=\"$id-error\"" . ($f['readonly'] ? ' readonly' : '') . ($f['required'] ? ' required' : '') . ($f['ltr'] ? ' dir="ltr"' : '');
		$long = $f['max'] === null ? '' : " maxlength=\"$f[max]\"";
		$input = match ($f['type']) {
			'textarea' => "<textarea class=\"form-control\" rows=\"5\" $more$long></textarea>",
			'editor' => "<textarea class=\"form-control\" rows=\"10\" data-editor $more></textarea>",
			'select' => "<select class=\"$b[select]\" $more>" . ($f['required'] ? '' : '<option value=""></option>') . $this->options($f['options']) . '</select>',
			'switch' => "<label class=\"dt-switch\"><input type=\"checkbox\" role=\"switch\" $more><span></span></label>",
			'number' => "<input type=\"number\" class=\"form-control\" step=\"$f[step]\"" . ($f['min'] === null ? '' : " min=\"$f[min]\"") . ($f['max'] === null ? '' : " max=\"$f[max]\"") . " $more>",
			'lookup' => "<div class=\"dt-lookup\"><input type=\"text\" class=\"form-control\" role=\"combobox\" aria-expanded=\"false\" aria-autocomplete=\"list\" aria-controls=\"$id-list\" autocomplete=\"off\" placeholder=\"$t[lookup]\" $more><ul id=\"$id-list\" role=\"listbox\" hidden></ul></div>",
			'password' => "<input type=\"password\" class=\"form-control\" autocomplete=\"new-password\" $more$long>",
			'datetime' => "<input type=\"datetime-local\" class=\"form-control\" $more>",
			default => "<input type=\"$f[type]\" class=\"form-control\" $more" . (in_array($f['type'], ['text', 'email', 'url'], true) ? $long : '') . '>',
		};
		return '<div class="dt-field' . ($wide ? ' is-wide' : '') . "\" data-field=\"$f[name]\"><label for=\"$id\">" . self::esc($f['title']) . ($f['required'] ? ' <span class="dt-star" aria-hidden="true">*</span>' : '') . "</label>$input"
			. "$help<div class=\"dt-error\" id=\"$id-error\" hidden></div></div>";
	}

	private function options(array $options): string
	{
		return implode('', array_map(fn($value, $text) => '<option value="' . self::esc((string) $value) . '">' . self::esc((string) $text) . '</option>', array_keys($options), $options));
	}

	private function buttons(): array
	{
		return array_keys(array_filter(['view' => $this->allow['view'] && $this->hasBody('view'), 'edit' => $this->allow['edit'] && $this->hasBody('edit'), 'copy' => $this->allow['copy'] && $this->hasBody('add'), 'delete' => $this->allow['delete']] + array_map(fn() => true, $this->actions)));
	}

	/** What DataTable.js needs to know */
	private function config(bool $many): array
	{
		// lists as [value, text] pairs: an object would lose their order
		$pairs = fn(array $options) => array_map(fn($value, $text) => [(string) $value, (string) $text], array_keys($options), $options);
		$pick = fn(array $x, string ...$names) => array_intersect_key($x, array_flip($names));
		$modes = [];
		foreach ($this->fields + array_fill_keys(self::MODES, []) as $mode => $fields) {
			$modes[$mode] = ['open' => $this->open[$mode] ?? 'modal', 'fields' => array_values(array_map(fn($f) => ['default' => $f['default'] === null ? '' : (string) $f['default']] + $pick($f, 'name', 'type', 'unique', 'html'), $fields))];
		}
		return ['id' => $this->id, 'theme' => $this->theme, 'parent' => $this->parent, 'bootstrap' => $this->bootstrap, 'csrf' => self::code(), 'csrfField' => self::codeField(), 'token' => self::given('token'), 'assets' => self::given('assets'), 'site' => self::given('site'), 'pictures' => (bool) self::given('uploads'), 'many' => $many, 'buttons' => $this->buttons(),
			'address' => $this->address(), 'size' => $this->size, 'sizes' => self::SIZES, 'order' => $this->order, 'texts' => $this->texts, 'modes' => $modes,
			'columns' => array_values(array_map(fn($c) => ['options' => $pairs($c['options'])] + $pick($c, 'name', 'title', 'type', 'sort', 'edit', 'html', 'hidden', 'align'), $this->columns)),
			'filters' => array_values(array_map(fn($f) => ['options' => $pairs($f['options'])] + $pick($f, 'name', 'title', 'type'), $this->filters)),
			'actions' => array_map(fn($a) => ['form' => isset($this->fields["act-$a[name]"])] + $pick($a, 'title', 'icon', 'ask', 'menu', 'url', 'danger'), $this->actions)];
	}

	/** Styles and scripts, each once also with several tables. "defer" lets a jQuery at the end of the page load first. */
	private function assets(array $b): string
	{
		$url = fn(string $file) => self::esc(self::given('assets') . "$file?v=" . filemtime(__DIR__ . "/../assets/$file"));
		$html = self::$assets ? '' : '<link rel="stylesheet" href="' . $url("$b[style].css") . '">'
			. implode('', array_map(fn($f) => '<script defer src="' . $url($f) . '"></script>', ['jquery.dataTables.min.js', "$b[style].js", 'DataTable.js']));
		foreach (array_diff(['base', $this->theme], self::$assets) as $style) {
			self::$assets[] = $style;
			$html .= '<style>' . file_get_contents(self::styleFile($style)) . '</style>';
		}
		return $html;
	}

	private static function styleFile(string $style): string
	{
		foreach ($style === 'base' ? [] : self::styleFolders() as $folder) {
			if (is_file("$folder/$style.css")) {
				return "$folder/$style.css";
			}
		}
		return __DIR__ . '/../resources/styles/base.css';
	}

	private function rightToLeft(): bool
	{
		return $this->texts['direction'] === 'rtl';
	}

	private static function esc(string $text): string
	{
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
	}
}
