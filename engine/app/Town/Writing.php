<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Kernel, Markup, Rights};

/**
 * Everything that changes topics and posts. Each change is one transaction that first locks the topic, then boards,
 * then members, always in that order. Rights are checked again on the locked row, so a topic that was moved,
 * locked or removed a moment ago is treated as what it is now. Counters belong to the same transaction.
 */
final class Writing
{
    public const TITLE = 120;

    public function __construct(private Db $db, private Boards $boards, private Rights $rights, private Topics $topics, private StaffLog $log, private Markup $markup, private Follows $follows, private Alerts $alerts, private Finds $finds, private Clips $clips, private Check $check) {}

    /** The post the change that just ran has made. A form that was sent twice makes only one. */
    private int $made = 0;

    /* ---------- what is wrong with a text ---------- */

    public static function tidy(string $body): string { return trim(preg_replace('/[ \t]+$/m', '', strtr($body, ["\r\n" => "\n", "\r" => "\n"])), "\n"); }

    /** @param bool $more does something hang on the post? Then it can do without words */
    public function bodyProblem(string $body, bool $more = false): string
    {
        $n = mb_strlen($body);
        if ($n > Markup::MAX) return number_format(Markup::MAX) . ' characters at most. This has ' . number_format($n) . '.';
        return !$more && $this->markup->blank($body) ? 'Enter some text.' : '';
    }

    public static function titleProblem(string $title): string
    {
        $n = mb_strlen($title);
        return $n > self::TITLE ? self::TITLE . ' characters at most. This has ' . $n . '.' : (preg_match_all('/[\p{L}\p{N}\p{So}\x{1F000}-\x{1FAFF}]/u', $title) < 2 ? 'Enter a title.' : '');
    }

    /** The same form sent twice makes the same key. A changed text, or another form, makes another one. */
    public static function once(array $me, string $nonce, string $where, string $body): ?string
    {
        return $nonce === '' ? null : hash('sha256', "$me[id]|$nonce|$where|$body");
    }

    /** Runs the change. When the database says this form was already used, the post it made is the answer. */
    private function single(?string $once, callable $change): int
    {
        $this->made = 0;
        try {
            $id = $this->db->tx($change);
            if ($id === $this->made) Kernel::later(fn () => $this->alerts->posted($id));
            return $id;
        } catch (\PDOException $e) {
            $id = $once !== null && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {posts} WHERE once = ?', [$once]) : 0;
            return $id ?: throw $e;
        }
    }

    /** Rights and boards are read before the lock, so nothing old is looked at after it. */
    private function ready(array $me): void { $this->boards->visibleTo($me); $this->rights->can($me, 'board.read', 0); }

    private function need(array $me, string $right, int $board, string $no): void { if (!$this->rights->can($me, $right, $board)) throw new HttpError(403, $no); }

    private function locked(array $me, int $topic): array
    {
        if ($t = $this->db->lock('topics', [$topic])[$topic] ?? null) return $this->topics->allowed($me, $t);
        throw $this->db->val('SELECT topic FROM {detours} WHERE old = ?', [$topic]) ? new HttpError(409, 'This topic was just merged. Send your reply again.') : new HttpError(404, 'This topic was just removed.');
    }

    /** The post, locked. The topic it was in is locked already. */
    private function lockedPost(int $post, int $topic): array
    {
        $p = $this->db->lock('posts', [$post])[$post];
        return $p['topic'] === $topic ? $p : throw new HttpError(409, 'This post was just moved. Try again.');
    }

    /* ---------- writing ---------- */

    /** What hangs on a new post. */
    private function hang(array $me, int $board, int $post, array $clips): void
    {
        if (!$clips) return;
        $this->need($me, 'post.files', $board, 'You cannot add files in this board. Remove them first.');
        $this->clips->settle($me, $post, $clips);
    }

    /** Nothing goes up behind the back of the team. Whoever says that it was looked at has made sure of that. */
    private function looked(array $me, int $board, bool $checked): void { if (!$checked && $this->check->post($me, $board)) throw new HttpError(403, 'Your posts need approval first.'); }

