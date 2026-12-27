<?php
namespace Town\Town;

use Town\Core\{App, Db, HttpError, Kernel};

/**
 * The front page is a list of blocks. This is the only place that knows which kinds there are, what each can be told,
 * and how a list becomes rows. What comes from the panel or the database goes through clean() before anything else.
 */
final class Blocks
{
    public const MOST = 24;
    public const WHO = ['', 'guests', 'members'];
    public const BARE = ['map', 'boards', 'folk'];                     // have no title of their own
    private const WHOLE = ['boards', 'things', 'albums', 'words'];     // bring their own room when they have the whole row

    /**
     * name, the widths it can take (of six), how many there can be, and its options with what they start with:
     * [from, to, start] a number, a list of words, "id" one thing or 0 for all, "ids" some things, "text:N" words, "address", "object".
     */
    public const KINDS = [
        'map' => ['Board map', [6], 1, []],
        'news' => ['News', [2, 3, 4, 6], 0, ['n' => [1, 8, 4]]],
        'topics' => ['Topics', [3, 4, 6], 0, ['n' => [3, 15, 7], 'sort' => ['talk', 'new', 'busy'], 'board' => 'id']],
        'boards' => ['Boards', [6], 1, ['sections' => 'ids']],
        'things' => ['Resources', [2, 3, 4, 6], 0, ['n' => [2, 10, 5], 'sort' => ['new', 'best', 'picked'], 'shelf' => 'id']],
        'albums' => ['Albums', [3, 4, 6], 0, ['n' => [1, 7, 7], 'sort' => ['new', 'best']]],
        'picture' => ['Picture', [2, 3, 4], 0, ['sort' => ['liked', 'new', 'one'], 'picture' => 'id']],
        'tall' => ['Top members', [2, 3, 4, 6], 0, ['n' => [2, 8, 4], 'days' => [1, 90, 7]]],
        'here' => ['Online now', [2, 3], 0, ['n' => [4, 30, 12]]],
        'words' => ['Text', [2, 3, 4, 6], 0, ['text' => 'text:4000', 'object' => 'object', 'button' => 'text:40', 'to' => 'address']],
        'folk' => ['New members', [6], 1, []],
    ];

    public function __construct(private App $app) {}

    /* ---------- which page is up ---------- */

    /** The page a town starts with. */
    public static function first(): array
    {
        return self::clean([['kind' => 'map'], ['kind' => 'topics', 'width' => 4], ['kind' => 'news', 'width' => 2], ['kind' => 'boards'], ['kind' => 'things', 'width' => 6], ['kind' => 'albums', 'width' => 6], ['kind' => 'folk']]);
    }

    /** @return list<array> the page that is up. One that cannot be read shows the page as it was built */
    public function plan(int $id = 0): array
    {
        $id = $id ?: (int) $this->app->settings->get('home');
        $row = $id ? $this->app->db->val('SELECT plan FROM {homes} WHERE id = ?', [$id]) : null;
        $list = is_string($row) ? json_decode($row, true) : null;
        return is_array($list) ? self::clean($list) : self::first();
    }

    /** The page somebody is trying out in the town hall. */
    public function trial(array $me): array
    {
        return $this->plan((int) $this->app->db->val('SELECT id FROM {homes} WHERE trial = 1 AND member = ? ORDER BY id DESC LIMIT 1', [$me['id']]));
    }

    /* ---------- what a plan may be ---------- */

