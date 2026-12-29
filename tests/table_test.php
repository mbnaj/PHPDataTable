<?php
// The library without a browser: lists, forms, pictures, exports. Runs on the database of DT_DSN, see tests/run.php.
use Mbnaj\DataTable\DataTable;

$db = test_db();
$root = str_replace('\\', '/', sys_get_temp_dir()) . '/dt_editor_' . bin2hex(random_bytes(4));
$arabic = require dirname(__DIR__) . '/resources/language/ar.php';
DataTable::setup($db->raw, assets: '/assets/', language: 'ar', uploads: ["$root/uploads/editor", '/uploads/editor/'], driver: $db->declared);
$fill = function () use ($db) {
	make_tables($db);
	foreach ([['50% off', 'a', '5', 3, 1], ['under_score', 'b', '20.50', 1, 0], ["O'Neil \"x\"", 'a', '7', 2, 1], ['خصم خاص', null, '100', 2, 1], ['=1+1', 'b', '-3', 9, 0]] as $i => $r) {
		$db->query('insert into tbldt (name,kind,price,sortkey,active,made) values (?,?,?,?,?,?)', [...$r, '2026-01-0'.($i + 1).' 10:00:00']);
	}
};
$make = fn(array $allow = ['add' => true, 'edit' => true, 'delete' => true, 'export' => true]) => DataTable::make('tbldt')
	->allow(...$allow)
	->join('left join tbldt_kinds k on k.kind=t.kind')
	->column('name', 'Name', search: true)
	->column('label', 'Kind', sql: 'k.label', search: true)
	->column('price', 'Price', type: 'number')
	->column('sortkey', 'Order', type: 'number', edit: true)
	->column('active', 'Active', type: 'switch', edit: true)
	->column('secret', 'Hidden', sql: 't.body', sort: false)
	->filter('name', 'Name')
	->filter('price', 'Price', 'number')
	->filter('active', 'Active', 'select', [1 => 'Yes', 0 => 'No'])
	->filter('made', 'Made', 'date')
	->field('name', 'Name', required: true, max: 20, unique: true)
	->field('kind', 'Kind', 'select', options: ['a' => 'Alpha', 'b' => 'Beta'])
	->field('price', 'Price', 'number', min: 0, step: 0.01)
	->field('sortkey', 'Order', 'number', default: 0)
	->field('active', 'Active', 'switch', default: 1)
	->field('body', 'Body', 'editor')
	->orderBy('sortkey');
$names = fn(array $q) => array_column($make()->rows($q)['rows'], 'name');
$fill();

test('the default order, pages and counts', function () use ($make, $names) {
	same(['under_score', "O'Neil \"x\"", 'خصم خاص', '50% off', '=1+1'], $names([]));
	$r = $make()->rows(['page' => 1, 'size' => 10]);
	same([5, 5, ['1', '2', '3', '4', '5']], [$r['total'], $r['found'], (function ($ids) { sort($ids); return $ids; })(array_map('strval', array_column($r['rows'], '_id')))]);
	same([], $names(['page' => 2]));
	foreach ([['size' => 3], ['size' => -1], ['size' => 'x'], ['page' => -5], ['page' => ['a']]] as $bad) {
		same(5, count($names($bad)), json_encode($bad));
	}
});

test('only the columns of the page can be used for the order', function () use ($names) {
	same('=1+1', $names(['sort' => 'price', 'dir' => 'asc'])[0]);
	same('خصم خاص', $names(['sort' => 'price', 'dir' => 'desc'])[0]);
	foreach (['id', 'secret', 'body', 'price;drop table tbldt', 'k.label', ['x']] as $sort) {
		same('under_score', $names(['sort' => $sort, 'dir' => 'desc; --'])[0]);
	}
});

test('the search takes every sign as typed', function () use ($names, $make) {
	same(['50% off'], $names(['search' => '50%']));
	same(['under_score'], $names(['search' => 'r_s']));
	same([], $names(['search' => '%%']));
	same(["O'Neil \"x\""], $names(['search' => "O'Neil"]));
	same(['خصم خاص'], $names(['search' => 'خصم']));
	same(['under_score', '=1+1'], $names(['search' => 'Beta'])); // a joined column
	same([5, 1], [$make()->rows(['search' => '50%'])['total'], $make()->rows(['search' => '50%'])['found']]);
	same(5, count($names(['search' => ['x']])));
});

