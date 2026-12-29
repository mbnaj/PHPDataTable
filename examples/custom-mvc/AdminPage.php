<?php

// Any MVC of your own: give the library its values in one place, a base controller for example.

namespace App\Controllers\Admin;

use Mbnaj\DataTable\DataTable;

abstract class AdminPage
{
	protected function table(string $table, string $key = 'id'): DataTable
	{
		static $ready = false;
		if (!$ready) {
			DataTable::setup(
				db: fn() => db(),                                   // query(sql, values), insertID(), transBegin(), transCommit(), transRollback()
				assets: '/assets/datatable/',                       // vendor/bin/datatable-publish public/assets/datatable
				site: '/',
				language: fn() => $_SESSION['language'] ?? 'en',
				uploads: [ROOT_DIR . '/uploads/editor', '/uploads/editor/'],
				input: fn(string $name) => raw_input($name),        // only when your framework changes $_GET and $_POST
				csrf: fn() => csrf_token(),                         // only when your framework checks the field csrf_token of every POST
				driver: 'mysql',                                    // mysql, pgsql, sqlite or sqlsrv
			);
			$ready = true;
		}
		return DataTable::make($table, $key, bootstrap: 3);
	}
}
