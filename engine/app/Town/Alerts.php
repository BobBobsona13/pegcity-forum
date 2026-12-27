<?php
namespace Town\Town;

use Town\Core\{Db, Markup, Rights};

/**
 * What happened while somebody was away. There is one row for each thing, such as one topic: more news about it
 * raises its number instead of adding rows. Rows hold numbers only, and what they point at is checked
 * when they are read, so a topic that was moved or removed since then does not show up.
 */
final class Alerts
{
    public const KEEP = 86400 * 90;
    public const LIST = 30;

    public function __construct(private Db $db, private Boards $boards, private Rights $rights, private Markup $markup) {}

    /* ---------- something happened. All of this runs after the page is out ---------- */

    public function posted(int $post): void
    {
        $p = $this->db->one('SELECT p.*, t.board, t.first_post FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.id = ? AND p.hidden = 0 AND t.hidden = 0', [$post]);
        if (!$p) return;
        $quoted = array_slice(array_diff($this->markup->quoted($p['body']), [$post]), 0, 8);
        $told = $quoted ? array_map('intval', $this->db->column('SELECT DISTINCT member FROM {posts} WHERE hidden = 0 AND member > 0 AND member <> ? AND id IN ' . Db::in($quoted), [$p['member'], ...array_values($quoted)])) : [];
        if ($told) $this->ring('quote', "quote|$post", $p, 'SELECT id AS who FROM {members} WHERE id IN ' . Db::in($told), $told);
        // whoever was quoted knows already, and whoever is called by name does not also hear of a new reply
        $named = array_values(array_diff($this->markup->named($p['body']), $told, [$p['member']]));
        if ($named) $this->ring('name', "name|$post", $p, 'SELECT id AS who FROM {members} WHERE id IN ' . Db::in($named), $named);
        $told = [...$told, ...$named];
        $not = $told ? ' AND f.member NOT IN ' . Db::in($told) : '';
        if ($p['first_post'] === $post) $this->ring('topic', "topic|$p[topic]", $p, "SELECT DISTINCT f.member AS who FROM {follows} f WHERE f.live = 1 AND ((f.kind = 'board' AND f.target = ?) OR (f.kind = 'member' AND f.target = ?))$not", [$p['board'], $p['member'], ...$told]);
        else $this->ring('reply', "reply|$p[topic]", $p, "SELECT f.member AS who FROM {follows} f WHERE f.live = 1 AND f.kind = 'topic' AND f.target = ?$not", [$p['topic'], ...$told]);
    }

    /** A post or a comment was changed: for people who are called by name now and were not before. Each of them hears it once, however often it changes. */
    public function renamed(string $before, int $post, int $remark = 0): void
    {
        $p = $remark ? $this->db->one('SELECT r.id AS remark, r.member, r.body, r.picture, p.album FROM {remarks} r JOIN {pictures} p ON p.id = r.picture WHERE r.id = ? AND r.hidden = 0', [$remark])
            : $this->db->one('SELECT id, member, body, topic FROM {posts} WHERE id = ? AND hidden = 0', [$post]);
        $new = $p ? array_values(array_diff($this->markup->named($p['body']), $this->markup->named($before, 100), [$p['member']])) : [];
        if (!$new) return;
        $slot = $remark ? "tag|$remark" : "name|$post";
        $this->db->run('INSERT ' . ($this->db->lite ? 'OR IGNORE ' : 'IGNORE ') . 'INTO {alerts} (member, slot, kind, who, n, topic, post, album, picture, remark, since, made) SELECT m.id, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ? FROM {members} m WHERE m.id IN ' . Db::in($new)
            . " AND m.state = 'active' AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE b.member = m.id AND b.other = ?) AND NOT EXISTS (SELECT 1 FROM {alerts} a WHERE a.member = m.id AND a.slot = ?)",
            [$slot, $remark ? 'tag' : 'name', $p['member'], $p['topic'] ?? 0, $p['id'] ?? 0, $p['album'] ?? 0, $p['picture'] ?? 0, $remark, now(), now(), ...$new, $p['member'], $remark ? '' : "quote|$post"]);
    }