test('filters with their operators', function () use ($names) {
	$f = fn(string $name, string $op, $value) => $names(['filters' => [$name => ['op' => $op, 'value' => $value]]]);
	same(['50% off'], $f('name', 'starts', '50%'));
	same([], $f('name', 'is', '50'));
	same(['under_score', 'خصم خاص'], $f('price', 'min', '20.5'));
	same(["O'Neil \"x\"", '50% off', '=1+1'], $f('price', 'max', '7'));
	same(['under_score', '=1+1'], $f('active', 'is', '0'));
	same(['under_score'], $f('made', 'is', '2026-01-02'));
	same(['under_score', '50% off'], $f('made', 'max', '2026-01-02'));
	same(['خصم خاص', '=1+1'], $f('made', 'min', '2026-01-04'));
	foreach ([['price', 'is', 'x'], ['active', 'is', '7'], ['made', 'is', '2026-02-31'], ['made', 'is', 'x'], ['body', 'is', 'x'], ['name', 'or 1=1', 'x'], ['name', 'has', ['x']], ['name', 'has', '']] as $bad) {
		same(5, count($f(...$bad)), json_encode($bad));
	}
	same(['50% off'], $names(['filters' => ['name' => ['op' => 'has', 'value' => 'o'], 'price' => ['op' => 'max', 'value' => '6'], 'active' => ['op' => 'is', 'value' => '1']]]));
});

test('a fixed condition cannot be left', function () use ($db, $make) {
	$t = fn() => $make()->where('t.kind=?', ['a']);
	same([2, 2], [$t()->rows([])['total'], $t()->rows(['search' => ''])['found']]);
	same(0, $t()->rows(['search' => 'خصم'])['found']);
	$other = $db->query("select id from tbldt where kind='b' limit 1")[0]['id'];
	same(null, $t()->row($other));
	same(false, $t()->save($other, ['name' => 'taken'])['ok']);
	same(false, $t()->delete([$other])['ok']);
});

test('saving checks every field and keeps the others', function () use ($db, $make, $fill) {
	$t = $make();
	$r = $t->save(null, ['name' => ' ', 'kind' => 'z', 'price' => '-1', 'sortkey' => '1.5', 'active' => '1', 'id' => 99]);
	same([false, ['name', 'kind', 'price', 'sortkey']], [$r['ok'], array_keys($r['errors'])]);
	same(['name'], array_keys($t->save(null, ['name' => str_repeat('ع', 21)])['errors']));
	same([], $t->save(null, ['name' => str_repeat('ع', 20)])['errors'] ?? []);
	same(['name'], array_keys($t->save(null, ['name' => '50% off'])['errors'])); // unique
	same(['name'], array_keys($t->save(null, ['name' => ['x']])['errors']));
	$r = $t->save(null, ['name' => 'New <b> update char', 'kind' => 'b', 'price' => '1.25', 'body' => '<p>نص</p>', 'made' => '2000-01-01', 'evil' => 1]);
	$row = $db->query('select * from tbldt where id=?', [$r['id']])[0];
	same(['New <b> update char', 'b', '1.25', '0', '1', '<p>نص</p>', null], [$row['name'], $row['kind'], money($row['price']), (string) $row['sortkey'], (string) $row['active'], $row['body'], $row['made']]);
	ok($t->save($r['id'], ['name' => 'New <b> update char', 'price' => '2'])['ok'], 'its own name is not a repetition');
	same(['2.00', 'b'], [money($db->query('select price from tbldt where id=?', [$r['id']])[0]['price']), $t->row($r['id'])['kind']]);
	ok($t->save($r['id'], ['kind' => ''])['ok']);
	same(null, $db->query('select kind from tbldt where id=?', [$r['id']])[0]['kind']);
	same(false, $t->save('999', ['name' => 'nobody'])['ok']);
	$fill();
});

test('an editor without text is empty, and a text that does not fit is refused', function () use ($make) {
	$t = $make()->field('body', 'Body', 'editor', required: true);
	$t->save('1', ['body' => '<p>text</p>']);
	foreach (['', '<p><br></p>', '<p>&nbsp; </p>'] as $empty) {
		same(['body'], array_keys($t->save('1', ['body' => $empty])['errors']));
	}
	ok($t->save('1', ['body' => '<p><img src="x.png"></p>'])['ok']);
	same(['body'], array_keys($t->save('1', ['body' => str_repeat('ع', 40000)])['errors']));
});

