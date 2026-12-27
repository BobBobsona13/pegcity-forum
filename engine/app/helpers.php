<?php
use Town\Core\{App, Response};

function app(): App { return App::$it; }

function now(): int { return App::$time ?? time(); }

/** Every value printed on a page goes through here. */
function e(string|int|float|null $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'); }

/** The only way links are made, so the town also works in a subfolder and on servers without rewriting. */
function url(string $path = '/', array $query = []): string
{
    [$path, $hash] = array_pad(explode('#', $path, 2), 2, null);
    $q = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    $p = implode('/', array_map('rawurlencode', explode('/', $path)));
    $u = app()->req->base . (app()->config['pretty'] ?? false ? $p . ($q ? "?$q" : '') : ($path === '/' ? '/' . ($q ? "?$q" : '') : "/index.php?$p" . ($q ? "&$q" : '')));
    return $u . ($hash === null ? '' : "#$hash");
}

/** A full address for mails. Uses what was saved at install, never what the browser claims. */
function full_url(string $path, array $query = []): string
{
    $u = url($path, $query);
    return rtrim(app()->config['address'], '/') . substr($u, strlen(app()->req->base));
}

/** The readable part of an address. May be empty, the number in front is what counts. */
function slug(string $name): string
{
    static $t = null;
    if (class_exists(\Transliterator::class)) $t ??= \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
    return trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', $t ? (string) $t->transliterate($name) : strtolower($name)), '-'), 0, 60), '-');
}

function board_path(array $b, int $page = 1): string { return rtrim("/board/$b[id]-" . slug($b['name']), '-') . ($page > 1 ? "/$page" : ''); }

function topic_path(array $t, int $page = 1, int $post = 0): string { return rtrim("/topic/$t[id]-" . slug($t['title']), '-') . ($page > 1 ? "/$page" : '') . ($post ? "#p$post" : ''); }

function member_path(array $m): string { return rtrim("/member/$m[id]-" . slug($m['name']), '-'); }

function shelf_path(array $s): string { return rtrim("/shelf/$s[id]-" . slug($s['name']), '-'); }

function thing_path(array $t): string { return rtrim("/resource/$t[id]-" . slug($t['title']), '-'); }

function album_path(array $a, int $page = 1): string { return rtrim("/album/$a[id]-" . slug($a['title']), '-') . ($page > 1 ? "/$page" : ''); }

/** Where a picture of the gallery or of a post comes from: our own store, or another site. */
function print_src(array $p, string $size = ''): string { return ($p['link'] ?? '') !== '' ? $p['link'] : url((isset($p['pic']) ? '/clip/' : '/hung/') . $p['file'] . ($size === '' || $size === 'large' ? '' : "/$size")); }

/**
 * A picture of the gallery. The browser takes the size it needs: $wide says how much room there is, like in "sizes".
 * Nobody tells the other site which page of ours it was shown on.
 */
function print_img(array $p, string $wide, string $alt = '', string $more = 'loading="lazy"'): string
{
    $at = $p['w'] && $p['h'] ? " width=\"$p[w]\" height=\"$p[h]\"" : '';
    if (($p['link'] ?? '') !== '') return '<img src="' . e($p['link']) . '" referrerpolicy="no-referrer" data-far alt="' . e($alt) . "\"$at $more>";
    $long = max(1, $p['w'], $p['h']);
    $set = [];
    foreach (Town\Town\Prints::SIZES as $size => [$side]) $set[(int) round($p['w'] * min(1, $side / $long))] = $size;
    ksort($set);
    $list = [];
    foreach ($set as $w => $size) $list[] = print_src($p, $size) . " {$w}w";
    return '<img src="' . e(print_src($p, 'middle')) . '"' . (count($list) > 1 ? ' srcset="' . e(implode(', ', $list)) . '" sizes="' . e($wide) . '"' : '') . ' alt="' . e($alt) . "\"$at $more>";
}

/** The same where it is the picture somebody came for: a GIF moves there. Everywhere else it stands still, with a mark. */
function live_img(array $p, string $wide, string $alt = '', string $more = 'loading="lazy"'): string
{
    return ($p['moves'] ?? 0) ? '<img src="' . e(print_src($p, 'moving')) . '" alt="' . e($alt) . "\" width=\"$p[w]\" height=\"$p[h]\" $more>" : print_img($p, $wide, $alt, $more);
}

/** A picture on a post. A press shows it as big as it gets. */
function clip_link(array $c, string $wide): string
{
    $name = trim(preg_replace('/\.[a-z0-9]{1,5}$/i', '', $c['file_name'])) ?: 'Picture';
    return '<a class="clip" href="' . e(print_src($c, $c['moves'] ? 'moving' : '')) . '" style="--r:' . round(max(1, $c['w']) / max(1, $c['h']), 3) . ";--w:$c[w]px\">" . live_img($c, $wide, $name) . '</a>';
}

/** A post: its text, then the pictures that are not in the text, then the files. */
function told(string $body, array $clips = []): string
{
    $html = app()->markup->html($body, $clips);
    if (!$clips) return $html;
    $shown = app()->markup->shown;
    return $html . part('clips', ['pics' => array_filter($clips, fn ($c) => $c['pic'] && !isset($shown[$c['id']])), 'files' => array_filter($clips, fn ($c) => !$c['pic'])]);
}

/**
 * How albums share a wall: one big and two tall ones, then four small ones. Every other wall is turned round.
 * @return list<string> a class for each of them
 */
function wall_plan(int $n, bool $turned = false): array
{
    $plan = [[], ['wide'], ['duo', 'duo'], ['big', 'tall', 'tall'], ['duo', 'duo', 'duo', 'duo'], ['big', 'tall', 'tall', 'duo', 'duo'], ['big', 'tall', 'tall', 'third', 'third', 'third'], ['big', 'tall', 'tall', '', '', '', '']][max(0, min(7, $n))];
    if ($turned && ($plan[0] ?? '') === 'big') [$plan[0], $plan[2]] = ['tall', 'big'];
    return $plan;
}

/** The same for a part of a row, where at most two or three fit next to each other. $w: how much of the row, of six. */
function wall_part(int $n, int $w): array
{
    if ($w === 4) return [[], ['wide'], ['duo', 'duo'], ['third', 'third', 'third'], ['duo', 'duo', 'duo', 'duo'], ['duo', 'duo', 'third', 'third', 'third'], array_fill(0, 6, 'third'), ['wide', ...array_fill(0, 6, 'third')]][max(0, min(7, $n))];
    return $n < 1 ? [] : ($n % 2 ? ['wide', ...array_fill(0, min(7, $n) - 1, 'duo')] : array_fill(0, $n, 'duo'));
}

/** The picture of a story, or the building of its board. */
function story_pic(array $t, string $wide, string $more = 'loading="lazy"'): string
{
    if ($t['pic']) return print_img($t['pic'], $wide, '', $more);
    $b = isset(Town\Town\Boards::landmarks()[$t['place']['landmark']]) ? 'b-' . $t['place']['landmark'] : 'b-lamp';
    return '<span class="nopic n' . $t['id'] % 4 . '">' . pic($b, "$b-night", 'width="640" height="640" loading="lazy" alt=""') . '</span>';
}

/** The thing that stands for a shelf. */
function shelf_pic(string $object, string $more = 'alt=""'): string { $o = isset(Town\Town\Things::OBJECTS[$object]) ? $object : 'parcel'; return pic("s-$o", "s-$o-night", 'width="640" height="640" ' . $more); }

/** What a shared thing is, in one word, and which colour it has: ["ZIP", "pack"]. */
function thing_kind(array $t): array
{
    static $all = ['pack' => 'zip 7z rar tar gz tgz xz unitypackage pck pak wad love bsp', 'sound' => 'wav mp3 ogg flac m4a mid midi mod xm it s3m sf2', 'art' => 'png jpg jpeg gif webp bmp tga tif tiff psd kra xcf ase aseprite svg pal gpl', 'model' => 'blend obj mtl fbx gltf glb stl dae 3mf vox ply map tmx tsx ldtk', 'film' => 'mp4 webm', 'font' => 'ttf otf woff woff2', 'paper' => 'txt md pdf csv'];
    if ($t['link'] !== '') return ['Link', 'link'];
    foreach ($all as $k => $list) if (in_array($t['type'], explode(' ', $list), true)) return [strtoupper($t['type']), $k];
    return [strtoupper((string) $t['type']) ?: 'File', 'code'];
}

/** The picture in a list, or a coloured tile with the type. */
function thing_pic(array $t): string
{
    [$word, $kind] = thing_kind($t);
    return $t['cover'] !== '' ? '<img class="pic" src="' . e(url("/shot/$t[cover]/small")) . '" width="480" height="360" loading="lazy" alt="">' : '<span class="pic k-' . $kind . '">' . e($word) . '</span>';
}

/** Where a link leads, short enough for a button. */
function site_name(string $link): string { $h = preg_replace('/^www\./i', '', (string) parse_url($link, PHP_URL_HOST)); return mb_strlen($h) > 26 ? mb_substr($h, 0, 24) . '…' : $h; }

function mean(array $t): string { return $t['rated'] ? number_format($t['stars'] / $t['rated'], 1) : ''; }

/** Five stars, some of them full. Read out as a number. */
function stars(int|float $n): string
{
    $full = (int) round($n);
    $out = '';
    for ($i = 1; $i <= 5; $i++) $out .= '<i' . ($i <= $full ? ' class="on"' : '') . '>' . ico('star') . '</i>';
    return '<span class="stars" role="img" aria-label="' . e(rtrim(rtrim(number_format($n, 1), '0'), '.')) . ' of 5 stars">' . $out . '</span>';
}

/** A name, as a way to the profile for those who may go there. */
function who(array $m, string $name = ''): string
{
    $n = e($name !== '' ? $name : $m['name']);
    return $m['id'] && $m['state'] === 'active' && app()->can('members.see') ? '<a class="nm" href="' . e(url(member_path($m))) . "\">$n</a>" : $n;
}

/** The same with the face. The name stands next to it, so this one is not read out twice. */
function faced(array $m, string $class = ''): string
{
    return $m['id'] && $m['state'] === 'active' && app()->can('members.see') ? '<a class="fc" href="' . e(url(member_path($m))) . '" tabindex="-1" aria-hidden="true">' . face($m, $class) . '</a>' : face($m, $class);
}

function asset(string $file): string
{
    static $seen = [];
    return $seen[$file] ??= app()->req->base . "/assets/$file?" . base_convert((string) @filemtime(app()->root . "/assets/$file"), 10, 36);
}

/** The full address of a file, for other sites that show it. Uses what was saved at install, as full_url does. */
function full_asset(string $file): string { return rtrim(app()->config['address'], '/') . substr(asset($file), strlen(app()->req->base)); }

/** Gives this page more time. Some hosts do not allow that, and then it has to do without. */
function patient(int $seconds): void { if (function_exists('set_time_limit')) @set_time_limit($seconds); }

function cookie(string $name, string $value, int $until, bool $http = true): void
{
    app()->cookies[$name] = [$value, $until];
    if (PHP_SAPI !== 'cli' && !headers_sent()) setcookie($name, $value, ['expires' => $until, 'path' => app()->req->base . '/', 'secure' => app()->req->https(), 'httponly' => $http, 'samesite' => 'Lax']);
}

/** Prints app/views/<name>.php with these values. */
function part(string $name, array $with = []): string
{
    return (function () use ($name, $with) {
        extract($with, EXTR_SKIP);
        ob_start();
        try { require app()->root . "/app/views/$name.php"; } catch (\Throwable $e) { ob_end_clean(); throw $e; }
        return ob_get_clean();
    })();
}

/** A whole page: a view inside the frame. */
function page(string $view, array $with = [], int $status = 200): Response
{
    return new Response(part('frame', ['body' => part($view, $with), 'title' => $with['title'] ?? '', 'here' => $with['here'] ?? '', 'plain' => $with['plain'] ?? false, 'still' => $with['still'] ?? false]), $status);
}

function many(int $n, string $one, string $more): string { return number_format($n) . ' ' . ($n === 1 ? $one : $more); }

function ago(int $t, bool $short = false): string
{
    $s = max(0, now() - $t);
    if ($short && $s >= 60 && $s < 3600) return intdiv($s, 60) . ' min ago';
    return match (true) {
        $s < 60 => 'just now', $s < 3600 => many(intdiv($s, 60), 'minute', 'minutes') . ' ago', $s < 86400 => many(intdiv($s, 3600), 'hour', 'hours') . ' ago',
        $s < 172800 => 'yesterday', $s < 86400 * 300 => date('j F', $t), default => date('j F Y', $t),
    };
}

/** A day, as text. The script shows it in the time zone of whoever reads it. */
function day(int $t, bool $year = true): string { return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $t) . '" data-day>' . date($year ? 'j F Y' : 'j F', $t) . '</time>'; }

