<?php
namespace Town\Core;

/**
 * Turns what people type into HTML. The text is read once from front to back into a tree, and the tree is printed
 * with fixed pieces of HTML. Nothing a person typed is ever used as HTML: it all goes through e().
 *
 * [b] [i] [u] [s]  [h]heading[/h]  [url]address[/url]  [url=address]text[/url]  [img]address[/img]  [img=what it shows]address[/img]
 * [quote]  [quote="name" post=12]  [code]  [list] or [list=1] with [*]  [spoiler]  [spoiler=title]
 * [pic]12[/pic] is a picture that hangs on the same post, and nothing anywhere else.
 * @Name is a way to somebody who lives here. Names can have spaces, so the longest one that fits counts.
 */
final class Markup
{
    public const MAX = 30000;
    private const INLINE = ['b' => 'strong', 'i' => 'em', 'u' => 'u', 's' => 's'];
    private const BLOCK = ['quote', 'list', 'spoiler', 'h'];
    private const DEEP = 12;
    private const PICTURES = 40;
    private const TAGS = 'b|i|u|s|h|url|img|pic|quote|code|list|spoiler|\*';
    private const LINE = 'b|i|u|s|url';
    private const CALLS = 50;            // how many @ in one text are looked at
    private const ADDRESS = '~(\bhttps?://[^\s<>"\[\]]{3,2000})~iu';

    private int $pictures = 0;
    /** The pictures this text may show, by number. */
    private array $clips = [];
    /** Those the last text did show. @var array<int,int> */
    public array $shown = [];
    /** Everybody who was asked for on this page, as it was typed. @var array<string,array{int,string,bool}|null> */
    private array $folk = [];

    /**
     * @param string $home the saved address of the town, to tell our own links from others
     * @param ?\Closure $whom gets names as they were typed and gives back those that are somebody's: number, address of the profile or '', is it the reader
     */
    public function __construct(private string $home = '', private ?\Closure $whom = null) {}

    /** @param list<array> $clips what hangs on this post, see Clips */
    public function html(string $text, array $clips = []): string
    {
        $this->pictures = 0;
        $this->shown = [];
        $this->clips = array_column(array_filter($clips, fn ($c) => $c['pic']), null, 'id');
        $tree = $this->tree($text);
        $this->meet($tree);
        return $this->blocks($tree);
    }

    /** One small text with letters and links only, such as a signature. Every other tag stays as it was typed. */
    public function small(string $text): string
    {
        $tree = $this->tree($text, self::LINE);
        $this->meet($tree);
        return $this->inlines($tree);
    }