    /**
     * Only what is known gets through, in the form it has to have. The map is always first and the newest members are always last.
     * @param array<string,string> $bad what somebody has to look at again, by "number of the block.field"
     * @return list<array{id:int,kind:string,width:int,title:string,who:string,set:array<string,mixed>}>
     */
    public static function clean(mixed $list, array &$bad = []): array
    {
        $out = $count = $ids = [];
        foreach (array_slice(is_array($list) ? array_values($list) : [], 0, self::MOST * 2) as $b) {
            $kind = is_array($b) && is_string($b['kind'] ?? null) ? $b['kind'] : '';
            if (!isset(self::KINDS[$kind]) || count($out) >= self::MOST) continue;
            [, $widths, $most, $options] = self::KINDS[$kind];
            if ($most && ($count[$kind] = ($count[$kind] ?? 0) + 1) > $most) continue;
            $id = is_int($b['id'] ?? null) && $b['id'] > 0 && $b['id'] < 1e6 && !isset($ids[$b['id']]) ? $b['id'] : max([0, ...array_keys($ids)]) + 1;
            $ids[$id] = true;
            $w = in_array($b['width'] ?? 0, $widths, true) ? $b['width'] : $widths[count($widths) - 1];
            $set = [];
            foreach ($options as $k => $what) {
                [$set[$k], $wrong] = self::option($what, is_array($b['set'] ?? null) ? $b['set'][$k] ?? null : null);
                if ($wrong !== '') $bad["$id.$k"] = $wrong;
            }
            if ($kind === 'words' && trim($set['text']) === '') $bad["$id.text"] = 'Enter some text.';
            if ($kind === 'words' && ($set['button'] === '') !== ($set['to'] === '')) $bad["$id." . ($set['to'] === '' ? 'to' : 'button')] ??= $set['to'] === '' ? 'Enter a link.' : 'Enter a button label.';
            if ($kind === 'picture' && $set['sort'] === 'one' && !$set['picture']) $bad["$id.picture"] = 'Enter a picture number.';
            $out[] = ['id' => $id, 'kind' => $kind, 'width' => $w, 'title' => in_array($kind, self::BARE, true) ? '' : self::line($b['title'] ?? '', 60), 'who' => in_array($b['who'] ?? '', self::WHO, true) ? $b['who'] ?? '' : '', 'set' => $set];
        }
        $at = fn ($b) => ['map' => 0, 'folk' => 2][$b['kind']] ?? 1;
        usort($out, fn ($a, $b) => $at($a) <=> $at($b));                    // keeps the order of all others
        return $out;
    }

    private static function line(mixed $s, int $max): string { return is_string($s) ? trim(mb_substr(preg_replace('/\s+/u', ' ', mb_scrub($s)), 0, $max)) : ''; }

    /** @return array{0:mixed,1:string} the value, and what is wrong with it */
    private static function option(mixed $what, mixed $v): array
    {
        if (is_array($what)) {
            if (is_string($what[0])) return [in_array($v, $what, true) ? $v : $what[0], ''];
            return [is_int($v) ? max($what[0], min($what[1], $v)) : $what[2], ''];
        }
        if ($what === 'id') return [is_int($v) && $v > 0 ? $v : 0, ''];
        if ($what === 'ids') return [array_slice(array_values(array_unique(array_filter(is_array($v) ? $v : [], fn ($n) => is_int($n) && $n > 0))), 0, 60), ''];
        if ($what === 'object') return [is_string($v) && in_array($v, self::objects(), true) ? $v : '', ''];
        if ($what === 'address') {
            $v = self::line($v, 400);
            return [$v, $v === '' || self::leads($v) !== '' ? '' : 'Enter a path, such as /resources, or a full https:// link.'];
        }
        $max = (int) substr($what, 5);
        if ($max < 100) return [self::line($v, $max), ''];
        $v = is_string($v) ? Writing::tidy(mb_scrub($v)) : '';
        return [mb_substr($v, 0, $max), mb_strlen($v) > $max ? number_format($max) . ' characters at most. This has ' . number_format(mb_strlen($v)) . '.' : ''];
    }

    /** What can stand on the deck of a block: the buildings of the boards and the things of the shelves. */
    public static function objects(): array { return [...array_map(fn ($k) => "b-$k", array_keys(Boards::landmarks())), ...array_map(fn ($k) => "s-$k", array_keys(Things::OBJECTS))]; }