/** A moment, as text. The script shows it in the time zone of whoever reads it. */
function at(int $t): string { return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $t) . '">' . date(now() - $t < 86400 * 300 ? 'j F, H:i' : 'j F Y, H:i', $t) . '</time>'; }

/** Page numbers. $to makes the address of a page. */
function pager(int $page, int $pages, callable $to, array $ask = []): string
{
    if ($pages < 2) return '';
    $show = array_filter(array_unique([1, $page - 1, $page, $page + 1, $pages]), fn ($n) => $n >= 1 && $n <= $pages);
    sort($show);
    $out = '';
    foreach ($show as $i => $n) {
        if ($i && $n - $show[$i - 1] > 1) $out .= '<i>…</i>';
        $out .= $n === $page ? "<span aria-current=\"page\">$n</span>" : '<a href="' . e(url($to($n), $ask)) . "\">$n</a>";
    }
    return '<nav class="pages" aria-label="Pages">' . $out . '<span class="gap"></span>' . ($page > 1 ? '<a class="desk" href="' . e(url($to($page - 1), $ask)) . '" rel="prev">Back</a>' : '') . ($page < $pages ? '<a href="' . e(url($to($page + 1), $ask)) . '" rel="next">Next page</a>' : '') . '</nav>';
}

/** A form that is only a button. */
function press(string $path, string $button, array $hidden = [], string $class = ''): string
{
    $in = '';
    foreach ($hidden as $k => $v) $in .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return '<form method="post" action="' . e(url($path)) . '"' . ($class ? " class=\"$class\"" : '') . '>' . app()->csrf->field() . "$in$button</form>";
}

