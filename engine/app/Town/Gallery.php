<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Rights, Settings};

/** The gallery, for reading. album(), picture() and remark() are the only ways to one: they decide whether this person may see it. */
final class Gallery
{
    public const WALL = 14;               // albums on one page, two walls of seven
    public const HANG = 60;               // pictures on one page
    public const REMARKS = 30;
    public const SORTS = ['new' => ['Newest', 'a.changed_at DESC, a.id DESC'], 'best' => ['Most liked', 'a.likes DESC, a.id DESC'], 'name' => ['Name', 'a.title, a.id']];
    /** Who an album is for. */
    public const WHO = ['all' => ['image', 'Everyone'], 'some' => ['folk', 'Chosen members'], 'me' => ['lock', 'Only me']];
    public const FOLK = 50;               // how many people an album can be for
    private const ROW = 'SELECT a.*, c.file, c.link, c.w, c.h FROM {albums} a LEFT JOIN {pictures} c ON c.id = a.cover AND c.hidden = 0';

    public function __construct(private Db $db, private Rights $rights, private Members $members, private Follows $follows, private Settings $settings, private Check $check) {}

    /* ---------- limits ---------- */

    /** How many pictures fit into one album. */
    public function each(): int { return max(1, min(300, (int) $this->settings->get('gallery_each', '200'))); }

    /** The biggest picture that can be sent, in bytes. It is made smaller anyway. */
    public function most(): int { return max(1, min(100, (int) $this->settings->get('gallery_most', '15'))) << 20; }

    /** May pictures from other sites hang here? */
    public function links(): bool { return $this->settings->get('gallery_links', '1') === '1'; }

    /* ---------- the door ---------- */

    public function sees(?array $me): bool { return $this->rights->can($me, 'gallery.see'); }

    /** Everything about the gallery starts here. */
    public function enter(?array $me): void { if (!$this->sees($me)) throw new HttpError(403, $me ? 'You cannot see the gallery.' : 'Sign in to see the gallery.'); }

    /** For a query: albums that are for this person. Whoever keeps order gets no others in a list, only at their address. */
    public static function seen(?array $me, string $a = 'a'): string
    {
        $id = (int) ($me['id'] ?? 0);
        return $id < 1 ? "$a.who = 'all'" : "($a.who = 'all' OR $a.member = $id OR ($a.who = 'some' AND EXISTS (SELECT 1 FROM {album_people} v WHERE v.album = $a.id AND v.member = $id)))";
    }

    /** The same question about one album. */
    public function for(?array $me, array $a): bool
    {
        if ($a['who'] === 'all') return true;
        if (!$me) return false;
        return $a['member'] === $me['id'] || ($a['who'] === 'some' && $this->db->val('SELECT 1 FROM {album_people} WHERE album = ? AND member = ?', [$a['id'], $me['id']]));
    }

    /** @return list<array> the people an album is for, by name. Only its maker and the team are told. */
    public function folk(int $album): array { return $this->db->all('SELECT m.* FROM {album_people} v JOIN {members} m ON m.id = v.member WHERE v.album = ? ORDER BY m.name_key', [$album]); }

    public function album(?array $me, int $id): array
    {
        $this->enter($me);
        $gone = new HttpError(404, 'Album not found.');
        return $this->allowed($me, $this->db->one(self::ROW . ' WHERE a.id = ?', [$id]) ?? throw $gone, $gone);
    }

    /** The same check for a row that was read already. An album without pictures is only there for its maker. */
    public function allowed(?array $me, array $a, ?HttpError $gone = null): array
    {
        $tools = $this->rights->can($me, 'gallery.tools');
        if (!$tools && ($a['hidden'] || (!$a['n'] && $a['member'] !== ($me['id'] ?? -1)) || !$this->for($me, $a))) throw $gone ?? new HttpError(404, 'This was just removed.');
        return $a;
    }

    /** A picture with its album in "in", or a stop. One that hangs nowhere yet has no page. */
    public function picture(?array $me, int $id): array
    {
        $this->enter($me);
        $gone = new HttpError(404, 'Picture not found.');
        $p = $this->db->one('SELECT * FROM {pictures} WHERE id = ? AND album > 0', [$id]) ?? throw $gone;
        if ($p['hidden'] && !$this->rights->can($me, 'gallery.tools')) throw $gone;
        try { $p['in'] = $this->album($me, $p['album']); } catch (HttpError $e) { throw $e->status === 404 ? $gone : $e; }
        return $p;
    }

