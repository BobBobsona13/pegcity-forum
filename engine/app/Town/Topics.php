<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Rights};

/** Reading topics. open() and post() are the only way to one: they decide whether this person may see it. */
final class Topics
{
    public const POSTS = 20;              // on one page
    public const LIST = 25;
    public const FRESH = 86400 * 90;      // older than this is not called new any more
    public const STREET = 12;             // houses in the small street of a topic

    public function __construct(private Db $db, private Boards $boards, private Rights $rights, private Members $members) {}

    /** The topic with its board in "place", or a stop. The number of a topic that went into another one leads to that one, so look at "id" afterwards. */
    public function open(?array $me, int $id): array
    {
        $gone = new HttpError(404, 'Topic not found.');
        $t = $this->db->one('SELECT * FROM {topics} WHERE id = ?', [$id]) ?? $this->db->one('SELECT t.* FROM {detours} d JOIN {topics} t ON t.id = d.topic WHERE d.old = ?', [$id]) ?? throw $gone;
        return $this->allowed($me, $t, $gone);
    }

    /** The same check for a row that was read already, such as one that is locked for writing. */
    public function allowed(?array $me, array $t, ?HttpError $gone = null): array
    {
        $gone ??= new HttpError(404, 'This topic was just removed.');
        if (!isset(array_column($this->boards->visibleTo($me), null, 'id')[$t['board']])) throw $gone;
        $t['place'] = $this->boards->open($me, $t['board']);
        if ($t['hidden'] && !$this->rights->can($me, 'topic.tools', $t['board'])) throw $gone;
        return $t;
    }

    /** A post with its topic in "in", or a stop. Removed posts are only there for those who keep order. */
    public function post(?array $me, int $id, bool $alive = false): array
    {
        $gone = new HttpError(404, 'Post not found.');
        $p = $this->db->one('SELECT * FROM {posts} WHERE id = ?', [$id]) ?? throw $gone;
        try { $p['in'] = $this->open($me, $p['topic']); } catch (HttpError $e) { throw $e->status === 404 ? $gone : $e; }
        if ($p['hidden'] && ($alive || !$this->rights->can($me, 'post.tools', $p['in']['board']))) throw $gone;
        return $p;
    }

    /* ---------- lists ---------- */

    /** @return list<array> topics of one board */
    public function inBoard(?array $me, int $board, int $page): array
    {
        $all = $this->rights->can($me, 'topic.tools', $board);
        return $this->dress($me, $this->db->all('SELECT * FROM {topics} WHERE board = ?' . ($all ? '' : ' AND hidden = 0') . ' ORDER BY pinned DESC, last_at DESC, last_post DESC LIMIT ? OFFSET ?', [$board, self::LIST, ($page - 1) * self::LIST]));
    }

    /** @return list<array> the topics with the newest posts, from every board this person may read */
    public function latest(?array $me, int $n, int $skip = 0, int $board = 0, int $not = 0): array
    {
        $ids = $board ? [$board] : array_keys($this->boards->readableBy($me));
        return $ids ? $this->dress($me, $this->db->all('SELECT * FROM {topics} WHERE hidden = 0 AND id <> ? AND board IN ' . Db::in($ids) . ' ORDER BY last_at DESC, last_post DESC LIMIT ? OFFSET ?', [$not, ...$ids, $n, $skip])) : [];
    }

    /** @return list<array> topics this member started, as far as the visitor may read them */
    public function by(?array $me, int $member, int $n, int $skip = 0): array
    {
        $ids = array_keys($this->boards->readableBy($me));
        return $ids ? $this->dress($me, $this->db->all('SELECT * FROM {topics} WHERE member = ? AND hidden = 0 AND board IN ' . Db::in($ids) . ' ORDER BY id DESC LIMIT ? OFFSET ?', [$member, ...$ids, $n, $skip])) : [];
    }

    /** @return list<array> the topics that were started last */
    public function started(?array $me, int $n, int $board = 0): array
    {
        $ids = $board ? [$board] : array_keys($this->boards->readableBy($me));
        return $ids ? $this->dress($me, $this->db->all('SELECT * FROM {topics} WHERE hidden = 0 AND board IN ' . Db::in($ids) . ' ORDER BY id DESC LIMIT ?', [...$ids, $n])) : [];
    }

    /** @return list<array> the topics with the most posts in the last days */
    public function busy(?array $me, int $n, int $days, int $board = 0): array
    {
        $ids = $board ? [$board] : array_keys($this->boards->readableBy($me));
        return $ids ? $this->dress($me, $this->db->all('SELECT t.* FROM (SELECT topic, COUNT(*) AS n FROM {posts} WHERE made > ? AND hidden = 0 GROUP BY topic) x JOIN {topics} t ON t.id = x.topic WHERE t.hidden = 0 AND t.board IN ' . Db::in($ids) . ' ORDER BY x.n DESC, t.last_at DESC, t.id DESC LIMIT ?', [now() - 86400 * $days, ...$ids, $n])) : [];
    }