test('inline changes: only the columns made for it, with the check of their field', function () use ($make, $db) {
	$t = $make();
	ok($t->set('1', 'sortkey', '7')['ok']);
	ok($t->set('1', 'active', '0')['ok']);
	same(['7', '0'], array_map('strval', array_values($db->query('select sortkey, active from tbldt where id=1')[0])));
	foreach ([['name', 'x'], ['price', '1'], ['sortkey', 'x'], ['active', '5'], ['id', '9'], ['nothing', '1']] as [$name, $value]) {
		same(false, $t->set('1', $name, $value)['ok'], $name);
	}
});

test('permissions and conditions of a row', function () use ($make, $db) {
	$t = $make(['add' => false, 'edit' => false, 'delete' => false, 'export' => false]);
	same([false, false, false, false], [$t->save(null, ['name' => 'x'])['ok'], $t->save('1', ['name' => 'x'])['ok'], $t->set('1', 'active', '1')['ok'], $t->delete(['1'])['ok']]);
	same([], $t->rows([])['rows'][0]['_can']);
	$t = $make()->only('delete', fn(array $row) => $row['active'] == 0);
	$can = array_column($t->rows([])['rows'], '_can', '_id');
	same([['edit'], ['edit', 'delete']], [$can[3], $can[2]]);
	same(false, $t->delete(['2', '3'])['ok']); // all or nothing
	same(5, $t->rows([])['total']);
});

test('hooks around saving and deleting; a refusal changes nothing', function () use ($make, $db, $fill) {
	$seen = [];
	$t = $make()->on('beforeSave', function (array $v, ?array $old) use (&$seen) {
		$seen[] = $old ? 'edit' : 'add';
		return ($v['name'] ?? '') === 'no' ? 'Refused' : $v + ['made' => '2026-05-05 00:00:00'];
	})->on('afterSave', function (string $id, array $v, ?array $old) use (&$seen) {
		$seen[] = "saved $id";
		if (($v['name'] ?? '') === 'crash') {
			throw new RuntimeException('after');
		}
	})->on('beforeDelete', fn(array $row) => $row['name'] === 'under_score' ? 'Keep it' : null)->on('afterDelete', function (array $row) use (&$seen) {
		$seen[] = "deleted $row[id]";
	});
	same('Refused', $t->save(null, ['name' => 'no'])['msg']);
	$id = $t->save(null, ['name' => 'yes'])['id'];
	same('2026-05-05 00:00:00', $db->query('select made from tbldt where id=?', [$id])[0]['made']);
	same(false, $t->save(null, ['name' => 'crash'])['ok']);
	same([], $db->query("select id from tbldt where name in ('no','crash')"));
	same('Keep it', $t->delete(['1', '2'])['msg']);
	same(6, $t->rows([])['total']);
	same([true, 1], [$t->delete([(string) $id, (string) $id])['ok'], $t->delete(['1'])['count']]);
	ok(in_array("saved $id", $seen, true) && in_array("deleted $id", $seen, true));
	foreach ([[], [['a']], ['999']] as $bad) {
		same(false, $t->delete($bad)['ok']);
	}
	$fill();
});

test('own actions for a row and for many', function () use ($make, $db) {
	$t = $make()->action('off', 'Switch off', 'power-off', fn(array $row) => $db->query('update tbldt set active=0 where id=?', [$row['id']]) ? null : 'no', when: fn(array $row) => $row['active'] == 1, many: true);
	same(['edit', 'delete', 'off'], array_column($t->rows([])['rows'], '_can', '_id')[1]);
	ok($t->act('off', ['1', '3'])['ok']);
	same(false, $t->act('off', ['1'])['ok']);
	same(false, $t->act('nothing', ['1'])['ok']);
	same(1, $t->rows(['filters' => ['active' => ['op' => 'is', 'value' => '1']]])['found']);
});

test('a column may be shown by a function, as text or as HTML', function () use ($make) {
	$r = $make()->column('price', 'Price', show: fn($v, $row) => "<i>$v</i> $row[name]", html: true)->rows(['search' => '50%'])['rows'][0];
	same('<i>5.00</i> 50% off', preg_replace_callback('/(?<=<i>)[\d.]+/', fn($m) => money($m[0]), $r['price']));
});

