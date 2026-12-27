<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Gallery, Hanging, Prints};

/** The gallery: the walls, one album, one picture with its comments, and everything small somebody can press there. */
final class Walls
{
    public const CROWD = 14;              // figures in front of a picture

    public function __construct(private App $app) {}

    private function me(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    /* ---------- lists ---------- */

    public function all(int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $a->gallery->enter($me);
        $a->presence->here($me);
        $sort = $a->req->text('sort', 8);
        if (!isset(Gallery::SORTS[$sort])) $sort = 'new';
        $total = $a->gallery->total($me);
        $pages = max(1, (int) ceil($total['albums'] / Gallery::WALL));
        $ask = $sort === 'new' ? [] : ['sort' => $sort];
        $to = fn (int $p) => '/gallery' . ($p > 1 ? "/$p" : '');
        if ($page < 1 || $page > $pages) return Response::go($to(max(1, min($page, $pages))), $ask);
        return page('gallery', ['title' => 'Gallery', 'here' => 'gallery', 'me' => $me, 'total' => $total, 'list' => $a->gallery->albums($me, $sort, Gallery::WALL, ($page - 1) * Gallery::WALL), 'sort' => $sort, 'ask' => $ask, 'number' => $page, 'pages' => $pages, 'to' => $to, 'hang' => $a->can('gallery.hang'),
            'own' => $me && $page === 1 && $a->can('gallery.hang') ? $a->db->all('SELECT id, title FROM {albums} WHERE member = ? AND hidden = 0 AND n = 0 ORDER BY id DESC LIMIT 3', [$me['id']]) : []]);
    }

    /** Single pictures out of every album, the newest first. */
    public function pictures(int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $a->gallery->enter($me);
        $a->presence->here($me);
        $n = Gallery::HANG;
        $list = $page < 1 || $page > 2000 ? [] : $a->gallery->latest($me, $n + 1, ($page - 1) * $n);
        if (!$list && $page !== 1) return Response::go('/gallery/pictures');
        return page('prints', ['title' => 'Newest pictures', 'here' => 'gallery', 'me' => $me, 'list' => array_slice($list, 0, $n), 'more' => count($list) > $n, 'number' => $page, 'hang' => $a->can('gallery.hang')]);
    }

    public function album(int $id, int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $w = $a->gallery->album($me, $id);
        $a->presence->here($me);
        $tools = $a->can('gallery.tools');
        $n = $w['n'] + ($tools ? $a->gallery->countRemoved($id) : 0);
        $pages = max(1, (int) ceil($n / Gallery::HANG));
        if ($page < 1 || $page > $pages) return Response::go(album_path($w, max(1, min($page, $pages))));
        if ($me) $a->alerts->readAlbum($me, $id);
        $w = $a->gallery->dress([$w])[0];
        return page('album', ['title' => $w['title'], 'here' => 'gallery', 'me' => $me, 'a' => $w, 'list' => $a->gallery->pictures($id, Gallery::HANG, ($page - 1) * Gallery::HANG, $tools), 'number' => $page, 'pages' => $pages, 'mine' => $a->gallery->mine($me, $w), 'may' => $a->gallery->mayChange($me, $w), 'tools' => $tools,
            'reports' => $a->can('gallery.report'), 'follows' => $a->follows->has($me, 'album', $id), 'others' => $w['member'] ? $a->gallery->by($me, $w['member'], 4, 0, $id) : [],
            'later' => $tools || $w['member'] === ($me['id'] ?? 0) ? $a->gallery->countWaiting($id) : 0, 'folk' => $w['who'] === 'some' && ($tools || $w['member'] === ($me['id'] ?? 0)) ? $a->gallery->folk($id) : [], 'moves' => $w['n'] && ($a->gallery->mine($me, $w) || $a->gallery->targets($me, $w))]);
    }

    /* ---------- some pictures go to another album ---------- */

    public function moveForm(int $id): Response { return $this->movePage($id, ['ids' => array_filter([$this->app->req->int('picture')]), 'where' => '', 'into' => $this->app->req->int('into'), 'subject' => '']); }

    private function movePage(int $id, array $f, array $bad = [], int $status = 200): Response
    {
        $a = $this->app;
        $me = $this->me();
        $w = $a->gallery->album($me, $id);
        $mine = $a->gallery->mine($me, $w);
        $all = $a->gallery->targets($me, $w);
        if (!$mine && !$all) throw new HttpError(403, $a->gallery->mayChange($me, $w) ? 'There is no other album to move them to.' : 'You cannot move these pictures.');
        if (!$all) $f['where'] = 'new';
        elseif (!$mine) $f['where'] = 'old';
        return page('shift', ['title' => 'Move pictures', 'here' => 'gallery', 'a' => $w, 'list' => $a->gallery->pictures($id), 'all' => $all, 'mine' => $mine, 'f' => ['where' => $f['where'] ?: 'old'] + $f, 'bad' => $bad], $status);
    }

    public function move(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $r = $a->req;
        $f = ['ids' => array_slice(array_map('intval', array_filter((array) ($r->post['p'] ?? []), fn ($x) => is_string($x) && ctype_digit($x) && strlen($x) < 11)), 0, 400), 'where' => $r->raw('where') === 'new' ? 'new' : 'old', 'into' => $r->int('into'), 'subject' => trim(preg_replace('/\s+/u', ' ', $r->text('subject', 400)))];
        $a->gallery->album($me, $id);
        $bad = $f['ids'] ? [] : ['form' => 'Select pictures first.'];
        if ($f['where'] === 'new') $bad += array_filter(['subject' => $a->hanging->problems($f['subject'], '')['subject'] ?? '']);
        elseif (!$f['into']) $bad['into'] = 'Choose an album.';
        if ($bad) return $this->movePage($id, $f, $bad, 422);
        try {
            [$to, $n] = $a->hanging->move($me, $id, $f['ids'], $f['where'] === 'new' ? 0 : $f['into'], $f['subject']);
        } catch (HttpError $e) {
            return $this->movePage($id, $f, ['form' => $e->getMessage()], $e->status);
        }
        say(many($n, 'picture', 'pictures') . ' moved.');
        return Response::go("/album/$to");
    }

    /* ---------- one picture ---------- */

    public function picture(int $id, int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $p = $a->gallery->picture($me, $id);
        $a->presence->here($me);
        $n = Gallery::REMARKS;
        $said = $page < 1 ? [] : $a->gallery->remarks($me, $id, $n + 1, ($page - 1) * $n);
        if (!$said && $page !== 1) return Response::go("/picture/$id");
        if ($me) $a->alerts->readPicture($me, $p['album'], $id);
        $at = $a->gallery->around($p);
        // the neighbours, so somebody sees where this one hangs
        $skip = max(0, min($at['at'] - 4, $at['of'] - 7));
        $p = $a->gallery->dress([$p])[0];
        return page('picture', ['title' => ($p['title'] !== '' ? $p['title'] . ', ' : ($at['at'] ? "Picture $at[at] in " : 'Picture in ')) . $p['in']['title'], 'here' => 'gallery', 'me' => $me, 'p' => $p, 'a' => $p['in'], 'at' => $at, 'near' => $at['of'] > 1 ? $a->gallery->pictures($p['album'], 7, $skip) : [],
            'crowd' => $a->gallery->crowd($me, $id, self::CROWD), 'liked' => $a->gallery->likes($me, $id), 'barred' => $a->gallery->noTalk($me, $p), 'moves' => !$p['hidden'] && ($a->gallery->mine($me, $p['in']) || $a->gallery->targets($me, $p['in'])), 'said' => array_slice($said, 0, $n), 'more' => count($said) > $n, 'number' => $page, 'mine' => $a->gallery->mine($me, $p['in']), 'may' => $a->gallery->mayChange($me, $p['in']),
            'tools' => $a->can('gallery.tools'), 'reports' => $a->can('gallery.report'), 'follows' => $a->follows->has($me, 'picture', $id), 'group' => $a->members->titles([$p['member']])[$p['member']] ?? ['title' => '', 'staff' => 0]]);
    }

    /** One comment: jumps to the page it is on. */
    public function remark(int $id): Response
    {
        $a = $this->app;
        $r = $a->gallery->remark($a->me(), $id);
        $page = $a->gallery->pageOf($a->me(), $r);
        return Response::go("/picture/$r[picture]" . ($page > 1 ? "/$page" : '') . "#c$id");
    }

    /** The picture itself. It is only there for those who may see its page, and before that for whoever sent it. */
    public function print(string $name, string $size = 'large'): Response
    {
        $a = $this->app;
        $gone = new HttpError(404, 'Picture not found.');
        $p = $a->db->one('SELECT id, album, member, wait FROM {pictures} WHERE file = ?', [$name]) ?? throw $gone;
        $mine = $p['member'] === ($a->me()['id'] ?? 0);
        if ($p['album'] && !($mine && $p['wait'])) $a->gallery->picture($a->me(), $p['id']);
        elseif (!$mine) throw $gone;
        return self::shown($a->prints->find($name, $size)) ?? throw $gone;
    }

    /** One of our own pictures. It never changes, but whether somebody may see it can, so only their browser keeps it. */
    public static function shown(string $path): ?Response
    {
        if ($path === '' || !is_file($path)) return null;
        return Response::picture($path, str_ends_with($path, '.gif') ? 'image/gif' : 'image/webp')->with('Cache-Control', 'private, max-age=31536000, immutable')->with('Content-Security-Policy', "default-src 'none'");
    }

    /* ---------- small actions ---------- */

    public function like(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        if (!$a->limiter->hit("like|$me[id]", 60, 60)) throw new HttpError(429, 'Too many likes. Wait a minute.');
        $on = $a->req->raw('on') === '1';
        $n = $a->hanging->like($me, $id, $on);
        return $a->req->wantsJson() ? Response::json(['on' => $on, 'likes' => $n, 'crowd' => part('crowd', ['crowd' => $a->gallery->crowd($me, $id, self::CROWD), 'likes' => $n, 'me' => $me])]) : Response::go("/picture/$id");
    }

    public function followAlbum(int $id): Response
    {
        $w = $this->app->gallery->album($this->me(), $id);
        return $this->follow('album', $id, album_path($w), ['Following this album.', 'Album unfollowed.']);
    }

    public function followPicture(int $id): Response
    {
        $this->app->gallery->picture($this->me(), $id);
        return $this->follow('picture', $id, "/picture/$id", ['Following this picture.', 'Picture unfollowed.']);
    }

    private function follow(string $kind, int $id, string $back, array $says): Response
    {
        $a = $this->app;
        $me = $this->me();
        if (!$a->limiter->hit("follow|$me[id]", 60, 600)) throw new HttpError(429, 'Too many clicks. Wait a few minutes.');
        $on = $a->req->raw('on') === '1';
        $a->follows->set($me, $kind, $id, $on);
        if ($a->req->wantsJson()) return Response::json(['on' => $on]);
        say($says[$on ? 0 : 1]);
        return Response::go($back);
    }

    public function albumTools(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $tools = $a->can('gallery.tools');
        match ($a->req->text('do', 20)) { 'remove' => $a->hanging->remove($me, $id, $a->req->text('why', 200)), 'restore' => $a->hanging->restore($me, $id), default => throw new HttpError(404, 'Unknown action.') };
        $back = $a->req->raw('do') === 'restore';
        say($back ? 'Album restored.' : 'Album removed.');
        return $back || $tools ? Response::go("/album/$id") : Response::go('/gallery');
    }

    public function pictureTools(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $do = $a->req->text('do', 20);
        if ($do === 'cover') { $album = $a->hanging->cover($me, $id); say('Cover changed.'); return Response::go("/album/$album"); }
        if ($do !== 'remove' && $do !== 'restore') throw new HttpError(404, 'Unknown action.');
        $p = $a->hanging->showPicture($me, $id, $do === 'restore', $a->req->text('why', 200));
        $tools = $a->can('gallery.tools');
        say($do === 'restore' ? 'Picture restored.' : 'Picture removed.');
        return Response::go($do === 'restore' || $tools ? "/picture/$id" : "/album/$p[album]");
    }

    public function hideRemark(int $id): Response { return $this->showRemarkAs($id, false); }

    public function showRemark(int $id): Response { return $this->showRemarkAs($id, true); }

    private function showRemarkAs(int $id, bool $on): Response
    {
        $p = $this->app->hanging->showRemark($this->me(), $id, $on, $this->app->req->text('why', 200));
        say($on ? 'Comment restored.' : 'Comment removed.');
        return Response::go($on ? "/comment/$id" : "/picture/$p#comments");
    }

    /* ---------- reports ---------- */

    public function reportAlbum(int $id, string $wrong = ''): Response { $w = $this->app->gallery->album($this->app->me(), $id); return $this->complain('album', $id, $w['name'], "$w[title]. " . $w['about'], $wrong); }

    public function reportPicture(int $id, string $wrong = ''): Response { $p = $this->app->gallery->picture($this->app->me(), $id); return $this->complain('picture', $id, $p['name'], ($p['title'] ?: "Picture in {$p['in']['title']}") . '. ' . $p['about'], $wrong); }

    public function reportRemark(int $id, string $wrong = ''): Response { $r = $this->app->gallery->remark($this->app->me(), $id); return $this->complain('comment', $id, $r['name'], $r['body'], $wrong); }

    private function complain(string $what, int $id, string $name, string $body, string $wrong): Response
    {
        $a = $this->app;
        if (!$a->me()) { say('Sign in to report.'); return Response::go('/signin', ['to' => $a->req->path]); }
        if (!$a->can('gallery.report')) throw new HttpError(403, 'You cannot report here.');
        return page('report', ['title' => "Report $what", 'action' => "/$what/$id/report", 'back' => "/$what/$id", 'lead' => '', 'p' => ['name' => $name, 'body' => $body], 'wrong' => $wrong, 'why' => $a->req->isPost() ? $a->req->text('why', 300) : ''], $wrong ? 422 : 200);
    }

    public function tellAlbum(int $id): Response { return $this->tell('album', $id, $this->reportAlbum(...)); }

    public function tellPicture(int $id): Response { return $this->tell('picture', $id, $this->reportPicture(...)); }

    public function tellRemark(int $id): Response { return $this->tell('comment', $id, $this->reportRemark(...)); }

    private function tell(string $what, int $id, \Closure $form): Response
    {
        $a = $this->app;
        $me = $this->me();
        $why = $a->req->text('why', 300);
        if (mb_strlen($why) < 3) return $form($id, 'Enter a reason.');
        if (!$a->limiter->hit("report|$me[id]", 15, 3600)) throw new HttpError(429, 'Too many reports. Try again later.');
        $a->hanging->report($me, $what === 'comment' ? 'remark' : $what, $id, $why);
        say('Report sent.');
        return Response::go("/$what/$id");
    }

    public function close(string $what, int $id): Response
    {
        $this->app->hanging->closeReports($this->me(), $what === 'comment' ? 'remark' : $what, $id);
        say('Report closed.');
        return Response::go('/reports');
    }
}
