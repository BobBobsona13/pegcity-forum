<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Rights};

/** Shared things, for reading. open() is the only way to one: it decides whether this person may see it. */
final class Things
{
    public const LIST = 20;
    public const REVIEWS = 10;
    public const SORTS = ['new' => ['Newest', 't.changed_at DESC, t.id DESC'], 'best' => ['Best', 't.score DESC, t.rated DESC, t.id DESC'], 'got' => ['Popular', 't.got DESC, t.id DESC'], 'name' => ['Name', 't.title, t.id']];
    /** What people may do with it, in the words of whoever shares it. */
    public const TERMS = [
        'free' => 'Free for any use',
        'credit' => 'Free with credit',
        'own' => 'Non-commercial only',
        'ask' => 'Ask first',
        'text' => 'See description',
    ];
    /** What can stand for a shelf. Our own models, see design/art/shelf.py. */
    public const OBJECTS = ['globe' => 'A globe', 'train' => 'A toy train', 'heart' => 'A pixel heart', 'cassette' => 'A cassette', 'floppy' => 'A floppy disk', 'letter' => 'A metal letter', 'notebook' => 'A notebook', 'gear' => 'Two gears', 'parcel' => 'A parcel', 'joystick' => 'A joystick'];
    private const ROW = 'SELECT t.*, s.name AS shelf_name, s.object, i.number, i.file, i.file_name, i.size, i.type, i.link, i.made AS issued FROM {things} t JOIN {shelves} s ON s.id = t.shelf LEFT JOIN {issues} i ON i.id = t.version';

    public function __construct(private Db $db, private Rights $rights, private Members $members, private Follows $follows) {}

    /* ---------- the door ---------- */

    public function sees(?array $me): bool { return $this->rights->can($me, 'things.see') || $this->rights->shelves($me); }

    /** Everything about things starts here. */
    public function enter(?array $me): void { if (!$this->sees($me)) throw new HttpError(403, $me ? 'You cannot see the resources.' : 'Sign in to see the resources.'); }

    public function open(?array $me, int $id): array
    {
        $this->enter($me);
        $gone = new HttpError(404, 'Resource not found.');
        return $this->allowed($me, $this->db->one(self::ROW . ' WHERE t.id = ?', [$id]) ?? throw $gone, $gone);
    }

    /** The same check for a row that was read already. A shelf that is closed for somebody is not there for them. */
    public function allowed(?array $me, array $t, ?HttpError $gone = null): array
    {
        if (!$this->rights->can($me, 'things.see', $t['shelf']) || $t['hidden'] && !$this->rights->can($me, 'things.tools')) throw $gone ?? new HttpError(404, 'This was just removed.');
        return $t;
    }

    /** One review with its thing in "of", or a stop. */
    public function rating(?array $me, int $id): array
    {
        $gone = new HttpError(404, 'Review not found.');
        $r = $this->db->one('SELECT * FROM {ratings} WHERE id = ?', [$id]) ?? throw $gone;
        if ($r['hidden'] && !$this->rights->can($me, 'things.tools')) throw $gone;
        $r['of'] = $this->open($me, $r['thing']);
        return $r;
    }

    /* ---------- what somebody may do ---------- */

    public function mine(?array $me, array $t): bool { return $me && $t['member'] === $me['id'] && !$t['hidden'] && $this->rights->can($me, 'things.share', $t['shelf']); }

    /** May this person put something on this shelf? With $t: something that stands somewhere already, which the team may also move. */
    public function mayPut(?array $me, int $shelf, ?array $t = null): bool
    {
        if ($t && $t['shelf'] === $shelf) return true;
        if (!$this->rights->can($me, 'things.see', $shelf)) return false;
        if ($t && $this->rights->can($me, 'things.tools')) return true;
        // where the team looks at everything first, nothing gets in through another shelf
        return $this->rights->can($me, 'things.share', $shelf) && (!$t || $this->rights->can($me, 'things.free', $shelf));
    }

    /** @return array<int,array> the shelves for that */
    public function targets(?array $me, ?array $t = null): array { return array_filter($this->shelves(), fn ($s) => $this->mayPut($me, $s['id'], $t)); }

