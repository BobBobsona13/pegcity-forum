<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Kernel, Markup, Rights};

/**
 * Everything that changes shared things. Each change is one transaction that first locks the thing, then shelves,
 * then ratings, then members, always in that order. What the numbers say is counted again in the same transaction.
 * Files are deleted only after it went through.
 */
final class Sharing
{
    public const TITLE = 100;
    public const LINE = 140;
    public const NUMBER = 20;
    public const REVIEW = 3000;
    public const BIN = 14 * 86400;        // what the maker removed is thrown away after this
    public const STEP = 20;

    private int $made = 0;

    public function __construct(private Db $db, private Things $things, private Rights $rights, private Uploads $uploads, private Files $files, private Shots $shots, private StaffLog $log, private Markup $markup, private Follows $follows, private Alerts $alerts, private Finds $finds, private Check $check) {}

    private function need(array $me, string $right, string $no): void { if (!$this->rights->can($me, $right)) throw new HttpError(403, $no); }

    /** Rights are read before the lock, so nothing old is looked at after it. */
    private function ready(array $me): void { $this->things->enter($me); $this->follows->blocked($me); }

    private function locked(array $me, int $thing): array { return $this->things->allowed($me, $this->db->lock('things', [$thing])[$thing] ?? throw new HttpError(404, 'This was just removed.')); }

    /* ---------- what is wrong with a form ---------- */

    public static function line(string $s): string { return trim(preg_replace('/\s+/u', ' ', $s)); }

    private static function long(string $s, int $max): string { $n = mb_strlen($s); return $n > $max ? "$max characters at most. This has $n." : ''; }

    /** @return array<string,string> what is wrong with title, line, text, shelf and terms, by field */
    public function problems(array $me, array $f, ?array $t = null): array
    {
        $n = mb_strlen($f['body']);
        return array_filter([
            'subject' => self::long($f['title'], self::TITLE) ?: (preg_match_all('/[\p{L}\p{N}]/u', $f['title']) < 2 ? 'Enter a title.' : ''),
            'line' => self::long($f['line'], self::LINE) ?: ($f['line'] === '' ? 'Enter a summary.' : ''),
            'shelf' => isset($this->things->targets($me, $t)[$f['shelf']]) ? '' : 'Choose a category.',
            'terms' => isset(Things::TERMS[$f['terms']]) ? '' : 'Choose a license.',
            'body' => $n > Markup::MAX ? number_format(Markup::MAX) . ' characters at most. This has ' . number_format($n) . '.' : ($this->markup->blank($f['body']) ? 'Enter a description.' : ''),
        ]);
    }