test('the export holds all found rows, with words for values and without formulas', function () use ($make) {
	$t = $make();
	$csv = $t->csv(['search' => 'Beta']);
	ok(str_starts_with($csv, "\xEF\xBB\xBF"));
	$rows = array_map(fn($l) => str_getcsv($l, escape: ''), explode("\n", trim(substr($csv, 3))));
	same(['Name', 'Kind', 'Price', 'Order', 'Active', 'Hidden'], $rows[0]);
	same([['under_score', 'Beta', '20.50'], ["'=1+1", 'Beta', '-3.00']], array_map(fn($r) => [$r[0], $r[1], money($r[2])], array_slice($rows, 1)));
	same('لا', $rows[1][4]);
	$file = tempnam(sys_get_temp_dir(), 'dt');
	file_put_contents($file, $t->xlsx([]));
	$zip = new ZipArchive();
	ok($zip->open($file) === true);
	$sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
	$zip->close();
	unlink($file);
	ok(!str_contains($sheet, '<f>') && str_contains($sheet, 'خصم خاص') && substr_count($sheet, '<row ') === 6);
});

test('pictures are made again under a new name; anything else is refused', function () use ($make, $root) {
	$t = $make();
	$made = [];
	$file = function (callable $write): string {
		$name = tempnam(sys_get_temp_dir(), 'dt');
		$write($name);
		return $name;
	};
	$picture = imagecreatetruecolor(2400, 100);
	foreach (['imagejpeg' => 'jpg', 'imagepng' => 'png', 'imagewebp' => 'webp'] as $write => $ext) {
		$f = $file(fn($n) => $write($picture, $n));
		file_put_contents($f, '<?php echo 1; ?>', FILE_APPEND);
		$r = $t->picture($f, filesize($f));
		ok($r['ok'] && preg_match("~uploads/editor/\d{4}-\d\d/[0-9a-f]{32}\.$ext\z~", $r['url'], $m), json_encode($r));
		$made[] = "$root/$m[0]";
		ok(!str_contains(file_get_contents(end($made)), '<?php'), 'the content was copied');
		same(1600, getimagesize(end($made))[0]);
		unlink($f);
	}
	ok(is_file("$root/uploads/editor/.htaccess"));
	foreach (['<svg xmlns="http://www.w3.org/2000/svg"></svg>', '<?php echo 1;', '', 'GIF89a'] as $text) {
		$f = $file(fn($n) => file_put_contents($n, $text));
		same(false, $t->picture($f, strlen($text))['ok'], $text);
		unlink($f);
	}
	same(false, $t->picture($made[0], 50 * 1048576)['ok']);
	same(false, $make(['add' => false, 'edit' => false, 'delete' => false, 'export' => false])->picture($made[0], 10)['ok']);
	array_map('unlink', $made);
	array_map('unlink', ["$root/uploads/editor/.htaccess"]);
	array_map('rmdir', [dirname($made[0]), "$root/uploads/editor", "$root/uploads", $root]);
});

test('the page for both versions of Bootstrap', function () use ($make) {
	foreach ([3 => ['data-toggle="dropdown"', 'dataTables.bootstrap.min'], 5 => ['data-bs-toggle="dropdown"', 'dataTables.bootstrap5.min']] as $version => $marks) {
		(new ReflectionProperty(DataTable::class, 'assets'))->setValue(null, []); // as a new request
		$html = DataTable::make('tbldt', bootstrap: $version)->allow(add: true, edit: true)->title('<Tests>')->column('name', '"Name"')->field('name', 'Name <b>')->run();
		foreach ($marks as $mark) {
			ok(str_contains($html, $mark), "$version: $mark");
		}
		ok(str_contains($html, '&lt;Tests&gt;') && str_contains($html, 'Name &lt;b&gt;') && !str_contains($html, '<Tests>'));
	}
	ok(!str_contains(DataTable::make('tbldt', bootstrap: 5)->column('name', 'N')->run(), 'data-toggle='));
});

test('the look: a theme of styles/, written into the page once', function () {
	$new = fn() => (new ReflectionProperty(DataTable::class, 'assets'))->setValue(null, []);
	foreach (['default', 'blue', 'x-blue', 'gray', 'x-gray', 'green', 'x-green', 'pink', 'x-graphite', 'x-modern'] as $theme) {
		$new();
		$html = DataTable::make('tbldt')->theme($theme)->column('name', 'N')->run();
		ok(in_array($theme, DataTable::themes(), true) && str_contains($html, ".dt.dt-$theme{") && str_contains($html, "class=\"dt dt-$theme ") && substr_count($html, '<style>') === 2, $theme);
	}
	ok(!str_contains($again = DataTable::make('tbldt')->theme('x-modern')->run(), '<style>') && !str_contains($again, '<script'), 'a second table brings nothing again');
	ok(substr_count(DataTable::make('tbldt')->theme('pink')->run(), '<style>') === 1, 'another theme brings its own colours');
	foreach (['../x', 'base', 'nothing', ''] as $bad) {
		ok(str_contains(DataTable::make('tbldt')->theme($bad)->run(), 'class="dt dt-default '), $bad);
	}
	same(false, in_array('base', DataTable::themes(), true));
});