/** Goes into every form that asks for a page. Browsers drop what stands behind the question mark of its address, so without rewriting the page travels as a field. */
function asks(string $path): string { return app()->config['pretty'] ?? false ? '' : '<input type="hidden" name="town_at" value="' . e($path) . '">'; }

/** A path in our own town, or the other one. Never leads to another site. */
function own_path(string $p, string $else = '/'): string { return preg_match('#^/(?![/\\\\])[^\s\\\\]{0,300}$#', $p) ? $p : $else; }

/** Back to the page the form was on. */
function back(string $else): Response { return Response::go(own_path(app()->req->raw('back'), $else)); }

/** A short message for the next page. */
function say(string $text): void { cookie('town_say', rtrim(strtr(base64_encode(json_encode([$text, app()->seal("say|$text")])), '+/', '-_'), '='), now() + 60); }

function said(): string
{
    [$text, $seal] = (json_decode((string) base64_decode(strtr(app()->req->cookie('town_say'), '-_', '+/')), true) ?: []) + ['', ''];
    if (!is_string($text) || !is_string($seal) || $text === '') return '';
    cookie('town_say', '', 1);
    return hash_equals(app()->seal("say|$text"), $seal) ? $text : '';
}

/** A picture with a day and a night version. The page loads only the one it needs. */
function pic(string $day, string $night, string $more = ''): string
{
    [$a, $b] = app()->config && app()->night() ? [$night, $day] : [$day, $night];
    return '<img src="' . e(asset("img/$a.webp")) . '" data-other="' . e(asset("img/$b.webp")) . '" ' . $more . '>';
}

