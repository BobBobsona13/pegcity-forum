<?php
namespace Town\Town;

use Town\Core\{App, Db};

/**
 * Counts everything anew: what stands next to boards, topics, members, shelves and albums, and what the search knows.
 * Works in short steps, so nobody else has to wait. First it looks for rows that seem wrong, then each of them is locked and
 * counted by the same code that counts it when somebody writes. Only what was still wrong by then is counted as wrong.
 */
final class Recount
{
    /** One after the other: topics count posts, boards count topics, shelves count things, and so on. */
    public const PARTS = ['topics' => 'topics', 'boards' => 'boards', 'members' => 'members', 'likes' => 'posts', 'things' => 'things', 'shelves' => 'shelves', 'pictures' => 'pictures', 'albums' => 'albums', 'words' => 'posts', 'names' => 'things'];
    private const BATCH = 200;

    private Db $db;

    public function __construct(private App $app) { $this->db = $app->db; }

    public function all(): int { return array_sum(array_map(fn ($t) => (int) $this->db->val("SELECT COUNT(*) FROM {{$t}}"), self::PARTS)); }

    /**
     * Goes on for about as long as it is told to. @param string $part where to go on, '' starts anew
     * @return array{part:string,after:int,seen:int,wrong:int} an empty part: that was all
     */
    public function run(string $part, int $after, float $seconds): array
    {
        $parts = array_keys(self::PARTS);
        $at = $part === '' ? 0 : (int) array_search($part, $parts, true);
        $end = microtime(true) + $seconds;
        $seen = $wrong = 0;
        do {
            $table = self::PARTS[$parts[$at]];
            $ids = array_map('intval', $this->db->column("SELECT id FROM {{$table}} WHERE id > ? ORDER BY id LIMIT " . self::BATCH, [$after]));
            foreach ($ids ? $this->{$parts[$at]}($after, end($ids)) : [] as $id) $wrong += (int) $this->mend($parts[$at], $table, (int) $id);
            $seen += count($ids);
            $after = $ids ? end($ids) : 0;
            if (count($ids) < self::BATCH) { $after = 0; $at++; }
        } while (isset($parts[$at]) && microtime(true) < $end);
        return ['part' => $parts[$at] ?? '', 'after' => $after, 'seen' => $seen, 'wrong' => $wrong];
    }

    /** Counts one row again, under its lock. Was it wrong? */
    private function mend(string $part, string $table, int $id): bool
    {
        return $this->db->tx(function ($db) use ($part, $table, $id) {
            // a post is counted with its topic held, the way it is written
            $topic = $part === 'words' ? $db->lock('topics', [(int) $db->val('SELECT topic FROM {posts} WHERE id = ?', [$id])]) : [];
            if (!$old = $db->lock($table, [$id])[$id] ?? null) return false;
            $words = fn () => match ($part) { 'words' => $db->one('SELECT title, body FROM {finds} WHERE post = ?', [$id]), 'names' => $db->one('SELECT title, body FROM {thing_finds} WHERE thing = ?', [$id]), 'albums' => $db->one('SELECT title, body FROM {album_finds} WHERE album = ?', [$id]), default => null };
            $before = $words();
            match ($part) {
                'topics' => $this->app->writing->again($id),
                'boards' => $this->app->boards->recount($id),
                'members' => $this->app->writing->ofMember($id),
                'likes' => $db->run('UPDATE {posts} SET likes = (SELECT COUNT(*) FROM {likes} l WHERE l.post = ?) WHERE id = ?', [$id, $id]),
                'things' => $this->app->sharing->again($id),
                'shelves' => $this->app->sharing->countShelf($id),
                'pictures' => $this->app->hanging->againPicture($id),
                'albums' => $this->app->hanging->again($id),
                'words' => $this->app->finds->keep($id, ($topic[$old['topic']]['first_post'] ?? 0) === $id ? $topic[$old['topic']]['title'] : '', $old['body']),
                'names' => $this->app->finds->keepThing($id, $old['title'], "$old[line]\n$old[body]"),
            };
            return $old != $db->one("SELECT * FROM {{$table}} WHERE id = ?", [$id]) || $before != $words();
        });
    }

