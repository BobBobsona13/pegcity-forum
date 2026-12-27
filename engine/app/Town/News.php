<?php
namespace Town\Town;

use Town\Core\{App, Db, HttpError, Kernel, Markup, Rights, Settings};

/**
 * News are topics: all of the news board, and those of other boards the team picked. A row in "stories" only holds what a topic
 * does not know about itself. So whoever may read the topic sees the news, and nobody else.
 */
final class News
{
    public const LIST = 12;
    public const LINE = 200;

    public function __construct(private Db $db, private Settings $settings, private Boards $boards, private Rights $rights, private Topics $topics, private Members $members, private Clips $clips, private Markup $markup, private Writing $writing, private Alerts $alerts, private StaffLog $log) {}

    /* ---------- reading ---------- */

    /** The board whose topics are the news, for somebody who may read it. */
    public function board(?array $me): ?array { return $this->boards->readableBy($me)[(int) $this->settings->get('news_board')] ?? null; }

    /** @return array{0:string,1:array,2:string,3:array} which topics of the news board, and which picked ones. Two questions, because one with OR would read every topic there is */
    private function which(?array $me): array
    {
        $open = array_keys($this->boards->readableBy($me));
        $home = (int) $this->settings->get('news_board');
        $else = array_values(array_diff($open, [$home]));
        return [in_array($home, $open, true) ? 'board = ? AND hidden = 0' : '1 = 0', in_array($home, $open, true) ? [$home] : [], $else ? 's.picked = 1 AND t.hidden = 0 AND t.board IN ' . Db::in($else) : '1 = 0', $else];
    }

    public function count(?array $me): int
    {
        [$a, $x, $b, $y] = $this->which($me);
        return (int) $this->db->val("SELECT COUNT(*) FROM {topics} WHERE $a", $x) + (int) $this->db->val("SELECT COUNT(*) FROM {stories} s JOIN {topics} t ON t.id = s.topic WHERE $b", $y);
    }

    /** @return list<array> the newest first. On the first page the one under the lamp comes before all others */
    public function list(?array $me, int $n, int $skip = 0): array
    {
        [$a, $x, $b, $y] = $this->which($me);
        $all = [...$this->db->all("SELECT id, made AS at FROM {topics} WHERE $a ORDER BY made DESC, id DESC LIMIT ?", [...$x, $n + $skip + 1]), ...$this->db->all("SELECT t.id, s.at FROM {stories} s JOIN {topics} t ON t.id = s.topic WHERE $b ORDER BY s.at DESC, t.id DESC LIMIT ?", [...$y, $n + $skip + 1])];
        usort($all, fn ($p, $q) => [$q['at'], $q['id']] <=> [$p['at'], $p['id']]);
        $at = array_column($all, 'at', 'id');
        if ($lamp = $this->lamp($me)) {
            // it moves to the front, everything before it moves back by one
            $ids = array_values(array_diff(array_keys($at), [$lamp['topic']]));
            $ids = $skip ? array_slice($ids, $skip - 1, $n) : [$lamp['topic'], ...array_slice($ids, 0, $n - 1)];
            $at[$lamp['topic']] ??= $lamp['when'];
        } else {
            $ids = array_slice(array_keys($at), $skip, $n);
        }
        return $this->dress($me, $ids, $at);
    }

    /** The story that stays under the lamp, when this person may see it. */
    private function lamp(?array $me): ?array
    {
        [$a, $x, $b, $y] = $this->which($me);
        $s = $this->db->one('SELECT s.topic, s.at, t.board, t.hidden, t.made, s.picked FROM {stories} s JOIN {topics} t ON t.id = s.topic WHERE s.lamp = 1 ORDER BY s.id DESC LIMIT 1');
        if (!$s || $s['hidden'] || !(in_array($s['board'], $x, true) || ($s['picked'] && in_array($s['board'], $y, true)))) return null;
        return $s + ['when' => in_array($s['board'], $x, true) ? $s['made'] : $s['at']];
    }

    /** Is this topic in the news? For the note on its page. */
    public function has(array $topic): bool { return $topic['board'] === (int) $this->settings->get('news_board') || (bool) ($this->row($topic['id'])['picked'] ?? 0); }

    public function row(int $topic): ?array { return $this->db->one('SELECT * FROM {stories} WHERE topic = ?', [$topic]); }