test('a linked table looks like its parent', function () {
	$child = fn(string $own = '') => DataTable::make('tbldt_kinds', 'kind')->theme('blue')->allow(view: true)->child('items', 'I', 'kind', fn() => $own === '' ? DataTable::make('tbldt') : DataTable::make('tbldt')->theme($own))->childOf('items', 'a')->run();
	ok(str_contains($child(), 'dt dt-blue ') && str_contains($child('green'), 'dt dt-green '));
});

test('every theme can be read', function () {
	$light = function (string $hex): float {
		$hex = ltrim($hex, '#');
		$rgb = array_map(fn($x) => hexdec($x) / 255, str_split(strlen($hex) === 3 ? preg_replace('/./', '$0$0', $hex) : $hex, 2));
		[$r, $g, $b] = array_map(fn($x) => $x <= .04045 ? $x / 12.92 : (($x + .055) / 1.055) ** 2.4, $rgb);
		return .2126 * $r + .7152 * $g + .0722 * $b;
	};
	foreach (array_diff(DataTable::themes(), ['default']) as $theme) {
		preg_match_all('/--dt-([\w-]+):(#\w+);/', file_get_contents(dirname(__DIR__) . "/resources/styles/$theme.css"), $m);
		$v = array_combine($m[1], $m[2]);
		foreach ([['head-text', 'head'], ['text', 'odd'], ['text', 'hover'], ['text', 'picked'], ['soft', 'surface'], ['strong', 'surface'], ['bar-text', 'bar'], ['tab-text', 'tab']] as [$text, $back]) {
			$x = [$light($v[$text]), $light($v[$back])];
			ok(($c = (max($x) + .05) / (min($x) + .05)) >= 4.5, "$theme: $text on $back is ".round($c, 2));
		}
	}
});

test('a field that was empty before it became required does not stop other changes', function () use ($db, $fill) {
	$fill();
	$t = DataTable::make('tbldt')->allow(edit: true)->field('name', 'Name', required: true)->field('kind', 'Kind', required: true);
	$id = (string) $db->query('select id from tbldt where kind is null')[0]['id'];
	same(true, $t->save($id, ['name' => 'New name', 'kind' => ''])['ok']);
	same(['kind'], array_keys($t->save((string) $db->query("select id from tbldt where kind='b'")[0]['id'], ['kind' => ''])['errors'] ?? []), 'a value may not be taken away');
});

test('mistakes of the page are found at once', function () {
	foreach ([fn() => DataTable::make('a b'), fn() => DataTable::make('tbldt', 'id;'), fn() => DataTable::make('tbldt', bootstrap: 4), fn() => DataTable::make('tbldt')->field('x', 'X', 'magic'), fn() => DataTable::make('tbldt')->column('a-b', 'X'), fn() => DataTable::make('tbldt')->filter('x', 'X', 'select')] as $i => $bad) {
		$failed = false;
		try {
			$bad();
		} catch (InvalidArgumentException $e) {
			$failed = true;
		}
		ok($failed, "mistake $i");
	}
});

test('each mode has its own fields', function () use ($make, $db, $fill) {
	$fill();
	$t = DataTable::make('tbldt')->allow(add: true, edit: true, view: true)
		->field('name', 'Name', required: true)
		->field('kind', 'Kind', 'select', options: ['a' => 'Alpha', 'b' => 'Beta'], in: ['add', 'view'])
		->field('price', 'Price', 'number', step: 0.01, in: ['add', 'edit'])
		->field('price', 'Price', 'label', show: fn($v, $row) => "$$v ($row[name])", in: ['view'])
		->field('body', 'Secret', 'password', in: ['edit']);
	$db->query("update tbldt set body='hash' where id=1");
	$edit = $t->open('edit', '1');
	same([true, ['name' => '50% off', 'price' => '5.00', 'body' => '']], [$edit['ok'], array_replace($edit['values'], ['price' => money($edit['values']['price'])])]);
	$view = $t->open('view', '1');
	$view['texts']['price'] = preg_replace_callback('/(?<=\$)[\d.]+/', fn($m) => money($m[0]), $view['texts']['price']);
	same([['name' => '50% off', 'kind' => 'Alpha', 'price' => '$5.00 (50% off)'], []], [$view['texts'], $view['values']]);
	ok($t->save('1', ['name' => 'x', 'kind' => 'b', 'price' => '6'])['ok']);
	same(['x', 'a', '6.00'], array_values(array_replace($x = $db->query('select name, kind, price from tbldt where id=1')[0], ['price' => money($x['price'])])), 'kind is not a field of edit');
	$id = $t->save(null, ['name' => 'y', 'kind' => 'b'])['id'];
	same('b', $db->query('select kind from tbldt where id=?', [$id])[0]['kind']);
	same([false, false, false], [$t->open('edit', '999')['ok'], $t->open('magic', '1')['ok'], $make()->open('view', '1')['ok']]);
	same(false, DataTable::make('tbldt')->allow(view: true)->field('name', 'N')->open('edit', '1')['ok']);
	$fill();
});

