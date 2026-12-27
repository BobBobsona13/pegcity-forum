<?php
namespace Town\Town;

use Town\Core\{Db, Rights};

/**
 * Who may change whom. Every action in the town hall that touches a person, a group or a right asks here.
 * It reads the tables itself: Rights says no to everything for a closed account, and a closed admin is still an admin.
 */
final class Ranks
{
    public const NONE = 0, ORDER = 1, HALL = 2, FOUNDER = 3;
    private const KEEPS = ['post.tools', 'topic.tools', 'member.tools', 'things.tools', 'gallery.tools'];

    private ?array $groups = null;

    public function __construct(private Db $db, private Rights $rights) {}

    public function forget(): void { $this->groups = null; }

    public static function weight(string $right): int { return str_starts_with($right, 'admin.') ? self::HALL : (in_array($right, self::KEEPS, true) ? self::ORDER : self::NONE); }

    /** The heaviest thing a group may do, anywhere. */
    public function ofGroup(int $group): int
    {
        if ($this->groups === null) {
            $this->groups = [];
            foreach ($this->db->all('SELECT DISTINCT grp, name FROM {group_rights} WHERE value > 0') as $r) $this->groups[$r['grp']] = max($this->groups[$r['grp']] ?? 0, self::weight($r['name']));
        }
        return $this->groups[$group] ?? self::NONE;
    }

    public function of(array $member): int
    {
        if ($member['founder']) return self::FOUNDER;
        return max([0, ...array_map($this->ofGroup(...), array_map('intval', $this->db->column('SELECT grp FROM {member_groups} WHERE member = ?', [$member['id']])))]);
    }

    /** @return string why this person may not change that one, or '' */
    public function noChange(array $me, array $m): string
    {
        if ($me['id'] === $m['id']) return 'This is you. Use your account page.';
        if ($me['founder']) return '';
        return match ($this->of($m)) {
            self::FOUNDER => 'The founder cannot be edited here.',
            self::HALL => 'Only the founder can edit admins.',
            self::ORDER => $this->rights->can($me, 'admin.groups') ? '' : 'You cannot edit staff.',
            default => '',
        };
    }

    /** @return string why this person may not change a group, or '' */
    public function noGroup(array $me, int $group): string
    {
        if ($me['founder']) return '';
        if ($this->ofGroup($group) >= self::HALL) return 'Only the founder can edit admin groups.';
        return $this->rights->can($me, 'admin.groups') ? '' : 'You cannot edit groups.';
    }

    /** @return string why this person may not put somebody into a group, or take them out, or '' */
    public function noGive(array $me, int $group): string
    {
        if ($me['founder']) return '';
        $rank = $this->ofGroup($group);
        if ($rank >= self::HALL) return 'Only the founder can give admin access.';
        if ($rank === self::ORDER && !$this->rights->can($me, 'admin.groups')) return 'You cannot change who is staff.';
        foreach ($this->db->all('SELECT name, scope, target FROM {group_rights} WHERE grp = ? AND value > 0', [$group]) as $r) {
            if (!$this->has($me, $r['name'], $r['scope'], $r['target'])) return 'This group has permissions you do not have.';
        }
        return '';
    }

    /** @return string why this person may not change this answer of a group, or '' */
    public function noRight(array $me, int $group, string $right, string $scope, int $target): string
    {
        if ($me['founder']) return '';
        if (self::weight($right) >= self::HALL) return 'Only the founder can give admin access.';
        if ($p = $this->noGroup($me, $group)) return $p;
        return $this->has($me, $right, $scope, $target) ? '' : 'You can only change permissions you have.';
    }

    private function has(array $me, string $right, string $scope, int $target): bool
    {
        if ($scope === 'board' || $scope === 'shelf') return $this->rights->can($me, $right, $target);
        if ($scope === 'section') foreach ($this->db->column('SELECT id FROM {boards} WHERE section = ?', [$target]) as $b) if (!$this->rights->can($me, $right, (int) $b)) return false;
        return $this->rights->can($me, $right);
    }
}
