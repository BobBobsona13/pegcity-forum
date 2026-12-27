<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Markup, Rights};

/** What is shown about a member. Everything that comes from posts is counted only from boards the visitor may read. */
final class Profiles
{
    public const LIST = 24;
    public const PAGE = 15;
    public const WEEKS = 26;
    public const ABOUT = 3000;
    public const SIGN = 300;
    public const SIGN_LINES = 4;
    private const WEEK = 604800;

    public function __construct(private Db $db, private Members $members, private Boards $boards, private Rights $rights, private Photos $photos, private StaffLog $log, private Ranks $ranks) {}

    /** The member, or a stop. Closed and unconfirmed accounts are only there for the team and for themselves. */
    public function open(?array $me, int $id): array
    {
        $gone = new HttpError(404, 'Member not found.');
        $mine = $me && $me['id'] === $id;
        if (!$mine && !$this->rights->can($me, 'members.see')) throw new HttpError(403, $me ? 'You cannot see profiles.' : 'Sign in to see profiles.');
        $m = $mine ? $me : ($this->members->byId($id) ?? throw $gone);
        if (!$mine && $m['state'] !== 'active' && !$this->rights->can($me, 'member.tools')) throw $gone;
        return $m;
    }

    /** The part of a query for this member's posts, as far as the visitor may read them. */
    private function posts(?array $me, int $member): ?array
    {
        $ids = array_keys($this->boards->readableBy($me));
        return $ids ? ['FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.member = ? AND p.hidden = 0 AND t.hidden = 0 AND t.board IN ' . Db::in($ids), [$member, ...$ids]] : null;
    }

    /** The Monday a week starts with. */
    public static function monday(int $t): int { return $t - ($t + 3 * 86400) % self::WEEK; }

    /** @return list<array{0:int,1:int}> the last half year: when each week starts, and how many posts */
    public function weeks(?array $me, int $member): array
    {
        $first = self::monday(now()) - (self::WEEKS - 1) * self::WEEK;
        [$from, $args] = $this->posts($me, $member) ?? ['', []];
        $n = $from ? array_column($this->db->all("SELECT x.w, COUNT(*) AS n FROM (SELECT p.made - (p.made + 259200) % 604800 AS w $from AND p.made >= ?) x GROUP BY x.w", [...$args, $first]), 'n', 'w') : [];
        for ($i = 0, $out = []; $i < self::WEEKS; $i++) $out[] = [$w = $first + $i * self::WEEK, (int) ($n[$w] ?? 0)];
        return $out;
    }

    /** @return list<array{0:array,1:int}> the boards they write in most */
    public function haunts(?array $me, int $member, int $n): array
    {
        [$from, $args] = $this->posts($me, $member) ?? ['', []];
        $all = $this->boards->readableBy($me);
        return $from ? array_map(fn ($r) => [$all[$r['board']], (int) $r['n']], $this->db->all("SELECT t.board, COUNT(*) AS n $from GROUP BY t.board ORDER BY n DESC, t.board LIMIT ?", [...$args, $n])) : [];
    }

    /** How often people liked something they wrote. */
    public function likes(?array $me, int $member): int
    {
        [$from, $args] = $this->posts($me, $member) ?? ['', []];
        return $from ? (int) $this->db->val("SELECT COALESCE(SUM(p.likes), 0) $from", $args) : 0;
    }

    /** @return list<array> posts with the title of their topic: the newest, or the ones people liked most */
    public function wrote(?array $me, int $member, int $n, int $skip = 0, bool $best = false): array
    {
        [$from, $args] = $this->posts($me, $member) ?? ['', []];
        return $from ? $this->db->all("SELECT p.*, t.title, t.board, t.first_post $from" . ($best ? ' AND p.likes > 0 ORDER BY p.likes DESC, p.id DESC' : ' ORDER BY p.id DESC') . ' LIMIT ? OFFSET ?', [...$args, $n, $skip]) : [];
    }

    /** @return list<array> what people liked most, one post from each topic */
    public function best(?array $me, int $member, int $n): array
    {
        $out = [];
        foreach ($this->wrote($me, $member, 60, 0, true) as $p) $out[$p['topic']] ??= $p;
        return array_slice(array_values($out), 0, $n);
    }