    /** A comment with its picture in "of", or a stop. */
    public function remark(?array $me, int $id): array
    {
        $gone = new HttpError(404, 'Comment not found.');
        $this->enter($me);
        $r = $this->db->one('SELECT * FROM {remarks} WHERE id = ?', [$id]) ?? throw $gone;
        if ($r['hidden'] && !$this->rights->can($me, 'gallery.tools')) throw $gone;
        try { $r['of'] = $this->picture($me, $r['picture']); } catch (HttpError $e) { throw $e->status === 404 ? $gone : $e; }
        return $r;
    }

    /* ---------- what somebody may do ---------- */

    public function mine(?array $me, array $a): bool { return $me && $a['member'] === $me['id'] && !$a['hidden'] && $this->rights->can($me, 'gallery.hang'); }

    public function mayChange(?array $me, array $a): bool { return $this->mine($me, $a) || $this->rights->can($me, 'gallery.tools'); }

    /** @return string why this person can neither like nor comment here, or ''. $p comes from picture() */
    public function noTalk(?array $me, array $p): string
    {
        if ($p['hidden'] || $p['in']['hidden']) return 'This was removed.';
        if (!$me) return 'Sign in to comment.';
        if ($me['state'] === 'waiting') return 'Confirm your email to comment.';
        if (!$this->rights->can($me, 'gallery.talk')) return 'You cannot comment here.';
        return $this->follows->blocks($p['in']['member'], $me['id']) ? "{$p['in']['name']} does not accept comments from you." : '';
    }

    /** The words of a comment belong to whoever wrote them. */
    public function mayEdit(?array $me, array $r): bool { return $me && (($r['member'] === $me['id'] && !$r['hidden'] && $this->rights->can($me, 'gallery.talk')) || $this->rights->can($me, 'gallery.tools')); }

    /** It can also be taken away by the one whose picture it stands under. */
    public function mayClear(?array $me, array $r, array $album): bool { return $this->mayEdit($me, $r) || $this->mine($me, $album); }

    /* ---------- lists ---------- */

    /* All of them start with who asks. null: what everybody can see. */

    /** @return list<array> albums with something in them */
    public function albums(?array $me, string $sort, int $n, int $skip = 0): array { return $this->dress($this->db->all(self::ROW . ' WHERE a.hidden = 0 AND a.n > 0 AND ' . self::seen($me) . ' ORDER BY ' . self::SORTS[$sort][1] . ' LIMIT ? OFFSET ?', [$n, $skip])); }

    /** @return list<array> albums of one member. Empty ones too when the member asks. */
    public function by(?array $me, int $member, int $n, int $skip = 0, int $not = 0, bool $all = false): array
    {
        return $this->dress($this->db->all(self::ROW . ' WHERE a.member = ? AND a.hidden = 0 AND a.id <> ? AND ' . self::seen($me) . ($all ? '' : ' AND a.n > 0') . ' ORDER BY a.changed_at DESC, a.id DESC LIMIT ? OFFSET ?', [$member, $not, $n, $skip]));
    }

    public function countBy(?array $me, int $member): int { return (int) $this->db->val('SELECT COUNT(*) FROM {albums} a WHERE a.member = ? AND a.hidden = 0 AND a.n > 0 AND ' . self::seen($me), [$member]); }

    /** @return array{albums:int,pictures:int} everything that hangs in this town */
    public function total(?array $me): array { return array_map('intval', $this->db->one('SELECT COUNT(*) AS albums, COALESCE(SUM(a.n), 0) AS pictures FROM {albums} a WHERE a.hidden = 0 AND a.n > 0 AND ' . self::seen($me))); }

    /** @return list<array> single pictures from every album, the newest first, each with the title of its album */
    public function latest(?array $me, int $n, int $skip = 0): array
    {
        return $this->dress($this->db->all('SELECT p.*, a.title AS album_title, a.who FROM {pictures} p JOIN {albums} a ON a.id = p.album WHERE p.hidden = 0 AND p.album > 0 AND a.hidden = 0 AND ' . self::seen($me) . ' ORDER BY p.made DESC, p.id DESC LIMIT ? OFFSET ?', [$n, $skip]));
    }

