<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Town\Letters as Bag;

/** The letters of a member: the list, one talk, leaving it, and reporting a letter. */
final class Letters
{
    public function __construct(private App $app) {}

    private function me(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    private function door(): Response { say('Sign in to read your messages.'); return Response::go('/signin', ['to' => $this->app->req->path]); }

    public function all(int $page = 1): Response
    {
        $a = $this->app;
        if (!$me = $a->me()) return $this->door();
        $a->presence->here($me);
        $list = $page < 1 ? [] : $a->letters->page($me, Bag::LIST + 1, ($page - 1) * Bag::LIST);
        if (!$list && $page !== 1) return Response::go('/letters');
        return page('letters', ['title' => 'Messages', 'here' => 'letters', 'me' => $me, 'list' => array_slice($list, 0, Bag::LIST), 'more' => count($list) > Bag::LIST, 'number' => $page, 'barred' => $a->letters->barred($me), 'blocked' => $a->follows->blocked($me)]);
    }

    /** Without a page number: where the first unread letter is, or the newest one. */
    public function talk(int $id, ?int $page = null): Response
    {
        $a = $this->app;
        if (!$me = $a->me()) return $this->door();
        $t = $a->letters->open($me, $id);
        $pages = max(1, (int) ceil($t['letters'] / Bag::PAGE));
        $page ??= (int) ceil(min($t['letters'], $a->letters->place($id, $t['mine']) + 1) / Bag::PAGE);
        if ($page < 1 || $page > $pages) return Response::go("/letters/$id");
        $a->presence->here($me);
        $list = $a->letters->letters($id, Bag::PAGE, ($page - 1) * Bag::PAGE);
        if ($list) $a->letters->seen($me, $id, end($list)['id']);     // before the header counts what is new
        return page('talk', ['title' => $t['title'], 'here' => 'letters', 'me' => $me, 't' => $t, 'list' => $list, 'clips' => $a->clips->of(array_column($list, 'id'), 'letter'), 'number' => $page, 'pages' => $pages, 'closed' => $a->letters->noReply($me, $t), 'blocked' => $a->follows->blocked($me), 'now' => $a->presence->among($t['folk'])]);
    }

    /** To the page this letter is on. */
    public function one(int $id): Response
    {
        if (!$me = $this->app->me()) return $this->door();
        $l = $this->app->letters->letter($me, $id);
        $page = (int) ceil($this->app->letters->place($l['talk'], $id) / Bag::PAGE);
        return Response::go("/letters/$l[talk]/$page#l$id");
    }

    /** For the Quote button. */
    public function quote(int $id): Response
    {
        $l = $this->app->letters->letter($this->me(), $id);
        return Response::json(['text' => $this->app->markup->quote($l['name'], 0, $l['body'])]);
    }

    /** Names that start like this, while somebody fills in who should get the letter. */
    public function names(): Response
    {
        $a = $this->app;
        $me = $this->me();
        $q = \Town\Town\Members::nameKey($a->req->text('q', 40));
        if ($q === '' || !$a->can('members.see') || $a->letters->barred($me)) return Response::json([]);
        return Response::json($a->db->column("SELECT name FROM {members} WHERE state = 'active' AND id <> ? AND name_key LIKE ? ESCAPE '!' ORDER BY name_key LIMIT 6", [$me['id'], strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%']));
    }

    public function leave(int $id): Response
    {
        $this->app->letters->leave($this->me(), $id);
        say('You left the conversation.');
        return Response::go('/letters');
    }

    /* ---------- reports ---------- */

    public function reportForm(int $id, string $wrong = ''): Response
    {
        $a = $this->app;
        if (!$me = $a->me()) return $this->door();
        $l = $a->letters->letter($me, $id);
        if ($l['member'] === $me['id']) throw new HttpError(403, 'You cannot report your own message.');
        return page('report', ['title' => 'Report message', 'here' => 'letters', 'p' => $l, 'wrong' => $wrong, 'why' => $a->req->isPost() ? $a->req->text('why', 300) : '', 'action' => "/letter/$id/report", 'back' => "/letter/$id", 'lead' => 'Staff will only see this message, not the whole conversation.'], $wrong ? 422 : 200);
    }

    public function report(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $a->letters->letter($me, $id);
        $why = $a->req->text('why', 300);
        if (mb_strlen($why) < 3) return $this->reportForm($id, 'Enter a reason.');
        if (!$a->limiter->hit("report|$me[id]", 15, 3600)) throw new HttpError(429, 'Too many reports. Try again later.');
        $a->letters->report($me, $id, $why);
        say('Report sent.');
        return Response::go("/letter/$id");
    }

    public function close(int $id): Response
    {
        $this->app->letters->close($this->me(), $id);
        say('Report closed.');
        return Response::go('/reports');
    }
}