    /** @return list<array> topics with their line, picture, board and writer, in this order */
    private function dress(?array $me, array $ids, array $at): array
    {
        if (!$ids) return [];
        $rows = array_column($this->db->all('SELECT t.*, p.body FROM {topics} t JOIN {posts} p ON p.id = t.first_post WHERE t.id IN ' . Db::in($ids), $ids), null, 'id');
        $own = array_column($this->db->all('SELECT topic, line, cover, lamp, picked FROM {stories} WHERE topic IN ' . Db::in($ids), $ids), null, 'topic');
        $clips = $this->clips->of(array_column($rows, 'first_post'));
        $who = $this->members->byIds(array_column($rows, 'member'));
        $places = array_column($this->boards->visibleTo($me), null, 'id');
        $out = [];
        foreach ($ids as $id) {
            if (!$t = $rows[$id] ?? null) continue;
            $s = $own[$id] ?? ['line' => '', 'cover' => 0, 'lamp' => 0, 'picked' => 0];
            $out[] = ['line' => $s['line'], 'lamp' => (bool) $s['lamp'], 'picked' => (bool) $s['picked'], 'when' => $at[$id], 'by' => $who[$t['member']] ?? Topics::nobody($t['name']), 'place' => $places[$t['board']], 'pic' => $this->cover($s['cover'], $clips[$t['first_post']] ?? [], $t['body'])] + $t;
        }
        return $out;
    }

    /** The picture of a story is one of its post: the chosen one, or else the first. */
    public function cover(int $cover, array $clips, string $body): ?array
    {
        if ($cover < 0) return null;
        $pics = array_column(array_filter($clips, fn ($c) => $c['pic']), null, 'id');
        if ($c = $pics[$cover] ?? reset($pics)) return $c;
        $link = $this->markup->picture($body);
        return $link === '' ? null : ['link' => $link, 'w' => 0, 'h' => 0];
    }

    /** What stands under the title in a list. */
    public function says(array $t, int $max = 160): string { return $t['line'] !== '' ? $t['line'] : $this->markup->plain($t['body'], $max); }

    /* ---------- what a topic says about itself in the news ---------- */

    /** The line, the picture and the lamp of a topic. One of another board is put in the news by this. */
    public function tell(array $me, array $topic, string $line, int $cover, bool $lamp): void
    {
        $new = false;
        $this->db->tx(function ($db) use ($me, $topic, $line, $cover, $lamp, &$new) {
            $t = $db->lock('topics', [$topic['id']])[$topic['id']] ?? null;
            if (!$t || $t['hidden']) throw new HttpError(403, 'This topic was just removed.');
            $s = $db->one('SELECT * FROM {stories} WHERE topic = ?', [$t['id']]);
            $here = $t['board'] === (int) $this->settings->get('news_board');
            $new = !$here && !($s['picked'] ?? 0);
            $row = ['line' => $line, 'cover' => $cover, 'lamp' => (int) $lamp, 'changed_at' => now()] + ($new ? ['picked' => 1, 'at' => now()] : []);
            $s ? $db->update('stories', $row, ['id' => $s['id']]) : $db->insert('stories', $row + ['topic' => $t['id'], 'member' => $me['id'], 'name' => $me['name'], 'made' => now(), 'at' => $t['made']]);
            if ($lamp) $db->run('UPDATE {stories} SET lamp = 0 WHERE lamp = 1 AND topic <> ?', [$t['id']]);
            $this->log->add($me['id'], $new ? 'news.pick' : 'news.change', "topic $t[id]", ['title' => $t['title']]);
        });
        if ($new) Kernel::later(fn () => $this->alerts->chosen($topic['id'], $me['id']));
    }

    /** Out of the news again. It stays a topic. */
    public function out(array $me, array $topic): void
    {
        if ($this->db->run('UPDATE {stories} SET picked = 0, lamp = 0 WHERE topic = ? AND picked = 1', [$topic['id']])->rowCount()) $this->log->add($me['id'], 'news.out', "topic $topic[id]", ['title' => $topic['title']]);
    }

    /* ---------- news that is not up yet ---------- */

    /** @return list<array> drafts and waiting stories. The next one that goes up comes first */
    public function waiting(): array { return $this->db->all('SELECT * FROM {stories} WHERE topic IS NULL ORDER BY CASE WHEN up_at > 0 THEN 0 ELSE 1 END, up_at, changed_at DESC, id DESC LIMIT 200'); }

    public function countWaiting(): int { return (int) $this->db->val('SELECT COUNT(*) FROM {stories} WHERE topic IS NULL'); }

    public function draft(int $id): array
    {
        $s = $this->db->one('SELECT * FROM {stories} WHERE id = ?', [$id]);
        if (!$s) throw new HttpError(404, 'Draft not found.');
        return $s;
    }

    public static function mark(array $s): string { return substr(hash('sha256', "$s[id]|$s[changed_at]|$s[title]|$s[body]|$s[line]|$s[up_at]"), 0, 16); }

