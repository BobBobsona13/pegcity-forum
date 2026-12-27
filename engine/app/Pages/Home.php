<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Hall\Front;
use Town\Town\News;

final class Home
{
    public function __construct(private App $app) {}

    public function ping(): Response { return Response::json(['ok' => true]); }

    public function front(): Response
    {
        $a = $this->app;
        $me = $a->me();
        $a->presence->here($me);
        return $this->home($a->blocks->plan(), ['todo' => $a->can('admin.settings') && $a->can('admin.enter') && $a->settings->get('setup') !== 'done']);
    }

    private function home(array $plan, array $with): Response
    {
        $a = $this->app;
        return page('home', $with + $a->blocks->page($a->me(), $plan, $with['still'] ?? false) + ['here' => 'home', 'me' => $a->me(), 'headline' => $a->settings->get('headline'), 'open' => $a->settings->get('join') !== 'closed']);
    }

    /** The page somebody is arranging in the town hall, as they see it, or as a member or a guest would. Nothing on it can be pressed. */
    public function trial(): Response
    {
        $a = $this->app;
        $me = $a->me() ?? throw new HttpError(401, 'You are signed out.');
        if (!$a->can('admin.enter') || !$a->can('admin.home') || !$a->session->hall()) throw new HttpError(403, 'Open the admin panel to see this page.');
        $plan = $a->blocks->trial($me);
        $as = $a->req->raw('as');
        if ($as === 'guest' || $as === 'member') $a->pose($as === 'guest' ? null : Front::stranger($me, $a->rights, $a->db));
        return $this->home($plan, ['todo' => false, 'still' => true])->with('Cache-Control', 'no-store');
    }

    /** All boards on a page of their own, whatever stands on the front page. */
    public function boards(): Response
    {
        $a = $this->app;
        $me = $a->me();
        $a->presence->here($me);
        $all = $a->boards->readableBy($me);
        $with = $a->blocks->streets($me, $a->boards->streets($me));
        return page('boards', ['title' => 'Boards', 'here' => 'boards', 'topics' => array_sum(array_column($all, 'topics')), 'posts' => array_sum(array_column($all, 'posts')), 'fresh' => $me && array_sum($with['fresh']), 'streets' => part('blocks/boards', $with + ['me' => $me, 'tag' => ''])]);
    }

    /* ---------- news ---------- */

    public function news(int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $n = $a->news->count($me);
        $pages = max(1, (int) ceil($n / News::LIST));
        if ($page < 1 || $page > $pages) return Response::go($page < 1 || $pages === 1 ? '/news' : "/news/$pages");
        $a->presence->here($me);
        $write = $a->can('news.write');
        return page('news', ['title' => 'News', 'here' => 'news', 'me' => $me, 'list' => $a->news->list($me, News::LIST, ($page - 1) * News::LIST), 'count' => $n, 'number' => $page, 'pages' => $pages, 'write' => $write, 'waits' => $write ? $a->news->countWaiting() : 0, 'feed' => $a->rights->can(null, 'town.enter')]);
    }

    /** Drafts, and what goes up by itself. Only for those who write news. */
    public function waiting(): Response
    {
        $a = $this->app;
        if (!$a->me()) return Response::go('/signin', ['to' => '/news/waiting']);
        if (!$a->can('news.write')) throw new HttpError(403, 'You cannot write news.');
        return page('waiting', ['title' => 'Drafts', 'here' => 'news', 'list' => $list = $a->news->waiting(), 'clips' => $a->clips->of(array_map(fn ($s) => -$s['id'], $list)), 'who' => $a->members->byIds(array_column($list, 'member')), 'place' => (bool) $a->settings->get('news_board')]);
    }

    public function dropStory(int $id): Response
    {
        $a = $this->app;
        if (!$a->can('news.write')) throw new HttpError(403, 'You cannot write news.');
        $a->news->drop($a->me(), $id);
        say('Draft deleted.');
        return Response::go('/news/waiting');
    }

    public function outOfNews(int $id): Response
    {
        $a = $this->app;
        if (!$a->can('news.write')) throw new HttpError(403, 'You cannot write news.');
        $a->news->out($me = $a->me(), $t = $a->topics->open($me, $id));
        say('Removed from the news.');
        return Response::go(topic_path($t));
    }

    /** For programs that watch the news. It says what a guest can read, whoever asks for it. */
    public function feed(): Response
    {
        $a = $this->app;
        if (!$a->rights->can(null, 'town.enter')) throw new HttpError(403, 'This forum is for members only.');
        $r = new Response(part('feed', ['list' => $a->news->list(null, 20)]));
        return $r->with('Content-Type', 'application/rss+xml; charset=utf-8')->with('Cache-Control', 'public, max-age=600');
    }

    public function light(): Response
    {
        $night = $this->app->req->text('light') === 'night' ? 'night' : 'day';
        cookie('town_light', $night, now() + 86400 * 365, false);
        if ($me = $this->app->me()) $this->app->db->update('members', ['light' => $night], ['id' => $me['id']]);
        return $this->app->req->wantsJson() ? Response::json(['light' => $night]) : back('/');
    }

    public function rules(): Response { return page('text', ['title' => 'Rules', 'here' => 'rules', 'text' => $this->app->settings->get('rules')]); }

    public function privacy(): Response { return page('text', ['title' => 'Privacy', 'text' => $this->app->settings->get('privacy')]); }
}