test('a value that nobody changed is not checked again', function () use ($make, $db, $fill) {
	$db->query("update tbldt set kind='old', price=-3 where id=1");
	ok($make()->save('1', ['name' => 'new name', 'kind' => 'old', 'price' => (string) $db->query('select price from tbldt where id=1')[0]['price']])['ok']);
	same(['kind'], array_keys($make()->save('1', ['kind' => 'other'])['errors']));
	$fill();
});

test('a password arrives as typed', function () use ($db, $fill) {
	$t = DataTable::make('tbldt')->allow(edit: true)->field('body', 'P', 'password');
	ok($t->save('1', ['body' => ' <a> '])['ok']);
	same(' <a> ', $db->query('select body from tbldt where id=1')[0]['body']);
	$fill();
});

test('a field that searches another table', function () use ($db, $fill) {
	$t = DataTable::make('tbldt')->allow(add: true, edit: true)->field('kind', 'Kind', 'lookup', lookup: fn(string $term, string $id) => array_map('array_values',
		$db->query('select kind, label from tbldt_kinds where ' . ($id !== '' ? 'kind=?' : "lower(label) like ?") . ' limit 20', [$id !== '' ? $id : "%$term%"])));
	same([['b', 'Beta']], $t->lookup('edit', 'kind', 'bet')['items']);
	same(false, $t->lookup('edit', 'name', 'x')['ok']);
	same('Alpha', $t->open('edit', '1')['texts']['kind']);
	ok($t->save('1', ['kind' => 'b'])['ok']);
	same(['kind'], array_keys($t->save('1', ['kind' => 'zzz'])['errors']));
	ok($t->save('1', ['kind' => ''])['ok']);
	$fill();
});

test('a field with several choices keeps them as a list', function () use ($db, $fill) {
	$t = DataTable::make('tbldt')->allow(add: true, edit: true, view: true)->field('name', 'Name')
		->field('body', 'Packages', 'choices', options: ['4' => 'Four', '7' => 'Seven', '12' => '<Twelve>'], help: 'Empty: all');
	$saved = fn() => $db->query('select body from tbldt where id=1')[0]['body'];
	ok($t->save('1', ['body' => '12,4,4'])['ok']);
	same('4,12', $saved()); // each once, in the order of the options
	same('Four, <Twelve>', $t->open('view', '1')['texts']['body']);
	same('4,12', $t->open('edit', '1')['values']['body']);
	foreach (['5', '4,5', '4;7', ['4']] as $bad) {
		same(['body'], array_keys($t->save('1', ['body' => $bad])['errors']), json_encode($bad));
	}
	ok($t->save('1', ['body' => ''])['ok']);
	same(['', ''], [$saved(), $t->open('view', '1')['texts']['body']]);
	$html = $t->run();
	ok(preg_match_all('/<input type="checkbox" name="body" value="(4|7|12)"/', $html) === 6 && str_contains($html, '&lt;Twelve&gt;'));
	$must = DataTable::make('tbldt')->allow(add: true)->field('body', 'Packages', 'choices', options: ['4' => 'Four'], required: true);
	same(['body'], array_keys($must->save(null, ['body' => ''])['errors']));
	$fill();
});

