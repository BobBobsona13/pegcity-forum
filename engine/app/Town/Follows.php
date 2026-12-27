<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Rights};

/** Who follows what, and who does not want to hear from whom. */
final class Follows
{
    public const KINDS = ['topic', 'board', 'member', 'thing', 'album', 'picture'];
    private array $quiet = [];

    public function __construct(private Db $db, private Rights $rights, private Members $members) {}

    /** The caller has checked that this person may see the target. */
    public function set(array $me, string $kind, int $target, bool $on): void
    {
        if (!in_array($kind, self::KINDS, true)) throw new \InvalidArgumentException('Unknown kind');
        if ($kind === 'member') {
            if ($target === $me['id']) throw new HttpError(403, 'You cannot follow yourself.');
            if ($on && $this->blocks($me['id'], $target)) throw new HttpError(403, 'You blocked this member. Unblock them first.');
        }
        $this->db->put('follows', ['member' => $me['id'], 'kind' => $kind, 'target' => $target], ['live' => (int) $on, 'made' => now()]);
    }

    public function has(?array $me, string $kind, int $target): bool
    {
        return $me && $this->db->val('SELECT live FROM {follows} WHERE member = ? AND kind = ? AND target = ?', [$me['id'], $kind, $target]);
    }

    /** For topics and pictures somebody writes about. Whoever stopped following one on purpose is left alone. */
    public function auto(array $me, int $target, string $kind = 'topic'): void
    {
        if (!$me['auto_follow']) return;
        $this->db->run('INSERT ' . ($this->db->lite ? 'OR IGNORE ' : 'IGNORE ') . "INTO {follows} (member, kind, target, live, made) VALUES (?, ?, ?, 1, ?)", [$me['id'], $kind, $target, now()]);
    }

    /** Whoever follows one topic also follows the other. What they chose there before stays. @param ?list<int> $only just these members */
    public function share(int $from, int $to, ?array $only = null): void
    {
        $this->db->run('INSERT ' . ($this->db->lite ? 'OR IGNORE ' : 'IGNORE ') . "INTO {follows} (member, kind, target, live, made) SELECT f.member, 'topic', ?, f.live, f.made FROM {follows} f WHERE f.kind = 'topic' AND f.target = ?" . ($only === null ? '' : ' AND f.member IN ' . Db::in($only)), [$to, $from, ...($only ?? [])]);
    }

    public function fans(int $member): int { return (int) $this->db->val("SELECT COUNT(*) FROM {follows} f JOIN {members} m ON m.id = f.member WHERE f.kind = 'member' AND f.target = ? AND f.live = 1 AND m.state = 'active'", [$member]); }

    /** @return list<array> members this one follows, the newest first */
    public function folk(int $member, int $n): array
    {
        return $this->db->all("SELECT m.* FROM {follows} f JOIN {members} m ON m.id = f.target WHERE f.member = ? AND f.kind = 'member' AND f.live = 1 AND m.state = 'active' ORDER BY f.made DESC, f.id DESC LIMIT ?", [$member, $n]);
    }

    /* ---------- blocking ---------- */

    public function block(array $me, array $other, bool $on): void
    {
        if ($other['id'] === $me['id']) throw new HttpError(403, 'You cannot block yourself.');
        if ($on && !empty($this->members->titles([$other['id']])[$other['id']]['staff'])) throw new HttpError(403, 'You cannot block staff.');
        $this->db->tx(function ($db) use ($me, $other, $on) {
            if (!$on) { $db->delete('blocks', ['member' => $me['id'], 'other' => $other['id']]); return; }
            $db->put('blocks', ['member' => $me['id'], 'other' => $other['id']], ['made' => now()]);
            $db->run("UPDATE {follows} SET live = 0 WHERE kind = 'member' AND ((member = ? AND target = ?) OR (member = ? AND target = ?))", [$me['id'], $other['id'], $other['id'], $me['id']]);
            $db->delete('alerts', ['member' => $me['id'], 'who' => $other['id']]);
        });
        unset($this->quiet[$me['id']]);
    }

    /** @return array<int,int> the people this member has blocked, as id => id */
    public function blocked(?array $me): array
    {
        return $me ? $this->quiet[$me['id']] ??= array_column($this->db->all('SELECT other FROM {blocks} WHERE member = ? ORDER BY id DESC', [$me['id']]), 'other', 'other') : [];
    }

    public function blocks(int $member, int $other): bool { return (bool) $this->db->val('SELECT 1 FROM {blocks} WHERE member = ? AND other = ?', [$member, $other]); }
}
