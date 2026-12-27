<?php
namespace Town\Town;

use Town\Core\Db;

/** Pictures of shared things. Drawn anew like the photos of members, once large and once small. The rows are looked after in Sharing. */
final class Shots
{
    public const MOST = 10 << 20;
    public const EACH = 8;
    public const LARGE = 1600;
    public const SMALL = 480;

    public function __construct(private Db $db, private string $data) {}

    /** Where a picture is, or '' for a name that is none. */
    public function path(string $name, bool $small = false): string { return preg_match('/^[a-f0-9]{32}$/D', $name) ? "$this->data/shots/" . substr($name, 0, 2) . "/$name" . ($small ? '-s' : '') . '.webp' : ''; }

    /** Draws both sizes from a file. @return array{name:string,w:int,h:int} */
    public function make(string $file): array
    {
        [$from, $w, $h, $held] = Photos::opened($file, self::LARGE);
        $name = bin2hex(random_bytes(16));
        $large = self::fit($from, $w, $h, self::LARGE);
        unset($from);
        $large = Photos::upright($large, $held);
        [$w, $h] = [imagesx($large), imagesy($large)];
        Photos::store($large, $this->path($name), 86);
        Photos::store(self::fit($large, $w, $h, self::SMALL), $this->path($name, true), 82);
        return ['name' => $name, 'w' => $w, 'h' => $h];
    }

    /** The whole picture, drawn anew so that its long side is not longer than this. */
    public static function fit(\GdImage $from, int $w, int $h, int $most): \GdImage
    {
        $by = min(1, $most / max($w, $h));
        $new = Photos::sheet($nw = max(1, (int) round($w * $by)), $nh = max(1, (int) round($h * $by)));
        imagecopyresampled($new, $from, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $new;
    }

    public function read(string $name, bool $small): ?string
    {
        $p = $this->path($name, $small);
        return $p !== '' && is_file($p) ? (string) file_get_contents($p) : null;
    }

    public function drop(string $name): void { foreach ([false, true] as $s) if (($p = $this->path($name, $s)) !== '') @unlink($p); }

    /** Pictures that were put into a form nobody sent. */
    public function tidy(): void { $this->clear('made < ?', now() - 86400); }

    /** The same for one member who leaves. */
    public function leave(int $member): void { $this->clear('member = ?', $member); }

    private function clear(string $which, int $key): void
    {
        foreach ($this->db->all("SELECT id, name FROM {shots} WHERE thing = 0 AND $which LIMIT 200", [$key]) as $s) {
            if ($this->db->delete('shots', ['id' => $s['id'], 'thing' => 0])) $this->drop($s['name']);
        }
    }
}