    /** The team put a topic in the news, for whoever started it. */
    public function chosen(int $topic, int $by): void
    {
        $t = $this->db->one('SELECT id AS topic, first_post AS id, member AS starter FROM {topics} WHERE id = ? AND hidden = 0', [$topic]);
        if ($t && $t['starter'] > 0) $this->ring('news', "news|$topic", ['member' => $by, 'made' => now()] + $t, 'SELECT id AS who FROM {members} WHERE id = ?', [$t['starter']]);
    }

    /* Things use "post" for the number of the version or the review. */

    /** Somebody shared something. */
    public function shared(int $thing): void
    {
        $t = $this->db->one('SELECT member, version AS id, id AS thing, made FROM {things} WHERE id = ? AND hidden = 0', [$thing]);
        if ($t) $this->ring('thing', "thing|$thing", $t, "SELECT f.member AS who FROM {follows} f WHERE f.live = 1 AND f.kind = 'member' AND f.target = ?", [$t['member']]);
    }

    /** There is a new version, for those who follow the thing. */
    public function issued(int $issue): void
    {
        $t = $this->db->one('SELECT t.member, i.id, i.thing, i.made FROM {issues} i JOIN {things} t ON t.id = i.thing WHERE i.id = ? AND i.wait = 0 AND t.hidden = 0', [$issue]);
        if ($t) $this->ring('version', "version|$t[thing]", $t, "SELECT f.member AS who FROM {follows} f WHERE f.live = 1 AND f.kind = 'thing' AND f.target = ?", [$t['thing']]);
    }

    /** Somebody rated something, for its maker. */
    public function rated(int $rating): void
    {
        $r = $this->db->one('SELECT r.member, r.id, r.thing, r.made, t.member AS maker FROM {ratings} r JOIN {things} t ON t.id = r.thing WHERE r.id = ? AND r.hidden = 0 AND t.hidden = 0', [$rating]);
        if ($r && $r['maker']) $this->ring('review', "review|$r[thing]", $r, 'SELECT id AS who FROM {members} WHERE id = ?', [$r['maker']]);
    }

    /** The maker answered, for whoever wrote the review. */
    public function answered(int $rating): void
    {
        $r = $this->db->one('SELECT t.member, r.id, r.thing, r.answer_at AS made, r.member AS wrote FROM {ratings} r JOIN {things} t ON t.id = r.thing WHERE r.id = ? AND r.hidden = 0 AND t.hidden = 0', [$rating]);
        if ($r && $r['wrote'] > 0) $this->ring('answer', "answer|$rating", $r, 'SELECT id AS who FROM {members} WHERE id = ?', [$r['wrote']]);
    }

    /* The gallery has numbers of its own: album is always there, picture and remark where they are meant. */

    /** Somebody can see an album for the first time, and something hangs in it. For those who follow its maker, or for the people it was made for. Each hears it once. */
    public function opened(int $album): void
    {
        $a = $this->db->one('SELECT member, id AS album, who, changed_at AS made FROM {albums} WHERE id = ? AND hidden = 0 AND n > 0', [$album]);
        $new = 'NOT EXISTS (SELECT 1 FROM {alerts} o WHERE o.member = f.member AND o.slot IN (?, ?))';
        $slots = ["album|$album", "shown|$album"];
        if ($a && $a['who'] === 'all') $this->ring('album', $slots[0], $a, "SELECT f.member AS who FROM {follows} f WHERE f.live = 1 AND f.kind = 'member' AND f.target = ? AND $new", [$a['member'], ...$slots]);
        if ($a && $a['who'] === 'some') $this->ring('shown', $slots[1], $a, "SELECT f.member AS who FROM {album_people} f WHERE f.album = ? AND $new", [$album, ...$slots]);
    }