    /** Out of the albums for everybody: the picture people liked most in the last days, or else the one they like most of all, or else the newest. */
    public function loved(int $days): ?array
    {
        $up = 'JOIN {albums} a ON a.id = p.album WHERE p.hidden = 0 AND p.album > 0 AND a.hidden = 0 AND ' . self::seen(null);
        $id = $this->db->val("SELECT p.id FROM (SELECT picture, COUNT(*) AS n FROM {picture_likes} WHERE at > ? GROUP BY picture) x JOIN {pictures} p ON p.id = x.picture $up ORDER BY x.n DESC, p.id DESC LIMIT 1", [now() - 86400 * $days])
            ?? $this->db->val("SELECT p.id FROM {pictures} p $up ORDER BY p.likes DESC, p.made DESC, p.id DESC LIMIT 1");
        return $id ? $this->db->one('SELECT p.*, a.title AS album_title FROM {pictures} p JOIN {albums} a ON a.id = p.album WHERE p.id = ?', [$id]) : null;
    }

    /** @param list<array> $list rows with "member" and "name". Adds who that is. */
    public function dress(array $list): array
    {
        $who = $this->members->byIds(array_column($list, 'member'));
        foreach ($list as &$x) $x['by'] = $who[$x['member']] ?? Topics::nobody($x['name']);
        return $list;
    }

