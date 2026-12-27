<?php
namespace Town\Pages;
defined('TOWN') || exit;

use Town\Core\{HttpError, Response};
use Town\Town\Writing;

/** Writing posts: new topics, replies, changes. Only what takes a text is here, see Writer. */
final class Write extends Poster
{
    /** @return list<array{0:string,1:string}> the way back: section, board, topic */
    private static function way(array $b, ?array $t = null): array { return [["/boards#s$b[section]", $b['section_name']], [board_path($b), $b['name']], ...($t ? [[topic_path($t), $t['title']]] : [])]; }

    private function looks(int $board): string { return ($me = $this->app->me()) && $this->app->check->post($me, $board) ? 'It needs approval first.' : ''; }

    /* ---------- a new topic ---------- */

    public function topicForm(int $id): Response
    {
        $me = $this->me('start a topic');
        if ($me instanceof Response) return $me;
        $b = $this->app->boards->open($me, $id);
        if (!$this->app->can('topic.start', $id)) throw new HttpError(403, $this->why($me, 'You cannot start topics in this board.'));
        $this->board = $id;
        return $this->topicPage($b);
    }

    private function topicPage(array $b, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['title' => "New topic in $b[name]", 'crumbs' => self::way($b), 'action' => "/board/$b[id]/new", 'draft' => "board$b[id]", 'head' => 'New topic', 'subject' => $this->r->isPost() ? $this->title() : '', 'button' => 'Post topic', 'back' => board_path($b), 'looks' => $this->looks($b['id'])], $wrong, $status, $bad);
    }

    public function topic(int $id): Response
    {
        $me = $this->app->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $b = $this->app->boards->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        $this->board = $id;
        if ($this->app->stale) return $this->topicPage($b, self::STALE, 403);
        if (!$this->app->can('topic.start', $id)) return $this->topicPage($b, $this->why($me, 'You cannot start topics in this board.'), 403);
        $key = $this->key();
        $files = $this->arrived($me);
        if ($this->previews()) return $this->topicPage($b, '', $files ? 422 : 200, array_filter(['files' => $files]));
        $bad = array_filter(['subject' => Writing::titleProblem($this->title()), 'body' => $this->app->writing->bodyProblem($this->body, (bool) $this->ids), 'files' => $files]);
        if ($bad) return $this->topicPage($b, '', 422, $bad);
        try {
            $this->slow($me, $id, true);
            if ($this->app->check->post($me, $id)) { $this->app->writing->lay($me, $id, 0, $this->title(), $this->body, $key, $this->ids); return $this->queued("board$id"); }
            $p = $this->app->writing->start($me, $id, $this->title(), $this->body, $key, $this->ids);
        } catch (HttpError $e) {
            return $this->topicPage($b, $e->getMessage(), $e->status);
        }
        $this->sent("board$id");
        return Response::go("/post/$p");
    }

    /* ---------- a reply ---------- */

    public function replyForm(int $id): Response
    {
        $me = $this->me('reply');
        if ($me instanceof Response) return $me;
        $t = $this->app->topics->open($me, $id);
        if ($no = $this->app->writing->noReply($me, $t)) throw new HttpError(403, $no);
        if ($q = $this->r->int('quote')) $this->body = $this->quoted($q);
        $this->board = $t['board'];
        return $this->replyPage($t);
    }

    private function replyPage(array $t, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['title' => "Reply to $t[title]", 'crumbs' => self::way($t['place'], $t), 'action' => "/topic/$t[id]/reply", 'draft' => "topic$t[id]", 'head' => 'Your reply', 'button' => 'Post reply', 'back' => topic_path($t), 'looks' => $this->looks($t['board'])], $wrong, $status, $bad);
    }

    public function reply(int $id): Response
    {
        $me = $this->app->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $t = $this->app->topics->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        $this->board = $t['board'];
        if ($this->app->stale) return $this->replyPage($t, self::STALE, 403);
        if ($no = $this->app->writing->noReply($me, $t)) return $this->replyPage($t, $no, 403);
        $key = $this->key();
        $files = $this->arrived($me);
        if ($this->previews()) return $this->replyPage($t, '', $files ? 422 : 200, array_filter(['files' => $files]));
        if ($bad = array_filter(['body' => $this->app->writing->bodyProblem($this->body, (bool) $this->ids), 'files' => $files])) return $this->replyPage($t, '', 422, $bad);
        try {
            $this->slow($me, $t['board'], false);
            if ($this->app->check->post($me, $t['board'])) { $this->app->writing->lay($me, $t['board'], $t['id'], '', $this->body, $key, $this->ids); return $this->queued("topic$id"); }
            $p = $this->app->writing->reply($me, $t['id'], $this->body, $key, $this->ids);
        } catch (HttpError $e) {
            return $this->replyPage($t, $e->getMessage(), $e->status);
        }
        $this->sent("topic$id");
        return Response::go("/post/$p");
    }

    /** For the Quote button: the text to put into the box. */
    public function quote(int $id): Response { return Response::json(['text' => $this->quoted($id)]); }

    private function quoted(int $id): string
    {
        $p = $this->app->topics->post($this->app->me(), $id, true);
        return $this->app->markup->quote($p['name'], $id, $p['body']);
    }

    /* ---------- changing a post ---------- */

    public function editForm(int $id): Response
    {
        $me = $this->me('edit a post');
        if ($me instanceof Response) return $me;
        $p = $this->app->topics->post($me, $id);
        if (!$this->app->writing->mayEdit($me, $p)) throw new HttpError(403, 'You cannot edit this post.');
        $this->body = $p['body'];
        $clips = $this->app->clips->of([$id])[$id] ?? [];
        [$this->board, $this->post, $this->ids] = [$p['in']['board'], $id, array_column($clips, 'id')];
        return $this->editPage($p, $p['in']['title'], Writing::mark($p, $clips));
    }

    private function editPage(array $p, string $title, string $mark, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        $first = $p['in']['first_post'] === $p['id'];
        return $this->form(['title' => 'Edit post', 'crumbs' => self::way($p['in']['place'], $p['in']), 'action' => "/post/$p[id]/edit", 'draft' => '', 'head' => $p['member'] === ($this->app->me()['id'] ?? 0) ? 'Edit post' : "Edit post by $p[name]", 'button' => 'Save', 'back' => "/post/$p[id]", 'mark' => $mark] + ($first ? ['subject' => $title] : []), $wrong, $status, $bad);
    }

    public function edit(int $id): Response
    {
        $me = $this->app->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $p = $this->app->topics->post($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if (!$this->app->writing->mayEdit($me, $p)) return $this->kept('You can no longer edit this post.', 403);
        $first = $p['in']['first_post'] === $id;
        [$this->board, $this->post] = [$p['in']['board'], $id];
        $mark = $this->r->text('mark', 20);
        $again = fn (string $wrong = '', int $status = 200, array $bad = []) => $this->editPage($p, $this->title(), $mark, $wrong, $status, $bad);
        if ($this->app->stale) return $again(self::STALE, 403);
        $files = $this->arrived($me);
        if ($this->previews()) return $again('', $files ? 422 : 200, array_filter(['files' => $files]));
        $bad = array_filter(['subject' => $first ? Writing::titleProblem($this->title()) : '', 'body' => $this->app->writing->bodyProblem($this->body, (bool) $this->ids), 'files' => $files]);
        if ($bad) return $again('', 422, $bad);
        try { $this->app->writing->edit($me, $id, $this->body, $first ? $this->title() : null, $mark, isset($this->r->post['clips']) || $this->ids ? $this->ids : null); } catch (HttpError $e) { return $again($e->getMessage(), $e->status); }
        return Response::go("/post/$id");
    }

    /** Nobody types this fast. Those who keep order may. */
    private function slow(array $me, int $board, bool $topic): void
    {
        if ($this->app->can('post.tools', $board)) return;
        if (!$this->app->limiter->hit("post|$me[id]", 8, 60) || !$this->app->limiter->hit("posts|$me[id]", 120, 3600)) throw new HttpError(429, 'Too many posts. Wait a minute and try again.');
        if ($topic && !$this->app->limiter->hit("topics|$me[id]", 10, 3600)) throw new HttpError(429, 'Too many topics. Try again in an hour.');
    }
}