    /* ---------- what seems wrong between two numbers ---------- */

    /** @return list<int> */
    private function topics(int $from, int $to): array
    {
        return $this->db->column('SELECT t.id FROM {topics} t JOIN (SELECT topic, COUNT(*) AS n, MIN(id) AS a, MAX(id) AS z FROM {posts} WHERE topic > ? AND topic <= ? AND hidden = 0 GROUP BY topic) p ON p.topic = t.id WHERE t.posts <> p.n OR t.first_post <> p.a OR t.last_post <> p.z', [$from, $to]);
    }

    private function boards(int $from, int $to): array { return $this->db->column('SELECT id FROM {boards} WHERE id > ? AND id <= ?', [$from, $to]); }

    private function members(int $from, int $to): array
    {
        return $this->db->column('SELECT m.id FROM {members} m LEFT JOIN (SELECT p.member, COUNT(*) AS n FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.member > ? AND p.member <= ? AND p.hidden = 0 AND t.hidden = 0 GROUP BY p.member) x ON x.member = m.id WHERE m.id > ? AND m.id <= ? AND m.posts <> COALESCE(x.n, 0)', [$from, $to, $from, $to]);
    }

    private function likes(int $from, int $to): array
    {
        return $this->db->column('SELECT p.id FROM {posts} p LEFT JOIN (SELECT post, COUNT(*) AS n FROM {likes} WHERE post > ? AND post <= ? GROUP BY post) x ON x.post = p.id WHERE p.id > ? AND p.id <= ? AND p.likes <> COALESCE(x.n, 0)', [$from, $to, $from, $to]);
    }

    private function things(int $from, int $to): array
    {
        return $this->db->column('SELECT t.id FROM {things} t LEFT JOIN (SELECT thing, COUNT(*) AS n, SUM(stars) AS s FROM {ratings} WHERE thing > ? AND thing <= ? AND hidden = 0 GROUP BY thing) x ON x.thing = t.id WHERE t.id > ? AND t.id <= ? AND (t.rated <> COALESCE(x.n, 0) OR t.stars <> COALESCE(x.s, 0))', [$from, $to, $from, $to]);
    }

    private function shelves(int $from, int $to): array { return $this->db->column('SELECT id FROM {shelves} WHERE id > ? AND id <= ?', [$from, $to]); }

    private function pictures(int $from, int $to): array
    {
        $n = fn (string $t, string $more) => "LEFT JOIN (SELECT picture, COUNT(*) AS n FROM {{$t}} WHERE picture > ? AND picture <= ? $more GROUP BY picture)";
        return $this->db->column('SELECT p.id FROM {pictures} p ' . $n('picture_likes', '') . ' x ON x.picture = p.id ' . $n('remarks', 'AND hidden = 0') . ' y ON y.picture = p.id WHERE p.id > ? AND p.id <= ? AND (p.likes <> COALESCE(x.n, 0) OR p.remarks <> COALESCE(y.n, 0))', [$from, $to, $from, $to, $from, $to]);
    }

    private function albums(int $from, int $to): array { return $this->db->column('SELECT id FROM {albums} WHERE id > ? AND id <= ?', [$from, $to]); }

    /** The words of the search are compared here, because the database does not know how they are made. */
    private function words(int $from, int $to): array
    {
        $bad = [];
        foreach ($this->db->all('SELECT p.id, p.body, t.title, t.first_post, f.title AS ft, f.body AS fb FROM {posts} p JOIN {topics} t ON t.id = p.topic LEFT JOIN {finds} f ON f.post = p.id WHERE p.id > ? AND p.id <= ?', [$from, $to]) as $x) {
            if ($x['ft'] !== ($x['first_post'] === $x['id'] ? Finds::fold($x['title']) : '') || $x['fb'] !== Finds::fold($this->app->markup->terms($x['body']))) $bad[] = $x['id'];
        }
        return $bad;
    }

    private function names(int $from, int $to): array { return $this->db->column('SELECT id FROM {things} WHERE id > ? AND id <= ?', [$from, $to]); }
}