    /** @return list<array> rows by their numbers, in that order. Whoever asks has checked that they may be seen. */
    public function byIds(array $ids): array
    {
        $rows = $ids ? array_column($this->dress($this->db->all(self::ROW . ' WHERE a.id IN ' . Db::in($ids), array_values($ids))), null, 'id') : [];
        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $ids)));
    }

    /** @return list<array> albums that pictures of this one can go to: others by the same maker. The team only moves between albums for everybody. */
    public function targets(?array $me, array $a): array
    {
        $mine = $this->mine($me, $a);
        if (!$a['member'] || (!$mine && ($a['who'] !== 'all' || $a['hidden'] || !$this->rights->can($me, 'gallery.tools')))) return [];
        $all = $this->db->all('SELECT id, title, who, n FROM {albums} WHERE member = ? AND hidden = 0 AND id <> ?' . ($mine ? '' : " AND who = 'all' AND n > 0") . ' ORDER BY title, id LIMIT 500', [$a['member'], $a['id']]);
        // more people would see them there, so the team has to look at them first
        return array_values(array_filter($all, fn ($b) => !Hanging::wider($a['who'], $b['who']) || !$this->check->album($me, $b['who'])));
    }

    /* ---------- one album, one picture ---------- */

    /** @return list<array> the pictures of an album as they hang. Removed ones only when they are asked for, and those that wait for the team never. */
    public function pictures(int $album, int $n = 1000, int $skip = 0, bool $all = false): array { return $this->db->all('SELECT * FROM {pictures} WHERE album = ?' . ($all ? ' AND wait = 0' : ' AND hidden = 0') . ' ORDER BY hidden, sort, id LIMIT ? OFFSET ?', [$album, $n, $skip]); }

    public function countRemoved(int $album): int { return (int) $this->db->val('SELECT COUNT(*) FROM {pictures} WHERE album = ? AND hidden = 1 AND wait = 0', [$album]); }

    /** Pictures that wait until the team has looked at them. */
    public function countWaiting(int $album): int { return (int) $this->db->val('SELECT COUNT(*) FROM {pictures} WHERE album = ? AND wait > 0', [$album]); }

    /** Who will see an album once the team has looked at it. */
    public function wish(array $a): string { return $a['wait'] ? (string) ($this->db->val('SELECT wish FROM {waits} WHERE id = ?', [$a['wait']]) ?: $a['who']) : $a['who']; }

    /** @return array{at:int,of:int,before:int,after:int} where a picture hangs, and its neighbours. 0 when there is none */
    public function around(array $p): array
    {
        $ids = array_map('intval', $this->db->column('SELECT id FROM {pictures} WHERE album = ? AND hidden = 0 ORDER BY sort, id', [$p['album']]));
        $at = array_search($p['id'], $ids, true);
        return $at === false ? ['at' => 0, 'of' => count($ids), 'before' => 0, 'after' => 0] : ['at' => $at + 1, 'of' => count($ids), 'before' => $ids[$at - 1] ?? 0, 'after' => $ids[$at + 1] ?? 0];
    }

    public function likes(?array $me, int $picture): bool { return $me && $this->db->val('SELECT 1 FROM {picture_likes} WHERE picture = ? AND member = ?', [$picture, $me['id']]); }

    /** @return list<array> those who like a picture and can be shown, the newest first */
    public function crowd(?array $me, int $picture, int $n): array
    {
        if (!$this->rights->can($me, 'members.see')) return [];
        $not = array_values($this->follows->blocked($me));
        return $this->db->all("SELECT m.* FROM {picture_likes} l JOIN {members} m ON m.id = l.member WHERE l.picture = ? AND m.state = 'active'" . ($not ? ' AND m.id NOT IN ' . Db::in($not) : '') . ' ORDER BY l.at DESC, l.member DESC LIMIT ?', [$picture, ...$not, $n]);
    }

    /** @return list<array> comments, the oldest first. Removed ones only for those who keep order. */
    public function remarks(?array $me, int $picture, int $n, int $skip = 0): array
    {
        $not = array_values($this->follows->blocked($me));
        return $this->dress($this->db->all('SELECT * FROM {remarks} WHERE picture = ?' . ($this->rights->can($me, 'gallery.tools') ? '' : ' AND hidden = 0') . ($not ? ' AND member NOT IN ' . Db::in($not) : '') . ' ORDER BY id LIMIT ? OFFSET ?', [$picture, ...$not, $n, $skip]));
    }

    /** On which page a comment stands for this person. */
    public function pageOf(?array $me, array $r): int
    {
        $not = array_values($this->follows->blocked($me));
        return 1 + intdiv((int) $this->db->val('SELECT COUNT(*) FROM {remarks} WHERE picture = ? AND id < ?' . ($this->rights->can($me, 'gallery.tools') ? '' : ' AND hidden = 0') . ($not ? ' AND member NOT IN ' . Db::in($not) : ''), [$r['picture'], $r['id'], ...$not]), self::REMARKS);
    }

    /** @return list<array> pictures this member has put into a form that was not sent yet, in the order that is asked for */
    public function loose(?array $me, array $ids): array
    {
        if (!$me || !$ids) return [];
        $rows = array_column($this->db->all('SELECT * FROM {pictures} WHERE album = 0 AND member = ? AND id IN ' . Db::in($ids), [$me['id'], ...array_values($ids)]), null, 'id');
        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $ids)));
    }

    /* ---------- reports ---------- */

    /** @return list<array> what somebody wants the team to look at, one entry for each album, picture or comment */
    public function reports(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT r.*, m.name AS reporter, a.title, a.about, a.name AS maker, a.hidden AS album_hidden, p.title AS picture_title, p.about AS picture_about, p.file, p.link, p.w, p.h, p.hidden AS picture_hidden, k.body AS said_there, k.name AS writer, k.hidden AS remark_hidden FROM {reports} r JOIN {albums} a ON a.id = r.album LEFT JOIN {pictures} p ON p.id = r.picture LEFT JOIN {remarks} k ON k.id = r.remark LEFT JOIN {members} m ON m.id = r.member WHERE r.closed_at = 0 AND r.album > 0 ORDER BY r.id LIMIT 200') as $r) {
            $out[$k = "$r[album]|$r[picture]|$r[remark]"] ??= $r + ['said' => []];
            $out[$k]['said'][] = [$r['reporter'] ?? 'Former member', $r['why'], $r['made']];
        }
        return array_values($out);
    }

    public function openReports(?array $me): int { return $this->rights->can($me, 'gallery.tools') ? count($this->db->all('SELECT DISTINCT r.album, r.picture, r.remark FROM {reports} r JOIN {albums} a ON a.id = r.album WHERE r.closed_at = 0 AND r.album > 0')) : 0; }
}
