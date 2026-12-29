<?php

namespace Mbnaj\DataTable;

// What the library takes from the project around it: a database, addresses, and nothing else
trait Setup
{
	private static array $setup = [];

	/**
	 * Once per request, before the first make(). Every value may be a function that returns it; it is asked when it is needed.
	 * db: a PDO, the connection of CodeIgniter, or an object with query(sql, values), insertID(), transBegin(), transCommit() and transRollback().
	 * assets: the address of the published folder assets/. site: the address of the site, for relative links in the editor.
	 * language: a file of resources/language/, or an array of texts; those that it has not are English.
	 * uploads: [folder, its address] for pictures of the editor; without it the editor takes none.
	 * input: fn(string $name): string, a value of the request as it was typed, for projects that change $_GET and $_POST.
	 * csrf: the form code of the project, when it checks the field csrf_token of every form itself; without it the library makes its own.
	 * token: [name, value] of a form code that a filter of the framework checks before the page runs; every answer brings the new one.
	 * driver: mysql, pgsql, sqlite or sqlsrv, when db is an object that does not tell it. styles: a folder with themes of the project.
	 * send: fn(int $status, array $headers, string $body): never, sends an answer through the framework.
	 */
	public static function setup(object $db, string|\Closure $assets, string|\Closure $site = '/', string|array|\Closure $language = 'en', array|\Closure $uploads = [], ?\Closure $input = null, string|\Closure $csrf = '',
		array|\Closure $token = [], string $driver = '', string $styles = '', ?\Closure $send = null): void
	{
		self::$setup = compact('db', 'assets', 'site', 'language', 'uploads', 'input', 'csrf', 'token', 'driver', 'styles', 'send');
	}

	private static function given(string $name): mixed
	{
		if (!self::$setup) {
			throw new \LogicException('Call DataTable::setup() first, see README.md');
		}
		$value = self::$setup[$name];
		return $value instanceof \Closure && !in_array($name, ['input', 'send'], true) ? $value() : $value;
	}

	private static function sent(string $name): string
	{
		$value = ($input = self::given('input')) ? $input($name) : $_POST[$name] ?? $_GET[$name] ?? '';
		return is_string($value) ? $value : '';
	}

	/** The texts of the visitor */
	private static function words(): array
	{
		$folder = __DIR__ . '/../resources/language/';
		$language = self::given('language');
		$own = is_array($language) ? $language : (is_file($file = $folder . self::name($language) . '.php') ? require $file : throw new \InvalidArgumentException("No language $language"));
		return $own + require $folder . 'en.php';
	}

	/** The form code: only pages of this session know it, so other sites cannot send changes */
	private static function code(): string
	{
		if ($code = self::given('csrf')) {
			return $code;
		}
		if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
			throw new \LogicException('DataTable needs a session: call session_start() before the table');
		}
		return $_SESSION['dt_code'] ??= bin2hex(random_bytes(32));
	}

	/** Its field. Not the one of a framework, whose filter takes that away. */
	private static function codeField(): string
	{
		return self::given('csrf') ? 'csrf_token' : 'dt_code';
	}
}