    /** @return list<array> the posts people liked most in the last days, each with its writer in "by" and its topic */
    public function tallest(?array $me, int $n, int $days): array
    {
        $ids = array_keys($this->boards->readableBy($me));
        if (!$ids) return [];
        $list = $this->db->all('SELECT p.*, t.title, t.board, t.first_post FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.made > ? AND p.likes > 0 AND p.hidden = 0 AND t.hidden = 0 AND t.board IN ' . Db::in($ids)
            . ' AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE b.member = ? AND b.other = p.member) ORDER BY p.likes DESC, p.id DESC LIMIT ?', [now() - 86400 * $days, ...$ids, $me['id'] ?? 0, $n]);
        $who = $this->members->byIds(array_column($list, 'member'));
        foreach ($list as &$p) $p['by'] = $who[$p['member']] ?? self::nobody($p['name']);
        return $list;
    }

    /** @return list<array> topics with posts this member has not read */
    public function unread(array $me, int $n, int $skip = 0): array
    {
        $ids = array_keys($this->boards->readableBy($me));
        [$from, $args] = $this->news($me, $ids);
        return $ids ? $this->dress($me, $this->db->all("SELECT t.* $from ORDER BY t.last_at DESC, t.last_post DESC LIMIT ? OFFSET ?", [...$args, $n, $skip])) : [];
    }

    /** @return array<int,int> how many topics have something new, by board */
    public function newByBoard(?array $me): array
    {
        $ids = $me ? array_keys($this->boards->readableBy($me)) : [];
        if (!$ids) return [];
        [$from, $args] = $this->news($me, $ids);
        return array_map('intval', array_column($this->db->all("SELECT t.board, COUNT(*) AS n $from GROUP BY t.board", $args), 'n', 'board'));
    }

    /** The part of the query that finds topics with something new. */
    private function news(array $me, array $boards): array
    {
        return ['FROM {topics} t LEFT JOIN {topic_reads} r ON r.topic = t.id AND r.member = ? LEFT JOIN {board_reads} b ON b.board = t.board AND b.member = ?'
            . ' WHERE t.hidden = 0 AND t.last_at > ? AND t.last_post > ? AND t.last_post > COALESCE(r.post, 0) AND t.last_post > COALESCE(b.post, 0) AND t.board IN ' . Db::in($boards),
            [$me['id'], $me['id'], now() - self::FRESH, $me['from_post'], ...$boards]];
    }

    /** Adds what a row in a list shows: who started it, the small street, and how much is new. */
    private function dress(?array $me, array $topics): array
    {
        if (!$topics) return [];
        $folk = array_map(fn ($t) => array_filter(array_map('intval', explode(',', $t['folk']))), $topics);
        $who = $this->members->byIds(array_merge(array_column($topics, 'member'), array_column($topics, 'last_member'), ...$folk));
        $new = $me ? $this->countNew($me, $topics) : [];
        foreach ($topics as $i => &$t) {
            $t['starter'] = $who[$t['member']] ?? self::nobody($t['name']);
            $t['last'] = $who[$t['last_member']] ?? self::nobody($t['last_name']);
            $t['street'] = array_values(array_filter(array_map(fn ($id) => $who[$id] ?? null, $folk[$i])));
            $t['new'] = $new[$t['id']] ?? 0;
        }
        return $topics;
    }

    /** @return array<int,int> posts not read yet, by topic */
    private function countNew(array $me, array $topics): array
    {
        $seen = $this->seen($me, $topics);
        $or = $args = [];
        foreach ($topics as $t) if ($t['last_at'] > now() - self::FRESH && $t['last_post'] > $seen[$t['id']]) { $or[] = '(topic = ? AND id > ?)'; array_push($args, $t['id'], $seen[$t['id']]); }
        return $or ? array_map('intval', array_column($this->db->all('SELECT topic, COUNT(*) AS n FROM {posts} WHERE hidden = 0 AND made > ? AND (' . implode(' OR ', $or) . ') GROUP BY topic', [now() - self::FRESH, ...$args]), 'n', 'topic')) : [];
    }

    /** @return array<int,int> the last post this member has seen, by topic */
    public function seen(array $me, array $topics): array
    {
        $ids = array_column($topics, 'id');
        $r = array_column($this->db->all('SELECT topic, post FROM {topic_reads} WHERE member = ? AND topic IN ' . Db::in($ids), [$me['id'], ...$ids]), 'post', 'topic');
        $b = array_column($this->db->all('SELECT board, post FROM {board_reads} WHERE member = ?', [$me['id']]), 'post', 'board');
        $out = [];
        foreach ($topics as $t) $out[$t['id']] = max($me['from_post'], $r[$t['id']] ?? 0, $b[$t['board']] ?? 0);
        return $out;
    }

