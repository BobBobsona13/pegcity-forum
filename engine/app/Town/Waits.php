<?php
namespace Town\Town;

use Town\Core\{App, Db, HttpError};

/**
 * What waits until the team has looked at it, see Check. Topics and replies are only here, and are posted as their writer when they
 * are let through. Things, versions, albums and pictures are there already, but nobody sees them.
 * Every change locks the board, topic, thing or album first, then the row in {waits}, and then asks again. So nothing is
 * let through twice. What is refused is thrown away. Its words stay here for its writer for a while.
 */
final class Waits
{
    public const KEEP = 30 * 86400;       // how long the words of something refused stay
    public const LIST = 40;
    public const SHOW = 12;               // pictures of one album in the list
    private const FROM = "FROM {waits} w LEFT JOIN {topics} t ON w.kind = 'post' AND t.id = w.target LEFT JOIN {things} h ON w.kind = 'thing' AND h.id = w.target LEFT JOIN {issues} v ON w.kind = 'version' AND v.id = w.target LEFT JOIN {things} g ON g.id = v.thing LEFT JOIN {albums} a ON w.kind IN ('album', 'pictures') AND a.id = w.target WHERE w.refused_at = 0";

    private Db $db;

    public function __construct(private App $app) { $this->db = $app->db; }

    /* ---------- for the team ---------- */

    /** A part of the query: what this person decides about. What is in something that was removed is left out. @return array{string,list<int>} */
    private function mine(array $me): array
    {
        $a = $this->app;
        $is = $with = [];
        if ($b = array_keys($a->boards->readableBy($me, 'post.tools'))) {
            $is[] = "(w.kind = 'topic' AND w.board IN " . Db::in($b) . ") OR (w.kind = 'post' AND t.hidden = 0 AND t.board IN " . Db::in($b) . ')';
            $with = [...$b, ...$b];
        }
        if ($a->rights->can($me, 'things.tools') && $s = implode(',', $a->rights->shelves($me))) $is[] = "(w.kind = 'thing' AND h.shelf IN ($s)) OR (w.kind = 'version' AND g.hidden = 0 AND g.shelf IN ($s))";
        if ($a->rights->can($me, 'gallery.tools')) $is[] = "(w.kind IN ('album', 'pictures') AND a.hidden = 0 AND (a.n > 0 OR w.kind = 'pictures'))";
        return [$is ? 'AND (' . implode(' OR ', $is) . ')' : 'AND 1 = 0', $with];
    }

    public function count(array $me): int { [$and, $with] = $this->mine($me); return (int) $this->db->val('SELECT COUNT(*) ' . self::FROM . " $and", $with); }

    /** @return list<array> what waits for this person to decide, the oldest first */
    public function desk(array $me): array
    {
        [$and, $with] = $this->mine($me);
        return $this->dress($this->db->all('SELECT w.* ' . self::FROM . " $and ORDER BY w.id LIMIT " . self::LIST, $with), true);
    }

    /** May this person see what hangs on it? Whoever wrote it, and whoever decides. */
    public function sees(?array $me, int $id): bool
    {
        if (!$me || !$w = $this->db->one('SELECT member FROM {waits} WHERE id = ? AND refused_at = 0', [$id])) return false;
        if ($w['member'] === $me['id']) return true;
        [$and, $with] = $this->mine($me);
        return (bool) $this->db->val('SELECT w.id ' . self::FROM . " AND w.id = ? $and", [$id, ...$with]);
    }

    /* ---------- for whoever made it ---------- */

    /** @return list<array> what waits, and what was refused, the newest first */
    public function of(array $me): array { return $this->dress($this->db->all('SELECT * FROM {waits} WHERE member = ? ORDER BY CASE WHEN refused_at > 0 THEN 1 ELSE 0 END, id DESC LIMIT 60', [$me['id']]), false); }

    public function countOf(array $me): int { return (int) $this->db->val('SELECT COUNT(*) FROM {waits} WHERE member = ?', [$me['id']]); }

