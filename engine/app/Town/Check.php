<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Rights, Settings};

/**
 * Does the team have to look at something before it goes up? This is the only place that says so.
 * Whoever keeps order somewhere never waits there. What happens to something that waits is in Waits.
 */
final class Check
{
    public const MOST = 20;               // how many things of one person can wait at the same time

    public function __construct(private Db $db, private Rights $rights, private Settings $settings) {}

    /** How many posts of somebody new the team looks at first. */
    public function first(): int { return max(0, (int) $this->settings->get('check_first', '0')); }

    /** A topic or a reply in this board. */
    public function post(array $me, int $board): bool
    {
        return !$this->rights->can($me, 'post.tools', $board) && (!$this->rights->can($me, 'post.free', $board) || $me['posts'] < $this->first());
    }

    /** Something new for this shelf, or a new version. */
    public function thing(array $me, int $shelf): bool { return !$this->rights->can($me, 'things.tools') && !$this->rights->can($me, 'things.free', $shelf); }

    /** Pictures in an album for these people. What only its maker sees is nobody's business. */
    public function album(array $me, string $who): bool { return $who !== 'me' && !$this->rights->can($me, 'gallery.tools') && !$this->rights->can($me, 'gallery.free'); }

    /** Writes down that something waits. Part of the change that makes it. @param array<string,mixed> $row target, board, wish, title, body, once @return int its number */
    public function wait(array $me, string $kind, array $row): int
    {
        if ((int) $this->db->val('SELECT COUNT(*) FROM {waits} WHERE member = ? AND refused_at = 0', [$me['id']]) >= self::MOST) throw new HttpError(429, 'You already have ' . self::MOST . ' posts waiting for approval.');
        return $this->db->insert('waits', $row + ['kind' => $kind, 'member' => $me['id'], 'name' => $me['name'], 'made' => now()]);
    }
}
