<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\Db;
use Town\Town\{Finds, Gallery, Members, Photos};

/** The gallery: albums, single pictures, what was taken down, and how much may hang. */
final class Frames extends Room
{
    private const PAGE = 30;
    private const SORTS = [
        'album' => ['new' => 'x.made DESC, x.id DESC', 'big' => 'weight DESC, x.id DESC', 'liked' => 'x.likes DESC, x.id DESC', 'name' => 'x.title, x.id'],
        'picture' => ['new' => 'x.id DESC', 'big' => 'x.size DESC, x.id DESC', 'liked' => 'x.likes DESC, x.id DESC', 'name' => 'x.title, x.id'],
    ];
    private const EACH = 300;                  // pictures in one album
    private const MOST = 100;                  // megabytes, one picture

    /* ---------- looking ---------- */

    public function all(int $id, array $in): array
    {
        $a = $this->app;
        $state = self::text($in, 'state');
        $one = in_array($state, ['pictures', 'taken'], true);
        $from = $one ? '{pictures} x JOIN {albums} a ON a.id = x.album' : '{albums} x';
        $is = [['pictures' => 'x.hidden = 0 AND a.hidden = 0', 'taken' => 'x.hidden = 1 AND x.wait = 0 AND a.hidden = 0', 'removed' => 'x.hidden = 1'][$state] ?? 'x.hidden = 0'];
        $args = [];
        $tools = $a->can('gallery.tools');
        // whoever keeps order finds every album here, but looks into one that is not for them only at its address
        if (!$tools) $is[] = Gallery::seen($this->me, $one ? 'a' : 'x');
        if (($q = self::line($in, 'find', 100)) !== '') {
            // letters are looked for the way the search does it, so accents do not matter. Only signs: as they stand
            $like = fn (string $s) => '%' . strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $words = trim(Finds::fold($q));
            $title = $words === '' ? ($one ? 'a.title' : 'x.title') : '(SELECT f.title FROM {album_finds} f WHERE f.album = ' . ($one ? 'a.id' : 'x.id') . ')';
            $is[] = "($title LIKE ? ESCAPE '!'" . ($one ? " OR x.title LIKE ? ESCAPE '!'" : '') . " OR EXISTS (SELECT 1 FROM {members} m WHERE m.id = x.member AND m.name_key LIKE ? ESCAPE '!'))";
            array_push($args, $like($words === '' ? $q : $words), ...($one ? [$like($q)] : []), ...[$like(Members::nameKey($q))]);
        }
        $where = implode(' AND ', $is);
        $n = (int) $this->db->val("SELECT COUNT(*) FROM $from WHERE $where", $args);
        $pages = max(1, (int) ceil($n / self::PAGE));
        $page = max(1, min($pages, self::num($in, 'page', 1)));
        $sorts = self::SORTS[$one ? 'picture' : 'album'];
        $cols = $one ? 'x.*, a.title AS album_title, a.n AS album_n, a.who' : 'x.*, (SELECT COALESCE(SUM(p.size), 0) FROM {pictures} p WHERE p.album = x.id) AS weight, (SELECT COUNT(*) FROM {pictures} p WHERE p.album = x.id AND p.hidden = 1 AND p.wait = 0) AS away';
        $rows = $this->db->all("SELECT $cols FROM $from WHERE $where ORDER BY " . ($sorts[self::text($in, 'sort')] ?? $sorts['new']) . ' LIMIT ? OFFSET ?', [...$args, self::PAGE, ($page - 1) * self::PAGE]);
        $who = $a->members->byIds([...array_column($rows, 'hidden_by'), ...array_column($rows, 'member')]);
        $covers = $one ? [] : $this->covers($rows);
        $sees = $a->gallery->sees($this->me);
        $shut = fn (array $x) => $x['who'] !== 'all' && $x['member'] !== $this->me['id'];
        // what this person could not open would only be a hole in the list
        $thumb = fn (?array $p, bool $gone) => $p && $sees && ($tools || (!$gone && !$p['hidden'])) ? print_src($p, 'small') : '';
        $all = $this->db->one('SELECT COALESCE(SUM(CASE WHEN hidden = 0 THEN 1 ELSE 0 END), 0) AS albums, COALESCE(SUM(CASE WHEN hidden = 0 THEN n ELSE 0 END), 0) AS pictures, COALESCE(SUM(hidden), 0) AS removed FROM {albums} a' . ($tools ? '' : ' WHERE ' . Gallery::seen($this->me)))
            + $this->db->one('SELECT COUNT(*) AS taken FROM {pictures} p JOIN {albums} a ON a.id = p.album WHERE p.hidden = 1 AND p.wait = 0 AND a.hidden = 0' . ($tools ? '' : ' AND ' . Gallery::seen($this->me)));
        $store = $this->db->one("SELECT COALESCE(SUM(CASE WHEN file <> '' THEN 1 ELSE 0 END), 0) AS n, COALESCE(SUM(CASE WHEN file = '' THEN 1 ELSE 0 END), 0) AS links, COALESCE(SUM(size), 0) AS size FROM {pictures} WHERE album > 0");
        $clips = $this->db->one('SELECT COUNT(*) AS n, COALESCE(SUM(size), 0) AS size FROM {clips}');
        $free = function_exists('disk_free_space') ? @disk_free_space($a->config['data']) : false;
        return [
            'tools' => $tools, 'rights' => $a->can('admin.groups'), 'shelves' => $a->can('admin.things'),
            'limits' => ['gallery_each' => $a->gallery->each(), 'gallery_most' => $a->gallery->most() >> 20, 'gallery_links' => $a->gallery->links(), 'room' => $a->files->each() >> 20, 'once' => Photos::limit($a->gallery->most())],
            'store' => ['pictures' => (int) $store['n'], 'links' => (int) $store['links'], 'size' => (int) $store['size'], 'clips' => (int) $clips['n'], 'clips_size' => (int) $clips['size'], 'free' => $free === false ? null : (int) $free],
            'counts' => array_map('intval', $all), 'n' => $n, 'page' => $page, 'pages' => $pages, 'state' => $state,
            'stand' => array_map(fn ($p) => ['id' => $p['id'], 'src' => print_src($p, 'small'), 'far' => $p['link'] !== '', 'w' => $p['w'], 'h' => $p['h'], 'title' => $p['title'] ?: $p['album_title']], $sees ? $a->gallery->latest(null, 12) : []),
            'list' => array_map(fn ($x) => [
                'id' => $x['id'], 'title' => $x['title'] ?: ($one ? 'Untitled' : ''), 'named' => $x['title'] !== '', 'path' => $one ? "/picture/$x[id]" : album_path($x), 'who' => $x['who'], 'pic' => $shut($x) ? '' : $thumb($one ? $x : ($covers[$x['id']] ?? null), (bool) $x['hidden']), 'far' => $one && $x['link'] !== '' || !$one && ($covers[$x['id']]['link'] ?? '') !== '',
                'by' => $who[$x['member']]['name'] ?? $x['name'], 'member' => $x['member'], 'made' => $x['made'], 'likes' => $x['likes'], 'size' => (int) ($one ? $x['size'] : $x['weight']), 'link' => $one && $x['link'] !== '',
                'n' => $one ? 1 : $x['n'], 'away' => $one ? 0 : (int) $x['away'], 'album' => $one ? $x['album_title'] : '', 'album_id' => $one ? $x['album'] : $x['id'], 'last' => $one && (int) $x['album_n'] === 1,
                'hidden' => (bool) $x['hidden'], 'hidden_at' => $x['hidden_at'], 'hidden_why' => $x['hidden_why'], 'hidden_by' => $x['hidden_by'] ? ($who[$x['hidden_by']]['name'] ?? 'Former member') : '', 'own' => $x['hidden_by'] > 0 && $x['hidden_by'] === $x['member'],
            ], $rows),
        ];
    }