    /** Only the words, on one line. For short previews. */
    public function plain(string $text, int $max = 200): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $this->words($this->tree($text), told: true)));
        if (mb_strlen($t) <= $max) return $t;
        $cut = mb_substr($t, 0, $max - 1);
        $word = mb_strrpos($cut, ' ');
        return rtrim($word > $max / 2 ? mb_substr($cut, 0, $word) : $cut, ' .,;:!?') . '…';
    }

    /** The first picture from another site in a text, or ''. */
    public function picture(string $text): string
    {
        $look = function (array $kids) use (&$look): string {
            foreach ($kids as $k) {
                if (is_string($k) || in_array($k['tag'], ['quote', 'spoiler', 'code'], true)) continue;
                if ($k['tag'] === 'img') { $a = $this->address(implode('', array_filter($k['kids'], 'is_string'))); if (str_starts_with(strtolower($a), 'https:')) return $a; }
                elseif (($a = $look($k['kids'])) !== '') return $a;
            }
            return '';
        };
        return $look($this->tree($text));
    }

    /** Is there anything to see, or only tags and spaces? */
    public function blank(string $text): bool { return !preg_match('/<img |[^\s\p{Z}\p{C}]/u', preg_replace('/<(?!img )[^>]*>/', '', $this->html($text))); }

    /** What goes into the box when somebody quotes a post. Quotes and pictures of that post are left out. */
    /** A letter is quoted without a number: 0. */
    public function quote(string $name, int $post, string $text): string
    {
        $out = '';
        foreach ($this->tree($text) as $k) $out .= is_string($k) ? $k : (in_array($k['tag'], ['quote', 'pic'], true) ? '' : ($k['tag'] === 'code' ? $k['raw'] : preg_replace('~\[pic\]\s*\d{1,10}\s*\[/pic\]~i', '', $k['raw'])));
        $out = trim(preg_replace("/\n{3,}/", "\n\n", $out));
        return '[quote="' . strtr($name, ['"' => '', ']' => '', '[' => '']) . '"' . ($post ? " post=$post" : '') . "]\n" . ($out === '' ? '…' : $out) . "\n[/quote]\n\n";
    }

    /** @return list<int> the posts that are quoted in this text */
    public function quoted(string $text): array
    {
        $out = [];
        foreach ($this->tree($text) as $k) if (is_array($k) && $k['tag'] === 'quote' && preg_match('/\bpost=(\d{1,10})/', $k['arg'], $m)) $out[] = (int) $m[1];
        return array_values(array_unique($out));
    }

    /** @return list<int> who is called with an @ in this text, but not in what others said */
    public function named(string $text, int $max = 10): array
    {
        $tree = $this->tree($text);
        $this->meet($tree);
        $out = [];
        $look = function (array $kids) use (&$look, &$out): void {
            foreach ($kids as $k) {
                if (is_string($k)) foreach ($this->calls($k) as [, $names]) foreach ($names as $n) { if ($m = $this->folk[$n] ?? null) { $out[$m[0]] = $m[0]; break; } }
                if (is_array($k) && !in_array($k['tag'], ['quote', 'code', 'img', 'pic', 'url'], true)) $look($k['kids']);
            }
        };
        $look($tree);
        return array_slice(array_values($out), 0, $max);
    }

    /** Every word somebody can search for: headings and code too, but not what others said, and nothing that is hidden until pressed. */
    public function terms(string $text): string { return $this->words($this->tree($text), ['quote', 'img', 'pic', 'spoiler']); }

    /** The same words to read: with a comma between the points of a list, and a colon after a heading. */
    public function told(string $text): string { return $this->words($this->tree($text), ['quote', 'img', 'pic', 'spoiler'], true); }

    /* ---------- reading ---------- */

    /** @return list<string|array{tag:string,arg:string,kids:array,raw:string}> */
    private function tree(string $text, string $tags = self::TAGS): array
    {
        $text = strtr($text, ["\r\n" => "\n", "\r" => "\n"]);
        preg_match_all("~\\[(/?)($tags)(?:=([^\\]\n]{0,2000}))?\\]~i", $text, $hits, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $open = [['tag' => '', 'arg' => '', 'kids' => [], 'at' => 0]];      // the tags we are inside of
        $pos = 0;
        $end = [];                                                          // where the next [/code], [/img] and [/url] is, looked up once
        foreach ($hits as $h) {
            [$raw, $at] = $h[0];
            if ($at < $pos) continue;                                       // inside a [code] or [img] that was already read
            $tag = strtolower($h[2][0]);
            $arg = trim($h[3][0] ?? '');
            $this->add($open, substr($text, $pos, $at - $pos));
            $pos = $at + strlen($raw);

            if ($h[1][0] !== '') {                                          // a closing tag
                if (!$this->close($open, $tag, $text, $pos)) $this->add($open, $raw);
                continue;
            }
            if ($tag === '*') {
                $this->drop($open, $text);
                $in = &$open[count($open) - 1];
                $in['tag'] === 'list' ? $in['kids'][] = ['tag' => '*', 'arg' => '', 'kids' => [], 'raw' => $raw] : $this->add($open, $raw);
                unset($in);
                continue;
            }
            if ($tag === 'code' || $tag === 'img' || $tag === 'pic' || ($tag === 'url' && $arg === '')) {      // read as it is, up to its end
                if (!isset($end[$tag]) || $end[$tag] < $pos) $end[$tag] = ($e = stripos($text, "[/$tag]", $pos)) === false ? PHP_INT_MAX : $e;
                $e = $end[$tag];
                $in = $e === PHP_INT_MAX ? '' : substr($text, $pos, $e - $pos);
                if ($e === PHP_INT_MAX || ($tag === 'pic' ? !preg_match('/^\s*\d{1,10}\s*$/', $in) : $tag !== 'code' && !$this->address($in))) { $this->add($open, $raw); continue; }
                $pos = $e + strlen($tag) + 3;
                if ($tag === 'code') $this->drop($open, $text);
                $open[count($open) - 1]['kids'][] = ['tag' => $tag, 'arg' => $arg, 'kids' => [$in], 'raw' => substr($text, $at, $pos - $at)];
                continue;
            }
            if (count($open) > self::DEEP || ($tag === 'url' && !$this->address($arg))) { $this->add($open, $raw); continue; }
            if (in_array($tag, self::BLOCK, true)) $this->drop($open, $text);      // a quote cannot start in the middle of bold
            $open[] = ['tag' => $tag, 'arg' => $arg, 'kids' => [], 'at' => $at];
        }
        $this->add($open, substr($text, $pos));
        while (count($open) > 1) $this->undo($open, $text);
        return $open[0]['kids'];
    }

    private function add(array &$open, string $s): void { if ($s !== '') $open[count($open) - 1]['kids'][] = $s; }

    /** Closes the nearest tag of this kind, but never reaches out of a quote or a list to do it. */
    private function close(array &$open, string $tag, string $text, int $end): bool
    {
        for ($i = count($open) - 1; $i > 0; $i--) {
            if ($open[$i]['tag'] === $tag) break;
            if (in_array($open[$i]['tag'], self::BLOCK, true) && !in_array($tag, self::BLOCK, true)) return false;
        }
        if ($i < 1) return false;
        while (count($open) - 1 > $i) $this->undo($open, $text);
        $n = array_pop($open);
        $open[count($open) - 1]['kids'][] = ['tag' => $n['tag'], 'arg' => $n['arg'], 'kids' => $n['kids'], 'raw' => substr($text, $n['at'], $end - $n['at'])];
        return true;
    }

    /** A tag nobody closed was not meant as a tag. It goes back to being text. */
    private function undo(array &$open, string $text): void
    {
        $n = array_pop($open);
        $in = &$open[count($open) - 1]['kids'];
        $in[] = substr($text, $n['at'], (int) strpos($text, ']', $n['at']) + 1 - $n['at']);
        foreach ($n['kids'] as $k) $in[] = $k;
    }

    private function drop(array &$open, string $text): void
    {
        while (count($open) > 1 && !in_array($open[count($open) - 1]['tag'], self::BLOCK, true)) $this->undo($open, $text);
    }

    /* ---------- names ---------- */

    /** Where a plain piece of text calls somebody. @return list<array{int,list<string>}> the place of the @, and every name it could be, the longest first */
    private function calls(string $s): array
    {
        if (!str_contains($s, '@')) return [];
        $out = [];
        foreach (preg_split(self::ADDRESS, $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE) as $i => [$part, $at]) {
            if ($i % 2 || !preg_match_all('~(?<![\p{L}\p{M}\p{N}@._/-])@([\p{L}\p{N}][\p{L}\p{M}\p{N} _.-]{0,40})~u', $part, $m, PREG_OFFSET_CAPTURE)) continue;
            foreach (array_slice($m[1], 0, self::CALLS) as [$run, $o]) {
                // a name ends where a word ends
                preg_match_all('/[\p{L}\p{M}\p{N}](?![\p{L}\p{M}\p{N}])/u', $run, $ends, PREG_OFFSET_CAPTURE);
                $names = array_map(fn ($e) => substr($run, 0, $e[1] + strlen($e[0])), $ends[0]);
                $out[] = [$at + $o - 1, array_reverse(array_values(array_filter($names, fn ($n) => mb_strlen($n) > 2)))];
            }
        }
        return $out;
    }

    /** Asks once for everybody a text could mean. */
    private function meet(array $kids): void
    {
        if (!$this->whom) return;
        $ask = [];
        $n = 0;
        $look = function (array $kids) use (&$look, &$ask, &$n): void {
            foreach ($kids as $k) {
                if (is_array($k)) { if (!in_array($k['tag'], ['code', 'img', 'pic'], true)) $look($k['kids']); continue; }
                foreach ($this->calls($k) as [, $names]) { if (++$n > self::CALLS) return; foreach ($names as $x) if (!array_key_exists($x, $this->folk)) $ask[$x] = null; }
            }
        };
        $look($kids);
        if ($ask) $this->folk += ($this->whom)(array_map('strval', array_keys($ask))) + $ask;
    }

    /** Plain text without addresses, with the names in it. */
    private function people(string $s): string
    {
        $out = '';
        $pos = 0;
        foreach ($this->calls($s) as [$at, $names]) {
            foreach ($names as $n) {
                if (!$m = $this->folk[$n] ?? null) continue;
                if ($m[1] !== '') { $out .= nl2br(e(substr($s, $pos, $at - $pos)), false) . '<a class="at' . ($m[2] ? ' me' : '') . '" href="' . e($m[1]) . '">@' . e($n) . '</a>'; $pos = $at + 1 + strlen($n); }
                break;
            }
        }
        return $out . nl2br(e(substr($s, $pos)), false);
    }

    /* ---------- printing ---------- */

    /** Paragraphs with quotes, lists and code between them. */
    private function blocks(array $kids, bool $bare = false): string
    {
        $out = [];
        $line = '';
        $end = function () use (&$out, &$line) {
            $p = trim(preg_replace('~^(?:<br>\s*)+|(?:<br>\s*)+$~', '', trim($line)));
            if ($p !== '') $out[] = [$p, true];
            $line = '';
        };
        foreach ($kids as $k) {
            if (is_array($k) && ($k['tag'] === 'code' || in_array($k['tag'], self::BLOCK, true))) {
                $end();
                $out[] = [$this->block($k), false];
            } elseif (is_string($k)) {
                foreach (preg_split('/\n[ \t]*\n\s*/', $k) as $i => $part) {
                    if ($i) $end();
                    $line .= $this->text($part);
                }
            } else {
                $line .= $this->inline($k);
            }
        }
        $end();
        if ($bare && count($out) === 1) return $out[0][0];
        return implode("\n", array_map(fn ($o) => $o[1] ? "<p>$o[0]</p>" : $o[0], $out));
    }

    private function block(array $n): string
    {
        switch ($n['tag']) {
            case 'code': return '<pre><code>' . e(trim($n['kids'][0], "\n")) . '</code></pre>';
            case 'h': return '<h3>' . $this->inlines($n['kids']) . '</h3>';
            case 'spoiler': return '<details class="hush"><summary>' . ($n['arg'] === '' ? 'Spoiler' : e(mb_substr(trim($n['arg'], '"'), 0, 100))) . '</summary><div>' . $this->blocks($n['kids']) . '</div></details>';
            case 'quote':
                preg_match('/^"?(.{0,60}?)"?(?:\s+post=(\d{1,10}))?$/u', $n['arg'], $m);
                $who = trim($m[1] ?? '');
                $by = $who === '' ? '' : e($who) . ' wrote';
                return '<blockquote>' . ($by === '' ? '' : '<b>' . (isset($m[2]) ? '<a href="' . e(url("/post/$m[2]")) . "\">$by</a>" : $by) . '</b>') . $this->blocks($n['kids']) . '</blockquote>';
        }
        // a list: everything after a star is one entry, what stands before the first star stays above the list
        $items = [];
        $above = [];
        foreach ($n['kids'] as $k) {
            if (is_array($k) && $k['tag'] === '*') $items[] = [];
            elseif ($items) $items[count($items) - 1][] = $k;
            else $above[] = $k;
        }
        $t = $n['arg'] === '' ? 'ul' : 'ol';
        return $this->blocks($above) . ($items ? "<$t>" . implode('', array_map(fn ($i) => '<li>' . $this->blocks($i, true) . '</li>', $items)) . "</$t>" : '');
    }

    private function inlines(array $kids): string { return implode('', array_map(fn ($k) => is_string($k) ? $this->text($k) : $this->inline($k), $kids)); }

    private function inline(array $n): string
    {
        if (isset(self::INLINE[$n['tag']])) { $t = self::INLINE[$n['tag']]; return "<$t>" . $this->inlines($n['kids']) . "</$t>"; }
        if ($n['tag'] === 'img') {
            $a = $this->address($n['kids'][0]);
            // pictures from plain http would be blocked by the browser, so they become a link. Our own are fine
            if ((!str_starts_with(strtolower($a), 'https:') && !$this->ours($a)) || ++$this->pictures > self::PICTURES) return $this->link($a, e($n['arg'] ?: $a));
            return '<img src="' . e($a) . '" alt="' . e(mb_substr($n['arg'], 0, 200)) . '" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
        }
        if ($n['tag'] === 'pic') {
            $c = $this->clips[(int) $n['kids'][0]] ?? null;
            if (!$c || ++$this->pictures > self::PICTURES) return '';
            $this->shown[$c['id']] = $c['id'];
            return clip_link($c, '(min-width: 1100px) 780px, 92vw');
        }
        if ($n['tag'] === 'url') {
            if ($n['arg'] === '') { $a = $this->address($n['kids'][0]); return $this->link($a, e($this->short($a))); }
            // no links inside links
            $in = preg_replace('~</?a\b[^>]*>~', '', $this->inlines($n['kids']));
            $a = $this->address($n['arg']);
            return $this->link($a, trim($in) === '' ? e($this->short($a)) : $in);
        }
        return e($n['raw']);
    }

    /** Plain text: bare addresses become links, line ends become breaks. */
    private function text(string $s): string
    {
        $out = '';
        foreach (preg_split(self::ADDRESS, $s, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $rest = '';
            if ($i % 2) {
                // a full stop or a closing bracket after an address belongs to the sentence
                while (preg_match('/[.,;:!?\'*_~]$/', $part) || (str_ends_with($part, ')') && substr_count($part, ')') > substr_count($part, '('))) { $rest = substr($part, -1) . $rest; $part = substr($part, 0, -1); }
                if ($a = $this->address($part)) { $out .= $this->link($a, e($this->short($a))) . e($rest); continue; }
            }
            $out .= $this->people($part . $rest);
        }
        return $out;
    }

    private function link(string $a, string $html): string
    {
        return '<a href="' . e($a) . '"' . ($this->ours($a) ? '' : ' rel="nofollow ugc noopener"') . ">$html</a>";
    }

    private function short(string $a): string
    {
        $a = preg_replace('~^https?://(?:www\.)?~i', '', rtrim($a, '/'));
        return mb_strlen($a) > 60 ? mb_substr($a, 0, 40) . '…' . mb_substr($a, -15) : $a;
    }

    /** The address if it is a web address we want to link to, or ''. */
    public function address(string $a): string
    {
        $a = trim($a, " \t\n\"'");
        if (preg_match('~^www\.[^\s/]+\.~i', $a)) $a = "https://$a";
        if (strlen($a) > 2000 || !preg_match('~^https?://([^\s/?#\\\\"<>@]+)([/?#][^\s"<>\\\\]*)?$~iu', $a, $m)) return '';      // no name@host tricks
        return preg_match('~^(?:[\p{L}\p{N}](?:[\p{L}\p{N}\p{M}-]*[\p{L}\p{N}\p{M}])?(?:\.|(?=:|$)))+(?::\d{1,5})?$~uD', $m[1]) || preg_match('~^\[[0-9a-f:.]+\](?::\d{1,5})?$~iD', $m[1]) ? $a : '';
    }

    /** Does this address lead into our own town? */
    public function ours(string $a): bool
    {
        $home = parse_url($this->home);
        $to = parse_url($a);
        if (!$home || !$to || !isset($home['host'])) return false;
        $port = fn ($u) => $u['port'] ?? (strtolower($u['scheme']) === 'http' ? 80 : 443);
        $path = rtrim($home['path'] ?? '', '/') . '/';
        return strtolower($to['host'] ?? '') === strtolower($home['host']) && $port($to) === $port($home) && str_starts_with(($to['path'] ?? '') . '/', $path);
    }

    private function words(array $kids, array $not = ['quote', 'code', 'img', 'pic', 'spoiler', 'h'], bool $told = false): string
    {
        $out = ''; $done = [];
        foreach ($kids as $k) {
            if (is_string($k)) $out .= $k;
            elseif ($k['tag'] === 'url' && $k['arg'] === '') $out .= $this->short($k['kids'][0]);
            elseif ($k['tag'] === '*') { $done[] = $told ? self::ends($out, ',') : $out; $out = ' '; }
            elseif (!in_array($k['tag'], $not, true)) {
                $in = $this->words($k['kids'], $not, $told);
                if ($told && ($k['tag'] === 'h' || $k['tag'] === 'list')) $in = self::ends($in, $k['tag'] === 'h' ? ':' : '.');
                $out .= $in . (in_array($k['tag'], self::BLOCK, true) ? ' ' : '');
            }
        }
        return implode('', $done) . $out;
    }

    /** Puts a sign behind a text that ends without one. */
    private static function ends(string $text, string $sign): string
    {
        $text = rtrim($text, ", \n\t");
        return preg_match('/[\p{L}\p{N})"\']$/u', $text) ? $text . $sign : $text;
    }
}
