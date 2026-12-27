<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\Db;
use Town\Town\{Files, Finds, Members, Things};

/** The shelves, what stands on them, and how much room it may take. */
final class Store extends Room
{
    private const PAGE = 30;
    private const SORTS = ['new' => 't.changed_at DESC, t.id DESC', 'big' => 'weight DESC, t.id DESC', 'got' => 't.got DESC, t.id DESC', 'name' => 't.title, t.id'];
    private const MOST = 4096;                 // megabytes, one file
    private const EACH = 1000000;              // megabytes, one member

    /* ---------- looking ---------- */

    public function all(int $id, array $in): array
    {
        $a = $this->app;
        $like = fn (string $s) => '%' . strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $is = ['1 = 1'];
        $args = [];
        if (($q = self::line($in, 'find', 100)) !== '') {
            // letters are looked for the way the search does it, so accents do not matter. Only signs: as they stand
            $words = trim(Finds::fold($q));
            $is[] = '(' . ($words === '' ? 't.title' : '(SELECT f.title FROM {thing_finds} f WHERE f.thing = t.id)') . " LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM {members} m WHERE m.id = t.member AND m.name_key LIKE ? ESCAPE '!'))";
            array_push($args, $like($words === '' ? $q : $words), $like(Members::nameKey($q)));
        }
        if ($s = self::num($in, 'shelf')) { $is[] = 't.shelf = ?'; $args[] = $s; }
        $is[] = match (self::text($in, 'state')) { 'removed' => 't.hidden = 1 AND t.wait = 0', 'window' => 't.hidden = 0 AND t.picked > 0', default => 't.hidden = 0' };
        $where = implode(' AND ', $is);
        $n = (int) $this->db->val("SELECT COUNT(*) FROM {things} t WHERE $where", $args);
        $pages = max(1, (int) ceil($n / self::PAGE));
        $page = max(1, min($pages, self::num($in, 'page', 1)));
        $ids = array_map('intval', $this->db->column("SELECT t.id, (SELECT COALESCE(SUM(i.size), 0) FROM {issues} i WHERE i.thing = t.id) AS weight FROM {things} t WHERE $where ORDER BY " . (self::SORTS[self::text($in, 'sort')] ?? self::SORTS['new']) . ' LIMIT ? OFFSET ?', [...$args, self::PAGE, ($page - 1) * self::PAGE]));
        $heavy = $ids ? array_column($this->db->all('SELECT thing, COUNT(*) AS n, SUM(size) AS size FROM {issues} WHERE thing IN ' . Db::in($ids) . ' GROUP BY thing', $ids), null, 'thing') : [];
        $list = $a->things->byIds($ids);
        $who = $a->members->byIds(array_column($list, 'hidden_by'));
        $all = $this->db->one('SELECT COALESCE(SUM(CASE WHEN hidden = 0 THEN 1 ELSE 0 END), 0) AS here, COALESCE(SUM(CASE WHEN hidden = 0 AND picked > 0 THEN 1 ELSE 0 END), 0) AS shown, COALESCE(SUM(CASE WHEN hidden = 1 AND wait = 0 THEN 1 ELSE 0 END), 0) AS removed FROM {things}');
        $files = $this->db->one("SELECT COUNT(*) AS n, COALESCE(SUM(size), 0) AS size FROM {issues} WHERE file <> ''");
        $free = function_exists('disk_free_space') ? @disk_free_space($a->config['data']) : false;
        return [
            'shelves' => $this->shelves(), 'objects' => Things::OBJECTS, 'tools' => $a->can('things.tools'), 'rights' => $a->can('admin.groups'),
            'limits' => ['files_most' => $a->files->most() >> 20, 'files_each' => $a->files->each() >> 20, 'files_kinds' => implode(' ', $a->files->kinds()), 'usual' => Files::USUAL, 'programs' => Files::PROGRAMS, 'once' => Files::once()],
            'store' => ['files' => (int) $files['n'], 'size' => (int) $files['size'], 'free' => $free === false ? null : (int) $free],
            'counts' => array_map('intval', $all), 'n' => $n, 'page' => $page, 'pages' => $pages,
            'list' => array_map(fn ($t) => [
                'id' => $t['id'], 'title' => $t['title'], 'line' => $t['line'], 'path' => thing_path($t), 'pic' => $t['cover'] === '' || !$a->can('things.see', $t['shelf']) ? '' : url("/shot/$t[cover]/small"), 'kind' => thing_kind($t), 'number' => (string) $t['number'], 'shelf' => $t['shelf'], 'shelf_name' => $t['shelf_name'],
                'by' => $t['by']['name'], 'member' => $t['member'], 'made' => $t['made'], 'changed' => $t['changed_at'], 'got' => $t['got'], 'rated' => $t['rated'], 'mean' => $t['rated'] ? round($t['stars'] / $t['rated'], 1) : 0,
                'versions' => (int) ($heavy[$t['id']]['n'] ?? 0), 'size' => (int) ($heavy[$t['id']]['size'] ?? 0), 'picked' => $t['picked'] > 0,
                'hidden' => (bool) $t['hidden'], 'hidden_at' => $t['hidden_at'], 'hidden_why' => $t['hidden_why'], 'hidden_by' => $t['hidden_by'] ? ($who[$t['hidden_by']]['name'] ?? 'Former member') : '', 'own' => $t['hidden_by'] > 0 && $t['hidden_by'] === $t['member'],
            ], $list),
        ];
    }

