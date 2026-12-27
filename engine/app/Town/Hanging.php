<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Kernel, Markup, Rights};

/**
 * Everything that changes the gallery. Each change is one transaction that first locks the album, then pictures, then
 * members, always in that order. How many pictures, which cover, how many likes and which words an album has is worked
 * out again in the same transaction. Files are deleted only after it went through.
 */
final class Hanging
{
    public const TITLE = 100;
    public const ABOUT = 2000;
    public const REMARK = 3000;
    public const BIN = 14 * 86400;        // what the maker removed is thrown away after this
    public const STEP = 20;

    private int $made = 0;

    public function __construct(private Db $db, private Gallery $gallery, private Rights $rights, private Prints $prints, private Uploads $uploads, private StaffLog $log, private Markup $markup, private Follows $follows, private Alerts $alerts, private Finds $finds, private Check $check) {}

    private function need(array $me, string $right, string $no): void { if (!$this->rights->can($me, $right)) throw new HttpError(403, $no); }

    /** Rights are read before the lock, so nothing old is looked at after it. */
    private function ready(array $me): void { $this->gallery->enter($me); $this->follows->blocked($me); }

    private function locked(array $me, int $album): array { return $this->gallery->allowed($me, $this->db->lock('albums', [$album])[$album] ?? throw new HttpError(404, 'This was just removed.')); }

    /** The picture and its album, both locked. $p was read before. */
    private function both(array $me, array $p): array
    {
        $a = $this->locked($me, $p['album']);
        $now = $this->db->lock('pictures', [$p['id']])[$p['id']] ?? null;
        if (!$now || ($now['hidden'] && !$this->rights->can($me, 'gallery.tools'))) throw new HttpError(404, 'This picture was just removed.');
        return ['in' => $a] + $now;
    }

    /* ---------- what is wrong with a form ---------- */

    private static function long(string $s, int $max): string { $n = mb_strlen($s); return $n > $max ? number_format($max) . ' characters at most. This has ' . number_format($n) . '.' : ''; }

    /** @return array<string,string> what is wrong with the title and the text of an album, by field */
    public function problems(string $title, string $about): array
    {
        return array_filter(['subject' => self::long($title, self::TITLE) ?: (preg_match('/[\p{L}\p{N}\p{So}\x{1F000}-\x{1FAFF}]/u', $title) ? '' : 'Enter a title.'), 'body' => self::long($about, self::ABOUT)]);
    }

    /** @return array<string,string> the same for one picture. It needs no title. */
    public function nameProblems(string $title, string $about): array { return array_filter(['subject' => self::long($title, self::TITLE), 'body' => self::long($about, self::ABOUT)]); }

    /** Who an album is for, out of the names in a form. @return array{list<int>,string} their numbers, and what is wrong */
    public function folk(array $me, string $names): array
    {
        $keys = array_values(array_unique(array_filter(array_map(Members::nameKey(...), explode(',', $names)), fn ($n) => $n !== '')));
        if (count($keys) > Gallery::FOLK) return [[], Gallery::FOLK . ' names at most. This has ' . count($keys) . '.'];
        $all = $keys ? array_column($this->db->all("SELECT id, name_key FROM {members} WHERE state <> 'waiting' AND name_key IN " . Db::in($keys), $keys), 'id', 'name_key') : [];
        foreach ($keys as $k) if (!isset($all[$k])) return [[], "No member named \"$k\". Separate names with commas."];
        $ids = array_values(array_diff($all, [$me['id']]));
        return $ids ? [$ids, ''] : [[], 'Enter a name, or choose "Only me".'];
    }

    public function remarkProblem(string $body): string { return self::long($body, self::REMARK) ?: ($this->markup->blank($body) ? 'Enter some text.' : ''); }

    /** @return array{string,string} the whole address of a picture on another site, and what is wrong with it */
    public function address(string $link): array
    {
        if (!$this->gallery->links()) return ['', 'Links are not allowed. Upload the picture.'];
        $a = mb_strlen($link) > 480 ? '' : $this->markup->address(preg_match('~^[a-z][a-z0-9+.-]*:~i', $link) ? $link : "https://$link");
        if ($a === '') return ['', 'Invalid link. It must start with https://'];
        if (!str_starts_with(strtolower($a), 'https:')) return ['', 'The link must start with https://'];
        // behind an address of our own could be a download that counts
        return $this->markup->ours($a) ? ['', 'This link points to this forum. Upload the picture instead.'] : [$a, ''];
    }

    /* ---------- pictures that hang nowhere yet ---------- */

    /** A picture for a form that is still open. */
    public function take(array $me, string $file): array
    {
        $this->ready($me);
        $this->need($me, 'gallery.hang', 'You cannot add pictures.');
        $this->uploads->space();
        $p = $this->prints->make($file);
        try {
            return $this->lay($me, ['file' => $p['name'], 'w' => $p['w'], 'h' => $p['h'], 'size' => $p['size'], 'moves' => $p['moves']]) + ['still' => $p['still']];
        } catch (\Throwable $e) {
            $this->prints->drop($p['name']);
            throw $e;
        }
    }

    /** The same for a picture on another site. We never fetch it, so its size is what the browser said, or 0. */
    public function link(array $me, string $link, int $w = 0, int $h = 0): array
    {
        $this->ready($me);
        $this->need($me, 'gallery.hang', 'You cannot add pictures.');
        [$a, $no] = $this->address($link);
        if ($no !== '') throw new HttpError(422, $no);
        if ($w < 1 || $h < 1 || $w > 20000 || $h > 20000) $w = $h = 0;
        return $this->lay($me, ['link' => $a, 'w' => $w, 'h' => $h]);
    }