    /** Adds what a list shows: "by" who made it, "at" the thing, album or topic it is about, "clips", "pics" and "n" of the pictures, and "mark" for whoever decides. */
    private function dress(array $list, bool $desk): array
    {
        $a = $this->app;
        $who = $a->members->byIds(array_column($list, 'member'));
        $open = array_filter($list, fn ($w) => !$w['refused_at']);
        $of = fn (string ...$kinds) => array_values(array_unique(array_column(array_filter($open, fn ($w) => in_array($w['kind'], $kinds, true)), 'target')));
        $rows = fn (string $sql, array $ids) => $ids ? array_column($this->db->all($sql . ' IN ' . Db::in($ids), $ids), null, 'id') : [];
        $clips = $a->clips->of(array_column($open, 'id'), 'wait');
        $topics = $rows('SELECT id, title, board FROM {topics} WHERE id', $of('post'));
        $boards = $rows('SELECT id, name FROM {boards} WHERE id', [...array_filter(array_column($open, 'board')), ...array_column($topics, 'board')]);
        $issues = $rows('SELECT * FROM {issues} WHERE id', $of('version'));
        $things = $rows('SELECT t.*, s.name AS shelf_name, i.number, i.file, i.file_name, i.size, i.link, i.inside FROM {things} t JOIN {shelves} s ON s.id = t.shelf LEFT JOIN {issues} i ON i.id = t.version WHERE t.id', [...$of('thing'), ...array_column($issues, 'thing')]);
        $albums = $rows('SELECT * FROM {albums} WHERE id', $of('album', 'pictures'));
        foreach ($list as &$w) {
            $w += ['by' => $who[$w['member']] ?? Topics::nobody($w['name']), 'clips' => $clips[$w['id']] ?? [], 'at' => null, 'in' => null, 'pics' => [], 'n' => 0, 'shots' => [], 'folk' => [], 'mark' => ''];
            if ($w['refused_at']) continue;
            if ($w['kind'] === 'topic') $w['in'] = $boards[$w['board']] ?? null;
            if ($w['kind'] === 'post' && $w['at'] = $topics[$w['target']] ?? null) $w['in'] = $boards[$w['at']['board']] ?? null;
            if ($w['kind'] === 'thing' && $w['at'] = $things[$w['target']] ?? null) $w['shots'] = $a->things->shots($w['target']);
            // the version that waits, with the name of the thing it belongs to
            if ($w['kind'] === 'version' && ($i = $issues[$w['target']] ?? null) && $t = $things[$i['thing']] ?? null) $w['at'] = ['id' => $t['id'], 'title' => $t['title'], 'shelf_name' => $t['shelf_name'], 'issue' => $i['id']] + $i;
            if (in_array($w['kind'], ['album', 'pictures'], true) && $w['at'] = $albums[$w['target']] ?? null) {
                [$is, $key] = $w['kind'] === 'album' ? ['album = ? AND hidden = 0', $w['target']] : ['wait = ?', $w['id']];
                $w['n'] = (int) $this->db->val("SELECT COUNT(*) FROM {pictures} WHERE $is", [$key]);
                $w['pics'] = $this->db->all("SELECT * FROM {pictures} WHERE $is ORDER BY sort, id LIMIT " . ($desk ? 200 : self::SHOW), [$key]);
                if ($desk) $w['mark'] = $a->hanging->look($w['at'], $w);
                if ($w['wish'] === 'some') $w['folk'] = $a->gallery->folk($w['target']);
            }
        }
        return $list;
    }

    /* ---------- deciding ---------- */

    /** One that waits, for whoever decides about it. */
    private function row(array $me, int $id): array
    {
        [$and, $with] = $this->mine($me);
        return $this->db->one('SELECT w.* ' . self::FROM . " AND w.id = ? $and", [$id, ...$with]) ?? throw self::gone();
    }

    private static function gone(): HttpError { return new HttpError(404, 'This is no longer waiting for approval.'); }

    /** Locks what it is about and then the row itself. @return array{array,?array} both as they are now */
    private function hold(array $w): array
    {
        [$table, $id] = match ($w['kind']) {
            'topic' => ['boards', $w['board']], 'post' => ['topics', $w['target']], 'thing' => ['things', $w['target']],
            'version' => ['things', (int) $this->db->val('SELECT thing FROM {issues} WHERE id = ?', [$w['target']])], default => ['albums', $w['target']],
        };
        $x = $this->db->lock($table, [$id])[$id] ?? null;
        $now = $this->db->lock('waits', [$w['id']])[$w['id']] ?? null;
        if (!$now || $now['refused_at']) throw self::gone();
        if ($now['target'] !== $w['target'] || $now['board'] !== $w['board']) throw new HttpError(409, 'This was just moved. Check it again.');
        return [$now, $x];
    }