    public function mayChange(?array $me, array $t): bool { return $this->mine($me, $t) || $this->rights->can($me, 'things.tools'); }

    /** @return string why this person cannot say what they think of it, or '' */
    public function noRate(?array $me, array $t): string
    {
        if (!$me) return 'Sign in to write a review.';
        if ($t['hidden']) return 'This was removed.';
        if ($t['member'] === $me['id']) return 'You cannot review your own resource.';
        if ($me['state'] === 'waiting') return 'Confirm your email to write a review.';
        if (!$this->rights->can($me, 'things.rate', $t['shelf'])) return $this->rights->can($me, 'things.rate') ? 'You cannot review in this category.' : 'You cannot write reviews.';
        return $this->db->val('SELECT 1 FROM {gets} WHERE member = ? AND thing = ? LIMIT 1', [$me['id'], $t['id']]) ? '' : 'Download it first.';
    }

    /* ---------- lists ---------- */

    /** Which rows somebody may see. The numbers go right into the question, they are our own. */
    private function among(?array $me, string $column = 't.shelf'): string { return ($s = $this->rights->shelves($me)) ? "$column IN (" . implode(',', $s) . ')' : '1 = 0'; }

    /** @return array<int,array> all shelves, by id, also those somebody may not see */
    public function shelves(): array { return array_column($this->db->all('SELECT * FROM {shelves} ORDER BY sort, id'), null, 'id'); }

    /** @return array<int,array> the shelves this person may see, by id */
    public function within(?array $me): array { return array_intersect_key($this->shelves(), array_flip($this->rights->shelves($me))); }

    public function shelf(?array $me, int $id): array { return $this->within($me)[$id] ?? throw new HttpError(404, 'Category not found.'); }

    /** @return list<array> things of one shelf, or of all when it is 0 */
    public function on(?array $me, int $shelf, string $sort, int $n, int $skip = 0): array
    {
        return $this->dress($this->db->all(self::ROW . ' WHERE t.hidden = 0 AND ' . $this->among($me) . ($shelf ? ' AND t.shelf = ?' : '') . ' ORDER BY ' . self::SORTS[$sort][1] . ' LIMIT ? OFFSET ?', [...($shelf ? [$shelf] : []), $n, $skip]));
    }

    /** @return list<array> what the team put into the window */
    public function picked(?array $me, int $n): array { return $this->dress($this->db->all(self::ROW . ' WHERE t.hidden = 0 AND t.picked > 0 AND ' . $this->among($me) . ' ORDER BY t.picked DESC LIMIT ?', [$n])); }

    /** @return list<array> everything one member shares */
    public function by(?array $me, int $member, int $n, int $skip = 0, int $not = 0): array { return $this->dress($this->db->all(self::ROW . ' WHERE t.member = ? AND t.hidden = 0 AND ' . $this->among($me) . ' AND t.id <> ? ORDER BY t.changed_at DESC, t.id DESC LIMIT ? OFFSET ?', [$member, $not, $n, $skip])); }

    public function countBy(?array $me, int $member): int { return (int) $this->db->val('SELECT COUNT(*) FROM {things} WHERE member = ? AND hidden = 0 AND ' . $this->among($me, 'shelf'), [$member]); }

    /** @return list<array> who shares most on a shelf */
    public function makers(int $shelf, int $n): array
    {
        $ids = array_map('intval', $this->db->column('SELECT member FROM {things} WHERE shelf = ? AND hidden = 0 AND member > 0 GROUP BY member ORDER BY COUNT(*) DESC, member LIMIT ?', [$shelf, $n]));
        $who = $this->members->byIds($ids);
        return array_values(array_filter(array_map(fn ($id) => $who[$id] ?? null, $ids), fn ($m) => $m && $m['state'] === 'active'));
    }

    public function total(?array $me): int { return (int) $this->db->val('SELECT SUM(n) FROM {shelves} WHERE ' . $this->among($me, 'id')); }

    /** @param list<array> $list rows with "member" and "name". Adds who that is. */
    public function dress(array $list): array
    {
        $who = $this->members->byIds(array_column($list, 'member'));
        foreach ($list as &$t) $t['by'] = $who[$t['member']] ?? Topics::nobody($t['name']);
        return $list;
    }