    /**
     * For somebody whose posts the team looks at first: a topic, or a reply when $topic is a number. The text waits, and nothing of it is in the board.
     * @return int its number in {waits}, see Waits
     */
    public function lay(array $me, int $board, int $topic, string $title, string $body, string $nonce = '', array $clips = []): int
    {
        $this->ready($me);
        if (!$topic) {
            $this->boards->open($me, $board);
            $this->need($me, 'topic.start', $board, 'You cannot start topics in this board.');
        }
        $once = self::once($me, $nonce, $topic ? "topic $topic" : "board $board $title", $body);
        try {
            return $this->db->tx(function ($db) use ($me, $board, $topic, $title, $body, $once, $clips) {
                if ($topic) {
                    $t = $this->locked($me, $topic);
                    if ($why = $this->noReply($me, $t)) throw new HttpError(403, $why);
                    [$board, $title] = [$t['board'], $t['title']];
                } elseif (!$db->lock('boards', [$board])) throw new HttpError(404, 'This board no longer exists.');
                $w = $this->check->wait($me, $topic ? 'post' : 'topic', ['target' => $topic, 'board' => $topic ? 0 : $board, 'title' => $title, 'body' => $body, 'once' => $once]);
                if ($clips) {
                    $this->need($me, 'post.files', $board, 'You cannot add files in this board. Remove them first.');
                    $this->clips->settle($me, $w, $clips, false, 'wait');
                }
                if (!$db->lock('members', [$me['id']])) throw new HttpError(403, 'Your account no longer exists.');
                return $w;
            });
        } catch (\PDOException $e) {
            $w = $once !== null && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {waits} WHERE once = ?', [$once]) : 0;
            return $w ?: throw $e;
        }
    }

    /** @param list<int> $clips pictures and files, see Clips @param bool $checked the team has looked at it @return int the id of the first post */
    public function start(array $me, int $board, string $title, string $body, string $nonce = '', array $clips = [], bool $checked = false): int
    {
        $this->ready($me);
        $this->boards->open($me, $board);
        $this->need($me, 'topic.start', $board, 'You cannot start topics in this board.');
        $this->looked($me, $board, $checked);
        $once = self::once($me, $nonce, "board $board $title", $body);
        return $this->single($once, function ($db) use ($me, $board, $title, $body, $once, $clips) {
            $t = $db->insert('topics', ['board' => $board, 'title' => $title, 'member' => $me['id'], 'name' => $me['name'], 'made' => now()]);
            $p = $db->insert('posts', ['topic' => $t, 'member' => $me['id'], 'name' => $me['name'], 'body' => $body, 'made' => now(), 'once' => $once]);
            $db->update('topics', ['first_post' => $p, 'last_post' => $p, 'last_at' => now(), 'last_member' => $me['id'], 'last_name' => $me['name'], 'posts' => 1, 'folk' => (string) $me['id']], ['id' => $t]);
            $this->hang($me, $board, $p, $clips);
            $this->finds->keep($p, $title, $body);
            if (!$db->lock('boards', [$board])) throw new HttpError(404, 'This board no longer exists.');
            $this->count($board, $me['id'], $t, 1);
            $this->follows->auto($me, $t);
            return $this->made = $p;
        });
    }

    /** @return int the id of the new post */
    public function reply(array $me, int $topic, string $body, string $nonce = '', array $clips = [], bool $checked = false): int
    {
        $this->ready($me);
        $once = self::once($me, $nonce, "topic $topic", $body);
        return $this->single($once, function ($db) use ($me, $topic, $body, $once, $clips, $checked) {
            $t = $this->locked($me, $topic);
            if ($why = $this->noReply($me, $t)) throw new HttpError(403, $why);
            $this->looked($me, $t['board'], $checked);
            $p = $db->insert('posts', ['topic' => $topic, 'member' => $me['id'], 'name' => $me['name'], 'body' => $body, 'made' => now(), 'once' => $once]);
            $this->hang($me, $t['board'], $p, $clips);
            $folk = array_slice([...array_filter(explode(',', $t['folk'])), $me['id']], -Topics::STREET);
            $db->update('topics', ['last_post' => $p, 'last_at' => now(), 'last_member' => $me['id'], 'last_name' => $me['name'], 'posts' => $t['posts'] + 1, 'folk' => implode(',', $folk)], ['id' => $topic]);
            $this->finds->keep($p, '', $body);
            $this->count($t['board'], $me['id'], $topic, 0);
            $this->follows->auto($me, $topic);
            return $this->made = $p;
        });
    }

