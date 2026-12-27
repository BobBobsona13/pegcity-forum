<?php
namespace Town\Pages;
defined('TOWN') || exit;

use Town\Core\{HttpError, Response};
use Town\Town\Letters as Bag;

/** Writing letters. Only what takes a text is here, see Writer. */
final class Letter extends Poster
{
    protected function adds(): bool { return $this->app->letters->files($this->app->me()); }

    public function newForm(): Response
    {
        $me = $this->me('write a message');
        if ($me instanceof Response) return $me;
        if ($no = $this->app->letters->barred($me)) throw new HttpError(403, $no);
        $m = ($id = $this->r->int('to')) ? $this->app->members->byId($id) : null;
        return $this->newPage($m && $m['state'] === 'active' && $this->app->can('members.see') ? $m['name'] : '');
    }

    private function newPage(string $to, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        $a = $this->app;
        $me = $a->me();
        $near = array_values(array_filter($a->follows->folk($me['id'], 24), fn ($m) => $a->letters->refuse($me, $m) === ''));
        return $this->form(['title' => 'New message', 'here' => 'letters', 'crumbs' => [['/letters', 'Messages']], 'action' => '/letters/new', 'draft' => 'letter', 'head' => 'New message', 'to' => $to, 'near' => array_slice($near, 0, 8), 'subject' => $this->r->isPost() ? $this->title() : '', 'button' => 'Send', 'back' => '/letters'], $wrong, $status, $bad);
    }

    public function start(): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        $to = $this->to();
        if ($a->stale) return $this->newPage($to, self::STALE, 403);
        if ($no = $a->letters->barred($me)) return $this->newPage($to, $no, 403);
        $key = $this->key();
        $files = $this->arrived($me);
        if ($this->previews()) return $this->newPage($to, '', $files ? 422 : 200, array_filter(['files' => $files]));
        // trying out names has a limit of its own
        if (!$this->calm($me, 'tries', 60)) return $this->newPage($to, 'Too many messages. Wait a while and try again.', 429);
        [$folk, $no] = $a->letters->people($me, $to);
        if ($bad = array_filter(['to' => $no, 'subject' => Bag::titleProblem($this->title()), 'body' => $a->writing->bodyProblem($this->body, (bool) $this->ids), 'files' => $files])) return $this->newPage($to, '', 422, $bad);
        if (!$this->calm($me, 'talks', 10) || !$this->calm($me, 'letters', 60)) return $this->newPage($to, 'Too many messages. Try again in an hour.', 429);
        try { $l = $a->letters->start($me, $folk, $this->title(), $this->body, $key, $this->ids); } catch (HttpError $e) { return $this->newPage($to, $e->getMessage(), $e->status); }
        $this->sent('letter');
        return Response::go("/letter/$l");
    }

    /* ---------- an answer ---------- */

    public function replyForm(int $id): Response
    {
        $me = $this->me('read your messages');
        if ($me instanceof Response) return $me;
        $t = $this->app->letters->open($me, $id);
        if ($no = $this->app->letters->noReply($me, $t)) throw new HttpError(403, $no);
        if ($q = $this->r->int('quote')) {
            $l = $this->app->letters->letter($me, $q);
            $this->body = $this->app->markup->quote($l['name'], 0, $l['body']);
        }
        return $this->replyPage($t);
    }

    private function replyPage(array $t, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['title' => "Reply to $t[title]", 'here' => 'letters', 'crumbs' => [['/letters', 'Messages'], ["/letters/$t[id]", $t['title']]], 'action' => "/letters/$t[id]/reply", 'draft' => "talk$t[id]", 'head' => 'Your reply', 'button' => 'Send', 'back' => "/letters/$t[id]"], $wrong, $status, $bad);
    }

    public function reply(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $t = $a->letters->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if ($a->stale) return $this->replyPage($t, self::STALE, 403);
        if ($no = $a->letters->noReply($me, $t)) return $this->replyPage($t, $no, 403);
        $key = $this->key();
        $files = $this->arrived($me);
        if ($this->previews()) return $this->replyPage($t, '', $files ? 422 : 200, array_filter(['files' => $files]));
        if ($bad = array_filter(['body' => $a->writing->bodyProblem($this->body, (bool) $this->ids), 'files' => $files])) return $this->replyPage($t, '', 422, $bad);
        if (!$this->calm($me, 'letters', 60)) return $this->replyPage($t, 'Too many messages. Try again in an hour.', 429);
        try { $l = $a->letters->write($me, $id, $this->body, $key, $this->ids); } catch (HttpError $e) { return $this->replyPage($t, $e->getMessage(), $e->status); }
        $this->sent("talk$id");
        return Response::go("/letter/$l");
    }

    private function calm(array $me, string $what, int $most): bool { return $this->app->can('member.tools') || $this->app->limiter->hit("$what|$me[id]", $most, 3600); }
}
