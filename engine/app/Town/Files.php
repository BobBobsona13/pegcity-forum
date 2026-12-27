<?php
namespace Town\Town;

use Town\Core\{HttpError, Request, Settings};

/**
 * Where shared files lie: under random names without an ending, in the data folder. The name somebody gave a file is
 * only a text in the database. Nothing in here is ever opened, run or unpacked.
 */
final class Files
{
    public const USUAL = 'zip 7z rar tar gz tgz xz png jpg jpeg gif webp bmp tga tif tiff psd kra xcf ase aseprite svg blend obj mtl fbx gltf glb stl dae 3mf vox ply wav mp3 ogg flac m4a mid midi mod xm it s3m sf2 mp4 webm ttf otf woff woff2 txt md pdf csv json xml yml yaml toml ini cfg lua py gd cs c cpp h hpp rs glsl hlsl frag vert shader wgsl tmx tsx ldtk unitypackage pck pak wad map bsp love pal gpl';
    public const PROGRAMS = ['exe', 'msi', 'bat', 'cmd', 'com', 'scr', 'pif', 'ps1', 'vbs', 'vbe', 'wsf', 'hta', 'lnk', 'reg', 'jar', 'apk', 'app', 'dmg', 'pkg', 'deb', 'rpm', 'appimage', 'sh', 'run', 'dll', 'so', 'dylib'];
    private const SHOWN = 300;                 // names from the list of a ZIP
    private const PIECE = 4 << 20;

    public function __construct(private string $data, private Settings $settings) {}

    /* ---------- limits ---------- */

    /** The biggest file this town takes, in bytes. */
    public function most(): int { return max(1, (int) $this->settings->get('files_most', '100')) << 20; }

    /** What everything of one member may weigh. 0 is no limit. */
    public function each(): int { return max(0, (int) $this->settings->get('files_each', '1000')) << 20; }

    /** What one request can bring. Bigger files come in pieces, which needs scripts in the browser. */
    public static function once(): int
    {
        $post = Request::bytes('post_max_size');
        return min(array_filter([Request::bytes('upload_max_filesize'), $post ? $post - 16384 : 0, PHP_INT_MAX], fn ($n) => $n > 0));
    }

    public static function piece(): int { return min(self::PIECE, self::once()); }

    /** @return list<string> */
    public function kinds(): array { return self::endings($this->settings->get('files_kinds', self::USUAL)); }

    /** @return list<string> "ZIP, .png" becomes zip and png */
    public static function endings(string $list): array { return array_values(array_unique(array_filter(array_map(fn ($k) => ltrim($k, '.'), preg_split('/[\s,;]+/', strtolower($list))), fn ($k) => preg_match('/^[a-z0-9]{1,12}$/', $k)))); }

    public static function ending(string $name): string { return preg_match('/\.([a-z0-9]{1,12})$/i', $name, $m) ? strtolower($m[1]) : ''; }

    public static function program(string $ending): bool { return in_array($ending, self::PROGRAMS, true); }

    /* ---------- names ---------- */