    /** New pictures hang in an album, for those who follow it. */
    public function hung(int $album, int $picture): void
    {
        $a = $this->db->one('SELECT a.member, a.id AS album, p.id AS picture, p.made FROM {albums} a JOIN {pictures} p ON p.album = a.id WHERE a.id = ? AND p.id = ? AND a.hidden = 0 AND p.hidden = 0', [$album, $picture]);
        if ($a) $this->ring('hung', "hung|$album", $a, "SELECT f.member AS who FROM {follows} f JOIN {albums} g ON g.id = f.target WHERE f.live = 1 AND f.kind = 'album' AND f.target = ? AND (g.who = 'all' OR (g.who = 'some' AND EXISTS (SELECT 1 FROM {album_people} v WHERE v.album = g.id AND v.member = f.member)))", [$album]);
    }

    /** Somebody wrote a comment, for the maker of the picture and for those who follow it. */
    public function remarked(int $remark): void
    {
        $r = $this->db->one('SELECT r.member, r.body, r.id AS remark, r.picture, r.made, p.album, p.member AS maker FROM {remarks} r JOIN {pictures} p ON p.id = r.picture WHERE r.id = ? AND r.hidden = 0 AND p.hidden = 0', [$remark]);
        if (!$r) return;
        $named = array_values(array_diff($this->markup->named($r['body']), [$r['member']]));
        if ($named) $this->ring('tag', "tag|$remark", $r, 'SELECT id AS who FROM {members} WHERE id IN ' . Db::in($named), $named);
        $this->ring('remark', "remark|$r[picture]", $r, "SELECT y.who FROM (SELECT id AS who FROM {members} WHERE id = ? UNION SELECT f.member FROM {follows} f WHERE f.live = 1 AND f.kind = 'picture' AND f.target = ?) y" . ($named ? ' WHERE y.who NOT IN ' . Db::in($named) : ''), [$r['maker'], $r['picture'], ...$named]);
    }

    /** The team let something through or refused it, for whoever made it. It does not say who decided. @param array<string,int> $to what it is now: topic and post, thing, album. Nothing when it was refused */
    public function decided(array $w, array $to): void
    {
        $this->db->put('alerts', ['member' => $w['member'], 'slot' => "wait|$w[id]"], $to + ['kind' => $to ? 'passed' : 'refused', 'who' => $w['member'], 'n' => 1, 'since' => now(), 'made' => now(), 'seen_at' => 0, 'wait' => $to ? 0 : $w['id']]);
    }

    /** Tells everybody the query finds, except the one who did it and those who blocked them. */
    private function ring(string $kind, string $slot, array $p, string $whom, array $args): void
    {
        $new = fn ($k) => $this->db->lite ? "excluded.$k" : "VALUES($k)";
        $old = fn ($k) => "{alerts}.$k";
        // the row leads to the first news that was not seen yet
        $first = implode(', ', array_map(fn ($k) => "$k = CASE WHEN {$old('seen_at')} > 0 THEN {$new($k)} ELSE {$old($k)} END", ['post', 'picture', 'remark', 'since']));
        $this->db->tx(fn ($db) => $db->run("INSERT INTO {alerts} (member, slot, kind, who, n, topic, post, thing, album, picture, remark, since, made, seen_at) SELECT x.who, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 0 FROM ($whom) x JOIN {members} m ON m.id = x.who"
            . " WHERE x.who <> ? AND m.state = 'active' AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE b.member = x.who AND b.other = ?) " . ($db->lite ? 'ON CONFLICT (member, slot) DO UPDATE SET' : 'ON DUPLICATE KEY UPDATE')
            // seen_at comes last: MySQL works from left to right and would otherwise look at the new value
            . " who = {$new('who')}, n = CASE WHEN {$old('seen_at')} > 0 THEN 1 ELSE {$old('n')} + 1 END, $first, made = {$new('made')}, seen_at = 0",
            [$slot, $kind, $p['member'], $p['topic'] ?? 0, $p['id'] ?? 0, $p['thing'] ?? 0, $p['album'] ?? 0, $p['picture'] ?? 0, $p['remark'] ?? 0, $p['made'], now(), ...$args, $p['member'], $p['member']]));
    }