    /** Asked again when everything is locked: the topic may be in another board by now. */
    private function sure(array $me, array $w, ?array $x): array
    {
        $r = $this->app->rights;
        $may = $x && match ($w['kind']) { 'topic' => $r->can($me, 'post.tools', $x['id']), 'post' => $r->can($me, 'post.tools', $x['board']), 'thing', 'version' => $r->can($me, 'things.tools') && $r->can($me, 'things.see', $x['shelf']), default => $r->can($me, 'gallery.tools') };
        return $may ? $x : throw self::gone();
    }

    /** Whoever made it has to be there, and still be allowed to do this. */
    private function writer(array $w): array
    {
        $m = $this->app->members->byId($w['member']) ?? throw new HttpError(409, "$w[name] is no longer a member. You can only reject this.");
        if ($m['state'] !== 'active') throw new HttpError(409, "$m[name] is banned. Unban them first, or reject this.");
        return $m;
    }

    /** It goes up, as if it was sent now. @param string $mark what it looked like, for albums @return array<string,int> where it is: topic and post, thing or album */
    public function through(array $me, int $id, string $mark = ''): array
    {
        $a = $this->app;
        $w = $this->row($me, $id);
        $who = $this->writer($w);
        // rights are read before anything is locked, so nothing old is looked at after it
        $a->boards->visibleTo($who);
        $a->rights->can($who, 'board.read', 0);
        $a->gallery->each();
        return $this->db->tx(function ($db) use ($a, $me, $w, $who, $mark) {
            [$w, $x] = $this->hold($w);
            $x = $this->sure($me, $w, $x);
            $may = fn (string $right, string $what, ?int $at = null) => $a->rights->can($who, $right, $at) || throw new HttpError(409, "$who[name] can no longer $what. You can only reject this.");
            if ($w['kind'] === 'topic' || $w['kind'] === 'post') {
                try {
                    $post = $w['kind'] === 'topic' ? $a->writing->start($who, $w['board'], $w['title'], (string) $w['body'], '', [], true) : $a->writing->reply($who, $w['target'], (string) $w['body'], '', [], true);
                } catch (HttpError $e) {
                    // that was said to the writer
                    throw new HttpError(409, $x['locked'] ?? 0 ? 'This topic is locked. Unlock it first, or reject this.' : "$who[name] can no longer post there. You can only reject this.");
                }
                $a->clips->move('wait', $w['id'], $post);
                $to = ['topic' => $w['target'] ?: (int) $db->val('SELECT topic FROM {posts} WHERE id = ?', [$post]), 'post' => $post];
            } elseif ($w['kind'] === 'thing' || $w['kind'] === 'version') {
                $may('things.share', 'add resources to this category', $x['shelf']);
                $a->sharing->rise($x, $w['kind'] === 'version' ? $w['target'] : 0);
                $to = ['thing' => $x['id']];
            } else {
                $may('gallery.hang', 'add pictures');
                if (!hash_equals($a->hanging->look($x, $w), $mark)) throw new HttpError(409, "$who[name] just changed this. Check it again.");
                $a->hanging->rise($x, $w);
                $to = ['album' => $x['id']];
            }
            $db->delete('waits', ['id' => $w['id']]);
            $a->alerts->decided($w, $to);
            $this->note($me, 'wait.through', $w, $to);
            return $to;
        });
    }

    public function refuse(array $me, int $id, string $why): void
    {
        $w = $this->row($me, $id);
        $after = $this->db->tx(function ($db) use ($me, $w, $why) {
            [$w, $x] = $this->hold($w);
            $this->sure($me, $w, $x);
            $after = $this->no($w, $x, $why, $me['id']);
            $this->app->alerts->decided($w, []);
            $this->note($me, 'wait.refuse', $w, [], $why);
            return $after;
        });
        $after();
        $this->tidy();
    }

    private function note(array $me, string $action, array $w, array $to, string $why = ''): void
    {
        $at = isset($to['post']) ? "post $to[post]" : (isset($to['thing']) ? "thing $to[thing]" : (isset($to['album']) ? "album $to[album]" : ''));
        $this->app->log->add($me['id'], $action, $at, ['by' => $w['name'], 'of' => $w['member'], 'title' => $w['title'], 'kind' => $w['kind']] + ($why !== '' ? ['why' => $why] : []));
    }

    /* ---------- throwing away ---------- */