    /** The name of a file as it can be shown and offered again: no folders, nothing invisible, not endless. */
    public static function tidyName(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) $name = mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
        $name = preg_replace('/[\x00-\x1f\x7f\p{Cf}\p{Zl}\p{Zp}]/u', '', strtr($name, '\\', '/'));
        $name = trim(preg_replace('/\s+/u', ' ', strtr(substr($name, (int) strrpos("/$name", '/')), ['"' => "'", '<' => '(', '>' => ')', '|' => '-', '?' => '', '*' => '', ':' => '-'])), " .\t");
        if (mb_strlen($name) <= 120) return $name;
        $end = self::ending($name);
        return mb_substr($name, 0, 118 - strlen($end)) . ($end !== '' ? ".$end" : '');
    }

    /** @return string why a file with this name and size cannot come in, or '' */
    public function problem(string $name, int $size): string
    {
        $end = self::ending($name);
        if ($name === '' || $end === '') return 'This file has no extension.';
        if (!in_array($end, $this->kinds(), true)) return self::program($end) ? 'Programs are not allowed. Share a link instead.' : strtoupper($end) . ' files are not allowed. Put it in a ZIP.';
        if ($size < 1) return 'This file is empty.';
        return $size > $this->most() ? 'This file is ' . Photos::size($size) . '. The maximum is ' . Photos::size($this->most()) . '.' : '';
    }

    /* ---------- the store ---------- */

    /** Where a file is, or '' for a name that is none. */
    public function path(string $name): string { return preg_match('/^[a-f0-9]{32}$/D', $name) ? "$this->data/files/" . substr($name, 0, 2) . "/$name" : ''; }

    /** Makes an empty file under a new name. */
    public function fresh(): string
    {
        $name = bin2hex(random_bytes(16));
        $to = $this->path($name);
        if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0770, true) && !is_dir(dirname($to))) throw new \RuntimeException('The folder for files cannot be made.');
        if (!($f = @fopen($to, 'x'))) throw new \RuntimeException('A file cannot be stored.');
        fclose($f);
        return $name;
    }

    /** One at a time for one file. The lock is a file of its own, because on some systems nobody can read a locked one. */
    public function hold(string $name, callable $do): mixed
    {
        $lock = @fopen(dirname($this->path($name)) . '/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('An upload cannot be locked.');
        try { return $do(); } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function drop(string $name): void { if (($p = $this->path($name)) !== '') @unlink($p); }

    /** Is there room on the disk? Some hosts do not say, then nobody is stopped. */
    public function room(int $size): bool
    {
        $free = function_exists('disk_free_space') ? @disk_free_space($this->data) : false;
        return $free === false || $free > $size + (64 << 20);
    }

    /* ---------- what a file really is ---------- */

    /** @return string what is wrong with the inside of a file, or '' */
    public function look(string $path, string $name): string
    {
        $end = self::ending($name);
        $head = (string) file_get_contents($path, false, null, 0, 16);
        $starts = fn (string ...$with) => (bool) array_filter($with, fn ($w) => str_starts_with($head, $w));
        if (!self::program($end) && $starts("MZ", "\x7fELF", "\xcf\xfa\xed\xfe", "\xce\xfa\xed\xfe", "\xfe\xed\xfa\xcf", "\xfe\xed\xfa\xce", "\xca\xfe\xba\xbe")) return 'This is a program. Programs are not allowed.';
        $right = match ($end) {
            'png' => $starts("\x89PNG\r\n\x1a\n"), 'jpg', 'jpeg' => $starts("\xff\xd8\xff"), 'gif' => $starts('GIF87a', 'GIF89a'), 'webp' => $starts('RIFF') && substr($head, 8, 4) === 'WEBP',
            'zip' => $starts("PK\x03\x04", "PK\x05\x06"), '7z' => $starts("7z\xbc\xaf\x27\x1c"), 'rar' => $starts("Rar!\x1a\x07"), 'pdf' => str_contains((string) file_get_contents($path, false, null, 0, 1024), '%PDF-'),
            default => true,
        };
        if ($right && $end === 'zip' && $this->inside($path) === null) $right = false;
        return $right ? '' : 'This is not a valid ' . strtoupper($end) . ' file.';
    }

    /**
     * What a ZIP holds, read from the list at its end. Nothing is unpacked, so it does not matter what it would grow to.
     * @return array{n:int,size:int,list:list<array{string,int}>,programs:bool}|null null when it is not a whole ZIP
     */
    public function inside(string $path): ?array
    {
        $size = (int) filesize($path);
        if ($size < 22 || !($f = @fopen($path, 'rb'))) return null;
        $read = function (int $at, int $n) use ($f, $size): string { if ($at < 0 || $n < 1 || $at + $n > $size || fseek($f, $at)) return ''; $s = ''; while (strlen($s) < $n && ($x = fread($f, $n - strlen($s))) !== false && $x !== '') $s .= $x; return $s; };
        try {
            $from = max(0, $size - 65557);
            $tail = $read($from, $size - $from);
            $at = strrpos($tail, "PK\x05\x06");
            if ($at === false || strlen($tail) < $at + 22) return null;
            ['n' => $n, 'len' => $len, 'off' => $off] = unpack('vn/Vlen/Voff', $tail, $at + 10);
            $end = $from + $at;
            if ($n === 0xffff || $len === 0xffffffff || $off === 0xffffffff) {           // a very big one keeps these numbers further up
                $far = $read($end - 20, 20);
                $big = str_starts_with($far, "PK\x06\x07") ? $read(unpack('P', $far, 8)[1], 56) : '';
                if (str_starts_with($big, "PK\x06\x06")) { ['n' => $n, 'len' => $len, 'off' => $off] = unpack('Pn/Plen/Poff', $big, 32); $end = unpack('P', $far, 8)[1]; }
            }
            if ($n === 0) return ['n' => 0, 'size' => 0, 'list' => [], 'programs' => false];
            // something may stand in front of the ZIP, then all its numbers are off by that much
            $start = $read($off, 4) === "PK\x01\x02" ? $off : $end - $len;
            $list = $read($start, min($len, 4 << 20));
            $out = ['n' => 0, 'size' => 0, 'list' => [], 'programs' => false];
            for ($p = 0; $p + 46 <= strlen($list) && substr($list, $p, 4) === "PK\x01\x02"; $p += 46 + $h['name'] + $h['more'] + $h['note']) {
                $h = unpack('vflags/x10/x4/Vsize/vname/vmore/vnote', $list, $p + 8);
                $name = substr($list, $p + 46, $h['name']);
                if (strlen($name) < $h['name']) break;
                if (str_ends_with($name, '/') || $name === '') continue;
                if (!mb_check_encoding($name, 'UTF-8')) $name = mb_convert_encoding($name, 'UTF-8', 'CP850');
                $name = mb_substr(preg_replace('/[\x00-\x1f\x7f\p{Cf}\p{Zl}\p{Zp}]/u', '', strtr($name, '\\', '/')), 0, 200);
                $out['n']++;
                $out['size'] += $h['size'] === 0xffffffff ? 0 : $h['size'];
                if (count($out['list']) < self::SHOWN) $out['list'][] = [$name, $h['size']];
                if (self::program(self::ending($name))) $out['programs'] = true;
            }
            if (!$out['n'] && $p === 0) return null;
            $out['n'] = max($out['n'], $p >= strlen($list) - 45 && $len > strlen($list) ? (int) min($n, 1 << 24) : 0);
            return $out;
        } finally {
            fclose($f);
        }
    }

    /* ---------- everything together, for the town hall ---------- */

    /** Deletes parts of the store nobody holds any more. The rows are gone already. @param iterable<string> $names */
    public function dropAll(iterable $names): void { foreach ($names as $n) $this->drop($n); }
}
