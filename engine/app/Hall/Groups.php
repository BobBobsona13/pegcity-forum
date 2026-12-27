<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\{Db, HttpError, Rights};
use Town\Town\Ranks;

/** Groups, and what they may do where. */
final class Groups extends Room
{
    private const SAYS = [1 => 'yes', 0 => 'no', -1 => 'never'];

    public function all(int $id, array $in): array
    {
        $r = $this->app->ranks;
        $n = array_column($this->db->all("SELECT mg.grp, COUNT(*) AS n FROM {member_groups} mg JOIN {members} m ON m.id = mg.member GROUP BY mg.grp"), 'n', 'grp');
        $faces = [];
        foreach ($groups = $this->db->all('SELECT * FROM {groups} ORDER BY sort, id') as $g) {
            $faces[$g['id']] = $g['slot'] === 'guests' ? [] : array_map(self::brief(...), $this->db->all("SELECT m.* FROM {member_groups} mg JOIN {members} m ON m.id = mg.member WHERE mg.grp = ? AND m.state = 'active' ORDER BY mg.main DESC, m.seen DESC LIMIT 5", [$g['id']]));
        }
        $rights = [];
        foreach (Rights::all() as $k => $x) $rights[] = ['id' => $k, 'part' => $x[0], 'name' => $x[1], 'board' => $x['board'] ?? false, 'shelf' => $x['shelf'] ?? false, 'account' => $x['account'] ?? false, 'weight' => Ranks::weight($k)];
        return [
            'groups' => array_map(fn ($g) => ['id' => $g['id'], 'name' => $g['name'], 'slot' => $g['slot'], 'title' => $g['title'], 'colour' => $g['colour'], 'staff' => (bool) $g['staff'], 'n' => (int) ($n[$g['id']] ?? 0), 'faces' => $faces[$g['id']], 'rank' => $r->ofGroup($g['id']), 'no' => $r->noGroup($this->me, $g['id'])], $groups),
            'rights' => $rights, 'founder' => (bool) $this->me['founder'], 'mine' => array_values(array_filter(array_column($rights, 'id'), fn ($k) => $this->app->can($k))),
            'said' => array_map(fn ($x) => [$x['grp'], $x['name'], $x['scope'], $x['target'], self::SAYS[$x['value']]], $this->db->all('SELECT grp, name, scope, target, value FROM {group_rights}')),
            'places' => $this->places(), 'shelves' => $this->db->all('SELECT id, name FROM {shelves} ORDER BY sort, id'),
        ];
    }

    private function places(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT id, name FROM {sections} ORDER BY sort, id') as $s) $out[$s['id']] = $s + ['boards' => []];
        foreach ($this->db->all('SELECT id, section, name, landmark FROM {boards} ORDER BY sort, id') as $b) if (isset($out[$b['section']])) $out[$b['section']]['boards'][] = ['id' => $b['id'], 'name' => $b['name'], 'landmark' => $b['landmark']];
        return array_values($out);
    }

    /* ---------- the groups themselves ---------- */

    private function look(array $in, int $except = 0): array
    {
        $g = ['name' => self::line($in, 'name', 80), 'title' => self::line($in, 'title', 80), 'colour' => strtolower(self::text($in, 'colour', 10)), 'staff' => (int) self::on($in, 'staff')];
        $twin = (int) $this->db->val('SELECT id FROM {groups} WHERE LOWER(name) = LOWER(?) AND id <> ?', [$g['name'], $except]);
        $this->check([
            'name' => $g['name'] === '' ? 'Enter a name.' : (self::long($g['name'], 40) ?: ($twin ? 'This name is already used.' : '')),
            'title' => self::long($g['title'], 40), 'colour' => $g['colour'] === '' || preg_match('/^#[0-9a-f]{6}$/', $g['colour']) ? '' : 'Choose a colour.',
        ]);
        return $g;
    }