    /** What stands for each album here. One without a cover, because it is empty or was taken down, shows its first picture. */
    private function covers(array $albums): array
    {
        if (!$albums) return [];
        $ids = array_column($albums, 'id');
        $out = [];
        foreach ($this->db->all('SELECT p.id, p.album, p.file, p.link, p.hidden FROM {pictures} p WHERE p.id IN (SELECT MIN(x.id) FROM {pictures} x WHERE x.album IN ' . Db::in($ids) . ' GROUP BY x.album)', $ids) as $p) $out[$p['album']] = $p;
        if ($c = array_filter(array_column($albums, 'cover'))) foreach ($this->db->all('SELECT id, album, file, link, hidden FROM {pictures} WHERE id IN ' . Db::in($c), array_values($c)) as $p) $out[$p['album']] = $p;
        return $out;
    }

    /** Titles for the box at the top. */
    public function find(string $q, int $n): array
    {
        if (($w = trim(Finds::fold($q))) === '') return [];
        return $this->db->all("SELECT a.id, a.title, a.name AS maker FROM {albums} a JOIN {album_finds} f ON f.album = a.id WHERE a.hidden = 0" . ($this->app->can('gallery.tools') ? '' : ' AND ' . Gallery::seen($this->me)) . " AND f.title LIKE ? ESCAPE '!' ORDER BY a.likes DESC, a.id DESC LIMIT ?", ['%' . strtr($w, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%', $n]);
    }

    /* ---------- how much ---------- */

    public function limits(int $id, array $in): array
    {
        $each = self::num($in, 'gallery_each', -1);
        $most = self::num($in, 'gallery_most', -1);
        $this->check([
            'gallery_each' => $each < 1 || $each > self::EACH ? 'Between 1 and ' . self::EACH . ' pictures.' : '',
            'gallery_most' => $most < 1 || $most > self::MOST ? 'Between 1 and ' . self::MOST . ' MB.' : '',
        ]);
        $a = $this->app;
        $log = [];
        $now = ['gallery_each' => (string) $a->gallery->each(), 'gallery_most' => (string) ($a->gallery->most() >> 20), 'gallery_links' => $a->gallery->links() ? '1' : '0'];
        foreach (['gallery_each' => (string) $each, 'gallery_most' => (string) $most, 'gallery_links' => self::on($in, 'gallery_links') ? '1' : '0'] as $k => $v) {
            if ($v === $now[$k]) continue;
            $a->settings->set($k, $v);
            $log[$k] = $k === 'gallery_links' ? ($v ? 'not allowed > allowed' : 'allowed > not allowed') : "$now[$k] > $v";
        }
        if ($log) $this->log('gallery.limits', '', $log);
        return ['said' => 'Saved.'];
    }

    /* ---------- albums and pictures ---------- */

    private function tools(): void { if (!$this->app->can('gallery.tools')) $this->unless('You need permission to moderate the gallery.'); }

    private function row(string $table, int $id): array { return $this->db->one("SELECT * FROM {{$table}} WHERE id = ?", [$id]) ?? $this->gone($table === 'albums' ? 'This album' : 'This picture'); }

    /** A picture out of a form that is still open belongs to nobody but its maker. */
    private function picture(int $id): array
    {
        $p = $this->row('pictures', $id);
        if (!$p['album']) $this->gone('This picture');
        return $p + ['of' => $this->db->one('SELECT * FROM {albums} WHERE id = ?', [$p['album']])];
    }

    private function why(array $in): string
    {
        $why = self::line($in, 'why', 400);
        $this->check(['why' => self::long($why, 200)]);
        return $why;
    }

    public function hide(int $id, array $in): array
    {
        $this->tools();
        $x = $this->row('albums', $id);
        $this->app->hanging->remove($this->me, $id, $this->why($in));
        return ['said' => "$x[title] was removed."];
    }

    public function restore(int $id, array $in): array
    {
        $this->tools();
        $x = $this->row('albums', $id);
        $this->app->hanging->restore($this->me, $id);
        return ['said' => "$x[title] was restored."];
    }

    /** The files go too, and nobody can undo it. */
    public function burn(int $id, array $in): array
    {
        $this->tools();
        $x = $this->row('albums', $id);
        if (!$x['hidden']) $this->changed('Remove it first.');
        if (!$this->app->hanging->burn($id)) $this->changed('This was already restored or deleted.');
        $this->log('album.burn', "album $id", ['title' => $x['title'], 'by' => $x['name'], 'of' => $x['member']]);
        return ['said' => "$x[title] was deleted."];
    }

    public function take(int $id, array $in): array
    {
        $this->tools();
        $this->picture($id);
        $this->app->hanging->showPicture($this->me, $id, false, $this->why($in));
        return ['said' => 'Picture removed.'];
    }

    public function back(int $id, array $in): array
    {
        $this->tools();
        $p = $this->picture($id);
        $this->app->hanging->showPicture($this->me, $id, true);
        return ['said' => "Picture restored in {$p['of']['title']}."];
    }

    public function burnPicture(int $id, array $in): array
    {
        $this->tools();
        $p = $this->picture($id);
        if (!$p['hidden']) $this->changed('Remove it first.');
        if (!$this->app->hanging->burnPicture($id)) $this->changed('This was already restored or deleted.');
        $this->log('picture.burn', "picture $id", ['title' => $p['title'] ?: $p['of']['title'], 'by' => $p['name'], 'of' => $p['member']]);
        return ['said' => 'Picture deleted.'];
    }
}