    /** Whatever waits is taken apart. Everything is locked. @return \Closure deletes the files, once the change went through */
    private function end(array $w, ?array $x): \Closure
    {
        $a = $this->app;
        switch ($w['kind']) {
            case 'topic': case 'post':
                $clips = $a->clips->strip($w['id'], 'wait');
                return fn () => $a->clips->burn($clips);
            case 'thing': return fn () => $a->sharing->burn($w['target']);
            case 'version':
                $file = (string) $this->db->val('SELECT file FROM {issues} WHERE id = ? AND wait = ?', [$w['target'], $w['id']]);
                $this->db->delete('issues', ['id' => $w['target'], 'wait' => $w['id']]);
                return fn () => $a->files->drop($file);
            // the album stays with its maker, and nobody else sees it
            case 'album': $this->db->update('albums', ['wait' => 0], ['id' => $w['target'], 'wait' => $w['id']]); return fn () => null;
            default:
                $files = $a->hanging->sink($w['target'], $w['id']);
                return fn () => $a->hanging->sweepUp($files);
        }
    }

    /** Refused: only its words stay. */
    private function no(array $w, ?array $x, string $why, int $by): \Closure
    {
        $words = $x ? match ($w['kind']) { 'thing' => ['title' => $x['title'], 'body' => "$x[line]\n\n$x[body]"], 'album' => ['title' => $x['title'], 'body' => $x['about']], default => [] } : [];
        $after = $this->end($w, $x);
        $this->db->update('waits', $words + ['refused_at' => now(), 'refused_by' => $by, 'why' => mb_substr($why, 0, 300)], ['id' => $w['id']]);
        return $after;
    }

    /** Whoever made it takes it back, or has read why it was refused. @return string what is over now: refused, or the kind of what waited */
    public function back(array $me, int $id): string
    {
        $w = $this->db->one('SELECT * FROM {waits} WHERE id = ? AND member = ?', [$id, $me['id']]) ?? throw self::gone();
        if ($w['refused_at']) { $this->db->delete('waits', ['id' => $id]); $this->db->delete('alerts', ['member' => $me['id'], 'wait' => $id]); return 'refused'; }
        $this->db->tx(function ($db) use ($w) {
            [$w, $x] = $this->hold($w);
            $after = $this->end($w, $x);
            $db->delete('waits', ['id' => $w['id']]);
            return $after;
        })();
        return $w['kind'];
    }

    /** Everything of one person that waits, for the town hall. With a reason it counts as refused, without one nothing of it stays. */
    public function sweep(int $member, ?string $why, int $by = 0): void
    {
        foreach ($this->db->all('SELECT * FROM {waits} WHERE member = ? AND refused_at = 0 ORDER BY id', [$member]) as $w) {
            try {
                $this->db->tx(function ($db) use ($w, $why, $by) {
                    [$w, $x] = $this->hold($w);
                    if ($why !== null) return $this->no($w, $x, $why, $by);
                    $after = $this->end($w, $x);
                    $db->delete('waits', ['id' => $w['id']]);
                    return $after;
                })();
            } catch (HttpError $e) { if ($e->status !== 404) throw $e; }
        }
        if ($why === null) $this->db->delete('waits', ['member' => $member]);
    }

    public function sweepLeft(int $member): int { return (int) $this->db->val('SELECT COUNT(*) FROM {waits} WHERE member = ? AND refused_at = 0', [$member]); }

    /** A board is taken away. Topics that wait for it go to another one, or are refused. Part of that change, and the boards are locked. */
    public function rehome(int $board, int $to): \Closure
    {
        if ($to) { $this->db->update('waits', ['board' => $to], ['kind' => 'topic', 'board' => $board]); return fn () => null; }
        $after = [];
        foreach ($this->db->all("SELECT * FROM {waits} WHERE kind = 'topic' AND board = ? AND refused_at = 0 ORDER BY id", [$board]) as $w) {
            $after[] = $this->no($w, null, 'The board no longer exists.', 0);
            $this->app->alerts->decided($w, []);
        }
        return function () use ($after) { foreach ($after as $go) $go(); };
    }

    /** Old words, and things whose row is gone because something broke in between. */
    private function tidy(): void
    {
        $old = 'refused_at > 0 AND refused_at < ' . (now() - self::KEEP);
        $this->db->run("DELETE FROM {alerts} WHERE wait IN (SELECT id FROM {waits} WHERE $old)");
        $this->db->run("DELETE FROM {waits} WHERE $old");
        foreach ($this->db->column('SELECT t.id FROM {things} t WHERE t.wait > 0 AND NOT EXISTS (SELECT 1 FROM {waits} w WHERE w.id = t.wait AND w.refused_at = 0) LIMIT 5') as $id) $this->app->sharing->burn((int) $id);
    }
}