    /** @return string why this person cannot reply here, or '' */
    public function noReply(?array $me, array $t): string
    {
        if ($t['hidden']) return 'This topic is removed. Restore it before you reply.';
        if ($t['locked'] && !$this->rights->can($me, 'topic.tools', $t['board'])) return 'This topic is locked.';
        if (!$me) return 'Sign in to reply.';
        if ($me['state'] === 'waiting') return 'Confirm your email to reply.';
        return $this->rights->can($me, 'post.reply', $t['board']) ? '' : 'You cannot reply in this board.';
    }

    private function count(int $board, int $member, int $topic, int $topics): void
    {
        $this->db->run('UPDATE {boards} SET topics = topics + ?, posts = posts + 1, last_topic = ? WHERE id = ?', [$topics, $topic, $board]);
        // whoever was taken out of the town in this very moment leaves nothing behind
        if (!$this->db->run('UPDATE {members} SET posts = posts + 1 WHERE id = ?', [$member])->rowCount()) throw new HttpError(403, 'Your account no longer exists.');
    }

    /** May this person change this post? $p comes from Topics::post(). */
    public function mayEdit(?array $me, array $p): bool
    {
        if (!$me) return false;
        if ($this->rights->can($me, 'post.tools', $p['in']['board'])) return true;
        return $p['member'] === $me['id'] && !$p['hidden'] && !$p['in']['locked'] && !$p['in']['hidden'] && $this->rights->can($me, 'post.edit', $p['in']['board']);
    }

    /** A topic goes with its first post, as long as nobody else wrote in it. */
    public function mayDrop(?array $me, array $t, bool $lock = false): bool
    {
        return $me && $t['member'] === $me['id'] && $this->mayEdit($me, ['in' => $t, 'member' => $t['member'], 'hidden' => 0]) && !$t['hidden']
            && !$this->db->val('SELECT id FROM {posts} WHERE topic = ? AND hidden = 0 AND member <> ? LIMIT 1' . (!$lock || $this->db->lite ? '' : ' LOCK IN SHARE MODE'), [$t['id'], $me['id']]);
    }

    /** What the text was when the form was opened, so two people changing one post do not undo each other. */
    public static function mark(array $post, array $clips = []): string { return substr(hash('sha256', $post['body'] . ($clips ? '|' . implode(',', array_column($clips, 'id')) : '')), 0, 16); }

    /** @param ?list<int> $clips what hangs on it from now on, null leaves everything as it is */
    public function edit(array $me, int $post, string $body, ?string $title, string $mark, ?array $clips = null): void
    {
        $this->ready($me);
        $topic = $this->topics->post($me, $post)['topic'];
        $away = [];
        $before = $body;
        $this->db->tx(function ($db) use ($me, $post, $topic, $body, $title, $mark, $clips, &$away, &$before) {
            $away = [];
            $t = $this->locked($me, $topic);
            $p = $this->lockedPost($post, $topic);
            if (!$this->mayEdit($me, ['in' => $t] + $p)) throw new HttpError(403, 'You can no longer edit this post.');
            $before = $p['body'];
            $had = $this->clips->of([$post])[$post] ?? [];
            if ($mark !== self::mark($p, $had)) throw new HttpError(409, 'This post was edited by someone else. Copy your text and open it again.');
            $first = $t['first_post'] === $post;
            if ($first && $title !== null && $title !== $t['title']) $db->update('topics', ['title' => $title], ['id' => $topic]);
            $new = $clips !== null && $clips !== ($ids = array_column($had, 'id'));
            if ($new) {
                if (array_diff($clips, $ids)) $this->need($me, 'post.files', $t['board'], 'You cannot add files in this board.');
                $away = $this->clips->settle($me, $post, $clips, $this->rights->can($me, 'post.tools', $t['board']));
            }
            if ($new || $body !== $p['body']) {
                // a typo fixed right away needs no note
                $quiet = $p['member'] === $me['id'] && !$p['edited_at'] && now() - $p['made'] < 180;
                $db->update('posts', ['body' => $body] + ($quiet ? [] : ['edited_at' => now(), 'edited_by' => $me['name']]), ['id' => $post]);
            }
            $this->finds->keep($post, $first ? $title ?? $t['title'] : '', $body);
            if ($p['member'] !== $me['id']) $this->log->add($me['id'], 'post.edit', "post $post", ['before' => mb_substr($p['body'], 0, 4000), 'title' => $t['title']]);
        });
        $this->clips->burn($away);
        if ($before !== $body) Kernel::later(fn () => $this->alerts->renamed($before, $post));
    }

