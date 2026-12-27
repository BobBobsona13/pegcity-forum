<?php
namespace Town\Town;

/**
 * GIFs that move. A still picture can be drawn anew, this one is written anew instead, block by block: only its pictures, how long
 * each of them stands and how often they repeat. Comments, notes of programs and whatever stands behind its end stay out.
 */
final class Gif
{
    /** What a phone can still play: pixels on the longer side, pictures, pixels of all pictures together, bytes. */
    public const SIDE = 2400;
    public const FRAMES = 600;
    public const DOTS = 300_000_000;
    public const MOST = 20 << 20;

    public static function is(string $file): bool { return in_array(@file_get_contents($file, false, null, 0, 6), ['GIF87a', 'GIF89a'], true); }

    /** @return ?bool true: it moves, and $to is there. false: it does not move. null: it does, but it is too much or broken */
    public static function copy(string $file, string $to): ?bool
    {
        $in = @fopen($file, 'rb');
        $out = $in ? @fopen("$to.part", 'wb') : false;
        if (!$in || !$out) throw new \RuntimeException('The picture cannot be stored.');
        $n = 0;
        $done = false;
        try {
            $got = self::through($in, $out, $n);
            if (!fflush($out)) throw new \RuntimeException('The picture cannot be stored.');
            $done = $got && $n > 1;
        } finally {
            fclose($in);
            fclose($out);
            if (!$done) @unlink("$to.part");
        }
        if (!$done) return $n < 2 ? false : null;
        if (!rename("$to.part", $to)) throw new \RuntimeException('The picture cannot be stored.');
        return true;
    }

    /** @param resource $in @param resource $out @param int $n how many pictures there were @return bool false when it cannot stay as it is */
    private static function through($in, $out, int &$n): bool
    {
        $head = self::take($in, 13);
        if ($head === null) return false;
        ['w' => $w, 'h' => $h] = unpack('vw/vh', $head, 6);
        $flags = ord($head[10]);
        $table = $flags & 0x80 ? self::take($in, 3 << (($flags & 7) + 1)) : '';
        if ($table === null) return false;
        self::put($out, 'GIF89a' . substr($head, 6, 5) . $head[11] . "\0" . $table);
        $fits = max($w, $h) <= self::SIDE;
        $all = 13 + strlen($table);
        $time = '';
        while (($c = fread($in, 1)) !== '' && $c !== false && $c !== ';') {
            if ($c === '!') {
                $kind = self::take($in, 1);
                $say = self::parts($in);
                if ($kind === null || $say === null) break;
                // how long the next picture stands, and what happens to it then
                if ($kind === "\xF9" && strlen($say[0] ?? '') === 4) $time = "!\xF9\x04" . chr(ord($say[0][0]) & 0x1D) . substr($say[0], 1) . "\0";
                // how often all of it repeats
                if ($kind === "\xFF" && in_array($say[0] ?? '', ['NETSCAPE2.0', 'ANIMEXTS1.0'], true) && strlen($say[1] ?? '') === 3 && $say[1][0] === "\1") self::put($out, "!\xFF\x0BNETSCAPE2.0\x03" . $say[1] . "\0");
                continue;
            }
            if ($c !== ',') break;
            $at = self::take($in, 9);
            if ($at === null) break;
            ['x' => $x, 'y' => $y, 'w' => $fw, 'h' => $fh, 'f' => $f] = unpack('vx/vy/vw/vh/Cf', $at);
            $own = $f & 0x80 ? self::take($in, 3 << (($f & 7) + 1)) : '';
            $bits = self::take($in, 1);
            $dots = $own === null || $bits === null ? null : self::parts($in);
            if ($dots === null) break;      // the rest is missing. What came before is whole
            if (++$n > self::FRAMES || $n * $w * $h > self::DOTS || !$fw || !$fh || $x + $fw > $w || $y + $fh > $h || ord($bits) < 2 || ord($bits) > 8) $fits = false;
            if (!$fits) { if ($n > 1) return false; continue; }
            $one = $time . ',' . substr($at, 0, 8) . chr($f & 0xE7) . $own . $bits;
            foreach ($dots as $d) $one .= chr(strlen($d)) . $d;
            if (($all += strlen($one) + 1) > self::MOST) { $fits = false; continue; }
            self::put($out, "$one\0");
            $time = '';
        }
        self::put($out, ';');
        return $fits;
    }

    /** @param resource $in */
    private static function take($in, int $n): ?string
    {
        $s = '';
        while (($k = $n - strlen($s)) > 0) { if (($c = fread($in, $k)) === false || $c === '') return null; $s .= $c; }
        return $s;
    }

    /** The small pieces up to the empty one that ends them. @param resource $in @return ?list<string> null when the end is missing */
    private static function parts($in): ?array
    {
        for ($list = []; ;) {
            if (($n = self::take($in, 1)) === null) return null;
            if ($n === "\0") return $list;
            if (($list[] = self::take($in, ord($n))) === null) return null;
        }
    }

    /** @param resource $out */
    private static function put($out, string $s): void { if (fwrite($out, $s) !== strlen($s)) throw new \RuntimeException('The picture cannot be stored.'); }
}
