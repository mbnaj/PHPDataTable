<?php

namespace Mbnaj\DataTable\Commands;

use CodeIgniter\CLI\{BaseCommand, CLI};
use Mbnaj\DataTable\Assets;

/** CodeIgniter 4 finds this command by itself: php spark datatable:publish */
class Publish extends BaseCommand
{
	protected $group = 'DataTable';
	protected $name = 'datatable:publish';
	protected $description = 'Copies the scripts and styles of DataTable to the public folder.';
	protected $usage = 'datatable:publish [folder]';
	protected $arguments = ['folder' => 'Inside the public folder; assets/datatable without it'];

	public function run(array $params)
	{
		$to = FCPATH . ($params[0] ?? 'assets/datatable');
		CLI::write(Assets::publish($to) . " files copied to $to", 'green');
	}
}