    public function add(int $id, array $in): array
    {
        $g = $this->look($in);
        $like = self::num($in, 'like');
        if ($like) {
            if (!$this->db->val('SELECT id FROM {groups} WHERE id = ?', [$like])) $this->gone('That group');
            $this->unless($this->app->ranks->noGive($this->me, $like));
        }
        $new = $this->db->tx(function ($db) use ($g, $like) {
            $new = $db->insert('groups', $g + ['sort' => 1 + (int) $db->val('SELECT MAX(sort) FROM {groups}')]);
            if ($like) $db->run('INSERT INTO {group_rights} (grp, name, scope, target, value) SELECT ?, name, scope, target, value FROM {group_rights} WHERE grp = ?', [$new, $like]);
            return $new;
        });
        $this->log('group.add', "group $new", ['name' => $g['name']] + ($like ? ['like' => $this->name($like)] : []));
        return ['said' => "Group $g[name] created.", 'id' => $new];
    }

    private function name(int $group): string { return (string) $this->db->val('SELECT name FROM {groups} WHERE id = ?', [$group]); }

    private function mine(int $id): array
    {
        $g = $this->db->one('SELECT * FROM {groups} WHERE id = ?', [$id]) ?? $this->gone('This group');
        $this->unless($this->app->ranks->noGroup($this->me, $id));
        return $g;
    }

    public function save(int $id, array $in): array
    {
        $old = $this->mine($id);
        $new = $this->look($in, $id);
        $this->db->update('groups', $new, ['id' => $id]);
        $diff = array_filter(array_map(fn ($k) => $old[$k] === $new[$k] ? '' : "$old[$k] > $new[$k]", array_combine(array_keys($new), array_keys($new))));
        if ($diff) $this->log('group.save', "group $id", ['name' => $new['name']] + (isset($diff['name']) ? ['was' => $old['name']] : []) + array_diff_key($diff, ['name' => 1]));
        return ['said' => 'Saved.'];
    }

    public function order(int $id, array $in): array
    {
        $ids = self::ids($in, 'ids');
        $have = array_map('intval', $this->db->column('SELECT id FROM {groups}'));
        if (array_diff($ids, $have) || array_diff($have, $ids)) $this->changed('The groups were changed by someone else. Reload first.');
        $this->db->tx(function ($db) use ($ids) { foreach ($ids as $i => $g) $db->update('groups', ['sort' => $i], ['id' => $g]); });
        return ['said' => 'Saved.'];
    }

    /** Nobody is left without a group: those who had this as their main group get another one of theirs, or Members. */
    public function remove(int $id, array $in): array
    {
        $g = $this->mine($id);
        if ($g['slot'] !== '') $this->check(['form' => 'This group cannot be deleted.']);
        $n = $this->db->tx(function ($db) use ($id) {
            $db->lock('groups', [$id]);
            $base = (int) $db->val("SELECT id FROM {groups} WHERE slot = 'members'");
            $who = array_map('intval', $db->column('SELECT member FROM {member_groups} WHERE grp = ?', [$id]));
            foreach ($who as $m) {
                $main = (int) $db->val('SELECT main FROM {member_groups} WHERE member = ? AND grp = ?', [$m, $id]);
                $db->delete('member_groups', ['member' => $m, 'grp' => $id]);
                $next = (int) $db->val('SELECT grp FROM {member_groups} WHERE member = ? ORDER BY grp LIMIT 1', [$m]);
                if (!$next) $db->insert('member_groups', ['member' => $m, 'grp' => $base, 'main' => 1]);
                elseif ($main) $db->update('member_groups', ['main' => 1], ['member' => $m, 'grp' => $next]);
            }
            $db->delete('group_rights', ['grp' => $id]);
            $db->delete('groups', ['id' => $id]);
            return count($who);
        });
        $this->log('group.remove', "group $id", ['name' => $g['name'], 'members' => $n]);
        return ['said' => "Group $g[name] deleted."];
    }

    /* ---------- rights ---------- */

