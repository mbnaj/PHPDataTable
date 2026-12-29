<?php

namespace Mbnaj\DataTable;

/** The files for browsers, copied from the package to a public folder */
final class Assets
{
	/** Returns the number of files. Run it again after every update of the package. */
	public static function publish(string $to): int
	{
		$from = dirname(__DIR__) . '/assets';
		$n = 0;
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS)) as $file) {
			$target = rtrim($to, '/\\') . substr($file->getPathname(), strlen($from));
			if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) || !copy($file->getPathname(), $target)) {
				throw new \RuntimeException("Cannot write $target");
			}
			$n++;
		}
		return $n;
	}
}
