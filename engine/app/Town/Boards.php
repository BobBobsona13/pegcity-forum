<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Rights};

final class Boards
{
    private array $seen = [];

    public function __construct(private Db $db, private Rights $rights) {}

    /** The one list everything uses: map, streets, counts and activity. A board you may not see is in none of them. */
    public function visibleTo(?array $member): array
    {
        return $this->seen[$member['id'] ?? 0] ??= array_values(array_filter(
            $this->db->all('SELECT b.*, s.name AS section_name FROM {boards} b JOIN {sections} s ON s.id = b.section ORDER BY s.sort, s.id, b.sort, b.id'),
            fn ($b) => $this->rights->can($member, 'board.see', $b['id']),
        ));
    }

    /** Boards this person may open, by id. Titles, names and counts of topics only ever come from these. */
    public function readableBy(?array $member, string $right = 'board.read'): array
    {
        return array_column(array_filter($this->visibleTo($member), fn ($b) => $this->rights->can($member, 'board.read', $b['id']) && $this->rights->can($member, $right, $b['id'])), null, 'id');
    }

    /** One board, or a stop. Somebody who may not see it hears the same as when it does not exist. */
    public function open(?array $member, int $id): array
    {
        $b = array_column($this->visibleTo($member), null, 'id')[$id] ?? throw new HttpError(404, 'Board not found.');
        if (!$this->rights->can($member, 'board.read', $id)) throw new HttpError(403, $member ? 'You cannot read the topics in this board.' : 'Sign in to read the topics in this board.');
        return $b;
    }

    /** @return array<string,list<array>> boards by section name, empty sections left out */
    public function streets(?array $member): array
    {
        $r = [];
        foreach ($this->visibleTo($member) as $b) $r[$b['section']][] = $b;
        return array_values($r);
    }

    /** Counts a board anew. Call it with the board locked. */
    public function recount(int $id): void
    {
        $n = $this->db->one('SELECT COUNT(*) AS topics, COALESCE(SUM(posts), 0) AS posts FROM {topics} WHERE board = ? AND hidden = 0', [$id]);
        $last = (int) $this->db->val('SELECT id FROM {topics} WHERE board = ? AND hidden = 0 ORDER BY last_at DESC, last_post DESC LIMIT 1', [$id]);
        $this->db->update('boards', ['topics' => (int) $n['topics'], 'posts' => (int) $n['posts'], 'last_topic' => $last], ['id' => $id]);
    }

    public function forget(): void { $this->seen = []; }

    /** Rows of at most four that never leave one board alone when it can be helped. */
    public static function rows(array $boards): array
    {
        $rows = [];
        for ($k = (int) ceil(count($boards) / 4), $at = 0, $i = 0; $i < $k; $i++) {
            $n = (int) ceil((count($boards) - $at) / ($k - $i));
            $rows[] = array_slice($boards, $at, $n);
            $at += $n;
        }
        return $rows;
    }

    /** @return array<string,array> */
    public static function landmarks(): array { static $l; return $l ??= require app()->root . '/app/landmarks.php'; }
}