    /* ---------- likes and reports ---------- */

    /** @return int how many like it now */
    public function like(array $me, int $post, bool $on): int
    {
        $this->ready($me);
        $p = $this->topics->post($me, $post, true);
        $this->need($me, 'post.like', $p['in']['board'], 'You cannot like posts here.');
        if ($p['member'] === $me['id']) throw new HttpError(403, 'You cannot like your own post.');
        Kernel::later(fn () => $this->alerts->liked($post));
        return $this->db->tx(function ($db) use ($me, $post, $on) {
            $p = $db->lock('posts', [$post])[$post];
            if ($p['hidden']) throw new HttpError(404, 'This post was just removed.');
            $db->delete('likes', ['post' => $post, 'member' => $me['id']]);
            if ($on) $db->insert('likes', ['post' => $post, 'member' => $me['id'], 'at' => now()]);
            $n = (int) $db->val('SELECT COUNT(*) FROM {likes} WHERE post = ?', [$post]);
            $db->update('posts', ['likes' => $n], ['id' => $post]);
            return $n;
        });
    }

    public function report(array $me, int $post, string $why): void
    {
        $this->ready($me);
        $p = $this->topics->post($me, $post, true);
        $this->need($me, 'post.report', $p['in']['board'], 'You cannot report posts here.');
        $this->db->tx(function ($db) use ($me, $post, $why) {
            $db->lock('posts', [$post]);
            if ($id = $db->val('SELECT id FROM {reports} WHERE post = ? AND member = ? AND closed_at = 0', [$post, $me['id']])) $db->update('reports', ['why' => $why], ['id' => $id]);
            else $db->insert('reports', ['post' => $post, 'member' => $me['id'], 'why' => $why, 'made' => now()]);
        });
    }

    public function closeReports(array $me, int $post): void
    {
        $this->ready($me);
        $p = $this->topics->post($me, $post);
        $this->need($me, 'post.tools', $p['in']['board'], 'You cannot handle reports here.');
        $this->settle($me, 'post = ?', $post);
        $this->log->add($me['id'], 'report.close', "post $post", ['title' => $p['in']['title']]);
    }

    private function settle(array $me, string $which, int $id): void { $this->db->run("UPDATE {reports} SET closed_at = ?, closed_by = ? WHERE closed_at = 0 AND $which", [now(), $me['id'], $id]); }

    /* ---------- removing and restoring ---------- */