    /** What stands under the posts of these people, for those who want to see it. @param list<array> $people @return array<int,string> HTML by member */
    public function signs(?array $me, array $people, Markup $markup): array
    {
        if ($me && !$me['show_signs']) return [];
        $by = array_filter(array_column($people, null, 'id'), fn ($m) => $m['id'] && $m['state'] === 'active' && $m['sign'] !== '');
        $this->rights->meet(array_keys($by));
        return array_map(fn ($m) => $markup->small($m['sign']), array_filter($by, fn ($m) => $this->rights->can($m, 'sign.use')));
    }

    /* ---------- the list ---------- */

    public const SORTS = ['new' => 'joined DESC, id DESC', 'name' => 'name_key', 'posts' => 'posts DESC, name_key', 'seen' => 'CASE WHEN show_seen = 1 THEN seen ELSE 0 END DESC, name_key'];

    /** @return array{0:list<array>,1:int} members of one page, and how many there are */
    public function all(string $sort, string $find, bool $team, int $page): array
    {
        $if = "state = 'active'";
        $args = [];
        if ($find !== '') { $if .= " AND name_key LIKE ? ESCAPE '!'"; $args[] = '%' . strtr(Members::nameKey($find), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; }
        if ($team) $if .= ' AND id IN (SELECT mg.member FROM {member_groups} mg JOIN {groups} g ON g.id = mg.grp WHERE g.staff = 1)';
        $n = (int) $this->db->val("SELECT COUNT(*) FROM {members} WHERE $if", $args);
        return [$this->db->all("SELECT * FROM {members} WHERE $if ORDER BY " . (self::SORTS[$sort] ?? self::SORTS['new']) . ' LIMIT ? OFFSET ?', [...$args, self::LIST, ($page - 1) * self::LIST]), $n];
    }

    /* ---------- changing it ---------- */

    /** @return array<string,string> what is wrong, by field */
    public function problems(array $p, Markup $markup): array
    {
        $long = fn (string $s, int $max) => mb_strlen($s) > $max ? "$max characters at most. This has " . mb_strlen($s) . '.' : '';
        $lines = substr_count($p['sign'] ?? '', "\n") + 1;
        return array_filter([
            'sign' => $long($p['sign'] ?? '', self::SIGN) ?: ($lines > self::SIGN_LINES ? self::SIGN_LINES . " lines at most. This has $lines." : ''),
            'motto' => $long($p['motto'], 120), 'place' => $long($p['place'], 60), 'about' => $long($p['about'], self::ABOUT),
            'site' => $p['site'] !== '' && (mb_strlen($p['site']) > 200 || $markup->address($p['site']) === '') ? 'Invalid link. It must start with https://' : '',
        ]);
    }

    public function photo(array $me, mixed $file): void
    {
        if (!$this->rights->can($me, 'photo.use')) throw new HttpError(403, 'You cannot use an avatar.');
        $this->swap($me['id'], $this->photos->take($file));
    }

    /** Puts the new picture up and throws the old one away. Two at once: the last one stays and nothing is left lying around. */
    public function swap(int $member, string $new): void
    {
        $old = $this->db->tx(function ($db) use ($member, $new) {
            $old = $db->lock('members', [$member])[$member]['photo'];
            $db->update('members', ['photo' => $new], ['id' => $member]);
            return $old;
        });
        if ($old !== '' && $old !== $new) $this->photos->drop($old);
    }

    /** For the team: takes a picture or the texts of a profile away. */
    public function clear(array $me, array $m, string $what): string
    {
        if (!$this->rights->can($me, 'member.tools')) throw new HttpError(403, 'You cannot do that.');
        if (!in_array($what, ['photo', 'texts'], true)) throw new HttpError(404, 'Unknown action.');
        if ($no = $this->ranks->noChange($me, $m)) throw new HttpError(403, $no);
        $what === 'photo' ? $this->swap($m['id'], '') : $this->db->update('members', ['motto' => '', 'place' => '', 'site' => '', 'about' => '', 'sign' => ''], ['id' => $m['id']]);
        $this->log->add($me['id'], "member.$what", "member $m[id]", ['name' => $m['name']] + ($what === 'texts' ? ['motto' => $m['motto'], 'about' => mb_substr((string) $m['about'], 0, 1000), 'site' => $m['site'], 'place' => $m['place'], 'sign' => $m['sign']] : []));
        return $what === 'photo' ? 'Avatar removed.' : 'Profile texts removed.';
    }
}