    /** The address of a button: a page of ours, or another site. '' for anything else. */
    public static function leads(string $to): string
    {
        if (preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $to)) {
            [$to, $hash] = array_pad(explode('#', $to, 2), 2, '');
            [$path, $ask] = array_pad(explode('?', $to, 2), 2, '');
            parse_str($ask, $q);
            return url(rawurldecode($path), $q) . ($hash === '' ? '' : '#' . rawurlencode($hash));
        }
        return app()->markup->address($to);
    }

    /* ---------- rows ---------- */

    /**
     * Fills rows of six from one list. A row that is not full grows, so there is never a hole. The panel does the same in rows.js.
     * @param list<int> $widths @return list<list<int>> the widths, row by row
     */
    public static function rows(array $widths): array
    {
        $rows = [[]];
        foreach ($widths as $w) {
            if (array_sum(end($rows)) + $w > 6) $rows[] = [];
            $rows[array_key_last($rows)][] = $w;
        }
        return array_map(fn ($r) => match (true) { count($r) === 1 => [6], $r === [2, 2] => [3, 3], $r === [2, 3] => [2, 4], $r === [3, 2] => [4, 2], default => $r }, $widths ? $rows : []);
    }

    /* ---------- the page ---------- */

    /**
     * Only blocks that have something to show to this person. $marked: say which block is which, for the town hall.
     * @return array{map:string,rows:list<array{widths:list<int>,cells:list<string>,whole:bool,short:bool}>,folk:string}
     */
    public function page(?array $me, array $plan, bool $marked = false): array
    {
        $out = ['map' => '', 'rows' => [], 'folk' => ''];
        $list = [];
        foreach ($plan as $b) {
            if (($b['who'] === 'guests' && $me) || ($b['who'] === 'members' && !$me)) continue;
            $with = $this->safe(fn () => $this->{$b['kind']}($me, $b['set']));
            if ($with === null) continue;
            $b['with'] = ['title' => $b['title'] !== '' ? $b['title'] : $with['name'] ?? '', 'tag' => $marked ? " data-block=\"$b[id]\"" : '', 'me' => $me] + $with;
            if ($b['kind'] === 'map' || $b['kind'] === 'folk') $out[$b['kind']] = (string) $this->draw($b, 6);
            else $list[] = $b;
        }
        // how wide a block is depends on its neighbours, so the rows are made first. One that breaks is taken out, and the rows are made again
        do {
            $rows = [];
            $at = 0;
            $list = array_values($list);
            foreach (self::rows(array_column($list, 'width')) as $widths) {
                $cells = [];
                $short = false;
                foreach ($widths as $w) {
                    $cells[] = $html = $list[$at]['html'][$w] ??= $this->draw($list[$at], $w);
                    if ($html === null) { unset($list[$at]); continue 3; }
                    $short = $short || ($list[$at]['with']['short'] ?? false);
                    $at++;
                }
                $rows[] = ['widths' => $widths, 'cells' => $cells, 'whole' => $widths === [6] && in_array($list[$at - 1]['kind'], self::WHOLE, true), 'short' => $short];
            }
            break;
        } while (true);
        return ['rows' => $rows] + $out;
    }

    private function draw(array $b, int $w): ?string { return $this->safe(fn () => part("blocks/$b[kind]", ['w' => $w] + $b['with'])); }

    /** One block must never take the whole page with it. */
    private function safe(\Closure $do): mixed
    {
        try {
            return $do();
        } catch (\Throwable $e) {
            if (!$e instanceof HttpError) Kernel::note($this->app, $e);
            return null;
        }
    }

    /* ---------- what each kind shows. Nothing (null) leaves it out ---------- */

    private function map(?array $me): array
    {
        $a = $this->app;
        $boards = $a->boards->visibleTo($me);
        $names = array_column($boards, 'name', 'id');
        $lines = [];
        if ($a->can('members.see')) {
            foreach ($a->presence->members(3) as $m) $lines[$m['id']] = [$m, isset($names[$m['board']]) ? "is in {$names[$m['board']]}" : (now() - $m['joined'] < 3600 ? 'just joined' : 'is online')];
            if (count($lines) < 3) foreach ($a->members->newest(12) as $m) if (count($lines) < 3 && !isset($lines[$m['id']])) $lines[$m['id']] = [$m, 'joined ' . ago($m['joined'])];
        }
        return ['boards' => $boards, 'marks' => Boards::landmarks(), 'busy' => $a->presence->byBoard(), 'count' => $a->presence->count(), 'lines' => $lines, 'headline' => $a->settings->get('headline'),
            'open' => $a->settings->get('join') !== 'closed', 'depot' => $a->things->sees($me), 'gallery' => $a->can('gallery.see')];
    }

    private function news(?array $me, array $set): ?array
    {
        $list = $this->app->news->list($me, $set['n']);
        return $list ? ['list' => $list, 'name' => $this->app->news->board($me)['name'] ?? 'News', 'short' => count($list) < 3] : null;
    }

    private function topics(?array $me, array $set): ?array
    {
        $t = $this->app->topics;
        $places = array_column($this->app->boards->visibleTo($me), null, 'id');
        if ($set['board'] && !isset($this->app->boards->readableBy($me)[$set['board']])) return null;
        $list = match ($set['sort']) { 'talk' => $t->latest($me, $set['n'], 0, $set['board']), 'new' => $t->started($me, $set['n'], $set['board']), 'busy' => $t->busy($me, $set['n'], 7, $set['board']) };
        $names = ['talk' => 'Latest posts', 'new' => 'New topics', 'busy' => 'Busy this week'];
        return $list ? ['list' => $list, 'places' => $set['board'] ? [] : $places, 'short' => count($list) < 3, 'more' => $set['board'] ? [board_path($places[$set['board']]), $places[$set['board']]['name']] : ['/new', $me ? 'New posts' : 'All topics'], 'name' => $names[$set['sort']]] : null;
    }

    private function boards(?array $me, array $set): ?array
    {
        $a = $this->app;
        $streets = $a->boards->streets($me);
        if ($set['sections']) $streets = array_values(array_filter($streets, fn ($list) => in_array($list[0]['section'], $set['sections'], true)));
        return $streets || !$set['sections'] ? $this->streets($me, $streets) : null;
    }

    /** What the streets of boards need, also on their own page. */
    public function streets(?array $me, array $streets): array
    {
        $a = $this->app;
        $open = $a->boards->readableBy($me);
        return ['streets' => $streets, 'marks' => Boards::landmarks(), 'fresh' => $a->topics->newByBoard($me), 'last' => $a->topics->lastOf($open), 'readable' => $open];
    }

    private function things(?array $me, array $set): ?array
    {
        $a = $this->app;
        if (!$all = $a->things->total($me)) return null;
        $shelves = $a->things->within($me);
        if ($set['shelf'] && !isset($shelves[$set['shelf']])) return null;
        $list = $set['sort'] === 'picked' ? $a->things->picked($me, $set['n']) : $a->things->on($me, $set['shelf'], $set['sort'], $set['n']);
        $names = ['new' => 'New resources', 'best' => 'Best resources', 'picked' => 'Featured resources'];
        return $list ? ['name' => $set['shelf'] && $set['sort'] !== 'picked' ? $shelves[$set['shelf']]['name'] : $names[$set['sort']], 'files' => $list, 'short' => count($list) < 3, 'shelves' => $shelves, 'shared' => $set['shelf'] ? $shelves[$set['shelf']]['n'] : $all, 'shelf' => $shelves[$set['shelf']] ?? null, 'sort' => $set['sort'], 'share' => (bool) $a->things->targets($me)] : null;
    }

    private function albums(?array $me, array $set): ?array
    {
        $a = $this->app;
        if (!$a->can('gallery.see') || !($all = $a->gallery->total(null)['albums'])) return null;
        return ['name' => $set['sort'] === 'new' ? 'New albums' : 'Most liked albums', 'albums' => $a->gallery->albums(null, $set['sort'], $set['n']), 'all' => $all, 'sort' => $set['sort']];
    }

    private function picture(?array $me, array $set): ?array
    {
        $a = $this->app;
        if (!$a->can('gallery.see')) return null;
        $p = $set['sort'] === 'one' ? $a->gallery->picture($me, $set['picture']) : ($set['sort'] === 'new' ? $a->gallery->latest(null, 1)[0] ?? null : $a->gallery->loved(7));
        if (!$p || $p['hidden'] || ($p['in']['hidden'] ?? 0) || ($p['in']['who'] ?? 'all') !== 'all') return null;       // some can see it anyway, but the front page is for everybody
        [$p] = $a->gallery->dress([$p]);
        $p['album_title'] ??= $p['in']['title'];
        return ['short' => true, 'p' => $p, 'crowd' => $p['likes'] ? $a->gallery->crowd($me, $p['id'], 7) : [], 'name' => ['liked' => 'Most liked this week', 'new' => 'New picture', 'one' => 'Picture'][$set['sort']]];
    }

    private function tall(?array $me, array $set): ?array
    {
        $list = $this->app->topics->tallest($me, $set['n'], $set['days']);
        return $list ? ['name' => $set['days'] === 7 ? 'Top members this week' : 'Top members', 'short' => true, 'list' => $list] : null;
    }

    private function here(?array $me, array $set): ?array
    {
        $a = $this->app;
        return $a->can('members.see') ? ['name' => 'Online now', 'short' => true, 'folk' => $a->presence->members($set['n']), 'count' => $a->presence->count(), 'places' => array_column($a->boards->visibleTo($me), 'name', 'id')] : null;
    }

    private function words(?array $me, array $set): ?array
    {
        // the team can link to pages of the town without its whole address
        $text = preg_replace_callback('#\[url=(/(?![/\\\\])[^\]\s]*)\]#i', fn ($m) => '[url=' . full_url($m[1]) . ']', $set['text']);
        return trim($set['text']) === '' ? null : ['short' => true, 'html' => $this->app->markup->html($text), 'object' => $set['object'], 'button' => $set['button'], 'to' => $set['button'] === '' ? '' : self::leads($set['to']), 'far' => !str_starts_with($set['to'], '/')];
    }

    private function folk(?array $me): ?array
    {
        $a = $this->app;
        $people = $a->can('members.see') ? $a->members->newest(12) : [];
        return $people ? ['people' => $people, 'count' => $a->presence->count()] : null;
    }
}
