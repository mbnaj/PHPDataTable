<?php

namespace Mbnaj\DataTable;

// Pictures of the editor and of image fields. The file is drawn again, so nothing of the original remains but the picture.
trait Upload
{
	private const PICTURE_BYTES = 8388608;
	private const PICTURE_PIXELS = 25000000; // what the memory of PHP can hold
	private const PICTURE_WIDTH = 1600;
	private const PICTURE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'png'];

	/** Keeps a picture of the editor in <uploads>/<month>/, or one of an image field in its folder; returns its url and its name there */
	public function picture(string $file, int $size, string $mode = '', string $name = ''): array
	{
		$field = $name === '' ? null : $this->fields[$mode][$name] ?? [];
		[$folder, $url] = $field === null ? (self::given('uploads') ?: [null, null]) : (($field['folder'] ?? []) ?: [null, null]);
		$allowed = $field === null ? $this->allow['add'] || $this->allow['edit'] : ($this->allow[$mode] ?? isset($this->fields[$mode]));
		if ($folder === null || !$allowed) {
			return $this->no('not_allowed');
		}
		if ($size > self::PICTURE_BYTES) {
			return $this->no('picture_big');
		}
		$info = $size ? @getimagesize($file) : false;
		$ext = self::PICTURE_TYPES[$info[2] ?? -1] ?? null;
		if (!$ext) {
			return $this->no('picture_type');
		}
		if ($info[0] * $info[1] > self::PICTURE_PIXELS) {
			return $this->no('picture_big');
		}
		$image = @imagecreatefromstring((string) file_get_contents($file));
		if (!$image) {
			return $this->no('picture_type');
		}
		$turn = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? [3 => 180, 6 => 270, 8 => 90][@exif_read_data($file)['Orientation'] ?? 0] ?? 0 : 0; // photos of phones
		$image = $turn ? imagerotate($image, $turn, 0) : $image;
		imagepalettetotruecolor($image);
		$width = $field['width'] ?? self::PICTURE_WIDTH;
		if (imagesx($image) > $width) {
			$image = imagescale($image, $width);
		}
		imagealphablending($image, false);
		imagesavealpha($image, true);
		$name = ($field === null ? date('Y-m') . '/' : '') . bin2hex(random_bytes(16)) . ".$ext";
		$to = "$folder/$name";
		if (!is_dir(dirname($to))) {
			@mkdir(dirname($to), 0755, true);
		}
		$rules = "$folder/.htaccess";
		if ($field === null && !is_file($rules)) { // nothing here is a program
			@file_put_contents($rules, "SetHandler default-handler\nOptions -Indexes -ExecCGI\n<FilesMatch \"\\.(?!(jpe?g|png|webp)$)[^.]*$\">\n\tRequire all denied\n</FilesMatch>\n");
		}
		$done = match ($ext) {
			'jpg' => @imagejpeg($image, $to, 85),
			'png' => @imagepng($image, $to),
			'webp' => @imagewebp($image, $to, 85),
		};
		return $done ? ['ok' => true, 'url' => is_string($url) ? $url . $name : $url($name), 'name' => $name] : $this->no('failed');
	}

	/** The address of the picture that a row has in this column */
	private function pictureUrl(string $name, ?string $file): string
	{
		$url = null;
		foreach ($this->fields as $fields) {
			$url ??= $fields[$name]['folder'][1] ?? null;
		}
		return (string) $file === '' || $url === null ? '' : (is_string($url) ? $url . rawurlencode($file) : $url($file));
	}

	/** After a change: deletes the pictures of these old rows that the library saved and no row has any more */
	private function dropPictures(array $rows): void
	{
		foreach ($this->fields as $fields) {
			foreach (array_filter($fields, fn($f) => $f['type'] === 'image') as $name => $f) {
				foreach (array_unique(array_filter(array_column($rows, $name))) as $file) {
					if (preg_match('/^[0-9a-f]{32}\.(jpg|png|webp)\z/', $file) && (string) ($this->db->query("select count(*) n from {$this->db->quote($this->table)} where {$this->db->quote($name)}=?", [$file])[0]['n'] ?? '') === '0') {
						@unlink("{$f['folder'][0]}/$file");
					}
				}
			}
		}
	}
}
