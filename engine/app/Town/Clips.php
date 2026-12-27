<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Kernel};

/**
 * What hangs on a post or a letter: pictures, drawn anew, and files from the store. Whoever can read it can see and fetch them,
 * and nobody else. Which clips belong to a post is changed in Writing, in the same transaction as its text.
 * post says where a clip is: on a post, in a form that is still open (0), or on a story that waits for its time (minus its number).
 * Two places have a column of their own: letter, and wait for a text the team looks at first. Those clips are AWAY for every question about posts.
 */
final class Clips
{
    public const EACH = 10;               // on one post
    public const PICTURES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    public const AWAY = 2000000000;       // no post has this number

    public function __construct(private Db $db, private Prints $prints, private Files $files, private Uploads $uploads) {}

    /** The biggest picture somebody can send for a post. It is made smaller anyway. */
    public const MOST = 15 << 20;

    /* ---------- reading ---------- */

    /** @param string $at post, letter or wait. The same everywhere below @return array<int,list<array>> the clips of these posts, by post */
    public function of(array $posts, string $at = 'post'): array
    {
        $out = [];
        foreach ($posts ? $this->db->all("SELECT * FROM {clips} WHERE $at IN " . Db::in($posts) . " ORDER BY $at, sort, id", array_values($posts)) : [] as $c) $out[$c[$at]][] = $c;
        return $out;
    }

    /** @return list<array> the newest pictures of a topic, without those by people somebody blocked */
    public function inTopic(int $topic, array $not = [], int $n = 6): array
    {
        return $this->db->all('SELECT c.* FROM {clips} c JOIN {posts} p ON p.id = c.post WHERE p.topic = ? AND p.hidden = 0 AND c.pic = 1' . ($not ? ' AND p.member NOT IN ' . Db::in($not) : '') . ' ORDER BY c.id DESC LIMIT ?', [$topic, ...array_values($not), $n]);
    }