function house(array $m, string $more = 'alt=""', bool $lit = false): string { $f = "h-$m[house]-$m[floors]"; return pic($lit ? "$f-lit" : $f, "$f-n-lit", 'width="170" height="520" ' . $more); }

function figure(array $m, string $more = 'alt=""'): string { return '<img src="' . e(asset("img/p-$m[figure].webp")) . '" width="400" height="420" ' . $more . '>'; }

function face_src(array $m): string { return ($m['photo'] ?? '') !== '' ? url("/photo/$m[photo]") : asset("img/a-$m[figure].webp"); }

function face(array $m, string $class = ''): string { return '<img class="av ' . $class . '" src="' . e(face_src($m)) . '" width="320" height="320" alt="">'; }

/** @return array{string,bool} what a device calls itself, in words, and whether it is a phone or tablet */
function device(string $a): array
{
    $b = match (true) { str_contains($a, 'Edg/') => 'Edge', str_contains($a, 'OPR/') => 'Opera', str_contains($a, 'Firefox/') => 'Firefox', str_contains($a, 'Chrome/') => 'Chrome', str_contains($a, 'Safari/') => 'Safari', default => 'A browser' };
    $o = match (true) { str_contains($a, 'iPhone') => 'iPhone', str_contains($a, 'iPad') => 'iPad', str_contains($a, 'Android') => 'Android', str_contains($a, 'Windows') => 'Windows', str_contains($a, 'Mac OS') => 'Mac', str_contains($a, 'Linux') => 'Linux', default => '' };
    return [$b . ($o ? " on $o" : ''), (bool) preg_match('/iPhone|Android|iPad/', $a)];
}