    /** Somebody liked a post, or took that back. Counted anew, so pressing the heart many times rings once. */
    public function liked(int $post): void { $this->hearts('posts', $post, 'like', 'likes', 'post', fn ($p) => ['topic' => $p['topic'], 'post' => $post]); }

    /** The same for a picture. */
    public function likedPicture(int $picture): void { $this->hearts('pictures', $picture, 'plike', 'picture_likes', 'picture', fn ($p) => ['album' => $p['album'], 'picture' => $picture]); }

    private function hearts(string $table, int $id, string $kind, string $likes, string $of, callable $to): void
    {
        $this->db->tx(function ($db) use ($table, $id, $kind, $likes, $of, $to) {
            $p = $db->lock($table, [$id])[$id] ?? null;
            if (!$p || !$p['member']) return;
            $key = ['member' => $p['member'], 'slot' => "$kind|$id"];
            $a = $db->one('SELECT * FROM {alerts} WHERE member = ? AND slot = ?', array_values($key));
            $by = $db->all("SELECT l.member, l.at FROM {{$likes}} l WHERE l.$of = ? AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE b.member = ? AND b.other = l.member) ORDER BY l.at DESC, l.member DESC", [$id, $p['member']]);
            $open = $a && !$a['seen_at'];
            if ($a && !$open && (!$by || $by[0]['at'] <= $a['seen_at'] || ($a['n'] === 1 && $a['who'] === $by[0]['member']))) return;
            $since = $open ? $a['since'] : ($by[0]['at'] ?? 0);
            $by = array_values(array_filter($by, fn ($l) => $l['at'] >= $since));
            if (!$by) { if ($a) $db->delete('alerts', $key); return; }
            $db->put('alerts', $key, ['kind' => $kind, 'who' => $by[0]['member'], 'n' => count($by), 'since' => $since, 'made' => $by[0]['at'], 'seen_at' => 0] + $to($p));
        });
    }

    /** Only the first time, however often somebody follows and stops again. */
    public function followed(int $who, int $member): void
    {
        $this->db->run('INSERT ' . ($this->db->lite ? 'OR IGNORE ' : 'IGNORE ') . "INTO {alerts} (member, slot, kind, who, n, since, made) SELECT ?, ?, 'follow', ?, 1, ?, ? FROM {members} m WHERE m.id = ? AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE b.member = ? AND b.other = ?)", [$member, "follow|$who", $who, now(), now(), $member, $member, $who]);
    }

    /* ---------- topics that are taken apart or put together. Part of that change, so nothing gets lost ---------- */

    /** Some posts went from one topic to a new one. */
    public function divide(int $from, int $to, array $posts): void
    {
        // whoever has not looked at the new replies yet may find some of them in both
        $this->db->run('INSERT INTO {alerts} (member, slot, kind, who, n, topic, post, since, made) SELECT a.member, ?, a.kind, a.who, a.n, ?, a.post, a.since, a.made FROM {alerts} a WHERE a.topic = ? AND a.slot = ? AND a.seen_at = 0', ["reply|$to", $to, $from, "reply|$from"]);
        foreach (array_chunk($posts, 200) as $ids) $this->db->run("UPDATE {alerts} SET topic = ? WHERE topic = ? AND kind NOT IN ('reply', 'topic', 'news') AND post IN " . Db::in($ids), [$to, $from, ...$ids]);
        $this->recast($from);
        $this->recast($to);
    }

