<?php
namespace Town\Town;

/**
 * Pictures of albums and posts. What was sent is never kept: it is drawn anew in up to three sizes, so nothing hidden
 * in the file and no place it was taken at gets into the town. A GIF that moves lies beside that, see Gif. The rows are looked after in Hanging and Clips.
 */
final class Prints
{
    /** The long side of each size, and how well it is stored. */
    public const SIZES = ['large' => [2400, 84], 'middle' => [1200, 82], 'small' => [480, 80]];

    public function __construct(private string $data) {}

    /** Where a picture is, or '' for a name that is none. */
    public function path(string $name, string $size): string { return preg_match('/^[a-f0-9]{32}$/D', $name) && isset(self::SIZES[$size]) ? "$this->data/prints/" . substr($name, 0, 2) . "/$name-$size[0].webp" : ''; }

    private function moving(string $name): string { return ($p = $this->path($name, 'large')) === '' ? '' : substr($p, 0, -6) . 'a.gif'; }

    /** @return array{name:string,w:int,h:int,size:int,moves:int,still:bool} how big the largest one is, what all of them weigh, if it moves, and if it would but cannot stay so */
    public function make(string $file): array
    {
        [$from, $w, $h, $held] = Photos::opened($file, self::SIZES['large'][0]);
        $name = bin2hex(random_bytes(16));
        $i = Shots::fit($from, $w, $h, self::SIZES['large'][0]);
        unset($from);
        $i = Photos::upright($i, $held);
        $all = [$w, $h] = [imagesx($i), imagesy($i)];
        $bytes = 0;
        try {
            foreach (self::SIZES as $size => [$side, $quality]) {
                // one that would be nearly the same as the size above is left out, see find()
                if ($size !== 'large' && max($w, $h) < $side * 1.2) continue;
                if (max($w, $h) > $side) { $i = Shots::fit($i, $w, $h, $side); [$w, $h] = [imagesx($i), imagesy($i)]; }
                Photos::store($i, $to = $this->path($name, $size), $quality);
                clearstatcache(true, $to);
                $bytes += (int) filesize($to);
            }
            $moves = Gif::is($file) ? Gif::copy($file, $to = $this->moving($name)) : false;
            if ($moves) $bytes += (int) filesize($to);
        } catch (\Throwable $e) {
            $this->drop($name);
            throw $e;
        }
        return ['name' => $name, 'w' => $all[0], 'h' => $all[1], 'size' => $bytes, 'moves' => (int) $moves, 'still' => $moves === null];
    }

    /** The file for this size, or the next bigger one there is. '' when there is none. "moving" is the GIF, if it is one. */
    public function find(string $name, string $size): string
    {
        if ($size === 'moving') return is_file($p = $this->moving($name)) ? $p : $this->find($name, 'large');
        $all = array_keys(self::SIZES);
        for ($i = (int) array_search($size, $all, true); $i >= 0; $i--) if (($p = $this->path($name, $all[$i])) !== '' && is_file($p)) return $p;
        return '';
    }

    public function drop(string $name): void { foreach ([...array_map(fn ($s) => $this->path($name, $s), array_keys(self::SIZES)), $this->moving($name)] as $p) if ($p !== '') @unlink($p); }

    /** @param iterable<string> $names */
    public function dropAll(iterable $names): void { foreach ($names as $n) $this->drop($n); }
}