    /** Removing only hides. Nothing a person wrote is thrown away here. */
    public function remove(array $me, int $post, string $why): void
    {
        $this->ready($me);
        $topic = $this->topics->post($me, $post)['topic'];
        $this->db->tx(function ($db) use ($me, $post, $topic, $why) {
            $t = $this->locked($me, $topic);
            $db->lock('boards', [$t['board']]);
            $p = $this->lockedPost($post, $topic);
            if (!$this->mayEdit($me, ['in' => $t] + $p)) throw new HttpError(403, 'You cannot remove this post.');
            if ($t['first_post'] === $post) {
                if ($p['member'] !== $me['id']) throw new HttpError(403, 'You cannot remove the first post of a topic.');
                if (!$this->mayDrop($me, $t, true)) throw new HttpError(403, 'Topics with replies can only be removed by staff.');
                $this->show($me, $t, false);
                return;
            }
            if ($p['hidden']) return;
            $db->update('posts', ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_at' => now(), 'hidden_why' => mb_substr($why, 0, 200)], ['id' => $post]);
            $this->recount([$topic], [$t['board']], [$p['member']]);
            if ($p['member'] === $me['id']) return;
            $this->settle($me, 'post = ?', $post);
            $this->log->add($me['id'], 'post.remove', "post $post", ['by' => $p['name'], 'why' => $why, 'title' => $t['title']]);
        });
    }

    /** Only those who keep order. Whoever wrote it cannot undo what a moderator did. */
    public function restore(array $me, int $post): void
    {
        $this->ready($me);
        $topic = $this->topics->post($me, $post)['topic'];
        $this->db->tx(function ($db) use ($me, $post, $topic) {
            $t = $this->locked($me, $topic);
            $this->need($me, 'post.tools', $t['board'], 'You cannot restore posts here.');
            $db->lock('boards', [$t['board']]);
            $p = $this->lockedPost($post, $topic);
            if (!$p['hidden']) return;
            $db->update('posts', ['hidden' => 0, 'hidden_by' => 0, 'hidden_at' => 0, 'hidden_why' => '', 'batch' => 0], ['id' => $post]);
            $this->recount([$topic], [$t['board']], [$p['member']]);
            $this->log->add($me['id'], 'post.restore', "post $post", ['by' => $p['name'], 'title' => $t['title']]);
        });
    }

    /* ---------- the tools for a topic ---------- */

    public const TOOLS = ['pin', 'unpin', 'lock', 'unlock', 'rename', 'move', 'remove', 'restore'];

    /** @return string what happened, for the person who did it */
    public function tool(array $me, int $topic, string $do, array $with = []): string
    {
        if (!in_array($do, self::TOOLS, true)) throw new HttpError(404, 'Unknown action.');
        $this->ready($me);
        $to = (int) ($with['board'] ?? 0);
        if ($do === 'move' && !$to) throw new HttpError(422, 'Choose a board.');
        if ($do === 'move') $this->need($me, 'topic.tools', $this->boards->open($me, $to)['id'], 'You do not moderate that board.');
        if ($do === 'rename' && ($p = self::titleProblem($with['title'] ?? ''))) throw new HttpError(422, $p);
        return $this->db->tx(function ($db) use ($me, $topic, $do, $with, $to) {
            $t = $this->locked($me, $topic);
            $this->need($me, 'topic.tools', $t['board'], 'You cannot do that in this board.');
            $log = fn (array $d = []) => $this->log->add($me['id'], "topic.$do", "topic $topic", ['title' => $t['title']] + $d);
            switch ($do) {
                case 'pin': case 'unpin': $db->update('topics', ['pinned' => (int) ($do === 'pin')], ['id' => $topic]); $log(); return $do === 'pin' ? 'Topic pinned.' : 'Topic unpinned.';
                case 'lock': case 'unlock': $db->update('topics', ['locked' => (int) ($do === 'lock')], ['id' => $topic]); $log(); return $do === 'lock' ? 'Topic locked.' : 'Topic unlocked.';
                case 'rename': $db->update('topics', ['title' => $with['title']], ['id' => $topic]); $this->finds->rename($t['first_post'], $with['title']); $log(['to' => $with['title']]); return 'Title changed.';
                case 'move':
                    if ($to === $t['board']) return 'The topic is already in this board.';
                    if (!isset($db->lock('boards', [$t['board'], $to])[$to])) throw new HttpError(404, 'That board no longer exists.');
                    $db->update('topics', ['board' => $to], ['id' => $topic]);
                    $this->recount([], [$t['board'], $to], []);
                    $log(['from' => $t['board'], 'to' => $to]);
                    return 'Topic moved.';
            }
            if ((bool) $t['hidden'] === ($do === 'remove')) return 'Already done.';
            $this->show($me, $t, $do === 'restore', mb_substr($with['why'] ?? '', 0, 200));
            $log($do === 'remove' ? ['why' => $with['why'] ?? ''] : []);
            return $do === 'remove' ? 'Topic removed.' : 'Topic restored.';
        });
    }

    /** Hides a whole topic or brings it back. The topic is locked already. */
    private function show(array $me, array $t, bool $on, string $why = '', int $batch = 0): void
    {
        $db = $this->db;
        $db->lock('boards', [$t['board']]);
        // everybody who wrote here, locked one after another before anything is counted
        $who = array_map('intval', $db->column('SELECT DISTINCT member FROM {posts} WHERE topic = ? ORDER BY member' . ($db->lite ? '' : ' LOCK IN SHARE MODE'), [$t['id']]));
        $db->update('topics', $on ? ['hidden' => 0, 'hidden_by' => 0, 'hidden_why' => '', 'batch' => 0] : ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_why' => $why, 'batch' => $batch], ['id' => $t['id']]);
        $this->recount([], [$t['board']], $who);
        // whoever removes an own topic does not close the reports about it
        if (!$on && ($me['id'] !== $t['member'] || $this->rights->can($me, 'topic.tools', $t['board']))) $this->settle($me, 'post IN (SELECT id FROM {posts} WHERE topic = ?)', $t['id']);
    }

    /* ---------- taking topics apart and putting them together ---------- */

    /** How many posts can go at once. */
    public const SPLIT = 2000;

    /** One topic goes into another. Every post keeps its number, so they stand in the order in which they were written. */
    public function merge(array $me, int $from, int $into, string $title): void
    {
        if ($from === $into) throw new HttpError(422, 'This is the same topic. Choose another one.');
        if ($p = self::titleProblem($title)) throw new HttpError(422, $p);
        $this->ready($me);
        $this->db->tx(function ($db) use ($me, $from, $into, $title) {
            [$a, $b] = $this->pair($me, $from, $into);
            $db->lock('boards', [$a['board'], $b['board']]);
            $this->pour($a, $b, $title);
            $db->run('UPDATE {detours} SET topic = ? WHERE topic = ?', [$into, $from]);
            $db->put('detours', ['old' => $from], ['topic' => $into, 'made' => now()]);
            $this->recount([$into], array_unique([$a['board'], $b['board']]), []);
            $this->log->add($me['id'], 'topic.merge', "topic $into", ['title' => $a['title'], 'to' => $title, 'was' => $b['title'], 'from' => $from, 'n' => $a['posts']]);
        });
    }

    /**
     * Some posts leave their topic, for a new one or for one that is there already. The first post always stays.
     * @param list<int> $posts @param int $into a topic, or 0 for a new one in $board @return int the topic they are in now
     */
    public function split(array $me, int $topic, array $posts, int $board, string $title, int $into = 0): int
    {
        $posts = array_values(array_unique($posts));
        if (!$posts) throw new HttpError(422, 'Select posts first.');
        if (count($posts) > self::SPLIT) throw new HttpError(422, number_format(self::SPLIT) . ' posts at most.');
        if ($into === $topic) throw new HttpError(422, 'The posts are already in this topic.');
        $this->ready($me);
        if (!$into) {
            if ($p = self::titleProblem($title)) throw new HttpError(422, $p);
            $this->need($me, 'topic.tools', $this->boards->open($me, $board)['id'], 'You do not moderate that board.');
        }
        return $this->db->tx(function ($db) use ($me, $topic, $posts, $board, $title, $into) {
            [$t, $to] = $into ? $this->pair($me, $topic, $into) : [$this->pair($me, $topic)[0], null];
            $places = array_values(array_unique([$t['board'], $to['board'] ?? $board]));
            if (count($db->lock('boards', $places)) !== count($places)) throw new HttpError(404, 'That board no longer exists.');
            $go = [];
            foreach (array_chunk($posts, 200) as $ids) foreach ($db->lock('posts', $ids) as $id => $p) if ($p['topic'] === $topic && !$p['hidden'] && $id !== $t['first_post']) $go[$id] = $p;
            if (count($go) !== count($posts)) throw new HttpError(409, 'Some of these posts were removed. Check your selection.');
            ksort($go);
            $first = reset($go);
            $new = $db->insert('topics', ['board' => $to['board'] ?? $board, 'title' => $to['title'] ?? $title, 'member' => $first['member'], 'name' => $first['name'], 'made' => $first['made']]);
            foreach (array_chunk(array_keys($go), 200) as $ids) $db->run('UPDATE {posts} SET topic = ? WHERE id IN ' . Db::in($ids), [$new, ...$ids]);
            $this->topics->shareReads($topic, $new);
            // a topic that was there already is only followed by those who have something in it now
            $this->follows->share($topic, $new, $to ? array_values(array_unique(array_column($go, 'member'))) : null);
            $this->alerts->divide($topic, $new, array_keys($go));
            $this->recount([$topic, $new], [], []);
            // the new one was only on the way there
            if ($to) {
                $this->pour($db->one('SELECT * FROM {topics} WHERE id = ?', [$new]), $to, $to['title']);
                $this->recount([$to['id']], [], []);
            }
            $this->recount([], $places, []);
            $this->log->add($me['id'], 'topic.split', "topic $topic", ['title' => $t['title'], 'to' => $to['title'] ?? $title, 'into' => $to['id'] ?? $new, 'n' => count($go)]);
            return $to['id'] ?? $new;
        });
    }

    /** One topic or two, locked together. Only what is there for everybody, and only in boards this person looks after. */
    private function pair(array $me, int ...$ids): array
    {
        $rows = $this->db->lock('topics', $ids);
        return array_map(function ($id) use ($me, $ids, $rows) {
            $t = isset($rows[$id]) ? $this->topics->allowed($me, $rows[$id]) : throw new HttpError(409, 'This topic was just merged. Check again.');
            $this->need($me, 'topic.tools', $t['board'], 'You do not moderate that board.');
            return $t['hidden'] ? throw new HttpError(403, "\"$t[title]\" is removed. Restore it first.") : $t;
        }, $ids);
    }

    /** Everything of the first topic goes into the second, and the first is gone. The caller counts afterwards. */
    private function pour(array $a, array $b, string $title): void
    {
        $db = $this->db;
        $this->topics->blendReads($a, $b);
        $db->run('UPDATE {posts} SET topic = ? WHERE topic = ?', [$b['id'], $a['id']]);
        $this->follows->share($a['id'], $b['id']);
        $db->delete('follows', ['kind' => 'topic', 'target' => $a['id']]);
        $this->alerts->unite($a['id'], $b['id']);
        // replies the team has not looked at yet
        $db->update('waits', ['target' => $b['id']], ['kind' => 'post', 'target' => $a['id']]);
        // what it says about itself in the news
        if ($s = $db->one('SELECT * FROM {stories} WHERE topic = ?', [$a['id']])) {
            if ($has = $db->one('SELECT * FROM {stories} WHERE topic = ?', [$b['id']])) {
                $db->delete('stories', ['id' => $s['id']]);
                $db->update('stories', ['lamp' => max($s['lamp'], $has['lamp'])] + ($s['picked'] && !$has['picked'] ? ['picked' => 1, 'at' => $s['at']] : []), ['id' => $has['id']]);
            } else $db->update('stories', ['topic' => $b['id']], ['id' => $s['id']]);
        }
        // the title belongs to the first post only. Which one that is now, recount finds out
        $this->finds->rename($a['first_post'], '');
        $this->finds->rename($b['first_post'], $title);
        $db->run('UPDATE {topics} SET title = ?, views = views + ? WHERE id = ?', [$title, $a['views'], $b['id']]);
        $db->delete('topics', ['id' => $a['id']]);
    }

    /* ---------- everything one person wrote, for the town hall ---------- */

    public const STEP = 20;

    /** What a sweep has not got to yet: topics they started, and topics of others they wrote in. */
    public function sweepLeft(int $member): int
    {
        return (int) $this->db->val('SELECT COUNT(*) FROM {topics} WHERE member = ? AND hidden = 0', [$member])
            + (int) $this->db->val('SELECT COUNT(DISTINCT p.topic) FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.member = ? AND p.hidden = 0 AND t.member <> ?', [$member, $member]);
    }

    /**
     * Hides everything a person wrote, a few topics at a time. $batch marks it, so exactly this can come back.
     * Topics they started go as a whole. A first post never goes alone.
     */
    public function sweep(array $me, int $member, int $batch, string $why): void
    {
        $left = self::STEP;
        foreach ($this->db->column('SELECT id FROM {topics} WHERE member = ? AND hidden = 0 ORDER BY id LIMIT ' . $left, [$member]) as $id) {
            $left--;
            $this->db->tx(function ($db) use ($me, $id, $batch, $why) {
                $t = $db->lock('topics', [$id])[$id] ?? null;
                if ($t && !$t['hidden']) $this->show($me, $t, false, $why, $batch);
            });
        }
        if ($left < 1) return;
        foreach ($this->db->column('SELECT DISTINCT p.topic FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.member = ? AND p.hidden = 0 AND t.member <> ? ORDER BY p.topic LIMIT ' . $left, [$member, $member]) as $id) {
            $this->some($id, 'member = ? AND hidden = 0 AND id <> ?', $member, ['hidden' => 1, 'hidden_by' => $me['id'], 'hidden_at' => now(), 'hidden_why' => $why, 'batch' => $batch], $me);
        }
    }

    public function unsweepLeft(int $batch): int
    {
        return (int) $this->db->val('SELECT COUNT(*) FROM {topics} WHERE batch = ?', [$batch]) + (int) $this->db->val('SELECT COUNT(DISTINCT topic) FROM {posts} WHERE batch = ?', [$batch]);
    }

    /** Brings back what one sweep has hidden, a few topics at a time. */
    public function unsweep(array $me, int $batch): void
    {
        if ($batch < 1) return;
        $left = self::STEP;
        foreach ($this->db->column('SELECT id FROM {topics} WHERE batch = ? ORDER BY id LIMIT ' . $left, [$batch]) as $id) {
            $left--;
            $this->db->tx(function ($db) use ($me, $id, $batch) {
                $t = $db->lock('topics', [$id])[$id] ?? null;
                if ($t && $t['batch'] === $batch) $this->show($me, $t, true);
            });
        }
        if ($left < 1) return;
        foreach ($this->db->column('SELECT DISTINCT topic FROM {posts} WHERE batch = ? ORDER BY topic LIMIT ' . $left, [$batch]) as $id) {
            $this->some($id, 'batch = ? AND id <> ?', $batch, ['hidden' => 0, 'hidden_by' => 0, 'hidden_at' => 0, 'hidden_why' => '', 'batch' => 0]);
        }
    }

    /** Changes some posts of one topic at once, never the first one. */
    private function some(int $topic, string $which, int $key, array $set, ?array $settle = null): void
    {
        $this->db->tx(function ($db) use ($topic, $which, $key, $set, $settle) {
            $t = $db->lock('topics', [$topic])[$topic] ?? null;
            if (!$t) return;
            $db->lock('boards', [$t['board']]);
            $posts = $db->all("SELECT id, member FROM {posts} WHERE topic = ? AND $which ORDER BY id", [$topic, $key, $t['first_post']]);
            foreach (array_chunk(array_column($posts, 'id'), 200) as $ids) {
                $db->lock('posts', $ids);
                $db->run('UPDATE {posts} SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ' WHERE id IN ' . Db::in($ids), [...array_values($set), ...$ids]);
                if ($settle) $db->run('UPDATE {reports} SET closed_at = ?, closed_by = ? WHERE closed_at = 0 AND letter = 0 AND post IN ' . Db::in($ids), [now(), $settle['id'], ...$ids]);
            }
            $this->recount([$topic], [$t['board']], array_map('intval', array_unique(array_column($posts, 'member'))));
        });
    }

    /** One topic, for the town hall. It is locked already. One without anything to read is a removed one and stays as it is. */
    public function again(int $topic): void { if ($this->db->val('SELECT id FROM {posts} WHERE topic = ? AND hidden = 0 LIMIT 1', [$topic])) $this->recount([$topic], [], []); }

    public function ofMember(int $member): void { $this->recount([], [], [$member]); }

    /** Counts topics, boards and members anew. The topics and boards are locked already. The posts of a member are locked before the member, the way a reply does it. */
    private function recount(array $topics, array $boards, array $members): void
    {
        foreach ($topics as $id) {
            $n = (int) $this->db->val('SELECT COUNT(*) FROM {posts} WHERE topic = ? AND hidden = 0', [$id]);
            $last = $this->db->all('SELECT id, member, name, made FROM {posts} WHERE topic = ? AND hidden = 0 ORDER BY id DESC LIMIT ' . Topics::STREET, [$id]);
            // an older post can come back or come over from another topic. Then the topic starts there
            $t = $this->db->one('SELECT title, first_post FROM {topics} WHERE id = ?', [$id]);
            $first = $this->db->one('SELECT id, member, name, made FROM {posts} WHERE topic = ? AND hidden = 0 ORDER BY id LIMIT 1', [$id]);
            if ($first['id'] !== $t['first_post']) {
                $this->db->update('topics', ['first_post' => $first['id'], 'member' => $first['member'], 'name' => $first['name'], 'made' => $first['made']], ['id' => $id]);
                $this->finds->rename($t['first_post'], '');
                $this->finds->rename($first['id'], $t['title']);
            }
            $this->db->update('topics', ['posts' => $n, 'last_post' => $last[0]['id'], 'last_at' => $last[0]['made'], 'last_member' => $last[0]['member'], 'last_name' => $last[0]['name'], 'folk' => implode(',', array_reverse(array_column($last, 'member')))], ['id' => $id]);
        }
        foreach ($boards as $id) $this->boards->recount($id);
        $members = array_unique($members);
        sort($members);
        foreach ($members as $id) {
            $n = (int) $this->db->val('SELECT COUNT(*) FROM {posts} p JOIN {topics} t ON t.id = p.topic WHERE p.member = ? AND p.hidden = 0 AND t.hidden = 0' . ($this->db->lite ? '' : ' LOCK IN SHARE MODE'), [$id]);
            $this->db->update('members', ['posts' => $n], ['id' => $id]);
        }
    }
}
