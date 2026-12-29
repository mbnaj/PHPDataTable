# PHPDataTable

A database table as a page: list, search, filters, view/add/edit, changes in the list, your own actions, linked tables, XLSX and CSV export.
You describe the table once in PHP and print `run()`. The same page answers the Ajax calls of its table, so there are no API routes to write.

Works with **CodeIgniter 4**, **plain PHP** and **your own MVC**, on **MySQL, MariaDB, PostgreSQL and SQLite**. Left-to-right and right-to-left, English and Arabic included.

![The list](docs/list.png)

```php
echo DataTable::make('faqs', bootstrap: 5)
    ->allow(add: true, edit: true, delete: true)
    ->column('question', 'Question', search: true)
    ->column('active', 'Active', 'switch', edit: true)
    ->field('question', 'Question', required: true, max: 250)
    ->field('answer', 'Answer', 'editor')
    ->field('active', 'Active', 'switch', default: 1)
    ->run();
```

## Contents

[Requirements](#requirements) · [Install](#install) · Setup: [CodeIgniter 4](#codeigniter-4), [plain PHP](#plain-php), [your own MVC](#your-own-mvc) · [All settings](#all-settings) · [Databases](#databases) · [Columns](#columns) · [Filters](#filters) · [Fields](#fields) · [Editor and pictures](#editor-and-pictures) · [Actions](#own-actions) · [Linked tables](#several-and-linked-tables) · [Hooks](#hooks) · [Themes and languages](#themes-and-languages) · [Security](#security) · [Troubleshooting](#troubleshooting) · [Development](#development) · [Credits](#credits)

## Requirements

- PHP 8.1 or later with `gd`, `json`, `mbstring` and `zip`; `exif` is optional (turns phone photos upright).
- On the page: jQuery 3, Bootstrap 3 or 5, and Font Awesome 4.
- A started session.

DataTables, the editor (Jodit), DOMPurify and the XLSX writer are included.

## Install

```bash
composer require mbnaj/php-datatable
```

Then copy the scripts and styles to your public folder. Do this again after every update:

```bash
php spark datatable:publish                             # CodeIgniter 4
vendor/bin/datatable-publish public/assets/datatable    # everything else
```

**Without Composer:** copy the package into your project, load the namespace `Mbnaj\DataTable\` from its `src/` folder (PSR-4), and copy `assets/` to a public folder.

## CodeIgniter 4

**1. Controller**

```php
namespace App\Controllers;

use Mbnaj\DataTable\Adapters\CodeIgniter4;
use Mbnaj\DataTable\DataTable;

class Faqs extends BaseController
{
    public function index(): string
    {
        CodeIgniter4::setup();

        $table = DataTable::make('faqs', bootstrap: 5)
            ->allow(add: true, edit: true, delete: true)
            ->column('question', 'Question', search: true)
            ->field('question', 'Question', required: true, max: 250)
            ->run();                                    // answers the Ajax calls and stops

        return view('faqs', ['table' => $table]);
    }
}
```

**2. Route**: the page needs GET and POST on the same address. Protect it with your login filter.

```php
$routes->match(['GET', 'POST'], 'admin/faqs', 'Faqs::index', ['filter' => 'auth']);
```

**3. View**: load jQuery, Bootstrap and Font Awesome in the layout, and print the table without escaping:

```php
<?= $table ?>
```

The adapter takes the database, session, base URL, language (the locale of the request) and CSRF token from the framework. Pictures uploaded in the editor go to `public/uploads/editor` (`uploads: []` turns uploads off). **Keep the CSRF filter on**; no exception is needed. Any setting can be replaced: `CodeIgniter4::setup(db: db_connect('other'), language: 'ar')`.

Notes:

- The table name is used as written. The `DBPrefix` of your database config is **not** added.
- For PostgreSQL set `'charset' => 'utf8'` in `Config\Database` (the default `utf8mb4` is a MySQL name).

A complete example with editor, pictures, filters and linked tables: [examples/codeigniter4](examples/codeigniter4/Articles.php) and [examples/tables.php](examples/tables.php).

## Plain PHP

```php
use Mbnaj\DataTable\DataTable;

require 'vendor/autoload.php';
session_start();                                        // and check who the visitor is

$db = new PDO('mysql:host=127.0.0.1;dbname=shop;charset=utf8mb4', 'user', 'password');

DataTable::setup(
    db: $db,
    assets: '/assets/datatable/',
    uploads: [__DIR__ . '/uploads/editor', '/uploads/editor/'],
);

$table = DataTable::make('faqs', bootstrap: 5)->column('question', 'Question')->run(); // before any output
?>
<!-- your layout with jQuery, Bootstrap and Font Awesome -->
<?= $table ?>
```

To try the demo from a clone of this repository:

```bash
composer install
php bin/datatable-publish examples/plain/assets
# create a database datatable_demo and load examples/schema.sql
php -S localhost:8000 -t examples/plain
```

`DB_DSN`, `DB_USER` and `DB_PASSWORD` change the connection.

## Your own MVC

Call `setup()` once, in a base controller for example, and use your own database object. It needs:

| Method | Result |
|---|---|
| `query(string $sql, array $values)` | rows as arrays, `true` for statements without rows, `false` on an error; `?` marks the values |
| `insertID()` | the key of the last new row |
| `transBegin()`, `transCommit()`, `transRollback()` | transactions |

The kind of database is read from `getPlatform()` when your object has it; otherwise it is MySQL, or what you give as `driver:`.

```php
DataTable::setup(
    db: $db,
    assets: '/assets/datatable/',
    language: fn() => $_SESSION['language'] ?? 'en',
    input: fn(string $name) => raw_input($name),        // only if the framework changes $_GET and $_POST
    csrf: fn() => csrf_token(),                         // only if it checks the field csrf_token of every POST itself
);
```

See [examples/custom-mvc](examples/custom-mvc/AdminPage.php).

## All settings

Every value may be a function that returns it; it is asked when it is needed.

| Setting | What it is | Without it |
|---|---|---|
| `db` | PDO, CodeIgniter connection, or your object | required |
| `assets` | address of the published `assets/` folder | required |
| `site` | address of the site, for relative links in the editor | `/` |
| `language` | `'en'`, `'ar'`, or an array of texts | `en` |
| `uploads` | `[folder, address]` for pictures inside the editor | the editor takes no uploads |
| `input` | `fn(string $name): string`, a request value as typed | `$_POST`, then `$_GET` |
| `csrf` | the form code your project checks in the field `csrf_token` | the library makes its own |
| `token` | `[name, value]` of a code a framework filter checks; answers bring the new one | none |
| `driver` | `mysql`, `pgsql`, `sqlite` or `sqlsrv` | read from `db` |
| `styles` | folder with your own themes | only the included themes |
| `send` | `fn(int $status, array $headers, string $body)` that sends the answer and stops | `header()` and `echo` |

## Databases

| Database | State |
|---|---|
| MySQL, MariaDB | tested (MariaDB 10.10) |
| PostgreSQL | tested |
| SQLite | tested |
| SQL Server | written, **not tested** |
| Oracle and others | not supported |

- A table needs a key of one column: `make('faqs', 'faq_id')`.
- Table and column names are letters, digits and `_`, without a schema prefix. They are quoted, so on PostgreSQL write them exactly as they were created.
- What you write in `join()`, `where()` and `sql:` is your own SQL, in the dialect of your database.
- Search ignores capital letters; on SQLite only for the letters A to Z.
- SQLite has no fixed decimals: `5.00` shows as `5`. Use `show:` to format amounts.

**CodeIgniter 3** (`db: $this->db`) has the method names the library knows, but was not tested in a real CI3 project. With its `pdo` driver, give `driver:`.

## Columns

```php
->column(name, title, type, ...)
```

| Option | Meaning |
|---|---|
| type | `text`, `number`, `select` (words of `options`), `switch`, `date`, `image` |
| `sql:` | another expression, for example of a joined table |
| `search:` | the search field looks here |
| `sort: false` | cannot be sorted |
| `edit: true` | can be changed in the list; its field checks the value |
| `show:` + `html: true` | your own HTML. **Escape every value yourself** |
| `hidden: true` | off until the visitor turns it on |
| `sum: true` | the sum of all found rows stands under the list |
| `align:` | `start`, `center`, `end` |
| `width:` | `'110px'` |
| `export: false` | not in files |

```php
->join('left join countries c on c.id = t.country')   // the table itself is t
->where('t.site = ?', [1])                              // rows outside do not exist here
->column('country', 'Country', sql: 'c.name', search: true)
->column('price', 'Price', 'number', html: true, show: fn($v, array $row) => '<b>$' . number_format((float) $v, 2) . '</b>')
->orderBy('name', 'asc', 25)                            // first order and rows per page
```

`allow(add:, edit:, delete:, view:, export:, copy:)` says what this visitor may do. Everything is off until allowed, and every call is checked again on the server. `only('delete', fn(array $row) => $row['fixed'] == 0)` limits an action to some rows.

## Filters

Types: `text`, `number`, `date`, `period` (from … until), `select`.

```php
->filter('created', 'Created', 'period')
->filter('active', 'Active', 'select', [1 => 'Yes', 0 => 'No'])
->filter('country', 'Country', sql: 'c.name')
```

## Fields

The modes are `view`, `edit` and `add`. A field is in all of them unless `in:` says otherwise; the same name may be described again for another mode.

```php
->field('name', 'Name', required: true, max: 60)
->field('email', 'Email', 'email', unique: true, in: ['add', 'edit'])
->field('email', 'Email', 'label', in: ['view'])
```

Types: `text`, `textarea`, `editor`, `number`, `select`, `switch`, `date`, `datetime`, `email`, `url`, `color`, `password`, `lookup`, `choices`, `image`, `label` (text only, never saved).
Also: `min`, `max`, `step`, `options`, `default`, `readonly`, `help`, `pattern`, `ltr`, `wide`.

A `password` field saves what was typed. Hash it in a `beforeSave` hook:

```php
->field('password', 'Password', 'password', min: 8, in: ['add', 'edit'])
->on('beforeSave', function (array $values, ?array $old) {
    if (($values['password'] ?? '') === '') {
        unset($values['password']);                     // left empty: keep the old one
    } else {
        $values['password'] = password_hash($values['password'], PASSWORD_DEFAULT);
    }
    return $values;
})
```

Tabs: what follows `tab()` stands under it.

```php
->tab('Account', 'user', actions: ['password'])         // title, Font Awesome icon, buttons of your actions
->field('name', 'Name')
->tab('Notes', 'edit')
->field('notes', 'Notes', 'textarea')
```

A window (the usual way) or a page of its own:

```php
->openAs('page')                                        // all modes
->openAs('page', 'edit', 'add')                         // only these
```

Links to one record: `?mode=view&id=5`, `?mode=edit&id=5`, `?mode=add`.

Several choices, saved as a list like `4,7`:

```php
->field('packages', 'Packages', 'choices', options: ['4' => 'Gold', '7' => 'Silver'])
```

A field that searches another table. `DataTable::query()` runs SQL on any of the supported database objects:

```php
->field('user_id', 'Customer', 'lookup', lookup: fn(string $term, string $id) => array_map('array_values', DataTable::query($db,
    $id !== '' ? 'select id, name from users where id = ?' : 'select id, name from users where name like ?',
    [$id !== '' ? $id : "%$term%"]) ?: []))             // rows of [id, text]
```

## Editor and pictures

![The editor](docs/editor.png)

`'editor'` is [Jodit](https://xdsoft.net/jodit/). It loads with the first form that needs it, edits in a frame that runs no scripts, and follows the direction and language of the table. Pictures can be uploaded with the image button, pasted or dropped. This needs the `uploads:` setting, which the CodeIgniter 4 adapter already sets:

```php
uploads: [__DIR__ . '/uploads/editor', '/uploads/editor/'],   // folder on the server, its address
```

Without it the image button takes a URL only. There is no browser of pictures uploaded earlier.

An `image` field keeps a picture in a folder of its own; the column holds the file name:

```php
->column('photo', 'Photo', 'image')
->field('photo', 'Photo', 'image', folder: [FCPATH . 'uploads/team', '/uploads/team/'], width: 800)
```

Uploads (JPG, PNG, WebP, GIF, up to 8 MB) are drawn again and get a random name. Wider pictures are made smaller. A picture of an `image` field is deleted when no row uses it.

## Own actions

```php
->action('block', 'Block', 'ban', danger: true, ask: 'Block this customer?',
    when: fn(array $row) => $row['active'] == 1,                  // which rows have it
    run: fn(array $row) => $users->block($row['id']) ? null : 'It did not work')   // null, or the error
->action('credit', 'Credit', 'usd', menu: true,                   // in the "more" menu
    fields: fn(DataTable $f) => $f->field('amount', 'Amount', 'number', required: true, min: 1),
    run: fn(array $row, array $values, string $key) => $users->credit($row['id'], $values['amount'], $key))
->action('login', 'Log in as', 'sign-in', url: '/admin/login-as/{id}')
```

`many: true` also offers it for selected rows, all or none in one transaction. `$key` is the same when the same window is sent twice: use it to pay only once.

## Several and linked tables

Several tables on a page each need an id, and all of them must be **built before the first is run**, because the page answers their calls too:

```php
$orders = DataTable::make('orders', id: 'orders')->column('date', 'Date');
$payments = DataTable::make('payments', id: 'payments')->column('sum', 'Sum');
$html = $orders->run() . $payments->run();
```

A table linked by a foreign key is shown inside the record, with only its rows; new rows get the key.

```php
->tab('Orders', 'shopping-cart')
->child('orders', 'Orders', 'user_id', fn(array $row) => DataTable::make('orders')
    ->allow(add: true, edit: true)
    ->column('date', 'Date', 'date')
    ->field('amount', 'Amount', 'number', required: true))
```

A linked table has no linked tables itself.

## Hooks

```php
->on('beforeSave', fn(array $values, ?array $old) => $old ? $values : $values + ['created' => date('Y-m-d')]) // or a text that refuses
->on('afterSave', function (string $id, array $values, ?array $old) { })
->on('beforeDelete', fn(array $row) => $row['orders'] ? 'It has orders' : null)
->on('afterDelete', function (array $row) { })
->on('done', function (string $id, array $values, ?array $old) { })      // after the transaction: mails, slow work
```

The first four run inside the transaction: an exception undoes everything.

## Themes and languages

Themes: `default`, `blue`, `x-blue`, `gray`, `x-gray`, `green`, `x-green`, `pink`, `x-graphite`, `x-modern`.

```php
->theme('x-blue')             // an unknown name means "default"
DataTable::themes();          // all names
```

`default` takes its colours from your site (`--surface`, `--field`, `--line`, `--text`, `--soft`), so it follows a dark mode.

Your own theme is one CSS file in the folder you give as `styles:`, with the variables that differ from [base.css](resources/styles/base.css):

```css
.dt.dt-my-theme{
    --dt-head:#163753;      /* head of the list */
    --dt-head-text:#fff;
    --dt-accent:#005EFF;
    --dt-size:13px;
    --dt-control:32px;      /* height of fields and buttons */
}
```

Languages: `language: 'ar'` takes [resources/language/ar.php](resources/language/ar.php). For another language give an array with the keys of [en.php](resources/language/en.php); missing keys stay English. `direction` is `ltr` or `rtl`, `editor` is the language code for Jodit.

## Security

- **Check who the visitor is before the table is built.** The library has no login of its own; `allow()` and `only()` must reflect the visitor's rights.
- Names and SQL in the description must never come from a request. Values are always bound.
- Every change needs a POST with the form code of the session. A CSRF filter of your framework can stay on.
- **Editor HTML is cleaned in the browser only.** A request made by hand can send any HTML. If people you do not fully trust can write it, clean it on the server in `beforeSave` (for example with [HTML Purifier](http://htmlpurifier.org/)) before you show it on your site.
- With `html: true` you escape the values yourself.
- Never let the web server run programs in upload folders. The library writes a `.htaccess` for Apache into the editor folder only; set the rule yourself for `image` field folders and for nginx.
- Exports protect text that a spreadsheet would treat as a formula.

## Troubleshooting

| Problem | Look at |
|---|---|
| The table is empty and has no buttons working | jQuery, Bootstrap and Font Awesome are loaded; the published files open at the `assets:` address; the browser console |
| "The server did not answer" | the PHP error log; a route that accepts GET **and** POST; a login filter redirecting the Ajax call |
| Ajax calls return HTML | `run()` must be called before anything is printed |
| `DataTable needs a session` | call `session_start()` first |
| The editor is a plain text box | run the publish command again; `assets/jodit/` must be reachable |
| Upload refused | the `uploads:` setting, write rights of the folder, `upload_max_filesize` |
| Errors of queries | the PHP error log: lines start with `DataTable:` |

## Upgrading from the copy in `app/Libraries/DataTable`

1. Change `use App\Libraries\DataTable\DataTable;` to `use Mbnaj\DataTable\DataTable;`.
2. Publish the assets and point `assets:` to them.
3. The editor is now Jodit instead of TinyMCE; the table descriptions stay as they are. In your own language files, `editor` is now a Jodit language code.
4. Text saved by TinyMCE opens in Jodit as normal HTML. Check a few rich pages before you switch a live site.

## Development

```bash
php tests/run.php                  # SQLite in memory
```

For MySQL or PostgreSQL give an **empty** test database (the tables `tbldt` and `tbldt_kinds` are dropped):

```bash
DT_DSN="mysql:host=127.0.0.1;dbname=dt_test;charset=utf8mb4" DT_USER=root DT_PASSWORD=secret php tests/run.php
DT_DSN="pgsql:host=127.0.0.1;dbname=dt_test" DT_USER=postgres php tests/run.php
DT_WRAP=1 php tests/run.php        # through an own database object instead of PDO
```

| Folder | What |
|---|---|
| `src/` | `DataTable.php` (description and `run()`), `Query`, `Form`, `Export`, `Upload`, `View`, `Database` (all SQL differences) |
| `src/Adapters/`, `src/Commands/` | CodeIgniter 4 |
| `resources/` | themes and languages |
| `assets/` | what browsers load |
| `examples/`, `tests/` | |

## Credits

Developed by **[mbnaj](https://github.com/mbnaj)**.

Includes Jodit, DOMPurify, DataTables and PHP_XLSXWriter; see [THIRD-PARTY.md](THIRD-PARTY.md).

## License

[MIT](LICENSE): use it in any project, also commercial. Keep the copyright notice.
