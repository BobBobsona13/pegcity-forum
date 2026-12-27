<?php
namespace Town\Town;

use Town\Core\{HttpError, Request};

/**
 * Pictures of members. What was sent is never kept: it is read, checked, and drawn anew as a small square,
 * so nothing hidden in the file and no place it was taken at gets into the town.
 */
final class Photos
{
    public const SIDE = 320;
    public const MOST = 5 << 20;
    private const LEAST = 48;            // pixels on the short side
    private const KINDS = ['image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function __construct(private string $data) {}

    public static function works(): bool { return extension_loaded('gd') && extension_loaded('fileinfo') && function_exists('imagewebp'); }

    /** What this server really takes, in bytes. */
    public static function limit(int $most = self::MOST): int
    {
        $post = Request::bytes('post_max_size');
        return min(array_filter([$most, Request::bytes('upload_max_filesize'), $post ? $post - 4096 : 0], fn ($n) => $n > 0));
    }

    public static function size(int $bytes): string { return $bytes >= 1 << 30 ? round($bytes / (1 << 30), 1) . ' GB' : ($bytes >= 1 << 20 ? round($bytes / (1 << 20), $bytes < 10 << 20 ? 1 : 0) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB'); }

    /** @param mixed $file one entry of $_FILES. @return string the name of the new picture */
    public function take(mixed $file): string { return $this->make(self::sent($file)); }

    /** @param mixed $file one entry of $_FILES. @return string where the picture lies until this page is done */
    public static function sent(mixed $file, int $most = self::MOST): string
    {
        $why = is_array($file) && is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE;
        $big = 'This picture is too large. The maximum is ' . self::size(self::limit($most)) . '.';
        if ($why !== UPLOAD_ERR_OK) throw new HttpError(422, match ($why) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $big,
            UPLOAD_ERR_NO_FILE => 'Choose a picture first.',
            UPLOAD_ERR_PARTIAL => 'Upload incomplete. Please try again.',
            default => 'Upload failed.',
        });
        if (!is_uploaded_file($file['tmp_name'])) throw new HttpError(422, 'Choose a picture first.');
        if (filesize($file['tmp_name']) > $most) throw new HttpError(422, $big);
        return $file['tmp_name'];
    }

    /** Opens a picture, whatever kind it is, or says what is wrong with it. $side: the long side of what will be drawn from it. @return array{\GdImage,int,int,int} the picture, how wide, how high, and how it was held */
    public static function opened(string $file, int $side = 0): array
    {
        if (!self::works()) throw new HttpError(422, 'Pictures are not supported on this server.');
        $kind = self::KINDS[(string) (new \finfo(FILEINFO_MIME_TYPE))->file($file)] ?? throw new HttpError(422, 'Use a JPG, PNG, GIF or WebP file.');
        [$w, $h, $type] = @getimagesize($file) ?: [0, 0, 0];
        if (!$w || !$h || image_type_to_mime_type($type) !== "image/$kind") throw new HttpError(422, 'This picture is damaged.');
        if (min($w, $h) < self::LEAST) throw new HttpError(422, 'This picture is too small. Minimum ' . self::LEAST . ' by ' . self::LEAST . ' pixels.');
        // opening a picture takes memory by its width and height, whatever the file weighs. Running out cannot be caught, so count first
        $by = min(1, $side / max($w, $h));
        if ($w > 20000 || $h > 20000 || !self::room((int) ($w * $h * 5 + $w * $by * $h * $by * 5))) throw new HttpError(422, "This picture is too large, $w by $h pixels.");
        $from = @("imagecreatefrom$kind")($file) ?: throw new HttpError(422, 'This picture is damaged.');
        return [$from, $w, $h, $kind === 'jpeg' ? self::turned($file) : 1];
    }

    /** An empty picture you can see through. */
    public static function sheet(int $w, int $h): \GdImage
    {
        $new = imagecreatetruecolor($w, $h);
        imagealphablending($new, false);
        imagesavealpha($new, true);
        imagefill($new, 0, 0, imagecolorallocatealpha($new, 255, 255, 255, 127));
        return $new;
    }

    public static function store(\GdImage $i, string $to, int $quality): void
    {
        if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0770, true) && !is_dir(dirname($to))) throw new \RuntimeException('The folder for pictures cannot be made.');
        if (!imagewebp($i, "$to.part", $quality) || !rename("$to.part", $to)) throw new \RuntimeException('The picture cannot be stored.');
    }

