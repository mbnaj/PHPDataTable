<?php

// The tables that the examples show. Nothing here knows the framework: the same lines work in all of them.

use Mbnaj\DataTable\DataTable;

/** Articles, with an editor, a picture, a filter, an inline switch and an own action. $db is what setup() got. */
function articles_table(object $db, array $pictures): DataTable
{
	$categories = [];
	foreach (DataTable::query($db, 'select id, name from categories order by sortkey') ?: [] as $row) {
		$categories[$row['id']] = $row['name'];
	}
	$categories = $categories ?: ['' => 'No categories yet']; // a select needs at least one choice

	return DataTable::make('articles', bootstrap: 5)
		->theme('blue')
		->title('Articles')
		->allow(add: true, edit: true, delete: true, view: true, export: true)
		->orderBy('created', 'desc', 25)
		->join('left join categories c on c.id = t.category_id')
		->column('photo', 'Photo', 'image')
		->column('title', 'Title', search: true)
		->column('category', 'Category', sql: 'c.name', search: true)
		->column('published', 'Published', 'switch', edit: true)
		->column('created', 'Created', 'date')
		->filter('category_id', 'Category', 'select', $categories)
		->filter('created', 'Created', 'period')
		->field('title', 'Title', required: true, max: 200)
		->field('category_id', 'Category', 'select', options: $categories)
		->field('body', 'Body', 'editor')
		->field('photo', 'Photo', 'image', folder: $pictures, width: 800)
		->field('published', 'Published', 'switch', default: 0)
		->field('created', 'Created', 'date', required: true, default: date('Y-m-d'))
		->action('publish', 'Publish', 'check', many: true,
			when: fn(array $row) => !$row['published'],
			run: fn(array $row) => DataTable::query($db, 'update articles set published = 1 where id = ?', [$row['id']]) ? null : 'It did not work');
}

/** Categories, each with its articles inside the record */
function categories_table(): DataTable
{
	return DataTable::make('categories', bootstrap: 5)
		->title('Categories')
		->allow(add: true, edit: true, delete: true)
		->orderBy('sortkey')
		->column('name', 'Name', search: true)
		->column('sortkey', 'Order', 'number', edit: true)
		->tab('Category', 'folder')
		->field('name', 'Name', required: true, max: 100, unique: true)
		->field('sortkey', 'Order', 'number', default: 0)
		->tab('Articles', 'file-text')
		->child('articles', 'Articles', 'category_id', fn() => DataTable::make('articles', bootstrap: 5)
			->allow(add: true, edit: true, delete: true)
			->column('title', 'Title')
			->field('title', 'Title', required: true, max: 200)
			->field('body', 'Body', 'editor')
			->on('beforeSave', fn(array $values, ?array $old) => $old ? $values : $values + ['created' => date('Y-m-d')]));
}