    /** "all" also counts what is removed, because it stands there again when somebody brings it back. */
    private function shelves(): array
    {
        $all = array_column($this->db->all('SELECT shelf, COUNT(*) AS n FROM {things} GROUP BY shelf'), 'n', 'shelf');
        return array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'about' => $s['about'], 'object' => $s['object'], 'n' => $s['n'], 'all' => (int) ($all[$s['id']] ?? 0)], array_values($this->app->things->shelves()));
    }

    /** Titles for the box at the top. */
    public function find(string $q, int $n): array
    {
        if (trim(Finds::fold($q)) === '') return [];
        return $this->db->all("SELECT t.id, t.title, s.name AS shelf FROM {things} t JOIN {shelves} s ON s.id = t.shelf JOIN {thing_finds} f ON f.thing = t.id WHERE t.hidden = 0 AND f.title LIKE ? ESCAPE '!' ORDER BY t.got DESC, t.id DESC LIMIT ?", ['%' . strtr(trim(Finds::fold($q)), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%', $n]);
    }

    /* ---------- shelves ---------- */

    private function look(array $in): array
    {
        $s = ['name' => self::line($in, 'name', 120), 'about' => self::line($in, 'about', 400), 'object' => self::text($in, 'object', 20)];
        $this->check([
            'name' => preg_match('/[\p{L}\p{N}]/u', $s['name']) ? self::long($s['name'], 60) : 'Enter a name.', 'about' => self::long($s['about'], 200),
            'object' => isset(Things::OBJECTS[$s['object']]) ? '' : 'Choose an icon.',
        ]);
        return $s;
    }

    private function shelf(int $id): array { return $this->db->one('SELECT * FROM {shelves} WHERE id = ?', [$id]) ?? $this->gone('This category'); }

    public function add(int $id, array $in): array
    {
        $s = $this->look($in);
        $new = $this->db->insert('shelves', $s + ['sort' => 1 + (int) $this->db->val('SELECT MAX(sort) FROM {shelves}')]);
        $this->app->rights->forget();
        $this->log('shelf.add', "shelf $new", ['name' => $s['name']]);
        return ['said' => "$s[name] created.", 'id' => $new];
    }

    public function save(int $id, array $in): array
    {
        $old = $this->shelf($id);
        $s = $this->look($in);
        $this->db->update('shelves', $s, ['id' => $id]);
        $this->log('shelf.save', "shelf $id", ['name' => $s['name']] + ($old['name'] !== $s['name'] ? ['was' => $old['name']] : []));
        return ['said' => 'Saved.'];
    }

    public function order(int $id, array $in): array
    {
        $want = self::ids($in, 'shelves');
        $this->db->tx(function ($db) use ($want) {
            $have = array_map('intval', $db->column('SELECT id FROM {shelves} ORDER BY id'));
            $x = $want;
            sort($x);
            if ($x !== $have) $this->changed('The categories were changed by someone else. Reload first.');
            $db->lock('shelves', $have);
            foreach ($want as $i => $s) $db->update('shelves', ['sort' => $i + 1], ['id' => $s]);
        });
        $this->log('shelf.order');
        return ['said' => 'Saved.'];
    }

    /** What stands on it goes to another shelf first, also what was removed and could come back. */
    public function remove(int $id, array $in): array
    {
        $s = $this->shelf($id);
        $to = self::num($in, 'to');
        $new = $to && $to !== $id ? $this->db->one('SELECT * FROM {shelves} WHERE id = ?', [$to]) : null;
        $n = (int) $this->db->val('SELECT COUNT(*) FROM {things} WHERE shelf = ?', [$id]);
        if ($n && !$new) $this->check(['to' => 'Choose a category for its resources.']);
        $this->db->tx(function ($db) use ($id, $to, $new) {
            // the things before the shelves, like everywhere else
            if ($new) $db->update('things', ['shelf' => $to], ['shelf' => $id]);
            $have = $db->lock('shelves', $new ? [$id, $to] : [$id]);
            if (!isset($have[$id])) $this->gone('This category');
            if ($new && !isset($have[$to])) $this->changed('The other category no longer exists.');
            if ((int) $db->val('SELECT COUNT(*) FROM {shelves}') < 2) $this->check(['form' => 'This is the last category. Add another one first.']);
            // something that was shared while we waited for the lock
            if ($new) {
                $db->update('things', ['shelf' => $to], ['shelf' => $id]);
                $db->run('UPDATE {shelves} SET n = (SELECT COUNT(*) FROM {things} WHERE shelf = ? AND hidden = 0) WHERE id = ?', [$to, $to]);
            } elseif ($db->val('SELECT id FROM {things} WHERE shelf = ? LIMIT 1', [$id])) $this->changed('This category has resources now. Choose a category for them.');
            $db->delete('group_rights', ['scope' => 'shelf', 'target' => $id]);
            $db->delete('shelves', ['id' => $id]);
        });
        $this->app->rights->forget();
        $this->log('shelf.remove', "shelf $id", ['name' => $s['name'], 'things' => $n] + ($new ? ['to' => $new['name']] : []));
        return ['said' => "$s[name] deleted." . ($new && $n ? " Resources moved to $new[name]." : '')];
    }

    /* ---------- room ---------- */

    public function limits(int $id, array $in): array
    {
        $most = self::num($in, 'files_most', -1);
        $each = self::num($in, 'files_each', -1);
        $kinds = Files::endings(self::text($in, 'files_kinds', 4000));
        $wrong = preg_grep('/^\.?[a-z0-9]{1,12}$/i', preg_split('/[\s,;]+/', self::text($in, 'files_kinds', 4000), -1, PREG_SPLIT_NO_EMPTY), PREG_GREP_INVERT);
        $this->check([
            'files_most' => $most < 1 || $most > self::MOST ? 'Between 1 and ' . self::MOST . ' MB.' : '',
            'files_each' => $each < 0 || $each > self::EACH ? '0 to ' . number_format(self::EACH) . ' MB. 0 is no limit.' : ($each && $each < $most ? 'Must be at least the maximum file size.' : ''),
            'files_kinds' => $wrong ? mb_substr(reset($wrong), 0, 40) . ' is not a file type. Use zip, png, ogg.' : ($kinds ? '' : 'Enter at least one file type.'),
        ]);
        $s = $this->app->settings;
        $log = [];
        foreach (['files_most' => (string) $most, 'files_each' => (string) $each, 'files_kinds' => implode(' ', $kinds)] as $k => $v) {
            $old = $s->get($k);
            if ($v === $old) continue;
            if ($k === 'files_kinds') {
                $was = Files::endings($old);
                $log += array_filter(['kinds_in' => implode(' ', array_diff($kinds, $was)), 'kinds_out' => implode(' ', array_diff($was, $kinds))]);
            } else $log[$k] = "$old > $v";
            $s->set($k, $v);
        }
        if ($log) $this->log('things.limits', '', $log);
        return ['said' => 'Saved.'];
    }

    /* ---------- single things ---------- */

    private function thing(int $id): array { return $this->db->one('SELECT * FROM {things} WHERE id = ?', [$id]) ?? $this->gone('This resource'); }

    private function tools(): void { if (!$this->app->can('things.tools')) $this->unless('You need permission to moderate resources.'); }

    public function pick(int $id, array $in): array
    {
        $this->tools();
        $t = $this->thing($id);
        $this->app->sharing->pick($this->me, $id, self::on($in, 'on'));
        return ['said' => self::on($in, 'on') ? "$t[title] is now featured." : "$t[title] is no longer featured."];
    }

    public function hide(int $id, array $in): array
    {
        $this->tools();
        $t = $this->thing($id);
        $why = self::line($in, 'why', 400);
        $this->check(['why' => self::long($why, 200)]);
        $this->app->sharing->remove($this->me, $id, $why);
        return ['said' => "$t[title] was removed."];
    }

    public function restore(int $id, array $in): array
    {
        $this->tools();
        $t = $this->thing($id);
        $this->app->sharing->restore($this->me, $id);
        return ['said' => "$t[title] was restored."];
    }

    /** The files go too, and nobody can undo it. */
    public function burn(int $id, array $in): array
    {
        $this->tools();
        $t = $this->thing($id);
        if (!$t['hidden']) $this->changed('Remove it first.');
        if (!$this->app->sharing->burn($id)) $this->changed('This was already restored or deleted.');
        $this->log('thing.burn', "thing $id", ['title' => $t['title'], 'by' => $t['name'], 'of' => $t['member']]);
        return ['said' => "$t[title] was deleted."];
    }
}