test('an action with its own form', function () use ($db, $make, $fill) {
	$seen = [];
	$t = $make()->action('raise', 'Raise', 'plus', function (array $row, array $v, string $key) use ($db, &$seen) {
		$seen[] = $key;
		return $v['by'] > 50 ? 'Too much' : ($db->query('update tbldt set price=price+? where id=?', [$v['by'], $row['id']]) ? null : 'failed');
	}, when: fn(array $row) => $row['active'] == 1, fields: fn(DataTable $f) => $f->field('by', 'By', 'number', required: true, min: 1));
	same(['by'], array_keys($t->act('raise', ['1'], ['by' => 'x'])['errors']));
	same(['by'], array_keys($t->act('raise', ['1'])['errors']));
	$key = str_repeat('a', 32);
	ok($t->act('raise', ['1'], ['by' => '10'], $key)['ok'] && $t->act('raise', ['1'], ['by' => '10'], $key)['ok']);
	same([true, true], [$seen[0] === $seen[1], (bool) preg_match('/^[0-9a-f]{32}\z/', $seen[0])], 'the same window gives the same key');
	same(['25.00', 'Too much', false], [money($db->query('select price from tbldt where id=1')[0]['price']), $t->act('raise', ['1'], ['by' => '51'])['msg'], $t->act('raise', ['2'], ['by' => '1'])['ok']]);
	ok(!array_key_exists('by', $t->open('edit', '1')['values']));
	$fill();
});

test('a child table shows and changes only the rows of its parent', function () use ($db, $fill) {
	$t = DataTable::make('tbldt_kinds', 'kind')->allow(view: true)->column('label', 'Label')
		->child('items', 'Items', 'kind', fn(array $row) => DataTable::make('tbldt')->allow(add: true, edit: true, delete: true)->title("Of $row[label]")->column('name', 'Name')->field('name', 'Name', required: true)->field('kind', 'Kind'));
	$a = $t->childOf('items', 'a');
	same([2, 0], [$a->rows([])['total'], $a->rows(['search' => 'خصم'])['found'] - 2]);
	$id = $a->save(null, ['name' => 'mine', 'kind' => 'b'])['id'];
	same('a', $db->query('select kind from tbldt where id=?', [$id])[0]['kind'], 'the key of the parent is not a choice');
	ok($a->save($id, ['kind' => 'b'])['ok']);
	same('a', $db->query('select kind from tbldt where id=?', [$id])[0]['kind']);
	same([false, false, null], [$a->save('2', ['name' => 'x'])['ok'], $a->delete(['2'])['ok'], $a->row('2')]);
	same([null, null], [$t->childOf('items', 'zzz'), $t->childOf('nothing', 'a')]);
	same(null, DataTable::make('tbldt_kinds', 'kind')->child('items', 'I', 'kind', fn() => DataTable::make('tbldt'))->childOf('items', 'a'), 'the parent itself may not be opened');
	ok(str_contains($a->run(), 'Of Alpha') && str_contains($a->run(), 'id="items"'));
	$fill();
});

test('a filter for a period', function () use ($make) {
	$n = fn($v) => $make()->filter('made', 'Made', 'period')->rows(['filters' => ['made' => ['op' => 'between', 'value' => $v]]])['found'];
	same([2, 3, 4, 5, 5], [$n('2026-01-02|2026-01-03'), $n('2026-01-03|'), $n('|2026-01-04'), $n('x|y'), $n('|')]);
});

test('work after saving runs when the row is really saved', function () use ($make, $db, $fill) {
	$seen = [];
	$t = $make()->on('done', function (string $id, array $v, ?array $old) use (&$seen, $db) {
		$seen[] = [$id, $db->busy() ? '1' : '0', $old['name'] ?? null];
		throw new RuntimeException('mail');
	});
	ok($t->save('1', ['name' => 'z'])['ok'], 'a failed mail does not undo the row');
	same([['1', '0', '50% off']], array_map(fn($x) => array_map(fn($y) => $y === null ? null : (string) $y, $x), $seen));
	$t->save('1', ['name' => '']);
	same(1, count($seen));
	$fill();
});

test('the export has the plain value of an HTML column and leaves out what it should', function () {
	$csv = DataTable::make('tbldt')->column('name', 'Name', show: fn($v) => "<b>$v</b><i>more</i>", html: true)->column('price', 'Price', export: false)->orderBy('id')->csv([]);
	same(['Name', '"50% off"'], array_slice(explode("\n", trim(substr($csv, 3))), 0, 2));
});