    /** Draws the picture anew from a file and stores it. */
    public function make(string $file): string
    {
        [$from, $w, $h, $held] = self::opened($file);
        $cut = min($w, $h);
        $side = min(self::SIDE, $cut);
        $new = self::sheet($side, $side);
        imagecopyresampled($new, $from, 0, 0, intdiv($w - $cut, 2), intdiv($h - $cut, 2), $side, $side, $cut, $cut);
        unset($from);
        $name = bin2hex(random_bytes(16));
        self::store(self::upright($new, $held), $this->path($name), 86);
        return $name;
    }

    /** Where a picture is, or '' for a name that is none. */
    public function path(string $name): string { return preg_match('/^[a-f0-9]{32}$/D', $name) ? "$this->data/photos/" . substr($name, 0, 2) . "/$name.webp" : ''; }

    public function read(string $name): ?string
    {
        $p = $this->path($name);
        return $p !== '' && is_file($p) ? (string) file_get_contents($p) : null;
    }

    public function drop(string $name): void { if (($p = $this->path($name)) !== '') @unlink($p); }

    private static function room(int $need): bool
    {
        $free = function () { $max = Request::bytes('memory_limit'); return $max <= 0 ? PHP_INT_MAX : $max - memory_get_usage(true) - (8 << 20); };
        if ($need > 400 << 20) return false;
        if ($need > $free()) @ini_set('memory_limit', (string) (memory_get_usage(true) + $need + (24 << 20)));
        return $need <= $free();
    }

    /** Phones store a picture as the lens saw it, with a note on how to turn it. */
    public static function upright(\GdImage $i, int $note): \GdImage
    {
        if (in_array($note, [2, 4, 5, 7], true)) imageflip($i, $note === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        $turn = [3 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90][$note] ?? 0;
        if (!$turn) return $i;
        $r = imagerotate($i, $turn, imagecolorallocatealpha($i, 255, 255, 255, 127));
        imagesavealpha($r, true);
        return $r;
    }

    /** That note, 1 to 8. Read here, because many servers come without the exif part of PHP. */
    public static function turned(string $file): int
    {
        $s = (string) file_get_contents($file, false, null, 0, 1 << 17);
        for ($at = 2, $n = strlen($s); $at + 4 <= $n && $s[$at] === "\xFF"; $at += 2 + $len) {
            $len = unpack('n', $s, $at + 2)[1];
            if ($s[$at + 1] === "\xDA" || $len < 2) break;
            if ($s[$at + 1] !== "\xE1" || substr($s, $at + 4, 6) !== "Exif\0\0") continue;
            $t = substr($s, $at + 10, $len - 8);
            $two = str_starts_with($t, 'II') ? 'v' : 'n';
            $four = $two === 'v' ? 'V' : 'N';
            if (strlen($t) < 10) break;
            $dir = unpack($four, $t, 4)[1];
            if ($dir + 2 > strlen($t)) break;
            for ($i = 0, $c = unpack($two, $t, $dir)[1]; $i < $c; $i++) {
                $e = $dir + 2 + $i * 12;
                if ($e + 12 > strlen($t)) break 2;
                if (unpack($two, $t, $e)[1] === 0x0112) { $o = unpack($two, $t, $e + 8)[1]; return $o >= 1 && $o <= 8 ? $o : 1; }
            }
            break;
        }
        return 1;
    }
}
