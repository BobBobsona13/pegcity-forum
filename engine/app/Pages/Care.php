<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};

/** Small actions on a post or a topic: like, report, remove, and the tools for the team. */
final class Care
{
    public function __construct(private App $app) {}

    private function me(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    public function like(int $id): Response
    {
        $me = $this->me();
        if (!$this->app->limiter->hit("like|$me[id]", 60, 60)) throw new HttpError(429, 'Too many likes. Wait a minute.');
        $on = $this->app->req->raw('on') === '1';
        $n = $this->app->writing->like($me, $id, $on);
        return $this->app->req->wantsJson() ? Response::json(['on' => $on, 'likes' => $n]) : Response::go("/post/$id");
    }

    public function remove(int $id): Response
    {
        $a = $this->app;
        $p = $a->topics->post($me = $this->me(), $id);
        $a->writing->remove($me, $id, $a->req->text('why', 200));
        if ($p['in']['first_post'] === $id) { say('Topic removed.'); return Response::go(board_path($p['in']['place'])); }
        say('Post removed.');
        // the post itself is gone for most people, so go to the one before it
        $before = $a->db->val('SELECT MAX(id) FROM {posts} WHERE topic = ? AND hidden = 0 AND id < ?', [$p['topic'], $id]);
        return Response::go('/post/' . $before);
    }

    public function restore(int $id): Response
    {
        $this->app->writing->restore($this->me(), $id);
        say('Post restored.');
        return Response::go("/post/$id");
    }

    public function tools(int $id): Response
    {
        $a = $this->app;
        $r = $a->req;
        $me = $this->me();
        $t = $a->topics->open($me, $id);
        // nobody should lock or remove another topic than the one they were looking at
        if ($t['id'] !== $id) { say('That topic was merged into this one.'); return Response::go(topic_path($t)); }
        say($a->writing->tool($me, $id, $r->text('do', 20), ['title' => trim(preg_replace('/\s+/u', ' ', $r->text('subject', 400))), 'board' => $r->int('board'), 'why' => $r->text('why', 200)]));
        return Response::go(topic_path($a->topics->open($me, $id)));
    }

    /* ---------- reports ---------- */

    public function reportForm(int $id, string $wrong = ''): Response
    {
        $a = $this->app;
        $me = $a->me();
        if (!$me) { say('Sign in to report a post.'); return Response::go('/signin', ['to' => $a->req->path]); }
        $p = $a->topics->post($me, $id, true);
        if (!$a->can('post.report', $p['in']['board'])) throw new HttpError(403, 'You cannot report posts here.');
        return page('report', ['title' => 'Report post', 'action' => "/post/$id/report", 'back' => "/post/$id", 'lead' => '', 'p' => $p, 'wrong' => $wrong, 'why' => $a->req->isPost() ? $a->req->text('why', 300) : ''], $wrong ? 422 : 200);
    }

    public function report(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $why = $a->req->text('why', 300);
        if (mb_strlen($why) < 3) return $this->reportForm($id, 'Enter a reason.');
        if (!$a->limiter->hit("report|$me[id]", 15, 3600)) throw new HttpError(429, 'Too many reports. Try again later.');
        $a->writing->report($me, $id, $why);
        say('Report sent.');
        return Response::go("/post/$id");
    }

    public function reports(): Response
    {
        $a = $this->app;
        $me = $this->me();
        $boards = array_keys($a->boards->readableBy($me, 'post.tools'));
        $letters = $a->can('member.tools');
        $things = $a->can('things.tools');
        $gallery = $a->can('gallery.tools');
        if (!$boards && !$letters && !$things && !$gallery) throw new HttpError(403, 'Only staff can see reports.');
        $list = $boards ? $a->topics->reports($boards) : [];
        return page('reports', ['title' => 'Reports', 'here' => 'reports', 'waits' => $a->waits->desk($me), 'list' => $list, 'clips' => $a->clips->of(array_column($list, 'post')), 'letters' => $letters ? $a->letters->reports($me) : [], 'things' => $things ? $a->things->reports($me) : [], 'hung' => $gallery ? $a->gallery->reports() : []]);
    }

    public function close(int $id): Response
    {
        $this->app->writing->closeReports($this->me(), $id);
        say('Report closed.');
        return Response::go('/reports');
    }
}