    /** @return list<array> rows by their numbers, in that order. Whoever asks has checked that they may be seen. */
    public function byIds(array $ids): array
    {
        $rows = $ids ? array_column($this->dress($this->db->all(self::ROW . ' WHERE t.id IN ' . Db::in($ids), array_values($ids))), null, 'id') : [];
        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $ids)));
    }

    /* ---------- one thing ---------- */

    /** @return list<array> all versions, the newest first, without those that wait for the team */
    public function issues(int $thing): array { return $this->db->all('SELECT * FROM {issues} WHERE thing = ? AND wait = 0 ORDER BY id DESC', [$thing]); }

    /** One that waits is only there for whoever decides about it. */
    public function issue(?array $me, array $t, int $id): array { return $this->db->one('SELECT * FROM {issues} WHERE id = ? AND thing = ?' . ($this->rights->can($me, 'things.tools') ? '' : ' AND wait = 0'), [$id ?: $t['version'], $t['id']]) ?? throw new HttpError(404, 'This version no longer exists.'); }

    /** @return list<array> */
    public function shots(int $thing): array { return $this->db->all('SELECT * FROM {shots} WHERE thing = ? ORDER BY sort, id', [$thing]); }

    /** The newest version this member fetched, or null. */
    public function had(?array $me, int $thing): ?array { return $me ? $this->db->one('SELECT g.issue, g.at, i.number FROM {gets} g LEFT JOIN {issues} i ON i.id = g.issue WHERE g.member = ? AND g.thing = ? ORDER BY g.issue DESC LIMIT 1', [$me['id'], $thing]) : null; }

    /** @return array<int,int> how many gave 5, 4, 3, 2 and 1 stars */
    public function spread(int $thing): array
    {
        $n = array_column($this->db->all('SELECT stars, COUNT(*) AS n FROM {ratings} WHERE thing = ? AND hidden = 0 GROUP BY stars', [$thing]), 'n', 'stars');
        return array_combine($s = range(5, 1), array_map(fn ($i) => (int) ($n[$i] ?? 0), $s));
    }

    /** @return list<array> what people say, the newest first. Removed ones only for those who keep order. */
    public function reviews(?array $me, int $thing, int $n, int $skip = 0): array
    {
        $not = array_values($this->follows->blocked($me));
        return $this->dress($this->db->all('SELECT * FROM {ratings} WHERE thing = ?' . ($this->rights->can($me, 'things.tools') ? '' : ' AND hidden = 0') . ($not ? ' AND member NOT IN ' . Db::in($not) : '') . ' ORDER BY id DESC LIMIT ? OFFSET ?', [$thing, ...$not, $n, $skip]));
    }

    public function myRating(?array $me, int $thing): ?array { return $me ? $this->db->one('SELECT * FROM {ratings} WHERE thing = ? AND member = ?', [$thing, $me['id']]) : null; }

    /* ---------- reports ---------- */

    /** @return list<array> what somebody wants the team to look at, one entry for each thing or review */
    public function reports(?array $me): array
    {
        $out = [];
        foreach ($this->db->all('SELECT r.*, m.name AS reporter, t.title, t.line, t.name AS author, t.hidden, v.body AS said_there, v.stars, v.name AS reviewer, v.hidden AS review_hidden FROM {reports} r JOIN {things} t ON t.id = r.thing LEFT JOIN {ratings} v ON v.id = r.rating LEFT JOIN {members} m ON m.id = r.member WHERE r.closed_at = 0 AND r.thing > 0 AND ' . $this->among($me) . ' ORDER BY r.id LIMIT 200') as $r) {
            $out["$r[thing]|$r[rating]"] ??= $r + ['said' => []];
            $out["$r[thing]|$r[rating]"]['said'][] = [$r['reporter'] ?? 'Former member', $r['why'], $r['made']];
        }
        return array_values($out);
    }

    public function openReports(?array $me): int { return $this->rights->can($me, 'things.tools') ? count($this->db->all('SELECT DISTINCT r.thing, r.rating FROM {reports} r JOIN {things} t ON t.id = r.thing WHERE r.closed_at = 0 AND r.thing > 0 AND ' . $this->among($me))) : 0; }
}
