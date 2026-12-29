<?php

namespace Mbnaj\DataTable\Adapters;

use Mbnaj\DataTable\DataTable;

/** DataTable::setup() with what CodeIgniter 4 has: its database, session, language, form code and answers */
final class CodeIgniter4
{
	/**
	 * Any argument of DataTable::setup() takes the place of the value here: setup(language: 'ar').
	 * Pictures of the editor go to public/uploads/editor; uploads: [] turns that off.
	 */
	public static function setup(mixed ...$more): void
	{
		session();
		DataTable::setup(...$more + [
			'db' => $more['db'] ?? db_connect(),
			'assets' => fn() => base_url('assets/datatable') . '/',
			'site' => fn() => rtrim(base_url(), '/') . '/',
			'uploads' => fn() => [FCPATH . 'uploads/editor', base_url('uploads/editor') . '/'],
			'language' => fn() => is_file(__DIR__ . '/../../resources/language/' . ($locale = service('request')->getLocale()) . '.php') ? $locale : 'en',
			'token' => fn() => [csrf_token(), (string) csrf_hash()],
			'send' => self::send(...),
		]);
	}

	/** Through the answer of the framework, so that its cookies (session, form code) reach the browser */
	private static function send(int $status, array $headers, string $body): never
	{
		$response = service('response')->setStatusCode($status);
		foreach ($headers as $name => $value) {
			$response->setHeader($name, $value);
		}
		$response->setBody($body)->send();
		exit;
	}
}
