<?php
namespace Town\Town;

use Town\Core\Db;

final class Members
{
    public const FIGURES = ['marlow', 'juniper', 'okto', 'saltmarsh', 'wren', 'pixelbaker', 'dax', 'tidal', 'bramble', 'nettle', 'quill', 'fennel'];
    public const HOUSES = 10;

    /** Checked against when a name is unknown, so a wrong name takes as long as a wrong password. */
    private const NOBODY = '$2y$11$6f3U3KzNeGOuJRTId0IL5.5YE/lf06b2fLn2g5sHzZRYEFrmB5jG2';

    public function __construct(private Db $db) {}

    public function byId(int $id): ?array { return $this->db->one('SELECT * FROM {members} WHERE id = ?', [$id]); }

    /** @return array<int,array> members by id */
    public function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        return $ids ? array_column($this->db->all('SELECT * FROM {members} WHERE id IN ' . Db::in($ids), $ids), null, 'id') : [];
    }

    /** @return array<int,array{title:string,staff:int}> what their main group is called, by member */
    public function titles(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        return $ids ? array_column($this->db->all('SELECT mg.member, g.title, g.staff FROM {member_groups} mg JOIN {groups} g ON g.id = mg.grp WHERE mg.main = 1 AND mg.member IN ' . Db::in($ids), $ids), null, 'member') : [];
    }

    public function byMail(string $mail): ?array { return $this->db->one('SELECT * FROM {members} WHERE mail_key = ?', [self::mailKey($mail)]); }

    public function byNameOrMail(string $who): ?array
    {
        return $this->db->one('SELECT * FROM {members} WHERE ' . (str_contains($who, '@') ? 'mail_key' : 'name_key') . ' = ?', [str_contains($who, '@') ? self::mailKey($who) : self::nameKey($who)]);
    }

    /** @return array<string,array> who these names belong to, by the name as it was typed */
    public function named(array $names): array
    {
        $keys = [];
        foreach ($names as $n) $keys[$n] = self::nameKey((string) $n);
        $who = [];
        foreach (array_chunk(array_values(array_unique($keys)), 200) as $some) $who += array_column($this->db->all("SELECT id, name, name_key FROM {members} WHERE state = 'active' AND name_key IN " . Db::in($some), $some), null, 'name_key');
        return array_filter(array_map(fn ($k) => $who[$k] ?? null, $keys));
    }

    /** Letters that look the same become the same, so wren, Wren and wide wren are one name. */
    public static function tidyName(string $name): string
    {
        if (class_exists(\Normalizer::class)) $name = \Normalizer::normalize($name, \Normalizer::FORM_KC) ?: $name;
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    public static function nameKey(string $name): string { return mb_strtolower(self::tidyName($name), 'UTF-8'); }

    public static function mailKey(string $mail): string { return mb_strtolower(trim($mail), 'UTF-8'); }

    /** @return string what is wrong with how it is written, or '' */
    public static function nameShape(string $name): string
    {
        $n = self::tidyName($name);
        $letters = class_exists(\Normalizer::class) ? '\p{L}\p{M}\p{N}' : 'A-Za-z0-9';
        if (mb_strlen($n) < 3) return 'At least 3 characters.';
        if (mb_strlen($n) > 24) return '24 characters at most.';
        if (!preg_match("/^[$letters](?:[$letters _.\\-]*[$letters])?$/u", $n)) return 'Use letters, numbers, spaces, dots, dashes or underscores. Start and end with a letter or number.';
        if (preg_match('/\p{Latin}/u', $n) + preg_match('/\p{Cyrillic}/u', $n) + preg_match('/\p{Greek}/u', $n) > 1) return 'Use letters from one alphabet.';
        return '';
    }

    /** @return string what is wrong, or '' */
    public function nameProblem(string $name, int $except = 0): string
    {
        if ($p = self::nameShape($name)) return $p;
        $key = self::nameKey($name);
        $id = (int) $this->db->val('SELECT id FROM {members} WHERE name_key = ?', [$key]);
        if ($id && $id !== $except) return 'This name is taken.';
        return !$id && in_array($key, ['guest', 'admin', 'administrator', 'moderator', 'staff', 'system'], true) ? 'This name is reserved.' : '';
    }

    public static function mailProblem(string $mail): string
    {
        return strlen($mail) <= 190 && filter_var($mail, FILTER_VALIDATE_EMAIL) ? '' : 'Invalid email address.';
    }

    public static function passwordProblem(string $pass, string $name = '', string $mail = ''): string
    {
        $low = mb_strtolower($pass);
        if (mb_strlen($pass) < 10) return 'At least 10 characters.';
        if (strlen($pass) > 72) return '72 characters at most.';
        if (count(array_unique(mb_str_split($low))) < 5) return 'Use more different characters.';
        $squeezed = preg_replace('/[^a-z]/', '', $low);
        foreach (['password', 'qwertyuiop', 'qwerty', 'letmein', 'iloveyou', 'abcdefghij', 'welcome', 'administrator'] as $w) {
            if ($squeezed === $w || $squeezed === $w . $w) return 'This password is too common.';
        }
        if (preg_match('/^(?:0?1234567890?|9876543210?|\d{1,8}|1234567890\d*)$/', $low)) return 'This password is too common.';
        foreach (array_filter([mb_strtolower($name), strstr(mb_strtolower($mail), '@', true)]) as $w) {
            if (mb_strlen($w) >= 3 && str_contains($low, $w) && mb_strlen($low) - mb_strlen($w) < 8) return 'Do not use your name in the password.';
        }
        return '';
    }

    /** @param array{name:string,mail:string,password:string,house?:int,floors?:int,figure?:string,state?:string,founder?:bool} $m */
    public function create(array $m, string $group = 'members'): array
    {
        return $this->db->tx(function ($db) use ($m, $group) {
            $id = $db->insert('members', [
                'name' => self::tidyName($m['name']), 'name_key' => self::nameKey($m['name']), 'mail' => trim($m['mail']), 'mail_key' => self::mailKey($m['mail']),
                'password' => password_hash($m['password'], PASSWORD_BCRYPT, ['cost' => 11]), 'state' => $m['state'] ?? 'active', 'founder' => (int) ($m['founder'] ?? false),
                'joined' => now(), 'seen' => now(), 'from_post' => (int) $db->val('SELECT MAX(id) FROM {posts}'),
            ] + self::look($m));
            $db->run('INSERT INTO {member_groups} (member, grp, main) SELECT ?, id, 1 FROM {groups} WHERE slot = ?', [$id, $group]);
            return $this->byId($id);
        });
    }

    /** A house and a figure from what was sent. Anything odd becomes a normal choice. */
    public static function look(array $m): array
    {
        return ['house' => max(0, min(self::HOUSES - 1, (int) ($m['house'] ?? 0))), 'floors' => max(2, min(4, (int) ($m['floors'] ?? 2))), 'figure' => in_array($m['figure'] ?? '', self::FIGURES, true) ? $m['figure'] : 'wren'];
    }

    public function passwordFits(?array $member, string $pass): bool
    {
        $ok = password_verify(substr($pass, 0, 200), $member['password'] ?? self::NOBODY);
        if ($ok && $member && password_needs_rehash($member['password'], PASSWORD_BCRYPT, ['cost' => 11])) $this->setPassword($member['id'], $pass);
        return $ok && $member !== null;
    }

    public function setPassword(int $id, string $pass): void { $this->db->update('members', ['password' => password_hash($pass, PASSWORD_BCRYPT, ['cost' => 11])], ['id' => $id]); }

    /* ---------- closing, opening, renaming and leaving ---------- */

    /** A closed account whose time is over opens by itself, the next time somebody knocks. */
    public function wake(?array $m): ?array
    {
        if (!$m || $m['state'] !== 'banned' || !$m['closed_until'] || $m['closed_until'] > now()) return $m;
        $this->reopen($m['id']);
        return $this->byId($m['id']);
    }

    /** @param int $until 0 is for good. Every device is signed out and every open link ends. */
    public function close(int $id, int $until, string $why): void
    {
        $this->db->tx(function ($db) use ($id, $until, $why) {
            $m = $db->lock('members', [$id])[$id];
            $db->update('members', ['state' => 'banned', 'closed_until' => $until, 'closed_why' => mb_substr($why, 0, 200)] + ($m['state'] === 'banned' ? [] : ['closed_from' => $m['state']]), ['id' => $id]);
            foreach (['sessions', 'tickets', 'presence'] as $t) $db->delete($t, ['member' => $id]);
        });
    }

    public function reopen(int $id): void
    {
        $this->db->run("UPDATE {members} SET state = CASE WHEN closed_from = 'waiting' THEN 'waiting' ELSE 'active' END, closed_until = 0, closed_why = '', closed_from = '' WHERE id = ? AND state = 'banned'", [$id]);
    }

    /** The new name also goes where a name is written next to a text, for the day the account is gone. */
    public function rename(int $id, string $name): void
    {
        $name = self::tidyName($name);
        $old = $this->byId($id)['name'];
        $this->db->tx(function ($db) use ($id, $name) {
            foreach (['topics', 'posts', 'things', 'ratings', 'albums', 'pictures', 'remarks', 'letters', 'talk_people', 'stories', 'homes', 'waits'] as $t) $db->update($t, ['name' => $name], ['member' => $id]);
            $db->update('members', ['name' => $name, 'name_key' => self::nameKey($name)], ['id' => $id]);
        });
        // no index for these, so the rows are looked up first and nobody has to wait
        foreach ([['topics', 'last_member', $id, 'last_name'], ['talks', 'last_member', $id, 'last_name'], ['posts', 'edited_by', $old, 'edited_by']] as [$t, $by, $is, $what]) {
            foreach (array_chunk($this->db->column("SELECT id FROM {{$t}} WHERE $by = ?", [$is]), 200) as $ids) $this->db->run("UPDATE {{$t}} SET $what = ? WHERE $by = ? AND id IN " . Db::in($ids), [$name, $is, ...$ids]);
        }
    }

    /**
     * Takes a person out of the town for good. What they wrote stays, under $name, and belongs to nobody.
     * In letters it belongs to minus their number, so two people who left one talk stay apart.
     * @return string the picture that is not needed any more
     */
    public function erase(int $id, string $name): string
    {
        $photo = $this->byId($id)['photo'];
        $this->close($id, 0, '');
        $this->rename($id, $this->free($name, $id));
        foreach (array_chunk($this->db->column('SELECT id FROM {topics} WHERE last_member = ?', [$id]), 200) as $ids) $this->db->run('UPDATE {topics} SET last_member = 0, last_name = ? WHERE last_member = ? AND id IN ' . Db::in($ids), [$name, $id, ...$ids]);
        $this->db->tx(function ($db) use ($id, $name) {
            $db->update('topics', ['member' => 0, 'name' => $name], ['member' => $id]);
            $db->update('posts', ['member' => 0, 'name' => $name], ['member' => $id]);
            foreach (array_chunk($db->column('SELECT post FROM {likes} WHERE member = ? ORDER BY post', [$id]), 200) as $ids) {
                $db->run('DELETE FROM {likes} WHERE member = ? AND post IN ' . Db::in($ids), [$id, ...$ids]);
                $db->run('UPDATE {posts} SET likes = (SELECT COUNT(*) FROM {likes} l WHERE l.post = {posts}.id) WHERE id IN ' . Db::in($ids), $ids);
            }
            foreach (array_chunk($db->column('SELECT picture FROM {picture_likes} WHERE member = ? ORDER BY picture', [$id]), 200) as $ids) {
                $db->run('DELETE FROM {picture_likes} WHERE member = ? AND picture IN ' . Db::in($ids), [$id, ...$ids]);
                $db->run('UPDATE {pictures} SET likes = (SELECT COUNT(*) FROM {picture_likes} l WHERE l.picture = {pictures}.id) WHERE id IN ' . Db::in($ids), $ids);
                foreach ($db->column('SELECT DISTINCT album FROM {pictures} WHERE id IN ' . Db::in($ids), $ids) as $a) $db->run('UPDATE {albums} SET likes = (SELECT COALESCE(SUM(p.likes), 0) FROM {pictures} p WHERE p.album = ? AND p.hidden = 0) WHERE id = ?', [$a, $a]);
            }
            foreach (['albums', 'pictures', 'remarks'] as $t) $db->update($t, ['member' => 0, 'name' => $name], ['member' => $id]);
            $db->update('clips', ['member' => 0], ['member' => $id]);
            $db->delete('homes', ['member' => $id, 'trial' => 1]);
            foreach (['stories', 'homes'] as $t) $db->update($t, ['member' => 0, 'name' => $name], ['member' => $id]);
            $db->update('things', ['member' => 0, 'name' => $name], ['member' => $id]);
            $db->update('ratings', ['member' => -$id, 'name' => $name], ['member' => $id]);
            $db->delete('gets', ['member' => $id]);
            $db->lock('members', [$id]);
            $db->update('letters', ['member' => -$id, 'name' => $name], ['member' => $id]);
            $db->update('talk_people', ['member' => -$id, 'name' => $name, 'left_at' => now()], ['member' => $id]);
            $db->run('UPDATE {talks} SET last_name = ? WHERE last_member = ?', [$name, $id]);
            foreach (['sessions', 'tickets', 'presence', 'member_groups', 'follows', 'blocks', 'alerts', 'topic_reads', 'board_reads', 'album_people'] as $t) $db->delete($t, ['member' => $id]);
            $db->delete('follows', ['kind' => 'member', 'target' => $id]);
            $db->delete('blocks', ['other' => $id]);
            $db->delete('alerts', ['who' => $id]);
            $db->update('reports', ['member' => 0], ['member' => $id]);
            $db->update('waits', ['refused_by' => 0], ['refused_by' => $id]);
            $db->delete('members', ['id' => $id]);
        });
        // something they sent in the same moment
        foreach (['topics' => 0, 'posts' => 0, 'things' => 0, 'albums' => 0, 'pictures' => 0, 'remarks' => 0, 'stories' => 0, 'ratings' => -$id, 'letters' => -$id, 'talk_people' => -$id] as $t => $as) $this->db->update($t, ['member' => $as, 'name' => $name], ['member' => $id]);
        return $photo;
    }

    /** Names of members are one of a kind, so for the moment before the row goes it gets a name nobody has. */
    private function free(string $name, int $id): string { return $this->db->val('SELECT id FROM {members} WHERE name_key = ? AND id <> ?', [self::nameKey($name), $id]) ? "$name $id" : $name; }

    public function count(): int { return (int) $this->db->val("SELECT COUNT(*) FROM {members} WHERE state = 'active'"); }

    /** @return list<array> */
    public function newest(int $n): array { return $this->db->all("SELECT * FROM {members} WHERE state = 'active' ORDER BY joined DESC, id DESC LIMIT ?", [$n]); }
}