function ico(string $n): string
{
    static $i = [
        'moon' => '<path d="M16.5 12A7 7 0 0 1 8 3.5a7 7 0 1 0 8.5 8.5z"/>', 'sun' => '<circle cx="10" cy="10" r="3.4"/><path d="M10 2v2M10 16v2M2 10h2M16 10h2M4.3 4.3l1.4 1.4M14.3 14.3l1.4 1.4M4.3 15.7l1.4-1.4M14.3 5.700l1.4-1.4"/>',
        'menu' => '<path d="M3 5.5h14M3 10h14M3 14.5h14"/>', 'eye' => '<path d="M2 10s3-5.500 8-5.500S18 10 18 10s-3 5.500-8 5.500S2 10 2 10z"/><circle cx="10" cy="10" r="2.300"/>',
        'check' => '<path d="m4 10.500 4 4 8-9"/>', 'warn' => '<path d="M10 3 2.500 16.500h15zM10 8.500v3.500M10 14.300h.01"/>', 'out' => '<path d="M8.500 4H4v12h4.500M13 6.500l3.500 3.500-3.500 3.500M16.500 10H8"/>',
        'phone' => '<rect x="6" y="2.500" width="8" height="15" rx="1.500"/><path d="M9.500 15h1"/>', 'heart' => '<path d="M10 16.500 3.800 10.300a3.800 3.800 0 0 1 5.400-5.400l.8.9.8-.9a3.800 3.800 0 0 1 5.400 5.400z"/>', 'quote' => '<path d="M8 6H4v5h4zM8 11c0 2-1 3-3 3.500M16 6h-4v5h4zM16 11c0 2-1 3-3 3.500"/>',
        'reply' => '<path d="M8 5 3.500 9.500 8 14M4 9.500h7.500a5 5 0 0 1 5 5V16"/>', 'hall' => '<path d="M2.500 17.500h15M4.500 17.500V8.500L10 4.500l5.500 4v9M10 4.500V2M8.300 17.500v-3.700h3.400v3.700"/><circle cx="10" cy="9.700" r="1.300"/>', 'flag' => '<path d="M5 17.500V3.500h9.500L12.500 7l2 3.500H5"/>', 'pin' => '<path d="M7.500 3h5l-.6 5.500 2.600 3H5.500l2.600-3zM10 11.500V17.500"/>',
        'lock' => '<rect x="4" y="9" width="12" height="8" rx="1.500"/><path d="M6.800 9V6.500a3.200 3.200 0 0 1 6.400 0V9"/>', 'edit' => '<path d="m4 16 .8-3.500L13.500 3.800a1.500 1.500 0 0 1 2.700 2.700L7.500 15.200z"/>', 'bin' => '<path d="M4 5.500h12M8 5.500V3.500h4v2M5.500 5.500l.8 11.500h7.400l.8-11.500"/>',
        'list' => '<path d="M8 5h9M8 10h9M8 15h9M3.500 5h.01M3.500 10h.01M3.500 15h.01"/>', 'link' => '<path d="M8.500 11.500a3 3 0 0 0 4.300 0l3-3a3 3 0 0 0-4.300-4.300l-1 1M11.500 8.500a3 3 0 0 0-4.300 0l-3 3a3 3 0 0 0 4.300 4.300l1-1"/>',
        'image' => '<rect x="2.500" y="3.500" width="15" height="13" rx="1.500"/><circle cx="7" cy="8" r="1.300"/><path d="m3 15 4.500-4 3 2.500L14 10l3.500 3.500"/>', 'code' => '<path d="m7 6-4 4 4 4M13 6l4 4-4 4"/>', 'hush' => '<path d="M2 10s3-5.500 8-5.500S18 10 18 10s-3 5.500-8 5.500S2 10 2 10zM4 16.500 16 3.500"/>',
        'split' => '<path d="M10 17v-5.500L5 7V3.500M10 11.500 15 7V3.500M2.800 5.500 5 3.200l2.200 2.300M12.800 5.500 15 3.200l2.200 2.300"/>', 'merge' => '<path d="M5 3v4.500l5 4.500v4.500M15 3v4.500L10 12M7.500 14.300l2.500 2.500 2.500-2.500"/>',
        'tools' => '<path d="M3 6h7M14 6h3M3 14h3M10 14h7"/><circle cx="12" cy="6" r="2"/><circle cx="8" cy="14" r="2"/>', 'plus' => '<path d="M10 4v12M4 10h12"/>', 'bell' => '<path d="M5 14V9a5 5 0 0 1 10 0v5M3.5 14h13M8.500 17h3"/>', 'mail' => '<rect x="2.500" y="4.500" width="15" height="11.500" rx="1.500"/><path d="m3 6 7 5.500L17 6"/>', 'find' => '<circle cx="9" cy="9" r="5.500"/><path d="m13.200 13.200 4 4"/>',
        'folk' => '<circle cx="7.500" cy="7" r="3"/><path d="M2 16.500c0-3 2.400-4.800 5.500-4.800s5.500 1.800 5.500 4.800M13 4.300a3 3 0 0 1 0 5.400M15 12.200c1.900.6 3 2.200 3 4.300"/>', 'stop' => '<circle cx="10" cy="10" r="7"/><path d="m5.200 5.200 9.600 9.600"/>', 'photo' => '<path d="M2.500 6.500H6l1.500-2.200h5L14 6.500h3.500v9.500h-15z"/><circle cx="10" cy="11" r="2.800"/>', 'home' => '<path d="M3 10 10 3.500 17 10M5 8.500V16.500h10V8.500M8.500 16.500V12h3v4.500"/>',
        'star' => '<path d="m10 2 2.5 5.2 5.7.8-4.1 4 1 5.7L10 15l-5.1 2.7 1-5.7-4.1-4 5.7-.8z"/>', 'down' => '<path d="M10 3v9.500M6 9l4 4 4-4M3.500 16.500h13"/>', 'up' => '<path d="M10 13V3.500M6 7.200l4-4 4 4M3.500 16.500h13"/>', 'open' => '<path d="M8 4H4v12h12v-4M11.500 3.500h5v5M16 4l-7 7"/>',
        'file' => '<path d="M5 2.500h6.500l4 4v11H5zM11.500 2.500v4h4"/>', 'folder' => '<path d="M2.500 16V4.500h5l1.800 2.200h8.200V16z"/>', 'window' => '<rect x="3" y="3" width="14" height="14" rx="1.500"/><path d="M10 3v14M3 10h14"/>', 'back' => '<path d="M8.500 4.500 3.500 9.500l5 5M3.500 9.500H12a4.500 4.500 0 0 1 0 9"/>',
        'left' => '<path d="m12 4.500-5.500 5.500 5.500 5.500"/>', 'right' => '<path d="m8 4.500 5.500 5.500L8 15.500"/>',
        'lamp' => '<path d="M4 17h7M7.500 17v-3.500L12 9 9 5.500M6 8.500 12 3l3 6.500a4.500 4.500 0 0 1-4.500-.5"/>', 'feed' => '<path d="M4 4a12 12 0 0 1 12 12M4 9.500A6.500 6.500 0 0 1 10.500 16M4.800 15.200h.01"/>', 'clock' => '<circle cx="10" cy="10" r="7"/><path d="M10 6v4.200l2.800 1.800"/>',
        'at' => '<circle cx="10" cy="10" r="3.200"/><path d="M13.200 7v4.300a2.300 2.300 0 0 0 4.300 1V10a7.500 7.500 0 1 0-3 6"/>', 'screen' => '<rect x="2.500" y="3.500" width="15" height="10" rx="1.500"/><path d="M7 17h6"/>',
    ];
    return '<svg class="ico" viewBox="0 0 20 20" aria-hidden="true">' . $i[$n] . '</svg>';
}