    private function lay(array $me, array $row): array
    {
        $old = [];
        $new = $this->db->tx(function ($db) use ($me, $row, &$old) {
            $this->uploads->fits($me, $row['size'] ?? 0);
            // those of forms that were opened and left make way
            $old = array_slice($db->all('SELECT id, file FROM {pictures} WHERE member = ? AND album = 0 ORDER BY id DESC', [$me['id']]), $this->gallery->each() + 20);
            foreach ($old as $p) $db->delete('pictures', ['id' => $p['id'], 'album' => 0]);
            $row += ['album' => 0, 'member' => $me['id'], 'name' => $me['name'], 'file' => '', 'link' => '', 'size' => 0, 'title' => '', 'made' => now()];
            return ['id' => $db->insert('pictures', $row)] + $row;
        });
        $this->prints->dropAll(array_filter(array_column($old, 'file')));
        Kernel::later($this->tidy(...));
        return $new;
    }

    public function dropLoose(array $me, int $id): void
    {
        $p = $this->gallery->loose($me, [$id])[0] ?? throw new HttpError(404, 'This picture no longer exists.');
        if ($this->db->delete('pictures', ['id' => $id, 'album' => 0]) && $p['file'] !== '') $this->prints->drop($p['file']);
    }

    /** Pictures that were put into a form nobody sent, and what makers removed long ago. */
    public function tidy(): void { $this->clear('made < ?', now() - 86400); $this->bin(); }

    /** The same for one member who leaves. Albums nobody else could see go with them. */
    public function leave(int $member): void
    {
        $this->clear('member = ?', $member);
        foreach ($this->db->column("SELECT id FROM {albums} WHERE member = ? AND who = 'me'", [$member]) as $id) $this->burn($id, true);
    }

    private function clear(string $which, int $key): void
    {
        foreach ($this->db->all("SELECT id, file FROM {pictures} WHERE album = 0 AND $which LIMIT 400", [$key]) as $p) if ($this->db->delete('pictures', ['id' => $p['id'], 'album' => 0]) && $p['file'] !== '') $this->prints->drop($p['file']);
    }

    /* ---------- albums ---------- */

    /** The album this very form made already, or 0. Its pictures hang by then, so this has to be asked first. */
    public function twin(array $me, string $nonce, string $title): int { return ($once = Writing::once($me, $nonce, 'album', $title)) === null ? 0 : (int) $this->db->val('SELECT id FROM {albums} WHERE once = ?', [$once]); }

    /**
     * @param list<array{id:int,title:string}> $tray pictures from the form, in their order
     * @param list<int> $folk who can see it, when $who is "some"
     * @return int the number of the album. A form that was sent twice makes only one. When the team looks at it first ("wait"), it is only for its maker until then
     */
    public function make(array $me, string $title, string $about, array $tray, string $nonce = '', string $who = 'all', array $folk = []): int
    {
        $this->ready($me);
        $this->need($me, 'gallery.hang', 'You cannot create albums.');
        $once = Writing::once($me, $nonce, 'album', $title);
        $waits = $this->check->album($me, $who);
        $this->made = 0;
        try {
            $id = $this->db->tx(function ($db) use ($me, $title, $about, $tray, $once, $who, $folk, $waits) {
                $a = $db->insert('albums', ['who' => $waits ? 'me' : $who, 'title' => $title, 'about' => $about === '' ? null : $about, 'member' => $me['id'], 'name' => $me['name'], 'made' => now(), 'changed_at' => now(), 'once' => $once]);
                if ($waits) $this->wish($me, ['id' => $a, 'wait' => 0], $who, $title);
                $this->invite($a, $who, $folk);
                [$hung] = $this->hang($me, ['id' => $a, 'who' => $waits ? 'me' : $who, 'title' => $title], $tray);
                $this->count($a);
                if (!$db->lock('members', [$me['id']])) throw new HttpError(403, 'Your account no longer exists.');
                $this->tell($a, $hung);
                return $this->made = $a;
            });
            return $id;
        } catch (\PDOException $e) {
            $id = $once !== null && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {albums} WHERE once = ?', [$once]) : 0;
            return $id ?: throw $e;
        }
    }

    /** Who should see an album once the team has looked at it. '' takes that back. The album is locked. */
    private function wish(array $me, array $a, string $who, string $title = ''): void
    {
        if ($a['wait'] && $who !== '') $this->db->update('waits', ['wish' => $who], ['id' => $a['wait']]);
        elseif ($a['wait']) $this->db->delete('waits', ['id' => $a['wait']]);
        if ((bool) $a['wait'] !== ($who !== '')) $this->db->update('albums', ['wait' => $who === '' ? 0 : $this->check->wait($me, 'album', ['target' => $a['id'], 'wish' => $who, 'title' => $title])], ['id' => $a['id']]);
    }