    /**
     * Keeps a story until its time, or as a draft. @param array{title:string,body:string,line:string,cover:int,lamp:bool,up_at:int} $f
     * @param list<int> $clips @return int its number
     */
    public function keep(array $me, int $id, array $f, array $clips, string $once = '', string $mark = ''): int
    {
        $away = [];
        try {
            $id = $this->db->tx(function ($db) use ($me, $id, $f, $clips, $once, $mark, &$away) {
                $row = ['title' => $f['title'], 'body' => $f['body'], 'line' => $f['line'], 'cover' => $f['cover'], 'lamp' => (int) $f['lamp'], 'up_at' => $f['up_at'], 'why' => '', 'changed_at' => now()];
                if ($id) {
                    $s = $db->lock('stories', [$id])[$id] ?? throw new HttpError(404, 'This draft was deleted. Copy your text to keep it.');
                    if ($s['topic'] !== null) throw new HttpError(409, 'This is already published. Edit the post instead.');
                    if ($mark !== '' && $mark !== self::mark($s)) throw new HttpError(409, 'This was edited by someone else. Open it in another tab to compare, then save again.', 'changed');
                    // whoever saves it takes it over when the one who wrote it cannot post it any more
                    if ($s['member'] !== $me['id'] && $this->barred($s) !== '') $row += ['member' => $me['id'], 'name' => $me['name']];
                    $db->update('stories', $row, ['id' => $id]);
                } else {
                    $id = $db->insert('stories', $row + ['member' => $me['id'], 'name' => $me['name'], 'made' => now(), 'once' => $once === '' ? null : hash('sha256', "$me[id]|$once")]);
                }
                $away = $this->clips->settle($me, -$id, $clips, true);
                return $id;
            });
        } catch (\PDOException $e) {
            // the same form twice
            $id = $once !== '' && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {stories} WHERE once = ?', [hash('sha256', "$me[id]|$once")]) : 0;
            if (!$id) throw $e;
        }
        $this->clips->burn($away);
        return $id;
    }

    public function drop(array $me, int $id): void
    {
        $gone = [];
        $this->db->tx(function ($db) use ($me, $id, &$gone) {
            $s = $db->lock('stories', [$id])[$id] ?? null;
            if (!$s || $s['topic'] !== null) throw new HttpError(404, 'This draft is no longer waiting.');
            $gone = $this->clips->strip(-$id, 'post');
            $db->delete('stories', ['id' => $id]);
            $this->log->add($me['id'], 'news.drop', "story $id", ['title' => $s['title']]);
        });
        $this->clips->burn($gone);
    }

    /** @return string why the one who wrote it cannot post it, or '' */
    private function barred(array $s): string
    {
        $who = $s['member'] > 0 ? $this->members->byId($s['member']) : null;
        $board = (int) $this->settings->get('news_board');
        return match (true) {
            !$board => 'No news board set.',
            !$who => "$s[name] is no longer a member.",
            $who['state'] !== 'active' || !$this->rights->can($who, 'news.write') => "$s[name] can no longer write news.",
            !isset($this->boards->readableBy($who)[$board]) || !$this->rights->can($who, 'topic.start', $board) => "$s[name] cannot start topics in the news board.",
            default => '',
        };
    }

    /** Is there something whose time has come? Asked on every page, so it is one look into an index. */
    public static function due(Db $db): bool { return (bool) $db->val('SELECT 1 FROM {stories} WHERE up_at > 0 AND up_at <= ? LIMIT 1', [now()]); }

    public function rise(): void
    {
        foreach ($this->db->column('SELECT id FROM {stories} WHERE up_at > 0 AND up_at <= ? ORDER BY up_at, id LIMIT 5', [now()]) as $id) {
            try {
                $this->up((int) $id);
            } catch (HttpError $e) {
                continue;
            } catch (\Throwable $e) {
                Kernel::note(App::$it, $e);
                $this->fails((int) $id, 'Server error.');
            }
        }
    }

    private function fails(int $id, string $why): void { $this->db->run('UPDATE {stories} SET up_at = 0, why = ? WHERE id = ? AND topic IS NULL', [mb_substr($why, 0, 200), $id]); }

    /**
     * Posts a story as its writer. The row is locked while that happens, so it can never be there twice.
     * @param bool $now do not wait for its time @return int the post, or 0 when somebody else was faster
     */
    public function up(int $id, bool $now = false): int
    {
        try {
            return $this->db->tx(function ($db) use ($id, $now) {
                $s = $db->lock('stories', [$id])[$id] ?? null;
                if (!$s || $s['topic'] !== null || (!$now && (!$s['up_at'] || $s['up_at'] > now()))) return 0;
                if ($why = $this->barred($s)) throw new HttpError(403, $why);
                $post = $this->writing->start($this->members->byId($s['member']), (int) $this->settings->get('news_board'), $s['title'], (string) $s['body'], '', [], true);
                $this->clips->move('post', -$id, $post);
                $topic = (int) $db->val('SELECT topic FROM {posts} WHERE id = ?', [$post]);
                $db->update('stories', ['topic' => $topic, 'title' => '', 'body' => null, 'up_at' => 0, 'why' => '', 'at' => now(), 'once' => null], ['id' => $id]);
                if ($s['lamp']) $db->run('UPDATE {stories} SET lamp = 0 WHERE lamp = 1 AND id <> ?', [$id]);
                return $post;
            });
        } catch (HttpError $e) {
            $this->fails($id, $e->getMessage());
            throw $e;
        }
    }
}
