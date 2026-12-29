<?php

// Plain PHP with PDO. 1) load schema.sql 2) vendor/bin/datatable-publish examples/plain/assets 3) php -S localhost:8000 -t examples/plain
// This page has no login: put your own check first.

use Mbnaj\DataTable\DataTable;

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../tables.php';

session_start();
$db = new PDO(getenv('DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=datatable_demo;charset=utf8mb4', getenv('DB_USER') ?: 'root', getenv('DB_PASSWORD') ?: '');

DataTable::setup(
	db: $db,
	assets: 'assets/',
	language: 'en',
	uploads: [__DIR__ . '/uploads/editor', 'uploads/editor/'],
);

$content = articles_table($db, [__DIR__ . '/uploads/articles', 'uploads/articles/'])->run(); // answers the Ajax calls, so before any output
$title = 'Articles';
require __DIR__ . '/../layout.php';