test('tabs, windows and pages', function () use ($db) {
	$t = fn() => DataTable::make('tbldt')->allow(add: true, edit: true, view: true, delete: true)->column('name', 'Name')
		->tab('One')->field('name', 'Name')->tab('Two')->field('price', 'Price', 'number', in: ['edit', 'view'])
		->child('kinds', 'Kinds', 'kind', fn() => DataTable::make('tbldt_kinds', 'kind')->column('label', 'L'));
	$html = $t()->run();
	ok(preg_match_all('/class="modal fade dt-window" id="dt-form-(\w+)"/', $html, $m) && $m[1] === ['add', 'edit', 'view'], implode(' ', $m[1]));
	same([0, 2, 2], array_map(fn($part) => substr_count($part, 'role="tab"'), array_slice(preg_split('/id="dt-form-\w+"/', $html), 1)), 'tabs of each mode');
	same(0, preg_match('~<form[^>]*>(?:(?!</form>).)*<form~s', $html), 'a form inside a form');
	$open = function (array $get) use ($t) { return $t()->page(...$get); };
	$page = $open(['edit', '1']);
	ok(str_contains($page, 'dt-page') && !str_contains($page, 'dt-table') && !str_contains($page, 'dt-form-add') && str_contains($page, 'dt-form-edit'));
	foreach ([['edit', '999'], ['magic', '1']] as $bad) {
		ok(str_contains($open($bad), 'dt-table') && str_contains($open($bad), 'role="alert"'), 'the list with a reason');
	}
	ok(str_contains($open(['add', '']), 'dt-form-add'));
	ok(str_contains(html_entity_decode($t()->openAs('page', 'edit')->run()), '"edit":{"open":"page"'));
});


test('a picture field: saved under a new name, only a file of its folder, and gone with the last row that has it', function () use ($db, $fill) {
	$folder = sys_get_temp_dir() . '/dt' . bin2hex(random_bytes(4));
	$t = fn(array $more = []) => DataTable::make('tbldt')->allow(add: true, edit: true, delete: true)
		->column('body', 'Picture', 'image')
		->field('name', 'Name')
		->field('body', 'Picture', 'image', ...($more + ['folder' => [$folder, '/up/'], 'width' => 300]));
	$upload = function (string $mode = 'edit', string $name = 'body') use ($t) {
		$f = tempnam(sys_get_temp_dir(), 'dt');
		imagepng(imagecreatetruecolor(900, 90), $f);
		$r = $t()->picture($f, filesize($f), $mode, $name);
		unlink($f);
		return $r;
	};
	$body = fn($id) => $db->query('select body from tbldt where id=?', [$id])[0]['body'];
	$a = $upload();
	ok($a['ok'] && $a['url'] === "/up/$a[name]" && preg_match('/^[0-9a-f]{32}\.png\z/', $a['name']), json_encode($a));
	same(300, getimagesize("$folder/$a[name]")[0]);
	ok(!is_file("$folder/.htaccess"));
	same(false, $upload('edit', 'name')['ok'], 'not a picture field');
	same(false, $upload('magic')['ok']);

	ok($t()->save('1', ['body' => $a['name']])['ok']);
	ok($t()->save('2', ['body' => $a['name']])['ok']);
	same("/up/$a[name]", $t()->open('edit', '1')['texts']['body']);
	same(["/up/$a[name]"], array_values(array_unique(array_filter(array_column($t()->rows([])['rows'], 'body')))));
	foreach (['../db.php', '..\\db.php', 'none.png', 'x.php', "$a[name]/.."] as $bad) {
		same(false, $t()->save('1', ['body' => $bad])['ok'], $bad);
	}
	same(false, $t(['required' => true])->save('1', ['body' => ''])['ok']);

	$b = $upload();
	ok($t()->save('1', ['body' => $b['name']])['ok']);
	ok(is_file("$folder/$a[name]"), 'another row has it');
	ok($t()->save('2', ['body' => ''])['ok']);
	same('', (string) $body(2));
	ok(!is_file("$folder/$a[name]"), 'nobody has it');
	ok($t()->delete(['1'])['ok']);
	ok(!is_file("$folder/$b[name]"));

	$db->query("update tbldt set body='old.gif' where id=3"); // it was there before the library
	touch("$folder/old.gif");
	ok($t()->save('3', ['body' => ''])['ok']);
	ok(is_file("$folder/old.gif"));
	$db->query("update tbldt set body='lost.gif' where id=3"); // the file is missing: the rest can still be saved
	ok($t()->save('3', ['name' => 'x', 'body' => 'lost.gif'])['ok']);
	array_map('unlink', glob("$folder/*"));
	rmdir($folder);
	$db->query('update tbldt set body=null');
	$fill();
});