    /** Somebody who is gone still has a name and a house. */
    public static function nobody(string $name): array { return ['id' => 0, 'name' => $name, 'house' => 9, 'floors' => 2, 'figure' => 'marlow', 'joined' => 0, 'posts' => 0, 'state' => 'gone', 'founder' => 0, 'photo' => '']; }

    /* ---------- one topic ---------- */

    public function pages(array $topic): int { return max(1, (int) ceil($topic['posts'] / self::POSTS)); }

    /** On which page a post is. Counted by what everybody can see, so a link means the same page for all. */
    public function pageOf(array $post): int
    {
        $before = (int) $this->db->val('SELECT COUNT(*) FROM {posts} WHERE topic = ? AND hidden = 0 AND id < ?', [$post['topic'], $post['id']]);
        return max(1, intdiv($post['hidden'] ? max(0, $before - 1) : $before, self::POSTS) + 1);
    }

    /** @return list<array> the posts of a page with their numbers. Removed ones stand in between, without a number, for those who may see them. */
    public function page(?array $me, array $topic, int $page): array
    {
        $skip = ($page - 1) * self::POSTS;
        $list = $this->db->all('SELECT * FROM {posts} WHERE topic = ? AND hidden = 0 ORDER BY id LIMIT ? OFFSET ?', [$topic['id'], self::POSTS + 1, $skip]);
        $next = count($list) > self::POSTS ? array_pop($list)['id'] : null;
        foreach ($list as $i => &$p) $p['number'] = $skip + $i + 1;
        unset($p);
        if ($this->rights->can($me, 'post.tools', $topic['board'])) {
            $gone = $this->db->all('SELECT * FROM {posts} WHERE topic = ? AND hidden = 1 AND id >= ?' . ($next ? ' AND id < ?' : '') . ' ORDER BY id LIMIT 200', array_merge([$topic['id'], $page === 1 ? 0 : ($list[0]['id'] ?? 0)], $next ? [$next] : []));
            foreach ($gone as $p) $list[] = $p + ['number' => 0];
            usort($list, fn ($a, $b) => $a['id'] <=> $b['id']);
        }
        $who = $this->members->byIds(array_merge(array_column($list, 'member'), array_column($list, 'hidden_by')));
        $titles = $this->members->titles(array_column($list, 'member'));
        $mine = $me && $list ? $this->db->column('SELECT post FROM {likes} WHERE member = ? AND post IN ' . Db::in($list), [$me['id'], ...array_column($list, 'id')]) : [];
        foreach ($list as &$p) {
            $p['by'] = $who[$p['member']] ?? self::nobody($p['name']);
            $p['remover'] = $who[$p['hidden_by']]['name'] ?? '';
            $p['staff'] = !empty($titles[$p['member']]['staff']);
            $p['title'] = $titles[$p['member']]['title'] ?? '';
            $p['liked'] = in_array($p['id'], $mine, false);
        }
        return $list;
    }