    /** Hangs loose pictures behind the others, or lets them wait there until the team has looked at them. @return array{list<int>,int} those that hang now, and how many wait */
    private function hang(array $me, array $a, array $tray): array
    {
        $album = $a['id'];
        $waits = $tray && $this->check->album($me, $a['who']);
        $n = (int) $this->db->val('SELECT COUNT(*) FROM {pictures} WHERE album = ? AND (hidden = 0 OR wait > 0)', [$album]);
        $sort = (int) $this->db->val('SELECT MAX(sort) FROM {pictures} WHERE album = ?', [$album]);
        $out = [];
        foreach ($tray as $t) {
            if (!$this->db->run('UPDATE {pictures} SET album = ?, sort = ?, title = ?, name = ?, made = ? WHERE id = ? AND member = ? AND album = 0', [$album, ++$sort, mb_substr($t['title'], 0, self::TITLE), $me['name'], now(), $t['id'], $me['id']])->rowCount()) continue;
            if (++$n > $this->gallery->each()) throw new HttpError(422, 'An album holds ' . $this->gallery->each() . ' pictures.');
            $out[] = $t['id'];
        }
        if ($out && $waits) {
            $w = $this->check->wait($me, 'pictures', ['target' => $album, 'title' => $a['title']]);
            $this->db->run('UPDATE {pictures} SET hidden = 1, wait = ? WHERE id IN ' . Db::in($out), [$w, ...$out]);
            return [[], count($out)];
        }
        if ($out) $this->db->update('albums', ['changed_at' => now()], ['id' => $album]);
        return [$out, 0];
    }

    /** Writes down who an album is for. @return bool is there anybody new? */
    private function invite(int $album, string $who, array $folk): bool
    {
        $old = array_map('intval', $this->db->column('SELECT member FROM {album_people} WHERE album = ?', [$album]));
        if ($who !== 'some') $folk = [];
        foreach (array_diff($old, $folk) as $m) $this->db->delete('album_people', ['album' => $album, 'member' => $m]);
        foreach ($new = array_diff($folk, $old) as $m) $this->db->insert('album_people', ['album' => $album, 'member' => $m]);
        return (bool) $new;
    }

    /** People hear about an album when they can see it and the first picture hangs in it, and those who follow it later about new pictures. $wider: more people can see it now. */
    private function tell(int $album, array $hung, bool $wider = false): void
    {
        $a = $this->db->one('SELECT who, n, told FROM {albums} WHERE id = ?', [$album]);
        if ($a['who'] === 'me' || !$a['n'] || ($a['told'] && !$hung && !$wider)) return;
        if (!$a['told']) $this->db->update('albums', ['told' => 1], ['id' => $album]);
        if (!$a['told'] || $wider) Kernel::later(fn () => $this->alerts->opened($album));
        if ($a['told'] && $hung) Kernel::later(fn () => $this->alerts->hung($album, $hung[0]));
    }

    /** Can more people see the second than the first? */
    public static function wider(string $from, string $to): bool { return array_search($to, ['me', 'some', 'all'], true) > array_search($from, ['me', 'some', 'all'], true); }

    /** What an album knows about its pictures. The album is locked. */
    private function count(int $album): void
    {
        $up = $this->gallery->pictures($album);
        $a = $this->db->one('SELECT title, about, cover FROM {albums} WHERE id = ?', [$album]);
        $ids = array_column($up, 'id');
        $this->db->update('albums', ['n' => count($up), 'likes' => array_sum(array_column($up, 'likes')), 'cover' => in_array($a['cover'], $ids, true) ? $a['cover'] : ($ids[0] ?? 0)], ['id' => $album]);
        $words = $this->markup->terms((string) $a['about']);
        foreach ($up as $p) $words .= "\n$p[title]\n" . ((string) $p['about'] === '' ? '' : $this->markup->terms($p['about']));
        $this->finds->keepAlbum($album, $a['title'], $words);
    }

    /** The same for the town hall. */
    public function again(int $album): void { $this->count($album); }

    public function againPicture(int $picture): void
    {
        $this->countRemarks($picture);
        $this->db->run('UPDATE {pictures} SET likes = (SELECT COUNT(*) FROM {picture_likes} l WHERE l.picture = ?) WHERE id = ?', [$picture, $picture]);
    }

    /** @return array{int,int} how many hang now that did not before, and how many wait for the team */
    public function add(array $me, int $album, array $tray): array
    {
        $this->ready($me);
        return $this->db->tx(function ($db) use ($me, $album, $tray) {
            $a = $this->locked($me, $album);
            if (!$this->gallery->mine($me, $a)) throw new HttpError(403, 'Only the owner can add pictures.');
            [$hung, $wait] = $this->hang($me, $a, $tray);
            $this->count($album);
            $this->tell($album, $hung);
            return [count($hung), $wait];
        });
    }

    /** What the form knew when it was opened, so two people changing one album do not undo each other. */
    public function mark(array $a): string { return substr(hash('sha256', "$a[title]|$a[about]|$a[cover]|$a[who]|" . implode(',', $this->db->column('SELECT member FROM {album_people} WHERE album = ? ORDER BY member', [$a['id']])) . '|' . implode('|', array_map(fn ($p) => "$p[id] $p[title]", $this->gallery->pictures($a['id'])))), 0, 16); }