    public static function numberProblem(string $n): string { return self::long($n, self::NUMBER) ?: (preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._+-]*$/u', $n) ? '' : 'Use a version like 1.0 or 0.4.b2.'); }

    /** The address, made whole, or ''. */
    public function address(string $link): string { return mb_strlen($link) > 480 ? '' : $this->markup->address($link); }

    /* ---------- sharing ---------- */

    /**
     * @param array{shelf:int,title:string,line:string,body:string,terms:string,number:string,upload:string,link:string,shots:list<string>} $f
     * @return int the number of the thing. A form that was sent twice makes only one. Its "wait" says whether the team looks at it first
     */
    public function share(array $me, array $f, string $nonce = ''): int
    {
        $this->ready($me);
        if (!$this->things->mayPut($me, $f['shelf'])) throw new HttpError(403, $this->things->targets($me) ? 'You cannot add resources to this category.' : 'You cannot add resources.');
        $once = Writing::once($me, $nonce, 'thing', $f['title']);
        $waits = $this->check->thing($me, $f['shelf']);
        $this->made = 0;
        try {
            $id = $this->db->tx(function ($db) use ($me, $f, $once, $waits) {
                // first of all: whoever takes a shelf away holds it before looking at the things on it
                if (!$db->lock('shelves', [$f['shelf']])) throw new HttpError(422, 'That category no longer exists. Choose another one.');
                $t = $db->insert('things', ['shelf' => $f['shelf'], 'title' => $f['title'], 'line' => $f['line'], 'body' => $f['body'], 'terms' => $f['terms'], 'member' => $me['id'], 'name' => $me['name'], 'made' => now(), 'changed_at' => now(), 'once' => $once, 'hidden' => (int) $waits]);
                $db->update('things', ['version' => $this->put($me, $t, $f)] + ($waits ? ['wait' => $this->check->wait($me, 'thing', ['target' => $t, 'title' => $f['title']])] : []), ['id' => $t]);
                foreach (array_slice(array_unique($f['shots']), 0, Shots::EACH) as $i => $name) $db->run('UPDATE {shots} SET thing = ?, sort = ? WHERE name = ? AND member = ? AND thing = 0', [$t, $i, $name, $me['id']]);
                $this->cover($t);
                $this->countShelf($f['shelf']);
                if (!$db->lock('members', [$me['id']])) throw new HttpError(403, 'Your account no longer exists.');
                $this->finds->keepThing($t, $f['title'], "$f[line]\n$f[body]");
                return $this->made = $t;
            });
            if ($id === $this->made) { if (!$waits) Kernel::later(fn () => $this->alerts->shared($id)); Kernel::later($this->bin(...)); }
            return $id;
        } catch (\PDOException $e) {
            $id = $once !== null && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {things} WHERE once = ?', [$once]) : 0;
            return $id ?: throw $e;
        }
    }

    /** The thing this very form made already, or 0. Its file is used up by then, so this has to be asked first. */
    public function twin(array $me, string $nonce, string $title): int { return ($once = Writing::once($me, $nonce, 'thing', $title)) === null ? 0 : (int) $this->db->val('SELECT id FROM {things} WHERE once = ?', [$once]); }

    /** Did this form for a version arrive a moment ago already? */
    public function came(array $me, int $thing, array $f): bool
    {
        $i = $this->db->one('SELECT * FROM {issues} WHERE thing = ? AND number = ? AND made > ? ORDER BY id DESC LIMIT 1', [$thing, $f['number'], now() - 600]);
        return $i && (string) $i['notes'] === $f['notes'] && ($f['kind'] === 'link' ? $i['link'] === $f['link'] : $i['file'] !== '' && $f['upload'] !== '' && !$this->uploads->finished($me, $f['upload']));
    }

    /** A version: the file that came up, or the link. */
    private function put(array $me, int $thing, array $f): int
    {
        $row = ['thing' => $thing, 'number' => $f['number'], 'notes' => ($f['notes'] ?? '') ?: null, 'made' => now()];
        if ($f['upload'] === '') return $this->db->insert('issues', $row + ['link' => $f['link']]);
        $u = $this->uploads->take($me, $f['upload']);
        return $this->db->insert('issues', $row + ['file' => $u['file'], 'file_name' => $u['name'], 'size' => $u['size'], 'type' => Files::ending($u['name']), 'hash' => $u['hash'], 'inside' => $u['inside']]);
    }

    /** @param array{number:string,notes:string,upload:string,link:string} $f @return bool does the team look at it first? Until then the thing keeps its old version */
    public function issue(array $me, int $thing, array $f): bool
    {
        $this->ready($me);
        $waits = false;
        $id = $this->db->tx(function ($db) use ($me, $thing, $f, &$waits) {
            $t = $this->locked($me, $thing);
            if (!$this->things->mine($me, $t)) throw new HttpError(403, 'Only the owner can add a version.');
            if ($old = $db->one('SELECT wait FROM {issues} WHERE thing = ? AND number = ?', [$thing, $f['number']])) throw new HttpError(422, $old['wait'] ? "Version $f[number] is already waiting for approval." : "Version $f[number] already exists.", 'twin');
            $i = $this->put($me, $thing, $f);
            if ($waits = $this->check->thing($me, $t['shelf'])) $db->update('issues', ['wait' => $this->check->wait($me, 'version', ['target' => $i, 'title' => "$t[title] $f[number]", 'body' => ($f['notes'] ?? '') ?: null])], ['id' => $i]);
            else $db->update('things', ['version' => $i, 'changed_at' => now()], ['id' => $thing]);
            return $i;
        });
        if (!$waits) Kernel::later(fn () => $this->alerts->issued($id));
        return $waits;
    }

    /** The team let a new thing through, or a version ($issue). The thing is locked, see Waits. */
    public function rise(array $t, int $issue = 0): void
    {
        $db = $this->db;
        if ($issue) {
            $db->update('issues', ['wait' => 0, 'made' => now()], ['id' => $issue]);
            $db->update('things', ['version' => (int) $db->val('SELECT MAX(id) FROM {issues} WHERE thing = ? AND wait = 0', [$t['id']]), 'changed_at' => now()], ['id' => $t['id']]);
            Kernel::later(fn () => $this->alerts->issued($issue));
            return;
        }
        $db->lock('shelves', [$t['shelf']]);
        $db->update('things', ['hidden' => 0, 'wait' => 0, 'made' => now(), 'changed_at' => now()], ['id' => $t['id']]);
        $db->update('issues', ['made' => now()], ['thing' => $t['id']]);
        $this->countShelf($t['shelf']);
        Kernel::later(fn () => $this->alerts->shared($t['id']));
    }

    /** What the form knew when it was opened, so two people changing one thing do not undo each other. */
    public static function mark(array $t): string { return substr(hash('sha256', "$t[shelf]|$t[title]|$t[line]|$t[terms]|$t[body]"), 0, 16); }

    public function edit(array $me, int $thing, array $f, string $mark): void
    {
        $this->ready($me);
        $this->db->tx(function ($db) use ($me, $thing, $f, $mark) {
            $t = $this->locked($me, $thing);
            if (!$this->things->mayChange($me, $t)) throw new HttpError(403, 'You cannot edit this.');
            if ($mark !== self::mark($t)) throw new HttpError(409, 'This was edited by someone else. Copy your text and open it again.');
            if (!$this->things->mayPut($me, $f['shelf'], $t)) throw new HttpError(403, 'You cannot add resources to that category.');
            $new = array_intersect_key($f, array_flip(['shelf', 'title', 'line', 'body', 'terms']));
            $db->update('things', $new, ['id' => $thing]);
            if ($f['shelf'] !== $t['shelf']) {
                if (!isset($db->lock('shelves', [$t['shelf'], $f['shelf']])[$f['shelf']])) throw new HttpError(422, 'That category no longer exists. Choose another one.');
                foreach ([$t['shelf'], $f['shelf']] as $s) $this->countShelf($s);
            }
            $this->finds->keepThing($thing, $f['title'], "$f[line]\n$f[body]");
            if ($t['member'] !== $me['id']) $this->log->add($me['id'], 'thing.edit', "thing $thing", ['title' => $t['title']] + ($t['body'] !== $f['body'] ? ['before' => mb_substr($t['body'], 0, 4000)] : []) + ($t['title'] !== $f['title'] ? ['to' => $f['title']] : []));
        });
    }

    /** Takes one version away for good. Not the last one, and not while somebody complains. */
    public function dropIssue(array $me, int $thing, int $issue): void
    {
        $this->ready($me);
        $file = $this->db->tx(function ($db) use ($me, $thing, $issue) {
            $t = $this->locked($me, $thing);
            if (!$this->things->mine($me, $t)) throw new HttpError(403, 'Only the owner can delete a version.');
            $all = array_column($this->things->issues($thing), null, 'id');
            $i = $all[$issue] ?? throw new HttpError(404, 'This version no longer exists.');
            if (count($all) < 2) throw new HttpError(422, 'This is the only version.');
            if ($db->val('SELECT id FROM {reports} WHERE thing = ? AND closed_at = 0 LIMIT 1', [$thing])) throw new HttpError(403, 'This resource was reported. Its versions cannot be deleted yet.');
            $db->delete('issues', ['id' => $issue]);
            unset($all[$issue]);
            $db->update('things', ['version' => max(array_keys($all))], ['id' => $thing]);
            return $i['file'];
        });
        $this->files->drop($file);
    }

    /* ---------- pictures ---------- */

    /** The first one stands in the lists. */
    private function cover(int $thing): void { $this->db->update('things', ['cover' => (string) $this->db->val('SELECT name FROM {shots} WHERE thing = ? ORDER BY sort, id LIMIT 1', [$thing])], ['id' => $thing]); }

    /** @param int $thing 0 while the form is still open. @return array{name:string,w:int,h:int} */
    public function addShot(array $me, int $thing, string $file): array
    {
        $this->ready($me);
        $full = new HttpError(422, Shots::EACH . ' pictures at most.');
        if ($thing) {
            if (!$this->things->mayChange($me, $this->things->open($me, $thing))) throw new HttpError(403, 'You cannot edit this.');
            if ($this->countShots($thing) >= Shots::EACH) throw $full;
        } else {
            if (!$this->things->targets($me)) throw new HttpError(403, 'You cannot add resources.');
            Kernel::later($this->shots->tidy(...));
        }
        $p = $this->shots->make($file);
        $old = [];
        try {
            $this->db->tx(function ($db) use ($me, $thing, $p, $full, &$old) {
                $old = [];
                if ($thing) {
                    $this->locked($me, $thing);
                    if ($this->countShots($thing) >= Shots::EACH) throw $full;
                } else {
                    // those of forms that were opened and left make way
                    $db->lock('members', [$me['id']]);
                    foreach (array_slice($db->all('SELECT id, name FROM {shots} WHERE member = ? AND thing = 0 ORDER BY id DESC', [$me['id']]), Shots::EACH * 2 - 1) as $s) if ($db->delete('shots', ['id' => $s['id'], 'thing' => 0])) $old[] = $s['name'];
                }
                $db->insert('shots', $p + ['thing' => $thing, 'member' => $me['id'], 'sort' => $thing ? 1 + (int) $db->val('SELECT MAX(sort) FROM {shots} WHERE thing = ?', [$thing]) : 0, 'made' => now()]);
                if ($thing) $this->cover($thing);
            });
        } catch (\Throwable $e) {
            $this->shots->drop($p['name']);
            throw $e;
        }
        foreach ($old as $n) $this->shots->drop($n);
        return $p;
    }

    private function countShots(int $thing): int { return (int) $this->db->val('SELECT COUNT(*) FROM {shots} WHERE thing = ?', [$thing]); }

    /** The picture, when this person may change it. */
    private function shot(array $me, string $name): array
    {
        $s = $this->db->one('SELECT * FROM {shots} WHERE name = ?', [$name]);
        if (!$s || (!$s['thing'] && $s['member'] !== $me['id'])) throw new HttpError(404, 'This picture no longer exists.');
        if ($s['thing'] && !$this->things->mayChange($me, $this->things->open($me, $s['thing']))) throw new HttpError(403, 'You cannot edit this.');
        return $s;
    }

    /** @return int the thing it stood with */
    public function dropShot(array $me, string $name): int
    {
        $this->ready($me);
        $s = $this->shot($me, $name);
        $this->db->tx(function ($db) use ($me, $s) {
            if ($s['thing']) $this->locked($me, $s['thing']);
            $db->delete('shots', ['id' => $s['id']]);
            if ($s['thing']) $this->cover($s['thing']);
        });
        $this->shots->drop($name);
        return $s['thing'];
    }

    /** Puts a picture in front of the others. */
    public function firstShot(array $me, string $name): int
    {
        $this->ready($me);
        $s = $this->shot($me, $name);
        if (!$s['thing']) return 0;
        $this->db->tx(function ($db) use ($me, $s) {
            $this->locked($me, $s['thing']);
            $db->update('shots', ['sort' => (int) $db->val('SELECT MIN(sort) FROM {shots} WHERE thing = ?', [$s['thing']]) - 1], ['id' => $s['id']]);
            $this->cover($s['thing']);
        });
        return $s['thing'];
    }

    /* ---------- fetching ---------- */

    /** Before the first byte goes out. Everybody counts once for each version. */
    public function got(?array $me, array $issue, string $who): void
    {
        try {
            $this->db->insert('gets', ['thing' => $issue['thing'], 'issue' => $issue['id'], 'member' => $me['id'] ?? 0, 'who' => $who, 'at' => now()]);
        } catch (\PDOException $e) {
            if (Db::duplicate($e)) return;
            throw $e;
        }
        $this->db->run('UPDATE {issues} SET got = got + 1 WHERE id = ?', [$issue['id']]);
        $this->db->run('UPDATE {things} SET got = got + 1 WHERE id = ?', [$issue['thing']]);
        // guests are only remembered long enough not to be counted twice
        if (random_int(1, 50) === 1) $this->db->run('DELETE FROM {gets} WHERE member = 0 AND at < ?', [now() - 2 * 86400]);
    }

    /* ---------- stars ---------- */

    private function countStars(int $thing): void
    {
        $r = $this->db->one('SELECT COUNT(*) AS n, COALESCE(SUM(stars), 0) AS stars FROM {ratings} WHERE thing = ? AND hidden = 0', [$thing]);
        [$n, $stars] = [(int) $r['n'], (int) $r['stars']];
        // three middling votes are added, so a single friend does not lift something to the top
        $this->db->update('things', ['rated' => $n, 'stars' => $stars, 'score' => $n ? (int) round(1000 * ($stars + 9) / ($n + 3)) : 0], ['id' => $thing]);
    }

    /** Stars and the picture in the lists, for the town hall. The thing is locked. */
    public function again(int $thing): void { $this->countStars($thing); $this->cover($thing); }

    public function rate(array $me, int $thing, int $stars, string $body): int
    {
        $this->ready($me);
        if ($stars < 1 || $stars > 5) throw new HttpError(422, 'Choose 1 to 5 stars.');
        $new = false;
        $id = $this->db->tx(function ($db) use ($me, $thing, $stars, $body, &$new) {
            $t = $this->locked($me, $thing);
            if ($no = $this->things->noRate($me, $t)) throw new HttpError(403, $no);
            $old = $this->things->myRating($me, $thing);
            $row = ['stars' => $stars, 'body' => $body === '' ? null : $body, 'number' => (string) ($this->things->had($me, $thing)['number'] ?? '')];
            if ($old && $old['hidden']) throw new HttpError(403, 'Your review was removed' . ($old['hidden_why'] !== '' ? ": $old[hidden_why]" : '.'));
            $new = !$old;
            if ($old) $db->update('ratings', $row + ['changed_at' => now()], ['id' => $id = $old['id']]);
            else $id = $db->insert('ratings', $row + ['thing' => $thing, 'member' => $me['id'], 'name' => $me['name'], 'made' => now()]);
            $this->countStars($thing);
            return $id;
        });
        if ($new) Kernel::later(fn () => $this->alerts->rated($id));
        return $id;
    }

    /** Their own review, taken back. */
    public function unrate(array $me, int $thing): void
    {
        $this->ready($me);
        $this->db->tx(function ($db) use ($me, $thing) {
            $this->locked($me, $thing);
            if (!$db->delete('ratings', ['thing' => $thing, 'member' => $me['id'], 'hidden' => 0])) throw new HttpError(404, 'Your review no longer exists.');
            $this->countStars($thing);
        });
    }

    /** What the maker says to a review. An empty text takes it away. */
    public function answer(array $me, int $rating, string $text): int
    {
        $this->ready($me);
        $r = $this->things->rating($me, $rating);
        if (!$this->things->mine($me, $r['of'])) throw new HttpError(403, 'Only the owner can reply.');
        $this->db->tx(function ($db) use ($rating, $text) {
            $r = $db->lock('ratings', [$rating])[$rating] ?? null;
            if (!$r || $r['hidden']) throw new HttpError(404, 'This review was just removed.');
            $db->update('ratings', ['answer' => $text === '' ? null : $text, 'answer_at' => $text === '' ? 0 : now()], ['id' => $rating]);
        });
        if ($text !== '' && (string) $r['answer'] === '') Kernel::later(fn () => $this->alerts->answered($rating));
        return $r['thing'];
    }

    /** The team hides a review, or brings it back. @return int its thing */
    public function showRating(array $me, int $rating, bool $on, string $why = ''): int
    {
        $this->ready($me);
        $this->need($me, 'things.tools', 'You cannot do that.');
        $r = $this->things->rating($me, $rating);
        $this->db->tx(function ($db) use ($me, $rating, $on, $why, $r) {
            $this->locked($me, $r['thing']);
            $now = $db->lock('ratings', [$rating])[$rating] ?? throw new HttpError(404, 'This review no longer exists.');
            if ((bool) $now['hidden'] !== $on) return;
            $db->update('ratings', $on ? ['hidden' => 0, 'hidden_by' => 0, 'hidden_at' => 0, 'hidden_why' => '', 'batch' => 0] : ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_at' => now(), 'hidden_why' => mb_substr($why, 0, 200)], ['id' => $rating]);
            $this->countStars($r['thing']);
            if (!$on) $this->settle($me, 'thing = ? AND rating = ?', $r['thing'], $rating);
            $this->log->add($me['id'], $on ? 'review.restore' : 'review.remove', "thing $r[thing]", ['by' => $now['name'], 'of' => $now['member'], 'title' => $r['of']['title']] + ($on ? [] : ['why' => $why]));
        });
        return $r['thing'];
    }

    /* ---------- reports ---------- */

    public function report(array $me, int $thing, int $rating, string $why): void
    {
        $this->ready($me);
        $t = $rating ? $this->things->rating($me, $rating)['of'] : $this->things->open($me, $thing);
        $this->need($me, 'things.report', 'You cannot report here.');
        $this->db->tx(function ($db) use ($me, $t, $rating, $why) {
            $this->locked($me, $t['id']);
            if ($id = $db->val('SELECT id FROM {reports} WHERE thing = ? AND rating = ? AND member = ? AND closed_at = 0', [$t['id'], $rating, $me['id']])) $db->update('reports', ['why' => $why], ['id' => $id]);
            else $db->insert('reports', ['post' => 0, 'thing' => $t['id'], 'rating' => $rating, 'member' => $me['id'], 'why' => $why, 'made' => now()]);
        });
    }

    public function closeReports(array $me, int $thing, int $rating): void
    {
        $this->ready($me);
        $this->need($me, 'things.tools', 'You cannot handle these reports.');
        $t = $this->things->open($me, $thing);
        if (!$this->settle($me, 'thing = ? AND rating = ?', $thing, $rating)) throw new HttpError(404, 'There is no open report.');
        $this->log->add($me['id'], 'report.close', "thing $thing", ['title' => $t['title']]);
    }

    private function settle(array $me, string $which, int ...$args): int { return $this->db->run("UPDATE {reports} SET closed_at = ?, closed_by = ? WHERE closed_at = 0 AND $which", [now(), $me['id'], ...$args])->rowCount(); }

    /* ---------- the window, removing and bringing back ---------- */

    public function pick(array $me, int $thing, bool $on): void
    {
        $this->ready($me);
        $this->need($me, 'things.tools', 'You cannot do that.');
        $this->db->tx(function ($db) use ($me, $thing, $on) {
            $t = $this->locked($me, $thing);
            if ($t['hidden']) throw new HttpError(422, 'This is removed. Restore it first.');
            if ((bool) $t['picked'] === $on) return;
            $db->update('things', ['picked' => $on ? now() : 0], ['id' => $thing]);
            $this->log->add($me['id'], $on ? 'thing.pick' : 'thing.unpick', "thing $thing", ['title' => $t['title']]);
        });
    }

    /** Removing only hides. What the maker removes is thrown away later, what the team removes stays until somebody empties the bin. */
    public function remove(array $me, int $thing, string $why = ''): void
    {
        $this->ready($me);
        $this->db->tx(function ($db) use ($me, $thing, $why) {
            $t = $this->locked($me, $thing);
            if (!$this->things->mayChange($me, $t)) throw new HttpError(403, 'You cannot remove this.');
            if ($t['hidden']) return;
            $this->show($me, $t, false, $why);
            if ($t['member'] !== $me['id']) $this->log->add($me['id'], 'thing.remove', "thing $thing", ['by' => $t['name'], 'of' => $t['member'], 'title' => $t['title'], 'why' => $why]);
        });
    }

    public function restore(array $me, int $thing): void
    {
        $this->ready($me);
        $this->need($me, 'things.tools', 'You cannot restore this.');
        $this->db->tx(function ($db) use ($me, $thing) {
            $t = $this->locked($me, $thing);
            if ($t['wait']) throw new HttpError(422, 'This is waiting for approval.');
            if (!$t['hidden']) return;
            $this->show($me, $t, true);
            $this->log->add($me['id'], 'thing.restore', "thing $thing", ['by' => $t['name'], 'of' => $t['member'], 'title' => $t['title']]);
        });
    }

    /** The thing is locked already. Reports about it are settled when the team hides it, and stay open when the maker does. */
    private function show(array $me, array $t, bool $on, string $why = '', int $batch = 0): void
    {
        $this->db->lock('shelves', [$t['shelf']]);
        $this->db->update('things', $on ? ['hidden' => 0, 'hidden_by' => 0, 'hidden_at' => 0, 'hidden_why' => '', 'batch' => 0] : ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_at' => now(), 'hidden_why' => mb_substr($why, 0, 200), 'batch' => $batch, 'picked' => 0], ['id' => $t['id']]);
        $this->countShelf($t['shelf']);
        if (!$on && $t['member'] !== $me['id']) $this->settle($me, 'thing = ?', $t['id']);
    }

    public function countShelf(int $shelf): void { $this->db->run('UPDATE {shelves} SET n = (SELECT COUNT(*) FROM {things} WHERE shelf = ? AND hidden = 0) WHERE id = ?', [$shelf, $shelf]); }

    /** Throws a removed thing away, with its files. Nothing brings it back. */
    public function burn(int $thing): bool
    {
        $files = $shots = [];
        $gone = $this->db->tx(function ($db) use ($thing, &$files, &$shots) {
            $t = $db->lock('things', [$thing])[$thing] ?? null;
            if (!$t || !$t['hidden']) return false;
            $files = $db->column("SELECT file FROM {issues} WHERE thing = ? AND file <> ''", [$thing]);
            $shots = $db->column('SELECT name FROM {shots} WHERE thing = ?', [$thing]);
            $db->run("DELETE FROM {waits} WHERE refused_at = 0 AND ((kind = 'thing' AND target = ?) OR (kind = 'version' AND target IN (SELECT id FROM {issues} WHERE thing = ?)))", [$thing, $thing]);
            foreach (['issues', 'shots', 'ratings', 'gets', 'thing_finds', 'alerts', 'reports'] as $table) $db->delete($table, ['thing' => $thing]);
            $db->delete('follows', ['kind' => 'thing', 'target' => $thing]);
            $db->delete('things', ['id' => $thing]);
            return true;
        });
        $this->files->dropAll($files);
        foreach ($shots as $n) $this->shots->drop($n);
        return $gone;
    }

    /** What makers removed themselves some time ago. Not while somebody complains about it. */
    public function bin(): void
    {
        foreach ($this->db->column('SELECT t.id FROM {things} t WHERE t.hidden = 1 AND t.hidden_by = t.member AND t.member > 0 AND t.hidden_at < ? AND NOT EXISTS (SELECT 1 FROM {reports} r WHERE r.thing = t.id AND r.closed_at = 0) ORDER BY t.id LIMIT 5', [now() - self::BIN]) as $id) $this->burn($id);
    }

    /* ---------- everything of one person, for the town hall ---------- */

    public function sweepLeft(int $member): int
    {
        return (int) $this->db->val('SELECT COUNT(*) FROM {things} WHERE member = ? AND hidden = 0', [$member]) + (int) $this->db->val('SELECT COUNT(*) FROM {ratings} WHERE member = ? AND hidden = 0', [$member]);
    }

    public function sweep(array $me, int $member, int $batch, string $why): void
    {
        foreach ($this->db->column('SELECT id FROM {things} WHERE member = ? AND hidden = 0 ORDER BY id LIMIT ' . self::STEP, [$member]) as $id) $this->db->tx(function ($db) use ($me, $id, $batch, $why) {
            $t = $db->lock('things', [$id])[$id] ?? null;
            if ($t && !$t['hidden']) $this->show($me, $t, false, $why, $batch);
        });
        $this->reviews('member = ? AND hidden = 0', $member, ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_at' => now(), 'hidden_why' => $why, 'batch' => $batch]);
    }

    public function unsweepLeft(int $batch): int { return (int) $this->db->val('SELECT COUNT(*) FROM {things} WHERE batch = ?', [$batch]) + (int) $this->db->val('SELECT COUNT(*) FROM {ratings} WHERE batch = ?', [$batch]); }

    public function unsweep(array $me, int $batch): void
    {
        if ($batch < 1) return;
        foreach ($this->db->column('SELECT id FROM {things} WHERE batch = ? ORDER BY id LIMIT ' . self::STEP, [$batch]) as $id) $this->db->tx(function ($db) use ($me, $id, $batch) {
            $t = $db->lock('things', [$id])[$id] ?? null;
            if ($t && $t['batch'] === $batch) $this->show($me, $t, true);
        });
        $this->reviews('batch = ?', $batch, ['hidden' => 0, 'hidden_by' => 0, 'hidden_at' => 0, 'hidden_why' => '', 'batch' => 0]);
    }

    /** Some reviews of one person, each together with the thing it counts for. */
    private function reviews(string $which, int $key, array $set): void
    {
        foreach ($this->db->all("SELECT id, thing FROM {ratings} WHERE $which ORDER BY thing LIMIT " . self::STEP, [$key]) as $r) $this->db->tx(function ($db) use ($r, $set) {
            if (!$db->lock('things', [$r['thing']])) return;
            $db->update('ratings', $set, ['id' => $r['id']]);
            $this->countStars($r['thing']);
        });
    }
}