/** One labelled field. The mistake, if any, is written right under it and read out with it. */
function field(string $name, string $label, array $o = [], array $bad = []): string
{
    $o += ['type' => 'text', 'value' => '', 'hint' => '', 'more' => ''];
    $err = $bad[$name] ?? '';
    if ($err && $o['type'] === 'password') $o['hint'] = '';      // the message says the same
    $ids = trim(($o['hint'] ? "$name-hint " : '') . ($err ? "$name-bad" : ''));
    $in = '<input id="' . $name . '" name="' . $name . '" type="' . $o['type'] . '"' . ($o['type'] === 'password' ? '' : ' value="' . e($o['value']) . '"') . ($ids ? " aria-describedby=\"$ids\"" : '') . ($err ? ' aria-invalid="true"' : '') . ' ' . $o['more'] . '>';
    if ($o['type'] === 'password') $in = '<span class="secret">' . $in . '<button type="button" class="peek" aria-pressed="false" aria-label="Show the password" hidden>' . ico('eye') . '</button></span>';
    return "<div class=\"field\"><label for=\"$name\">" . e($label) . "</label>$in" . ($err ? "<p class=\"bad\" id=\"$name-bad\">" . ico('warn') . e($err) . '</p>' : '') . ($o['hint'] ? "<p class=\"hint\" id=\"$name-hint\">" . e($o['hint']) . '</p>' : '') . '</div>';
}