    /**
     * @param list<array{id:int,title:string,gone:bool}> $tray every picture of the album in its new order, and new ones
     * @param ?string $who only its maker says who can see it
     */
    public function edit(array $me, int $album, string $title, string $about, array $tray, int $cover, string $mark, ?string $who = null, array $folk = []): void
    {
        $this->ready($me);
        $this->db->tx(function ($db) use ($me, $album, $title, $about, $tray, $cover, $mark, $who, $folk) {
            $a = $this->locked($me, $album);
            if (!$this->gallery->mayChange($me, $a)) throw new HttpError(403, 'You cannot edit this album.');
            if ($mark !== $this->mark($a)) throw new HttpError(409, 'This album was edited by someone else. Copy your text and open it again.');
            if ($a['member'] !== $me['id'] || $who === null) $who = $a['who'];
            else {
                $waits = self::wider($a['who'], $who) && $this->check->album($me, $who);
                // until then those who see it already still do
                $new = !($waits && $a['who'] === 'some') && $this->invite($album, $who, $folk);
                $this->wish($me, $a, $waits ? $who : '', $title);
                $wider = !$waits && ($new || self::wider($a['who'], $who));
                if ($waits) $who = $a['who'];
            }
            $db->update('albums', ['title' => $title, 'about' => $about === '' ? null : $about, 'who' => $who] + (self::wider($a['who'], $who) ? ['changed_at' => now()] : []), ['id' => $album]);
            $up = $db->lock('pictures', array_column($this->gallery->pictures($album), 'id'));
            $new = [];
            foreach ($tray as $i => $t) {
                if (!$p = $up[$t['id']] ?? null) { $new[] = $t; continue; }
                $set = array_diff_assoc(['title' => mb_substr($t['title'], 0, self::TITLE), 'sort' => $i + 1], ['title' => $p['title'], 'sort' => $p['sort']]);
                if (isset($set['title'])) $set['changed_at'] = now();
                if ($t['gone']) $set += self::gone($me);
                if ($set) $db->update('pictures', $set, ['id' => $p['id']]);
            }
            [$hung] = $this->gallery->mine($me, $a) ? $this->hang($me, ['who' => $who, 'title' => $title] + $a, array_filter($new, fn ($t) => !$t['gone'])) : [[]];
            if ($hung) foreach ($tray as $i => $t) if (in_array($t['id'], $hung, true)) $db->update('pictures', ['sort' => $i + 1], ['id' => $t['id']]);
            if ($cover) $db->run('UPDATE {albums} SET cover = ? WHERE id = ? AND EXISTS (SELECT 1 FROM {pictures} p WHERE p.id = ? AND p.album = ? AND p.hidden = 0)', [$cover, $album, $cover, $album]);
            $this->count($album);
            $this->tell($album, $hung, $wider ?? false);
            if ($a['member'] !== $me['id']) $this->log->add($me['id'], 'album.edit', "album $album", ['title' => $a['title']] + ($a['title'] !== $title ? ['to' => $title] : []) + ((string) $a['about'] !== $about ? ['before' => mb_substr((string) $a['about'], 0, 4000)] : []));
        });
    }

    /**
     * Some pictures go to another album of the same maker, with everything that is under them.
     * @param int $to 0 makes a new one, for the same people as the old one
     * @return array{int,int} the album they hang in now, and how many
     */
    public function move(array $me, int $from, array $ids, int $to, string $title = ''): array
    {
        $this->ready($me);
        return $this->db->tx(function ($db) use ($me, $from, $ids, $to, $title) {
            if (!$to) {
                $this->need($me, 'gallery.hang', 'You cannot create albums.');
                $a = $db->one('SELECT member, who FROM {albums} WHERE id = ?', [$from]);
                if (($a['member'] ?? 0) !== $me['id']) throw new HttpError(403, 'Only the owner can move them to a new album.');
                $to = $db->insert('albums', ['title' => $title, 'member' => $me['id'], 'name' => $me['name'], 'made' => now(), 'changed_at' => now(), 'who' => $a['who']]);
                $this->invite($to, $a['who'], array_map('intval', $db->column('SELECT member FROM {album_people} WHERE album = ?', [$from])));
            }
            $both = $db->lock('albums', [$from, $to]);
            foreach ([$from, $to] as $id) $this->gallery->allowed($me, $both[$id] ?? throw new HttpError(404, 'This album was just removed.'));
            [$a, $b] = [$both[$from], $both[$to]];
            $mine = $this->gallery->mine($me, $a) && $this->gallery->mine($me, $b);
            if ($from === $to || $a['member'] !== $b['member'] || $a['hidden'] || $b['hidden']) throw new HttpError(422, 'Pictures can only move between albums of the same owner.');
            if (self::wider($a['who'], $b['who']) && $this->check->album($me, $b['who'])) throw new HttpError(422, 'That album is visible to more people and needs approval. Change who can see this album instead.');
            if (!$mine && (!$a['member'] || $a['who'] !== 'all' || $b['who'] !== 'all' || !$this->rights->can($me, 'gallery.tools'))) throw new HttpError(403, 'You cannot move these pictures.');
            $up = array_filter($db->lock('pictures', $ids), fn ($p) => $p['album'] === $from && !$p['hidden']);
            if (!$up) throw new HttpError(422, 'Those pictures were already moved.');
            if ($b['n'] + count($up) > $this->gallery->each()) throw new HttpError(422, "\"$b[title]\" only has room for " . many(max(0, $this->gallery->each() - $b['n']), 'more picture', 'more pictures') . '.');
            uasort($up, fn ($x, $y) => [$x['sort'], $x['id']] <=> [$y['sort'], $y['id']]);
            $sort = (int) $db->val('SELECT MAX(sort) FROM {pictures} WHERE album = ?', [$to]);
            foreach (array_keys($up) as $id) $db->update('pictures', ['album' => $to, 'sort' => ++$sort], ['id' => $id]);
            foreach (['alerts', 'reports'] as $t) $db->run("UPDATE {{$t}} SET album = ? WHERE album = ? AND picture IN " . Db::in($up), [$to, $from, ...array_keys($up)]);
            $db->update('albums', ['changed_at' => now()], ['id' => $to]);
            $this->count($from);
            $this->count($to);
            $this->tell($to, self::wider($a['who'], $b['who']) ? array_keys($up) : []);
            if (!$mine || $a['member'] !== $me['id']) $this->log->add($me['id'], 'picture.move', "album $to", ['n' => count($up), 'from' => $a['title'], 'title' => $b['title'], 'by' => $a['name'], 'of' => $a['member']]);
            return [$to, count($up)];
        });
    }

