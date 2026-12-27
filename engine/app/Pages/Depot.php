<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Photos, Shots, Things};

/** Resources: the shelves, one thing and its versions, fetching, and everything small somebody can press there. */
final class Depot
{
    public function __construct(private App $app) {}

    private function me(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    /* ---------- lists ---------- */

    public function all(int $page = 1): Response { return $this->rows(null, $page); }

    public function shelf(int $id, int $page = 1): Response
    {
        $this->app->things->enter($this->app->me());
        return $this->rows($this->app->things->shelf($this->app->me(), $id), $page);
    }

    private function rows(?array $shelf, int $page): Response
    {
        $a = $this->app;
        $me = $a->me();
        $a->things->enter($me);
        $a->presence->here($me);
        $sort = $a->req->text('sort', 8);
        if (!isset(Things::SORTS[$sort])) $sort = 'new';
        $n = $shelf['n'] ?? $a->things->total($me);
        $pages = max(1, (int) ceil($n / Things::LIST));
        $ask = $sort === 'new' ? [] : ['sort' => $sort];
        $to = fn (int $p) => ($shelf ? shelf_path($shelf) : '/resources') . ($p > 1 ? "/$p" : '');
        if ($page < 1 || $page > $pages) return Response::go($to(max(1, min($page, $pages))), $ask);
        return page('depot', ['title' => $shelf['name'] ?? 'Resources', 'here' => 'resources', 'me' => $me, 'shelf' => $shelf, 'shelves' => $a->things->within($me), 'n' => $n, 'list' => $a->things->on($me, $shelf['id'] ?? 0, $sort, Things::LIST, ($page - 1) * Things::LIST),
            'picked' => !$shelf && $page === 1 && $sort === 'new' ? $a->things->picked($me, 3) : [], 'makers' => $shelf && $a->can('members.see') ? $a->things->makers($shelf['id'], 3) : [], 'sort' => $sort, 'ask' => $ask, 'number' => $page, 'pages' => $pages, 'to' => $to, 'share' => $shelf ? $a->things->mayPut($me, $shelf['id']) : (bool) $a->things->targets($me)]);
    }

    /* ---------- one thing ---------- */

    public function one(int $id, int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $t = $a->things->open($me, $id);
        $a->presence->here($me);
        $reviews = $page < 1 ? [] : $a->things->reviews($me, $id, Things::REVIEWS + 1, ($page - 1) * Things::REVIEWS);
        if (!$reviews && $page !== 1) return Response::go(thing_path($t));
        if ($me) $a->alerts->readThing($me, $id);
        $t = $a->things->dress([$t])[0];
        return page('thing', ['title' => $t['title'], 'here' => 'resources', 'me' => $me, 't' => $t, 'issues' => $a->things->issues($id), 'shots' => $a->things->shots($id), 'spread' => $a->things->spread($id), 'reviews' => array_slice($reviews, 0, Things::REVIEWS), 'more' => count($reviews) > Things::REVIEWS, 'number' => $page,
            'later' => $a->can('things.tools') || $t['member'] === ($me['id'] ?? 0) ? $a->db->all('SELECT id, number, wait FROM {issues} WHERE thing = ? AND wait > 0 AND wait <> ? ORDER BY id', [$id, $t['wait'] ?: -1]) : [], 'mine' => $a->things->mine($me, $t), 'may' => $a->things->mayChange($me, $t), 'tools' => $a->can('things.tools'), 'gets' => $a->can('things.get', $t['shelf']), 'reports' => $a->can('things.report'), 'said' => $a->things->myRating($me, $id), 'barred' => $a->things->noRate($me, $t), 'had' => $a->things->had($me, $id),
            'follows' => $a->follows->has($me, 'thing', $id), 'others' => $t['member'] ? $a->things->by($me, $t['member'], 3, 0, $id) : [], 'group' => $a->members->titles([$t['member']])[$t['member']] ?? ['title' => '', 'staff' => 0]]);
    }

    /** The file itself, or the way to the other site. */
    public function get(int $id, int $issue = 0): Response
    {
        $a = $this->app;
        $me = $a->me();
        $t = $a->things->open($me, $id);
        if (!$a->can('things.get', $t['shelf'])) {
            if ($me) throw new HttpError(403, $a->can('things.get') ? 'You cannot download from this category.' : 'You cannot download files.');
            say('Sign in to download files.');
            return Response::go('/signin', ['to' => thing_path($t)]);
        }
        $i = $a->things->issue($me, $t, $issue);
        $path = $i['file'] !== '' ? $a->files->path($i['file']) : '';
        if ($path !== '' && !is_file($path)) throw new HttpError(404, 'This file is missing on the server.');
        $bot = $a->req->agent() === '' || preg_match('/bot|crawl|spider|slurp|preview/i', $a->req->agent());
        if ($a->req->method !== 'HEAD' && ($me || !$bot) && !$i['wait'] && !$t['wait']) $a->sharing->got($me, $i, $me ? "m$me[id]" : 'g' . substr($a->seal('get|' . gmdate('Y-m-d', now()) . '|' . $a->req->net() . '|' . $a->req->agent()), 0, 62));
        return $path === '' ? Response::away($i['link']) : Response::file($path, $i['file_name'], $i['hash'], $a->req->server['HTTP_RANGE'] ?? '', $a->req->server['HTTP_IF_RANGE'] ?? '');
    }

    /** A picture is only there for those who may see what it belongs to. */
    public function shot(string $name, string $size = ''): Response
    {
        $a = $this->app;
        $gone = new HttpError(404, 'Picture not found.');
        $s = $a->db->one('SELECT thing, member FROM {shots} WHERE name = ?', [$name]) ?? throw $gone;
        $mine = $s['member'] === ($a->me()['id'] ?? 0);
        // while the team looks at it, whoever made it still sees what they sent
        if ($s['thing'] && !($mine && $a->db->val('SELECT 1 FROM {things} WHERE id = ? AND wait > 0', [$s['thing']]))) $a->things->open($a->me(), $s['thing']);
        elseif (!$mine) throw $gone;
        return (new Response($a->shots->read($name, $size === 'small') ?? throw $gone))->with('Content-Type', 'image/webp')->with('Cache-Control', 'private, max-age=31536000, immutable')->with('Content-Security-Policy', "default-src 'none'");
    }

    /* ---------- small actions ---------- */

    public function follow(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $t = $a->things->open($me, $id);
        if (!$a->limiter->hit("follow|$me[id]", 60, 600)) throw new HttpError(429, 'Too many clicks. Wait a few minutes.');
        $on = $a->req->raw('on') === '1';
        $a->follows->set($me, 'thing', $id, $on);
        if ($a->req->wantsJson()) return Response::json(['on' => $on]);
        say($on ? 'Following.' : 'Unfollowed.');
        return Response::go(thing_path($t));
    }

    public function tools(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $do = $a->req->text('do', 20);
        match ($do) {
            'pick', 'unpick' => $a->sharing->pick($me, $id, $do === 'pick'),
            'remove' => $a->sharing->remove($me, $id, $a->req->text('why', 200)),
            'restore' => $a->sharing->restore($me, $id),
            default => throw new HttpError(404, 'Unknown action.'),
        };
        say(match ($do) { 'pick' => 'Featured.', 'unpick' => 'No longer featured.', 'restore' => 'Restored.', default => 'Removed.' });
        return $do === 'remove' && !$a->can('things.tools') ? Response::go('/resources') : Response::go(thing_path($a->things->open($me, $id)));
    }

    public function dropIssue(int $id, int $issue): Response
    {
        $this->app->sharing->dropIssue($this->me(), $id, $issue);
        say('Version deleted.');
        return Response::go("/resource/$id#versions");
    }

    public function unrate(int $id): Response
    {
        $this->app->sharing->unrate($this->me(), $id);
        say('Review deleted.');
        return Response::go("/resource/$id#reviews");
    }

    public function hideReview(int $id): Response { return $this->showReviewAs($id, false); }

    public function showReview(int $id): Response { return $this->showReviewAs($id, true); }

    private function showReviewAs(int $id, bool $on): Response
    {
        $t = $this->app->sharing->showRating($this->me(), $id, $on, $this->app->req->text('why', 200));
        say($on ? 'Review restored.' : 'Review removed.');
        return Response::go("/resource/$t#reviews");
    }

    /** One review: jumps to the page it is on. */
    public function review(int $id): Response
    {
        $a = $this->app;
        $r = $a->things->rating($a->me(), $id);
        $page = intdiv((int) $a->db->val('SELECT COUNT(*) FROM {ratings} WHERE thing = ? AND id > ?' . ($a->can('things.tools') ? '' : ' AND hidden = 0'), [$r['thing'], $id]), Things::REVIEWS) + 1;
        return Response::go(thing_path($r['of']) . ($page > 1 ? "/reviews/$page" : '') . "#r$id");
    }

    /* ---------- pictures, for the page that changes a thing ---------- */

    public function addShot(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        if (!$a->things->mayChange($me, $a->things->open($me, $id))) throw new HttpError(403, 'You cannot edit this.');
        if (!$a->limiter->hit("shot|$me[id]", 80, 3600)) throw new HttpError(429, 'Too many pictures. Try again in an hour.');
        $p = $a->sharing->addShot($me, $id, Photos::sent($a->req->files['shot'] ?? null, Shots::MOST));
        if ($a->req->wantsJson()) return Response::json(['name' => $p['name'], 'src' => url("/shot/$p[name]/small")]);
        say('Picture added.');
        return Response::go("/resource/$id/edit#pictures");
    }

    public function dropShot(string $name): Response { return $this->afterShot($this->app->sharing->dropShot($this->me(), $name)); }

    public function firstShot(string $name): Response { return $this->afterShot($this->app->sharing->firstShot($this->me(), $name)); }

    private function afterShot(int $thing): Response { return $this->app->req->wantsJson() ? Response::json(['ok' => true]) : Response::go($thing ? "/resource/$thing/edit#pictures" : '/resources'); }

    /* ---------- reports ---------- */

    public function reportForm(int $id, string $wrong = ''): Response { return $this->complain($this->app->things->open($this->app->me(), $id), null, $wrong); }

    public function reviewReportForm(int $id, string $wrong = ''): Response { $r = $this->app->things->rating($this->app->me(), $id); return $this->complain($r['of'], $r, $wrong); }

    private function complain(array $t, ?array $r, string $wrong): Response
    {
        $a = $this->app;
        if (!$a->me()) { say('Sign in to report.'); return Response::go('/signin', ['to' => $a->req->path]); }
        if (!$a->can('things.report')) throw new HttpError(403, 'You cannot report here.');
        return page('report', ['title' => $r ? 'Report review' : 'Report resource', 'action' => $r ? "/review/$r[id]/report" : "/resource/$t[id]/report", 'back' => $r ? "/review/$r[id]" : thing_path($t), 'lead' => '',
            'p' => $r ? ['name' => $r['name'], 'body' => (string) $r['body']] : ['name' => $t['name'], 'body' => "$t[title]. $t[line]"], 'wrong' => $wrong, 'why' => $a->req->isPost() ? $a->req->text('why', 300) : ''], $wrong ? 422 : 200);
    }

    public function report(int $id): Response { return $this->tell($id, 0); }

    public function reviewReport(int $id): Response { return $this->tell(0, $id); }

    private function tell(int $thing, int $rating): Response
    {
        $a = $this->app;
        $me = $this->me();
        $why = $a->req->text('why', 300);
        if (mb_strlen($why) < 3) return $rating ? $this->reviewReportForm($rating, 'Enter a reason.') : $this->reportForm($thing, 'Enter a reason.');
        if (!$a->limiter->hit("report|$me[id]", 15, 3600)) throw new HttpError(429, 'Too many reports. Try again later.');
        $a->sharing->report($me, $thing, $rating, $why);
        say('Report sent.');
        return Response::go($rating ? "/review/$rating" : "/resource/$thing");
    }

    public function close(int $id, int $rating = 0): Response
    {
        $this->app->sharing->closeReports($this->me(), $id, $rating);
        say('Report closed.');
        return Response::go('/reports');
    }
}
