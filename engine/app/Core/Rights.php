<?php
namespace Town\Core;

/**
 * Who may do what. A group can say yes (1) or never (-1), for everywhere, one section, one board or one shelf.
 * For each group the closest answer counts. Then never beats yes, and saying nothing means no.
 * A group can also say "not here" (0): that only takes away its own yes for this place.
 */
final class Rights
{
    /** @var array<string,array<int,list<array>>>|null */
    private ?array $rows = null;
    private array $sections = [];
    private array $groups = [];
    /** @var list<int>|null */
    private ?array $shelves = null;

    public function __construct(private Db $db) {}

    /** @param array|null $member a member row, or null for a guest */
    public function can(?array $member, string $right, ?int $place = null): bool { return $this->judge($member, $right, $place)[0]; }

    /** @return list<int> the shelves where this person may do this, in their order */
    public function shelves(?array $member, string $right = 'things.see'): array
    {
        $this->shelves ??= array_map('intval', $this->db->column('SELECT id FROM {shelves} ORDER BY sort, id'));
        return array_values(array_filter($this->shelves, fn ($s) => $this->can($member, $right, $s)));
    }

    /**
     * The answer, and why. This is the only place where it is worked out. A place is a shelf for the rights that can be set for shelves, and a board for all others.
     * @return array{bool,string,list<array{int,int,string}>} yes or no; closed, founder, account or groups; what each group said: group, answer, where
     */
    public function judge(?array $member, string $right, ?int $place = null): array
    {
        if ($member && $member['state'] === 'banned') return [false, 'closed', []];
        if ($member && $member['founder']) return [true, 'founder', []];
        $this->load();
        if ((self::all()[$right]['account'] ?? false) && ($member['state'] ?? '') !== 'active') return [false, 'account', []];
        $yes = $never = false;
        $said = [];
        foreach ($this->groupsOf($member) as $g) {
            [$v, $where] = $this->answer($g, $right, $place);
            $said[] = [$g, $v, $where];
            if ($v < 0) $never = true;
            if ($v > 0) $yes = true;
        }
        return [$yes && !$never, 'groups', $said];
    }

    /** What one group says about a board, without anybody in it. */
    public function says(int $group, string $right, ?int $board = null): int { $this->load(); return $this->answer($group, $right, $board)[0]; }

    /** @return array{int,string} what a group says: 1, 0 or -1, and where that is written: board, section, shelf, all, or '' when it says nothing */
    private function answer(int $group, string $right, ?int $place): array
    {
        $a = $this->rows[$right][$group] ?? [];
        if ($place !== null && (self::all()[$right]['shelf'] ?? false)) {
            if (isset($a["shelf:$place"])) return [$a["shelf:$place"], 'shelf'];
        } elseif ($place !== null) {
            if (isset($a["board:$place"])) return [$a["board:$place"], 'board'];
            $s = 'section:' . ($this->sections[$place] ?? 0);
            if (isset($a[$s])) return [$a[$s], 'section'];
        }
        return isset($a['all:0']) ? [$a['all:0'], 'all'] : [0, ''];
    }

    /** @return array<string,array> */
    public static function all(): array { static $r; return $r ??= require __DIR__ . '/../rights.php'; }

    /** @return list<int> */
    public function groupsOf(?array $member): array
    {
        $id = $member && $member['state'] === 'active' ? (int) $member['id'] : 0;
        return $this->groups[$id] ??= array_map('intval', $id
            ? $this->db->column('SELECT grp FROM {member_groups} WHERE member = ?', [$id])
            : $this->db->column("SELECT id FROM {groups} WHERE slot = 'guests'"));
    }

    /** Looks up the groups of many members at once. @param list<int> $members */
    public function meet(array $members): void
    {
        $new = array_values(array_filter(array_unique($members), fn ($id) => $id && !isset($this->groups[$id])));
        foreach ($new as $id) $this->groups[$id] = [];
        foreach (array_chunk($new, 400) as $some) foreach ($this->db->all('SELECT member, grp FROM {member_groups} WHERE member IN ' . Db::in($some), $some) as $r) $this->groups[$r['member']][] = (int) $r['grp'];
    }

    /** null takes the answer away, so the general one counts again. */
    public function set(int $group, string $right, ?int $value, string $scope = 'all', int $target = 0): void
    {
        $key = ['grp' => $group, 'name' => $right, 'scope' => $scope, 'target' => $target];
        $value === null ? $this->db->delete('group_rights', $key) : $this->db->put('group_rights', $key, ['value' => $value <=> 0]);
        $this->forget();
    }

    /** Gives somebody who does not exist these groups, for as long as this page takes. @param list<int> $groups */
    public function pretend(int $member, array $groups): void { $this->groups[$member] = $groups; }

    public function forget(): void { $this->rows = $this->shelves = null; $this->groups = $this->sections = []; }

    private function load(): void
    {
        if ($this->rows !== null) return;
        $this->rows = [];
        foreach ($this->db->all('SELECT grp, name, scope, target, value FROM {group_rights}') as $r) $this->rows[$r['name']][$r['grp']]["$r[scope]:$r[target]"] = (int) $r['value'];
        foreach ($this->db->all('SELECT id, section FROM {boards}') as $b) $this->sections[$b['id']] = $b['section'];
    }
}