    /** @return list<array> clips from a form: those of its post, and loose ones of whoever writes. In the order that is asked for */
    public function held(?array $me, array $ids, int $post = 0): array
    {
        if (!$me || !$ids) return [];
        $rows = array_column($this->db->all('SELECT * FROM {clips} WHERE id IN ' . Db::in($ids) . ' AND ((post = 0 AND member = ?) OR (post <> 0 AND post = ?))', [...array_values($ids), $me['id'], $post]), null, 'id');
        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $ids)));
    }

    public function one(int $id): array { return $this->db->one('SELECT * FROM {clips} WHERE id = ?', [$id]) ?? throw new HttpError(404, 'Not found.'); }

    /* ---------- for a form that is still open ---------- */

    public function picture(array $me, string $file, string $name): array
    {
        $this->uploads->space();
        $p = $this->prints->make($file);
        try {
            return $this->lay($me, ['pic' => 1, 'file' => $p['name'], 'file_name' => Files::tidyName($name), 'type' => $p['moves'] ? 'gif' : 'webp', 'size' => $p['size'], 'w' => $p['w'], 'h' => $p['h'], 'moves' => $p['moves']]) + ['still' => $p['still']];
        } catch (\Throwable $e) {
            $this->prints->drop($p['name']);
            throw $e;
        }
    }

    /** A file that came up in pieces and is whole now. Its size was counted when it was announced. */
    public function file(array $me, string $token): array
    {
        return $this->db->tx(function () use ($me, $token) {
            $u = $this->uploads->take($me, $token);
            return $this->lay($me, ['pic' => 0, 'file' => $u['file'], 'file_name' => $u['name'], 'type' => Files::ending($u['name']), 'size' => $u['size'], 'hash' => $u['hash']]);
        });
    }

    private function lay(array $me, array $row): array
    {
        $old = [];
        $new = $this->db->tx(function ($db) use ($me, $row, &$old) {
            $this->uploads->fits($me, $row['size']);
            $old = array_slice($db->all('SELECT * FROM {clips} WHERE member = ? AND post = 0 ORDER BY id DESC', [$me['id']]), self::EACH * 3);
            foreach ($old as $c) $db->delete('clips', ['id' => $c['id'], 'post' => 0]);
            $row += ['member' => $me['id'], 'made' => now()];
            return ['id' => $db->insert('clips', $row)] + $row;
        });
        $this->burn($old);
        Kernel::later($this->tidy(...));
        return $new;
    }

    public function drop(array $me, int $id): void
    {
        $c = $this->db->one('SELECT * FROM {clips} WHERE id = ? AND member = ? AND post = 0', [$id, $me['id']]) ?? throw new HttpError(404, 'This no longer exists.');
        if ($this->db->delete('clips', ['id' => $id, 'post' => 0])) $this->burn([$c]);
    }

    /* ---------- in the transaction that writes the post ---------- */

    /**
     * From now on exactly these hang on the post. @param list<int> $ids @param bool $team the team may take away what somebody reported
     * @return list<array> what was taken away. Whoever calls this deletes the files with burn() once the change went through
     */
    public function settle(array $me, int $post, array $ids, bool $team = false, string $at = 'post'): array
    {
        $ids = array_values(array_unique($ids));
        if (count($ids) > self::EACH) throw new HttpError(422, self::EACH . ' pictures and files at most.');
        $all = $this->of([$post], $at)[$post] ?? [];
        $to = [$at => $post] + ['post' => self::AWAY];
        $away = array_values(array_filter($all, fn ($c) => !in_array($c['id'], $ids, true)));
        // what somebody complained about has to stay until the team has seen it
        if ($away && !$team && $at === 'post' && $this->db->val('SELECT id FROM {reports} WHERE post = ? AND closed_at = 0 LIMIT 1', [$post])) throw new HttpError(403, 'This post was reported. Its files cannot be removed yet.');
        foreach ($away as $c) $this->db->delete('clips', ['id' => $c['id']]);
        $have = array_column($all, 'sort', 'id');
        foreach ($ids as $i => $id) {
            if (isset($have[$id])) { if ($have[$id] !== $i) $this->db->update('clips', ['sort' => $i], ['id' => $id]); }
            elseif (!$this->db->update('clips', $to + ['sort' => $i], ['id' => $id, 'member' => $me['id'], 'post' => 0])) throw new HttpError(422, 'A file is missing. Remove it and add it again.', 'gone');
        }
        return $away;
    }

    /** From one place to a post. Whoever put them there, they go with it. */
    public function move(string $at, int $from, int $post): void { $this->db->update('clips', ['post' => $post] + [$at => 0], [$at => $from]); }

    /** Takes everything from one place. @return list<array> for burn(), once the change went through */
    public function strip(int $from, string $at): array
    {
        $all = $this->of([$from], $at)[$from] ?? [];
        foreach ($all as $c) $this->db->delete('clips', ['id' => $c['id']]);
        return $all;
    }

    /** Deletes the files of rows that are gone. */
    public function burn(array $clips): void { foreach ($clips as $c) $c['pic'] ? $this->prints->drop($c['file']) : $this->files->drop($c['file']); }

    /** What was put into a form nobody sent. */
    public function tidy(): void { $this->clear('made < ?', now() - 86400); }

    /** The same for one member who leaves. */
    public function leave(int $member): void { $this->clear('member = ?', $member); }

    private function clear(string $which, int $key): void { foreach ($this->db->all("SELECT * FROM {clips} WHERE post = 0 AND $which LIMIT 200", [$key]) as $c) if ($this->db->delete('clips', ['id' => $c['id'], 'post' => 0])) $this->burn([$c]); }

    /** Before the first byte of a file goes out. */
    public function got(int $id): void { $this->db->run('UPDATE {clips} SET got = got + 1 WHERE id = ?', [$id]); }
}