    /** All posts of one topic went to the other. */
    public function unite(int $from, int $to): void
    {
        $new = fn ($k) => $this->db->lite ? "excluded.$k" : "VALUES($k)";
        $old = fn ($k) => "{alerts}.$k";
        $both = fn ($k, $if) => "$k = CASE WHEN {$old('seen_at')} > 0 THEN {$new($k)} ELSE $if END";
        $this->db->run('INSERT INTO {alerts} (member, slot, kind, who, n, topic, post, since, made, seen_at) SELECT a.member, ?, a.kind, a.who, a.n, ?, a.post, a.since, a.made, 0 FROM {alerts} a WHERE a.topic = ? AND a.slot = ? AND a.seen_at = 0 '
            . ($this->db->lite ? 'ON CONFLICT (member, slot) DO UPDATE SET ' : 'ON DUPLICATE KEY UPDATE ')
            // seen_at comes last here too
            . implode(', ', [$both('who', "CASE WHEN {$old('made')} > {$new('made')} THEN {$old('who')} ELSE {$new('who')} END"), $both('n', "{$old('n')} + {$new('n')}"), $both('post', "CASE WHEN {$old('post')} < {$new('post')} THEN {$old('post')} ELSE {$new('post')} END"),
                $both('since', "CASE WHEN {$old('since')} > {$new('since')} THEN {$old('since')} ELSE {$new('since')} END"), "made = CASE WHEN {$old('made')} > {$new('made')} THEN {$old('made')} ELSE {$new('made')} END", 'seen_at = 0']),
            ["reply|$to", $to, $from, "reply|$from"]);
        $this->db->run("DELETE FROM {alerts} WHERE topic = ? AND kind IN ('reply', 'topic', 'news')", [$from]);
        $this->db->run('UPDATE {alerts} SET topic = ? WHERE topic = ?', [$to, $from]);
        $this->recast($to);
    }

    /** The new replies nobody has looked at yet, held against the posts that are really there. */
    private function recast(int $topic): void
    {
        $there = 'FROM {posts} p WHERE p.topic = ? AND p.hidden = 0 AND p.id >= {alerts}.post AND p.member <> {alerts}.member AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE b.member = {alerts}.member AND b.other = p.member)';
        $which = 'WHERE topic = ? AND slot = ? AND seen_at = 0';
        $this->db->run("DELETE FROM {alerts} $which AND NOT EXISTS (SELECT 1 $there)", [$topic, "reply|$topic", $topic]);
        // post comes last: MySQL works from left to right
        $this->db->run("UPDATE {alerts} SET n = CASE WHEN n > (SELECT COUNT(*) $there) THEN (SELECT COUNT(*) $there) ELSE n END, who = COALESCE((SELECT p.member $there AND p.member > 0 ORDER BY p.id DESC LIMIT 1), who), post = (SELECT MIN(p.id) $there) $which", [$topic, $topic, $topic, $topic, $topic, "reply|$topic"]);
    }

    /* ---------- reading ---------- */

    /** What this member may still see of it. */
    private function mine(array $me): array
    {
        $ids = array_keys($this->boards->readableBy($me));
        $or = ["(a.kind = 'refused' AND z.refused_at > 0)"];
        if ($this->rights->can($me, 'members.see')) $or[] = "(a.kind = 'follow' AND w.state = 'active')";
        // of a topic with replies there has to be at least one left
        if ($ids) $or[] = '(t.hidden = 0 AND t.board IN ' . Db::in($ids) . " AND ((a.kind = 'reply' AND t.last_post >= a.post) OR (a.kind <> 'reply' AND p.hidden = 0)))";
        if ($open = $this->rights->shelves($me)) $or[] = '(a.thing > 0 AND y.hidden = 0 AND y.shelf IN (' . implode(',', $open) . ") AND (a.kind IN ('thing', 'version', 'passed') OR v.hidden = 0))";
        // of the comments under a picture there has to be at least one left
        if ($this->rights->can($me, 'gallery.see')) $or[] = '(a.album > 0 AND g.hidden = 0 AND g.n > 0 AND ' . Gallery::seen($me, 'g') . " AND (a.kind IN ('album', 'shown', 'hung', 'passed') OR (h.hidden = 0 AND (a.kind = 'plike' OR EXISTS (SELECT 1 FROM {remarks} k WHERE k.picture = a.picture AND (k.id = a.remark OR (k.id > a.remark AND a.kind = 'remark')) AND k.hidden = 0)))))";
        return ["FROM {alerts} a JOIN {members} w ON w.id = a.who LEFT JOIN {topics} t ON t.id = a.topic LEFT JOIN {posts} p ON p.id = a.post AND a.topic > 0 LEFT JOIN {albums} g ON g.id = a.album LEFT JOIN {pictures} h ON h.id = a.picture LEFT JOIN {things} y ON y.id = a.thing LEFT JOIN {ratings} v ON v.id = a.post AND a.kind IN ('review', 'answer') LEFT JOIN {waits} z ON z.id = a.wait WHERE a.member = ? AND a.made > ? AND (" . implode(' OR ', $or) . ')', [$me['id'], now() - self::KEEP, ...$ids]];
    }

