<?php

// app/Controllers/Articles.php
// app/Config/Routes.php:  $routes->match(['GET', 'POST'], 'articles', 'Articles::index');
//                         $routes->match(['GET', 'POST'], 'categories', 'Articles::categories');
// This page has no login: protect the routes with a filter.

namespace App\Controllers;

use Mbnaj\DataTable\Adapters\CodeIgniter4;

class Articles extends BaseController
{
	public function index(): string
	{
		CodeIgniter4::setup();
		require_once ROOTPATH . 'vendor/mbnaj/php-datatable/examples/tables.php';

		$table = articles_table(db_connect(), [FCPATH . 'uploads/articles', base_url('uploads/articles') . '/']);
		return view('datatable_page', ['title' => 'Articles', 'content' => $table->run()]);
	}

	public function categories(): string
	{
		CodeIgniter4::setup();
		require_once ROOTPATH . 'vendor/mbnaj/php-datatable/examples/tables.php';

		return view('datatable_page', ['title' => 'Categories', 'content' => categories_table()->run()]);
	}
}
