<?php
namespace Town\Town;

use Town\Core\Db;

/** Who is in town now, and at which board. Guests are only counted, under a sealed key that changes every day. */
final class Presence
{
    public const NOW = 900;

    public function __construct(private Db $db) {}

    public function here(?array $member, int $board = 0, int $topic = 0): void
    {
        $r = app()->req;
        if (!$member && ($r->agent() === '' || preg_match('/bot|crawl|spider|slurp|preview|curl|wget/i', $r->agent()))) return;
        $who = $member ? "m$member[id]" : app()->seal('guest|' . date('Y-m-d', now()) . '|' . $r->net() . '|' . $r->agent());
        $old = $this->db->one('SELECT seen, board, topic FROM {presence} WHERE who = ?', [$who]);
        if ($old && $old['board'] === $board && $old['topic'] === $topic && now() - $old['seen'] < 60) return;
        $this->db->put('presence', ['who' => $who], ['member' => $member['id'] ?? 0, 'board' => $board, 'topic' => $topic, 'seen' => now()]);
        if (random_int(1, 50) === 1) $this->db->run('DELETE FROM {presence} WHERE seen < ?', [now() - 86400]);
    }

    public function count(): int { return (int) $this->db->val('SELECT COUNT(*) FROM {presence} WHERE seen > ?', [now() - self::NOW]); }

    /** @return array<int,int> board id => people */
    public function byBoard(): array
    {
        return array_map('intval', array_column($this->db->all('SELECT board, COUNT(*) AS n FROM {presence} WHERE seen > ? AND board > 0 GROUP BY board', [now() - self::NOW]), 'n', 'board'));
    }

    /** @return list<array> members, the most recent first: everywhere, in one board or in one topic */
    public function members(int $n, int $board = 0, int $topic = 0): array
    {
        [$at, $id] = $topic ? [' AND p.topic = ?', [$topic]] : ($board ? [' AND p.board = ?', [$board]] : ['', []]);
        return $this->db->all("SELECT m.*, p.board, p.seen AS here FROM {presence} p JOIN {members} m ON m.id = p.member WHERE p.seen > ? AND p.member > 0 AND m.state = 'active' AND m.show_seen = 1$at ORDER BY p.seen DESC, m.id DESC LIMIT ?", [now() - self::NOW, ...$id, $n]);
    }

    /** @return array<int,int> who of these people is here now, by id. Nobody who does not want to be seen. */
    public function among(array $members): array
    {
        $ids = array_values(array_column(array_filter($members, fn ($m) => $m['show_seen'] ?? 0), 'id'));
        return $ids ? array_column($this->db->all('SELECT member, board FROM {presence} WHERE seen > ? AND member IN ' . Db::in($ids), [now() - self::NOW, ...$ids]), 'board', 'member') : [];
    }

    public function leave(int $member): void { $this->db->delete('presence', ['who' => "m$member"]); }
}