    public function count(array $me): int
    {
        [$from, $args] = $this->mine($me);
        return (int) $this->db->val("SELECT COUNT(*) $from AND a.seen_at = 0", $args);
    }

    /** What came in this time and was not seen, for a mail. @param list<string> $kinds only these, or all @return array{list<array>,int} the newest few, and how many there are */
    public function news(array $me, int $after, int $until, array $kinds, int $n): array
    {
        $and = ' AND a.seen_at = 0 AND a.since > ? AND a.since <= ?' . ($kinds ? ' AND a.kind IN ' . Db::in($kinds) : '');
        $with = [$after, $until, ...$kinds];
        [$from, $args] = $this->mine($me);
        $all = (int) $this->db->val("SELECT COUNT(*) $from$and", [...$args, ...$with]);
        return [$all ? $this->page($me, $n, 0, $and, $with) : [], $all];
    }

    /** @return list<array> the newest first, each with "by" (who did it) and the title of the topic. $and: a part of the query that is ours */
    public function page(array $me, int $n, int $skip = 0, string $and = '', array $with = []): array
    {
        [$from, $args] = $this->mine($me);
        $from .= $and;
        $args = [...$args, ...$with];
        $list = $this->db->all("SELECT a.*, COALESCE(t.title, y.title, CASE WHEN a.kind IN ('plike', 'remark', 'tag') AND h.title <> '' THEN h.title END, g.title, z.title) AS title, h.title AS picture_title, t.board, COALESCE(p.body, CASE a.kind WHEN 'answer' THEN v.answer WHEN 'review' THEN v.body WHEN 'remark' THEN (SELECT k.body FROM {remarks} k WHERE k.picture = a.picture AND k.id >= a.remark AND k.hidden = 0 ORDER BY k.id LIMIT 1) WHEN 'tag' THEN (SELECT k.body FROM {remarks} k WHERE k.id = a.remark) END) AS body, v.stars $from ORDER BY a.made DESC, a.id DESC LIMIT ? OFFSET ?", [...$args, $n, $skip]);
        $who = app()->members->byIds(array_column($list, 'who'));
        foreach ($list as &$a) $a['by'] = $who[$a['who']];
        return $list;
    }

    public const MARKS = ['reply' => 'reply', 'topic' => 'plus', 'quote' => 'quote', 'name' => 'at', 'like' => 'heart', 'follow' => 'folk', 'news' => 'lamp', 'thing' => 'file', 'version' => 'down', 'review' => 'star', 'answer' => 'reply', 'album' => 'image', 'shown' => 'image', 'hung' => 'image', 'plike' => 'heart', 'remark' => 'reply', 'tag' => 'at', 'passed' => 'check', 'refused' => 'warn'];