    /** @return list<int> those of these posts that can leave the topic: they are in it, nobody removed them, and it does not start with them */
    public function among(array $topic, array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $some) $out = [...$out, ...$this->db->column('SELECT id FROM {posts} WHERE topic = ? AND hidden = 0 AND id <> ? AND id IN ' . Db::in($some), [$topic['id'], $topic['first_post'], ...$some])];
        $out = array_map('intval', $out);
        sort($out);
        return $out;
    }

    /** @return list<int> the posts that come after this one */
    public function after(array $topic, int $post, int $n): array { return array_map('intval', $this->db->column('SELECT id FROM {posts} WHERE topic = ? AND hidden = 0 AND id > ? ORDER BY id LIMIT ?', [$topic['id'], $post, $n])); }

    /** @return array<int,array> the topic with the newest post of each board, by board */
    public function lastOf(array $boards): array
    {
        $ids = array_values(array_filter(array_column($boards, 'last_topic')));
        return $ids ? array_column($this->dress(null, $this->db->all('SELECT * FROM {topics} WHERE hidden = 0 AND id IN ' . Db::in($ids), $ids)), null, 'board') : [];
    }

    /** @return list<array> open reports from these boards, one entry for each post */
    public function reports(array $boards): array
    {
        $rows = $this->db->all('SELECT r.*, m.name AS reporter, p.body, p.name AS author, p.hidden, p.topic, t.title, t.board FROM {reports} r JOIN {posts} p ON p.id = r.post JOIN {topics} t ON t.id = p.topic LEFT JOIN {members} m ON m.id = r.member WHERE r.closed_at = 0 AND t.board IN ' . Db::in($boards) . ' ORDER BY r.id LIMIT 200', $boards);
        $out = [];
        foreach ($rows as $r) { $out[$r['post']] ??= $r + ['said' => []]; $out[$r['post']]['said'][] = [$r['reporter'] ?? 'Former member', $r['why'], $r['made']]; }
        return array_values($out);
    }

    public function openReports(array $boards): int
    {
        return $boards ? (int) $this->db->val('SELECT COUNT(DISTINCT r.post) FROM {reports} r JOIN {posts} p ON p.id = r.post JOIN {topics} t ON t.id = p.topic WHERE r.closed_at = 0 AND t.board IN ' . Db::in($boards), $boards) : 0;
    }

    public function firstUnread(array $me, array $topic): ?int
    {
        $id = $this->db->val('SELECT MIN(id) FROM {posts} WHERE topic = ? AND hidden = 0 AND id > ? AND made > ?', [$topic['id'], $this->seen($me, [$topic])[$topic['id']], now() - self::FRESH]);
        return $id === null ? null : (int) $id;
    }

    /** Up to here it is read. Looking at an older page later does not turn that back. */
    public function read(array $me, int $topic, int $post): void
    {
        $this->db->raise('topic_reads', ['member' => $me['id'], 'topic' => $topic], ['post' => $post, 'at' => now()]);
        if (random_int(1, 200) === 1) $this->db->run('DELETE FROM {topic_reads} WHERE at < ?', [now() - self::FRESH]);
    }

    /** Posts of a topic go to a new one. What somebody has read there stays read. */
    public function shareReads(int $from, int $to): void { $this->db->run('INSERT INTO {topic_reads} (member, topic, post, at) SELECT r.member, ?, r.post, r.at FROM {topic_reads} r WHERE r.topic = ?', [$to, $from]); }

    /** Two topics become one. Everybody starts again at the first post they have not read in either of them. Has to run before the posts move. */
    public function blendReads(array $a, array $b): void
    {
        $most = $this->db->lite ? 'MAX' : 'GREATEST';
        $first = "(SELECT MIN(p.id) FROM {posts} p WHERE p.topic = ? AND p.hidden = 0 AND p.made > ? AND p.id > $most(m.from_post, COALESCE((SELECT r.post FROM {topic_reads} r WHERE r.member = m.id AND r.topic = ?), 0), COALESCE((SELECT s.post FROM {board_reads} s WHERE s.member = m.id AND s.board = ?), 0)))";
        $of = fn ($t) => [$t['id'], now() - self::FRESH, $t['id'], $t['board']];
        $this->db->run("INSERT INTO {topic_reads} (member, topic, post, at) SELECT x.id, ?, CASE WHEN x.a IS NULL AND x.b IS NULL THEN ? WHEN x.a IS NULL OR x.b < x.a THEN x.b - 1 ELSE x.a - 1 END, x.at"
            . " FROM (SELECT m.id, q.at, $first AS a, $first AS b FROM (SELECT member, MAX(at) AS at FROM {topic_reads} WHERE topic IN (?, ?) GROUP BY member) q JOIN {members} m ON m.id = q.member) x WHERE 1 = 1"
            . ($this->db->lite ? ' ON CONFLICT (member, topic) DO UPDATE SET post = excluded.post, at = excluded.at' : ' ON DUPLICATE KEY UPDATE post = VALUES(post), at = VALUES(at)'),
            [$b['id'], max($a['last_post'], $b['last_post']), ...$of($a), ...$of($b), $a['id'], $b['id']]);
        $this->db->delete('topic_reads', ['topic' => $a['id']]);
    }

    /** Everything in these boards is read now. */
    public function readAll(array $me, array $boards): void
    {
        $last = (int) $this->db->val('SELECT MAX(id) FROM {posts}');
        foreach ($boards as $b) $this->db->raise('board_reads', ['member' => $me['id'], 'board' => $b], ['post' => $last, 'at' => now()]);
    }

    /** @return list<array{0:array,1:int}> who writes most in a topic */
    public function talkers(array $topic, int $n): array
    {
        $rows = $this->db->all('SELECT member, COUNT(*) AS n FROM {posts} WHERE topic = ? AND hidden = 0 AND member > 0 GROUP BY member ORDER BY n DESC, member LIMIT ?', [$topic['id'], $n]);
        $who = $this->members->byIds(array_column($rows, 'member'));
        return array_values(array_filter(array_map(fn ($r) => isset($who[$r['member']]) ? [$who[$r['member']], (int) $r['n']] : null, $rows)));
    }
}
