<?php

namespace Mbnaj\DataTable;

// All found rows as a file, with the words that the list shows
trait Export
{
	private const PART = 1000; // rows read at once

	public function csv(array $q): string
	{
		$out = fopen('php://temp', 'r+');
		fwrite($out, "\xEF\xBB\xBF"); // so that Excel reads Arabic
		foreach ($this->lines($q) as $line) {
			fputcsv($out, $line, escape: '');
		}
		rewind($out);
		return stream_get_contents($out);
	}

	public function xlsx(array $q): string
	{
		$book = new Xlsx\XlsxWriter();
		$book->setRightToLeft($this->rightToLeft());
		foreach ($this->lines($q) as $i => $line) {
			if (!$i) {
				$book->writeSheetHeader('Sheet1', array_fill_keys(range(0, count($line) - 1), 'string'), ['suppress_row' => true]);
			}
			$book->writeSheetRow('Sheet1', $line);
		}
		return $book->writeToString();
	}

	private function lines(array $q): \Generator
	{
		$i = 0;
		$columns = array_filter($this->columns, fn($c) => $c['export']);
		yield $i++ => array_values(array_column($columns, 'title'));
		[$from, $binds] = $this->source($q);
		for ($offset = 0; $rows = $this->read($from, $binds, $q, self::PART, $offset); $offset += self::PART) {
			foreach ($rows as $row) {
				$cells = $this->cells($row);
				yield $i++ => array_values(array_map(function ($c) use ($cells, $row) {
					$value = $c['html'] ? $row["dt_$c[name]"] : $cells[$c['name']];
					$value = (string) ($c['options'][$value ?? ''] ?? $value);
					// a text that a spreadsheet would calculate
					return !is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'$value" : $value;
				}, $columns));
			}
			if (count($rows) < self::PART) {
				break;
			}
		}
	}

	private function download(string $type, array $q): never
	{
		$type = $type === 'xlsx' ? 'xlsx' : 'csv';
		$file = $this->$type($q);
		$this->send(200, ['Content-Type' => $type === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8',
			'Content-Disposition' => "attachment; filename=\"$this->table-" . date('Y-m-d') . ".$type\""], $file);
	}
}