    /** @return array<string,mixed> the columns of something that is taken away */
    private static function gone(array $me, string $why = '', int $batch = 0): array { return ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_at' => now(), 'hidden_why' => mb_substr($why, 0, 200), 'batch' => $batch]; }

    private const BACK = ['hidden' => 0, 'hidden_by' => 0, 'hidden_at' => 0, 'hidden_why' => '', 'batch' => 0];

    /* ---------- one picture ---------- */

    public static function pictureMark(array $p): string { return substr(hash('sha256', "$p[title]|$p[about]"), 0, 16); }

    public function name(array $me, int $picture, string $title, string $about, string $mark): void
    {
        $this->ready($me);
        $p = $this->gallery->picture($me, $picture);
        $this->db->tx(function ($db) use ($me, $p, $title, $about, $mark) {
            $p = $this->both($me, $p);
            if (!$this->gallery->mayChange($me, $p['in'])) throw new HttpError(403, 'You cannot edit this picture.');
            if ($mark !== self::pictureMark($p)) throw new HttpError(409, 'This was edited by someone else. Copy your text and open it again.');
            $db->update('pictures', ['title' => $title, 'about' => $about === '' ? null : $about, 'changed_at' => now()], ['id' => $p['id']]);
            $this->count($p['album']);
            if ($p['member'] !== $me['id']) $this->log->add($me['id'], 'picture.edit', "picture $p[id]", ['title' => $p['title'] ?: $p['in']['title'], 'before' => mb_substr((string) $p['about'], 0, 4000)] + ($p['title'] !== $title ? ['to' => $title] : []));
        });
    }

    public function cover(array $me, int $picture): int
    {
        $this->ready($me);
        $p = $this->gallery->picture($me, $picture);
        $this->db->tx(function ($db) use ($me, $p) {
            $p = $this->both($me, $p);
            if (!$this->gallery->mayChange($me, $p['in'])) throw new HttpError(403, 'You cannot edit this album.');
            if ($p['hidden']) throw new HttpError(422, 'This picture is removed. Restore it first.');
            $db->update('albums', ['cover' => $p['id']], ['id' => $p['album']]);
        });
        return $p['album'];
    }

    /** @return int how many like it now */
    public function like(array $me, int $picture, bool $on): int
    {
        $this->ready($me);
        $p = $this->gallery->picture($me, $picture);
        if ($p['member'] === $me['id']) throw new HttpError(403, 'You cannot like your own picture.');
        if ($no = $this->gallery->noTalk($me, $p)) throw new HttpError(403, $no);
        Kernel::later(fn () => $this->alerts->likedPicture($picture));
        return $this->db->tx(function ($db) use ($me, $p, $on) {
            $p = $this->both($me, $p);
            if ($p['hidden']) throw new HttpError(404, 'This picture was just removed.');
            $db->delete('picture_likes', ['picture' => $p['id'], 'member' => $me['id']]);
            if ($on) $db->insert('picture_likes', ['picture' => $p['id'], 'member' => $me['id'], 'at' => now()]);
            $n = (int) $db->val('SELECT COUNT(*) FROM {picture_likes} WHERE picture = ?', [$p['id']]);
            $db->update('pictures', ['likes' => $n], ['id' => $p['id']]);
            $db->run('UPDATE {albums} SET likes = (SELECT COALESCE(SUM(p.likes), 0) FROM {pictures} p WHERE p.album = ? AND p.hidden = 0) WHERE id = ?', [$p['album'], $p['album']]);
            return $n;
        });
    }

    /* ---------- comments ---------- */

    private function countRemarks(int $picture): void { $this->db->run('UPDATE {pictures} SET remarks = (SELECT COUNT(*) FROM {remarks} r WHERE r.picture = ? AND r.hidden = 0) WHERE id = ?', [$picture, $picture]); }

    /** @return int the number of the comment. A form that was sent twice makes only one */
    public function remark(array $me, int $picture, string $body, string $nonce = ''): int
    {
        $this->ready($me);
        $p = $this->gallery->picture($me, $picture);
        $once = Writing::once($me, $nonce, "picture $picture", $body);
        $this->made = 0;
        try {
            $id = $this->db->tx(function ($db) use ($me, $p, $body, $once) {
                $p = $this->both($me, $p);
                if ($no = $this->gallery->noTalk($me, $p)) throw new HttpError(403, $no);
                $r = $db->insert('remarks', ['picture' => $p['id'], 'member' => $me['id'], 'name' => $me['name'], 'body' => $body, 'made' => now(), 'once' => $once]);
                $this->countRemarks($p['id']);
                if (!$db->lock('members', [$me['id']])) throw new HttpError(403, 'Your account no longer exists.');
                $this->follows->auto($me, $p['id'], 'picture');
                return $this->made = $r;
            });
            if ($id === $this->made) Kernel::later(fn () => $this->alerts->remarked($id));
            return $id;
        } catch (\PDOException $e) {
            $id = $once !== null && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {remarks} WHERE once = ?', [$once]) : 0;
            return $id ?: throw $e;
        }
    }

    public static function remarkMark(array $r): string { return substr(hash('sha256', $r['body']), 0, 16); }

    public function editRemark(array $me, int $remark, string $body, string $mark): void
    {
        $this->ready($me);
        $r = $this->gallery->remark($me, $remark);
        $before = $body;
        $this->db->tx(function ($db) use ($me, $r, $body, $mark, &$before) {
            $p = $this->both($me, $r['of']);
            $now = $db->one('SELECT * FROM {remarks} WHERE id = ?', [$r['id']]);
            if (!$now || !$this->gallery->mayEdit($me, $now)) throw new HttpError(403, 'You can no longer edit this comment.');
            if ($mark !== self::remarkMark($now)) throw new HttpError(409, 'This comment was edited by someone else. Copy your text and open it again.');
            $before = $now['body'];
            if ($body === $before) return;
            $db->update('remarks', ['body' => $body, 'changed_at' => now()], ['id' => $r['id']]);
            if ($now['member'] !== $me['id']) $this->log->add($me['id'], 'remark.edit', "picture $p[id]", ['by' => $now['name'], 'of' => $now['member'], 'title' => $p['title'] ?: $p['in']['title'], 'before' => mb_substr($now['body'], 0, 4000)]);
        });
        if ($before !== $body) Kernel::later(fn () => $this->alerts->renamed($before, 0, $remark));
    }

    /** Takes a comment away, or brings it back. @return int its picture */
    public function showRemark(array $me, int $remark, bool $on, string $why = ''): int
    {
        $this->ready($me);
        if ($on) $this->need($me, 'gallery.tools', 'You cannot restore this.');
        $r = $this->gallery->remark($me, $remark);
        $this->db->tx(function ($db) use ($me, $r, $on, $why) {
            $p = $this->both($me, $r['of']);
            $now = $db->one('SELECT * FROM {remarks} WHERE id = ?', [$r['id']]) ?? throw new HttpError(404, 'This comment no longer exists.');
            if (!$on && !$this->gallery->mayClear($me, $now, $p['in'])) throw new HttpError(403, 'You cannot remove this comment.');
            if ((bool) $now['hidden'] !== $on) return;
            $db->update('remarks', $on ? self::BACK : self::gone($me, $why), ['id' => $r['id']]);
            $this->countRemarks($p['id']);
            $team = $this->rights->can($me, 'gallery.tools');
            if (!$on && $now['member'] !== $me['id'] && $team) $this->settle($me, 'remark = ?', $r['id']);
            if ($now['member'] !== $me['id'] && $team) $this->log->add($me['id'], $on ? 'remark.restore' : 'remark.remove', "picture $p[id]", ['by' => $now['name'], 'of' => $now['member'], 'title' => $p['title'] ?: $p['in']['title']] + ($on ? [] : ['why' => $why]));
        });
        return $r['picture'];
    }

    /* ---------- reports ---------- */

    /** $of: a comment, a picture or an album, as the gallery gave it. @return array{int,int,int} the album is always known */
    private static function about(string $kind, array $x): array { return match ($kind) { 'remark' => [$x['of']['album'], $x['picture'], $x['id']], 'picture' => [$x['album'], $x['id'], 0], 'album' => [$x['id'], 0, 0] }; }

    private function find(array $me, string $kind, int $id): array { return match ($kind) { 'remark' => $this->gallery->remark($me, $id), 'picture' => $this->gallery->picture($me, $id), 'album' => $this->gallery->album($me, $id) }; }

    public function report(array $me, string $kind, int $id, string $why): void
    {
        $this->ready($me);
        [$a, $p, $r] = self::about($kind, $this->find($me, $kind, $id));
        $this->need($me, 'gallery.report', 'You cannot report here.');
        $this->db->tx(function ($db) use ($me, $a, $p, $r, $why) {
            $this->locked($me, $a);
            if ($old = $db->val('SELECT id FROM {reports} WHERE album = ? AND picture = ? AND remark = ? AND member = ? AND closed_at = 0', [$a, $p, $r, $me['id']])) $db->update('reports', ['why' => $why], ['id' => $old]);
            else $db->insert('reports', ['post' => 0, 'album' => $a, 'picture' => $p, 'remark' => $r, 'member' => $me['id'], 'why' => $why, 'made' => now()]);
        });
    }

    public function closeReports(array $me, string $kind, int $id): void
    {
        $this->ready($me);
        $this->need($me, 'gallery.tools', 'You cannot handle these reports.');
        [$a, $p, $r] = self::about($kind, $x = $this->find($me, $kind, $id));
        if (!$this->settle($me, 'album = ? AND picture = ? AND remark = ?', $a, $p, $r)) throw new HttpError(404, 'There is no open report.');
        $this->log->add($me['id'], 'report.close', $p ? "picture $p" : "album $a", ['title' => $this->db->val('SELECT title FROM {albums} WHERE id = ?', [$a])]);
    }

    private function settle(array $me, string $which, int ...$args): int { return $this->db->run("UPDATE {reports} SET closed_at = ?, closed_by = ? WHERE closed_at = 0 AND $which", [now(), $me['id'], ...$args])->rowCount(); }

    /* ---------- removing and bringing back ---------- */

    /** Removing only hides. What the maker removes is thrown away later, what the team removes stays until somebody empties the bin. */
    public function remove(array $me, int $album, string $why = ''): void
    {
        $this->ready($me);
        $this->db->tx(function ($db) use ($me, $album, $why) {
            $a = $this->locked($me, $album);
            if (!$this->gallery->mayChange($me, $a)) throw new HttpError(403, 'You cannot remove this album.');
            if ($a['hidden']) return;
            $this->show($me, $a, false, $why);
            $this->wish($me, $a, '');
            if ($a['member'] !== $me['id']) $this->log->add($me['id'], 'album.remove', "album $album", ['by' => $a['name'], 'of' => $a['member'], 'title' => $a['title'], 'why' => $why]);
        });
    }

    public function restore(array $me, int $album): void
    {
        $this->ready($me);
        $this->need($me, 'gallery.tools', 'You cannot restore this.');
        $this->db->tx(function ($db) use ($me, $album) {
            $a = $this->locked($me, $album);
            if (!$a['hidden']) return;
            $this->show($me, $a, true);
            $this->log->add($me['id'], 'album.restore', "album $album", ['by' => $a['name'], 'of' => $a['member'], 'title' => $a['title']]);
        });
    }

    /** The album is locked already. Reports about it are settled when the team hides it, and stay open when the maker does. */
    private function show(array $me, array $a, bool $on, string $why = '', int $batch = 0): void
    {
        $this->db->update('albums', $on ? self::BACK : self::gone($me, $why, $batch), ['id' => $a['id']]);
        if (!$on && $a['member'] !== $me['id']) $this->settle($me, 'album = ?', $a['id']);
    }

    /** One picture out of its album, or back. @return array the picture as it was before */
    public function showPicture(array $me, int $picture, bool $on, string $why = ''): array
    {
        $this->ready($me);
        if ($on) $this->need($me, 'gallery.tools', 'You cannot restore this.');
        $old = $this->gallery->picture($me, $picture);
        $this->db->tx(function ($db) use ($me, $old, $on, $why) {
            $p = $this->both($me, $old);
            if (!$this->gallery->mayChange($me, $p['in'])) throw new HttpError(403, 'You cannot remove this picture.');
            if ($p['wait']) throw new HttpError(422, 'This is waiting for approval.');
            if ((bool) $p['hidden'] !== $on) return;
            $db->update('pictures', $on ? self::BACK : self::gone($me, $why), ['id' => $p['id']]);
            $this->count($p['album']);
            if ($p['member'] === $me['id']) return;
            if (!$on) $this->settle($me, 'picture = ?', $p['id']);
            $this->log->add($me['id'], $on ? 'picture.restore' : 'picture.remove', "picture $p[id]", ['by' => $p['name'], 'of' => $p['member'], 'title' => $p['title'] ?: $p['in']['title']] + ($on ? [] : ['why' => $why]));
        });
        return $old;
    }

    /** Throws a removed album away, with its pictures. Nothing brings it back. $any: also one that was not removed */
    public function burn(int $album, bool $any = false): bool
    {
        $files = [];
        $gone = $this->db->tx(function ($db) use ($album, $any, &$files) {
            $a = $db->lock('albums', [$album])[$album] ?? null;
            if (!$a || (!$a['hidden'] && !$any)) return false;
            $files = $this->ash($album);
            $db->run("DELETE FROM {waits} WHERE refused_at = 0 AND kind IN ('album', 'pictures') AND target = ?", [$album]);
            foreach (['alerts', 'reports', 'album_finds', 'album_people'] as $t) $db->delete($t, ['album' => $album]);
            $db->delete('follows', ['kind' => 'album', 'target' => $album]);
            $db->delete('albums', ['id' => $album]);
            return true;
        });
        $this->prints->dropAll($files);
        return $gone;
    }

    /** The same for one removed picture out of an album that stays. */
    public function burnPicture(int $picture): bool
    {
        $album = (int) $this->db->val('SELECT album FROM {pictures} WHERE id = ?', [$picture]);
        $files = [];
        $gone = $album && $this->db->tx(function ($db) use ($album, $picture, &$files) {
            $db->lock('albums', [$album]);
            $p = $db->lock('pictures', [$picture])[$picture] ?? null;
            if (!$p || !$p['hidden'] || $p['wait']) return false;
            $files = $this->ash($album, 'id', $picture);
            foreach (['alerts', 'reports'] as $t) $db->delete($t, ['picture' => $picture]);
            return true;
        });
        $this->prints->dropAll($files);
        return $gone;
    }

    /* ---------- what the team looked at. The album is locked, see Waits ---------- */

    /** What somebody has seen who looked at it, so nothing gets through that came in after that. */
    public function look(array $a, array $w): string
    {
        $is = fn (string $which, int $key) => implode('|', array_map(fn ($p) => "$p[id] $p[title] $p[about]", $this->db->all("SELECT id, title, about FROM {pictures} WHERE $which = ? ORDER BY id", [$key])));
        return substr(hash('sha256', $w['kind'] === 'album' ? "$w[wish]|" . $this->mark($a) . '|' . $is('hidden = 0 AND album', $a['id']) : $is('wait', $w['id'])), 0, 16);
    }

    /** The people it was meant for see the album now, or its new pictures. */
    public function rise(array $a, array $w): void
    {
        if ($w['kind'] === 'album') {
            if ($w['wish'] !== 'some') $this->invite($a['id'], $w['wish'], []);
            $this->db->update('albums', ['who' => $w['wish'], 'wait' => 0, 'changed_at' => now()], ['id' => $a['id']]);
            $this->tell($a['id'], [], true);
            return;
        }
        $ids = array_map('intval', $this->db->column('SELECT id FROM {pictures} WHERE wait = ? ORDER BY sort, id', [$w['id']]));
        if ($a['n'] + count($ids) > $this->gallery->each()) throw new HttpError(422, 'The album is full. It holds ' . $this->gallery->each() . ' pictures.');
        $this->db->run('UPDATE {pictures} SET hidden = 0, wait = 0, made = ? WHERE wait = ?', [now(), $w['id']]);
        $this->db->update('albums', ['changed_at' => now()], ['id' => $a['id']]);
        $this->count($a['id']);
        $this->tell($a['id'], $ids);
    }

    /** Pictures that waited are thrown away. @return list<string> files, for sweepUp() once the change went through */
    public function sink(int $album, int $wait): array { return $this->ash($album, 'wait', $wait); }

    public function sweepUp(array $files): void { $this->prints->dropAll($files); }

    /** The rows of pictures and everything that stands under them. @return list<string> the files that are not needed any more */
    private function ash(int $album, string $only = '', int $key = 0): array
    {
        $rows = $this->db->all('SELECT id, file FROM {pictures} WHERE album = ?' . ($only ? " AND $only = ?" : ''), $only ? [$album, $key] : [$album]);
        foreach (array_chunk(array_column($rows, 'id'), 200) as $ids) {
            foreach (['picture_likes', 'remarks'] as $t) $this->db->run("DELETE FROM {{$t}} WHERE picture IN " . Db::in($ids), $ids);
            $this->db->run("DELETE FROM {follows} WHERE kind = 'picture' AND target IN " . Db::in($ids), $ids);
            $this->db->run('DELETE FROM {pictures} WHERE id IN ' . Db::in($ids), $ids);
        }
        return array_values(array_filter(array_column($rows, 'file')));
    }

    /** What makers removed themselves some time ago. Not while somebody complains about the album or anything in it. */
    public function bin(): void
    {
        $old = fn (string $t, string $album, string $more = '') => array_map('intval', $this->db->column("SELECT x.id FROM {{$t}} x WHERE x.hidden = 1 AND x.hidden_by = x.member AND x.member > 0 AND x.hidden_at < ? $more AND NOT EXISTS (SELECT 1 FROM {reports} r WHERE r.album = x.$album AND r.closed_at = 0) ORDER BY x.id LIMIT 10", [now() - self::BIN]));
        foreach ($old('albums', 'id') as $id) $this->burn($id);
        // made in the very moment its maker left
        foreach ($this->db->column("SELECT id FROM {albums} WHERE member = 0 AND who = 'me' LIMIT 10") as $id) $this->burn($id, true);
        foreach ($old('pictures', 'album', 'AND x.album > 0') as $id) $this->burnPicture($id);
    }

    /* ---------- everything of one person, for the town hall ---------- */

    public function sweepLeft(int $member): int
    {
        return (int) $this->db->val('SELECT COUNT(*) FROM {albums} WHERE member = ? AND hidden = 0', [$member]) + (int) $this->db->val('SELECT COUNT(*) FROM {remarks} WHERE member = ? AND hidden = 0', [$member]);
    }

    public function sweep(array $me, int $member, int $batch, string $why): void
    {
        foreach ($this->db->column('SELECT id FROM {albums} WHERE member = ? AND hidden = 0 ORDER BY id LIMIT ' . self::STEP, [$member]) as $id) $this->db->tx(function ($db) use ($me, $id, $batch, $why) {
            $a = $db->lock('albums', [$id])[$id] ?? null;
            if ($a && !$a['hidden']) $this->show($me, $a, false, $why, $batch);
        });
        $this->some('member = ? AND hidden = 0', $member, self::gone($me, $why, $batch), $me);
    }

    public function unsweepLeft(int $batch): int { return (int) $this->db->val('SELECT COUNT(*) FROM {albums} WHERE batch = ?', [$batch]) + (int) $this->db->val('SELECT COUNT(*) FROM {remarks} WHERE batch = ?', [$batch]); }

    public function unsweep(array $me, int $batch): void
    {
        if ($batch < 1) return;
        foreach ($this->db->column('SELECT id FROM {albums} WHERE batch = ? ORDER BY id LIMIT ' . self::STEP, [$batch]) as $id) $this->db->tx(function ($db) use ($me, $id, $batch) {
            $a = $db->lock('albums', [$id])[$id] ?? null;
            if ($a && $a['batch'] === $batch) $this->show($me, $a, true);
        });
        $this->some('batch = ?', $batch, self::BACK);
    }

    /** Some comments of one person, each together with the picture it counts for. */
    private function some(string $which, int $key, array $set, ?array $settle = null): void
    {
        foreach ($this->db->all("SELECT id, picture FROM {remarks} WHERE $which ORDER BY picture LIMIT " . self::STEP, [$key]) as $r) $this->db->tx(function ($db) use ($r, $set, $settle) {
            $db->lock('pictures', [$r['picture']]);
            $db->update('remarks', $set, ['id' => $r['id']]);
            $this->countRemarks($r['picture']);
            if ($settle) $this->settle($settle, 'remark = ?', $r['id']);
        });
    }
}