    /** Answers come one by one, each with what it was when the page was opened. One that somebody else changed stops them all. */
    public function rights(int $id, array $in): array
    {
        $all = Rights::all();
        $say = array_flip(self::SAYS) + ['inherit' => null];
        $list = is_array($in['changes'] ?? null) ? array_values($in['changes']) : [];
        if (!$list || count($list) > 1000) $this->check(['form' => 'Nothing to save.']);
        $groups = array_column($this->db->all('SELECT id, name, slot FROM {groups}'), null, 'id');
        $places = ['section' => array_column($this->db->all('SELECT id, name FROM {sections}'), 'name', 'id'), 'board' => array_column($this->db->all('SELECT id, name FROM {boards}'), 'name', 'id'), 'shelf' => array_column($this->db->all('SELECT id, name FROM {shelves}'), 'name', 'id')];
        $todo = [];
        foreach ($list as $c) {
            $c = is_array($c) ? $c : [];
            [$g, $r, $scope, $target, $was, $now] = [self::num($c, 'group'), self::text($c, 'right', 40), self::text($c, 'scope', 8), self::num($c, 'target'), self::text($c, 'was', 8), self::text($c, 'now', 8)];
            if (!isset($all[$r]) || !in_array($scope, ['all', 'section', 'board', 'shelf'], true) || !array_key_exists($was, $say) || !array_key_exists($now, $say)) throw new HttpError(422, 'Unknown permission.', 'wrong');
            if (!isset($groups[$g]) || ($scope !== 'all' && !isset($places[$scope][$target]))) $this->changed('A group, board or category no longer exists. Reload first.');
            if ($scope === 'all' ? $target !== 0 : !($all[$r][$scope === 'shelf' ? 'shelf' : 'board'] ?? false)) throw new HttpError(422, 'This permission cannot be set there.', 'wrong');
            if ($groups[$g]['slot'] === 'guests' && ($all[$r]['account'] ?? false)) throw new HttpError(422, 'Not available for guests.', 'wrong');
            $this->unless($this->app->ranks->noRight($this->me, $g, $r, $scope, $target));
            $todo[] = [$g, $r, $scope, $target, $say[$was], $say[$now]];
        }
        $this->db->tx(function ($db) use ($todo) {
            $db->lock('groups', array_column($todo, 0));
            foreach ($todo as [$g, $r, $scope, $target, $was, $now]) {
                $is = $db->val('SELECT value FROM {group_rights} WHERE grp = ? AND name = ? AND scope = ? AND target = ?', [$g, $r, $scope, $target]);
                // everywhere, saying nothing and saying no are the same
                if (($is === null ? null : (int) $is) !== $was && !($scope === 'all' && !$is && !$was)) $this->changed('These permissions were changed by someone else. Reload first.');
                $this->app->rights->set($g, $r, $now, $scope, $target);
            }
        });
        $this->app->ranks->forget();
        $word = fn (?int $v) => $v === null ? 'default' : self::SAYS[$v];
        $this->log('rights.change', '', ['changes' => array_map(fn ($t) => $groups[$t[0]]['name'] . ', ' . mb_strtolower($all[$t[1]][1]) . ($t[2] === 'all' ? '' : ', in ' . $places[$t[2]][$t[3]]) . ': ' . $word($t[4]) . ' > ' . $word($t[5]), array_slice($todo, 0, 60)), 'n' => count($todo)]);
        return ['said' => many(count($todo), 'permission', 'permissions') . ' changed.'];
    }

    /** The town through the eyes of one person: every right with the reason. The same function that decides on every page. */
    public function eyes(int $id, array $in): array
    {
        $who = self::num($in, 'member');
        $m = $who ? $this->app->members->byId($who) ?? $this->gone('This account') : null;
        $board = self::num($in, 'board') ?: null;
        if ($board && !$this->db->val('SELECT id FROM {boards} WHERE id = ?', [$board])) $this->gone('This board');
        $shelf = self::num($in, 'shelf') ?: null;
        if ($shelf && !$this->db->val('SELECT id FROM {shelves} WHERE id = ?', [$shelf])) $this->gone('This category');
        $names = array_column($this->db->all('SELECT id, name FROM {groups}'), 'name', 'id');
        $out = [];
        foreach (Rights::all() as $k => $r) {
            if (($board && !($r['board'] ?? false)) || ($shelf && !($r['shelf'] ?? false))) continue;
            [$yes, $why, $said] = $this->app->rights->judge($m, $k, $board ?? $shelf);
            $out[] = ['id' => $k, 'part' => $r[0], 'name' => $r[1], 'yes' => $yes, 'why' => $why, 'said' => array_map(fn ($s) => [$names[$s[0]] ?? '', self::SAYS[$s[1]], $s[2]], $said)];
        }
        return ['who' => $m ? self::brief($m) : null, 'groups' => array_map(fn ($g) => $names[$g] ?? '', $this->app->rights->groupsOf($m)), 'list' => $out];
    }
}
