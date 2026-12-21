<?php
namespace App\Core;

/** File uploads. Types are checked by content; names are always generated. */
class Upload
{
    private const IMG = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    private const DOC = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    private const DIGITAL = [
        'application/pdf' => 'pdf', 'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip', 'application/epub+zip' => 'epub',
        'audio/mpeg' => 'mp3', 'video/mp4' => 'mp4', 'image/jpeg' => 'jpg', 'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public static function has(string $field): bool
    {
        $e = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;
        return is_int($e) && $e !== UPLOAD_ERR_NO_FILE;
    }

    /** @return array[] one entry per file of a multiple-file input */
    public static function many(string $field): array
    {
        $out = [];
        foreach ((array)($_FILES[$field]['name'] ?? []) as $i => $n) {
            if (($_FILES[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { continue; }
            $out[] = ['name' => $n, 'tmp_name' => $_FILES[$field]['tmp_name'][$i], 'error' => $_FILES[$field]['error'][$i], 'size' => $_FILES[$field]['size'][$i]];
        }
        return $out;
    }

    private static function check(array $f, int $maxMb, array $types): string
    {
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) { throw new UserError('That file is too large. This server accepts up to ' . ini_get('upload_max_filesize') . '.'); }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { throw new UserError('The file did not upload fully. Please try again.'); }
        if ($f['size'] > $maxMb * 1048576) { throw new UserError("Please choose a file under $maxMb MB."); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!isset($types[$mime])) { throw new UserError('That file type is not allowed. Accepted: ' . strtoupper(implode(', ', array_unique($types))) . '.'); }
        return $mime;
    }

    /** Saves a public image as WebP (when GD is available), at most $max px on its long side. */
    public static function image(array $f, string $folder, int $max = 1400): string
    {
        $mime = self::check($f, 8, self::IMG);
        $info = @getimagesize($f['tmp_name']);
        if (!$info || $info[0] * $info[1] > 40000000) { throw new UserError('That image could not be read. Please try a JPG, PNG or WebP under 40 megapixels.'); }
        $dir = DATA . '/uploads/' . $folder;
        if (!is_dir($dir)) { mkdir($dir, 0755, true); }
        $base = date('ym') . '-' . bin2hex(random_bytes(8));
        if (function_exists('imagewebp') && $mime !== 'image/gif') {
            $src = @imagecreatefromstring(file_get_contents($f['tmp_name']));
            if ($src) {
                if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                    $o = @exif_read_data($f['tmp_name'])['Orientation'] ?? 1;
                    $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
                    if ($deg) { $src = imagerotate($src, $deg, 0); }
                }
                [$w, $h] = [imagesx($src), imagesy($src)];
                $k = min(1, $max / max($w, $h));
                $dst = imagecreatetruecolor(max(1, (int)($w * $k)), max(1, (int)($h * $k)));
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
                if (imagewebp($dst, "$dir/$base.webp", 84)) { return "uploads/$folder/$base.webp"; }
            }
        }
        $name = $base . '.' . self::IMG[$mime];
        if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) { throw new UserError('The image could not be saved. Check that the uploads folder is writable.'); }
        return "uploads/$folder/$name";
    }

    /** Saves a file under storage/, which is never web accessible. */
    public static function private(array $f, string $folder, int $maxMb, bool $digital = false): string
    {
        $types = $digital ? self::DIGITAL : self::DOC;
        $mime = self::check($f, $maxMb, $types);
        $dir = DATA . '/storage/' . $folder;
        if (!is_dir($dir)) { mkdir($dir, 0755, true); }
        $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
        if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) { throw new UserError('The file could not be saved. Check that the storage folder is writable.'); }
        return "$folder/$name";
    }

    /** Removes an uploaded public image. Bundled artwork in assets/ is left alone. */
    public static function delete(string $path): void
    {
        if (preg_match('~^uploads/[\w/-]+\.\w+$~', $path) && is_file(DATA . '/' . $path)) { @unlink(DATA . '/' . $path); }
    }

    /** Shows a public image kept outside the website folder. Returns if there is no such file. */
    public static function show(string $relative): void
    {
        $file = DATA . '/uploads/' . $relative;
        if (!is_file($file)) { return; }
        header('Content-Type: image/' . str_replace('jpg', 'jpeg', pathinfo($file, PATHINFO_EXTENSION)));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=31536000, immutable'); // every upload gets a new name
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    /** Streams a private file, with range support left to the browser's plain download. */
    public static function send(string $relative, string $name, bool $inline = false): void
    {
        $root = realpath(DATA . '/storage');
        $file = realpath(DATA . '/storage/' . $relative);
        if (!$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) { throw new HttpError('This file is not available right now. Please contact us.', 404); }
        session_write_close();
        while (ob_get_level()) { ob_end_clean(); }
        $name = preg_replace('/[^\w .()-]+/u', '-', $name);
        header('Content-Type: ' . ($inline ? (new \finfo(FILEINFO_MIME_TYPE))->file($file) : 'application/octet-stream'));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename=\"" . preg_replace('/[^\x20-\x7e]/', '-', $name) . "\"; filename*=UTF-8''" . rawurlencode($name));
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, no-store');
        readfile($file);
        exit;
    }
}