    /** One alert as a sentence, for the list and for mails. HTML with nothing but <b> in it. */
    public static function says(array $a): string
    {
        $who = '<b>' . e($a['by']['name']) . '</b>';
        $n = $a['n'];
        $t = '<b>' . e($a['title']) . '</b>';
        $others = $n > 1 ? "$who and " . e(many($n - 1, 'other', 'others')) : $who;
        $pic = ($a['picture_title'] ?? '') !== '';
        return match ($a['kind']) {
            'reply' => $n > 1 ? e(many($n, 'new reply', 'new replies')) . " in $t, the last one by $who" : "$who replied in $t",
            'topic' => "$who started $t", 'quote' => "$who quoted you in $t", 'name' => "$who mentioned you in $t", 'like' => "$others liked your post in $t", 'follow' => "$who started following you", 'news' => "$who added your topic $t to the news",
            'thing' => "$who shared $t", 'version' => "New version of $t", 'review' => $n > 1 ? "$others rated $t" : "$who gave $t " . e(many((int) $a['stars'], 'star', 'stars')), 'answer' => "$who replied to your review of $t",
            'album' => "$who created the album $t", 'shown' => "$who shared the album $t with you", 'hung' => "$who added pictures to $t", 'plike' => "$others liked your picture " . ($pic ? $t : "in $t"),
            'remark' => $n > 1 ? e(many($n, 'new comment', 'new comments')) . ' on ' . ($pic ? $t : "a picture in $t") . ", latest by $who" : "$who commented on " . ($pic ? $t : "a picture in $t"),
            'passed' => "Approved: $t", 'refused' => "Rejected: $t",
            'tag' => "$who mentioned you in a comment on " . ($pic ? $t : "a picture in $t"), default => '',
        };
    }

    /** Where an alert leads. */
    public static function leads(array $a): string
    {
        return match ($a['kind']) { 'reply' => "/topic/$a[topic]/unread", 'follow' => member_path($a['by']), 'thing' => "/resource/$a[thing]", 'version' => "/resource/$a[thing]#versions", 'review', 'answer' => "/review/$a[post]", 'album', 'shown' => "/album/$a[album]", 'hung', 'plike' => "/picture/$a[picture]", 'remark' => "/picture/$a[picture]#comments", 'tag' => "/comment/$a[remark]", 'refused' => "/waiting#w$a[wait]", 'passed' => $a['thing'] ? "/resource/$a[thing]" : ($a['album'] ? "/album/$a[album]" : "/post/$a[post]"), default => "/post/$a[post]" };
    }

    public function seen(array $me): void
    {
        $this->db->run('UPDATE {alerts} SET seen_at = ? WHERE member = ? AND seen_at = 0', [now(), $me['id']]);
        if (random_int(1, 50) === 1) $this->db->run('DELETE FROM {alerts} WHERE made < ?', [now() - self::KEEP]);
    }

    /** Whoever looks at a thing knows what is new about it. */
    public function readThing(array $me, int $thing): void { $this->db->run('UPDATE {alerts} SET seen_at = ? WHERE member = ? AND thing = ? AND seen_at = 0', [now(), $me['id'], $thing]); }

    /** The same for an album, and for one picture in it. */
    public function readAlbum(array $me, int $album): void { $this->db->run("UPDATE {alerts} SET seen_at = ? WHERE member = ? AND album = ? AND kind IN ('album', 'shown', 'hung', 'passed') AND seen_at = 0", [now(), $me['id'], $album]); }

    public function readPicture(array $me, int $album, int $picture): void { $this->db->run("UPDATE {alerts} SET seen_at = ? WHERE member = ? AND album = ? AND picture = ? AND kind IN ('plike', 'remark', 'tag') AND seen_at = 0", [now(), $me['id'], $album, $picture]); }

    /** The same for what the team refused. */
    public function readWaits(array $me): void { $this->db->run("UPDATE {alerts} SET seen_at = ? WHERE member = ? AND kind = 'refused' AND seen_at = 0", [now(), $me['id']]); }

    /** Whoever reads a page of a topic knows what is on it. */
    public function read(array $me, int $topic, array $posts): void
    {
        $this->db->run("UPDATE {alerts} SET seen_at = ? WHERE member = ? AND topic = ? AND seen_at = 0 AND (kind = 'reply' OR post IN " . Db::in($posts) . ')', [now(), $me['id'], $topic, ...$posts]);
    }
}
