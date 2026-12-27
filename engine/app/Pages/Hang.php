<?php
namespace Town\Pages;
defined('TOWN') || exit;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Gallery, Hanging, Photos};

/** Forms of the gallery: a new album, more pictures, changes, and comments. Only what takes a text is here, see Writer. */
final class Hang extends Writer
{
    /** The pictures in the form, in their order: number, title, taken out? @var list<array{id:int,title:string,gone:bool}> */
    private array $tray = [];
    /** Addresses of pictures, one in each line, for those who have no scripts. */
    private string $links;
    private int $cover;
    private string $who;
    private string $names;

    public function __construct(App $app)
    {
        parent::__construct($app);
        $r = $this->r;
        $this->links = $r->text('links', 20000);
        $this->cover = $r->int('cover');
        $this->who = isset(Gallery::WHO[$r->raw('who')]) ? $r->raw('who') : 'all';
        $this->names = trim(preg_replace('/\s+/u', ' ', $r->text('names', 3000)));
        preg_match_all('/\d{1,10}/', mb_substr($r->raw('pics'), 0, 4000), $m);
        foreach (array_values(array_unique(array_map('intval', $m[0]))) as $i => $id) $this->tray[] = ['id' => $id, 'title' => trim(preg_replace('/\s+/u', ' ', $r->text("t$id", 300))), 'gone' => $r->on("x$id"), 'at' => $r->int("s$id", $i + 1)];
        // without scripts people write numbers for the order. The same number twice keeps the order it had
        usort($this->tray, fn ($a, $b) => $a['at'] <=> $b['at']);
    }

    /** What else comes back when a page is lost. */
    protected function extra(): array
    {
        $more = ['pics' => implode(',', array_column($this->tray, 'id')), 'links' => $this->links, 'cover' => $this->cover ?: '', 'who' => $this->who === 'all' ? '' : $this->who, 'names' => $this->names];
        foreach ($this->tray as $i => $t) $more += ["t$t[id]" => $t['title'], "s$t[id]" => $i + 1] + ($t['gone'] ? ["x$t[id]" => 1] : []);
        return [[], array_filter($more, fn ($v) => $v !== '')];
    }

    private static function way(?array $a = null, ?array $p = null): array { return [['/gallery', 'Gallery'], ...($a ? [[album_path($a), $a['title']]] : []), ...($p ? [["/picture/$p[id]", $p['title'] ?: 'Picture']] : [])]; }

    /* ---------- pictures that come with a form, because there are no scripts ---------- */

    /** Every line with an address becomes a loose picture. What does not work stays in the box. @return string what is wrong */
    private function linked(array $me): string
    {
        $left = []; $wrong = '';
        foreach (array_filter(array_map('trim', preg_split('/\R/u', $this->links))) as $line) {
            try {
                if (count($this->tray) >= $this->app->gallery->each()) throw new HttpError(422, 'An album holds ' . $this->app->gallery->each() . ' pictures.');
                Upload::pace($this->app, $me);
                $this->tray[] = ['id' => $this->app->hanging->link($me, $line)['id'], 'title' => '', 'gone' => false];
            } catch (HttpError $e) {
                $left[] = $line;
                $wrong = $wrong ?: $e->getMessage();
            }
        }
        $this->links = implode("\n", $left);
        return $wrong;
    }

    /** The same for files. @return list<string> what is wrong, by file */
    private function arrived(array $me): array
    {
        $f = $this->r->files['files'] ?? null;
        $wrong = [];
        if (!is_array($f) || !is_array($f['error'] ?? null)) return [];
        foreach ($f['error'] as $i => $error) {
            if ($error === UPLOAD_ERR_NO_FILE || !is_string($f['name'][$i] ?? null)) continue;
            patient(60);
            try {
                Upload::pace($this->app, $me);
                $this->tray[] = ['id' => $this->app->hanging->take($me, Photos::sent(['error' => $error, 'tmp_name' => $f['tmp_name'][$i]], $this->app->gallery->most()))['id'], 'title' => '', 'gone' => false];
            } catch (HttpError $e) {
                $wrong[] = mb_substr($f['name'][$i], 0, 60) . ': ' . $e->getMessage();
            }
        }
        return $wrong;
    }

    /** What the form needs to draw the pictures. $album: those that hang there already count as well. */
    private function hold(int $album = 0): array
    {
        $me = $this->app->me();
        $rows = array_column($this->app->gallery->loose($me, array_column($this->tray, 'id')), null, 'id') + ($album ? array_column($this->app->gallery->pictures($album), null, 'id') : []);
        $tray = [];
        foreach ($this->tray as $t) if (isset($rows[$t['id']])) $tray[] = $t + $rows[$t['id']];
        return ['tray' => array_map(fn ($t) => ['title' => $t['title']] + $t, $tray), 'cover' => $this->cover, 'links' => $this->links, 'files' => $album > 0];
    }

    /** Who it is for, as the form says. @return array{list<int>,array<string,string>} their numbers, and what is wrong */
    private function folk(array $me): array
    {
        [$ids, $no] = $this->who === 'some' ? $this->app->hanging->folk($me, $this->names) : [[], ''];
        return [$ids, array_filter(['names' => $no])];
    }

    /** What the form says about the team, for an album that these people see already. */
    private function looks(string $who = 'me', string $say = 'It needs approval first.'): string { return ($me = $this->app->me()) && $who !== 'all' && $this->app->check->album($me, 'all') ? $say : ''; }

    /** Pictures that are there and stay. */
    private function keep(): array { return array_values(array_filter($this->tray, fn ($t) => !$t['gone'])); }

    /* ---------- a new album ---------- */

    public function newForm(): Response
    {
        $me = $this->me('make an album');
        if ($me instanceof Response) return $me;
        $this->app->gallery->enter($me);
        if (!$this->app->can('gallery.hang')) throw new HttpError(403, $this->why($me, 'You cannot make albums.'));
        return $this->newPage();
    }

    private function newPage(string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'hang', 'here' => 'gallery', 'title' => 'New album', 'crumbs' => self::way(), 'action' => '/album/new', 'draft' => 'album', 'head' => 'New album', 'lead' => '', 'subject' => $this->title(), 'button' => 'Create album', 'back' => '/gallery', 'what' => 'new', 'who' => $this->who, 'names' => $this->names, 'looks' => $this->looks()] + $this->hold(), $wrong, $status, $bad);
    }

    public function make(): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        if ($a->stale) return $this->newPage(self::STALE, 403);
        if (!$a->gallery->sees($me) || !$a->can('gallery.hang')) return $this->newPage($this->why($me, 'You cannot make albums.'), 403);
        $done = function (int $id) use ($a, $me) {
            $this->sent('album');
            $w = $a->gallery->album($me, $id);
            if ($w['n'] && $w['wait']) { say('Album created. It is waiting for approval.'); return Response::go(album_path($w)); }
            say($w['n'] ? 'Album created.' : 'Album created. Now add pictures.');
            return Response::go($w['n'] ? album_path($w) : "/album/$id/add");
        };
        // the first press may have gone through, and then its pictures are not loose any more
        if ($twin = $a->hanging->twin($me, $this->nonce(), $this->title())) return $done($twin);
        if ($this->previews()) return $this->newPage();
        [$folk, $no] = $this->folk($me);
        $bad = array_filter(['links' => $this->linked($me)]) + $a->hanging->problems($this->title(), $this->body) + $no;
        if ($bad) return $this->newPage('', 422, $bad);
        try {
            if (!$a->can('gallery.tools') && !$a->limiter->hit("album|$me[id]", 20, 3600)) throw new HttpError(429, 'Too many albums. Try again in an hour.');
            return $done($a->hanging->make($me, $this->title(), $this->body, $this->keep(), $this->nonce(), $this->who, $folk));
        } catch (HttpError $e) {
            return ($twin = $a->hanging->twin($me, $this->nonce(), $this->title())) ? $done($twin) : $this->newPage($e->getMessage(), $e->status);
        }
    }

    /* ---------- more pictures ---------- */

    public function addForm(int $id): Response
    {
        $me = $this->me('add pictures');
        if ($me instanceof Response) return $me;
        $w = $this->app->gallery->album($me, $id);
        if (!$this->app->gallery->mine($me, $w)) throw new HttpError(403, 'Only the owner can add pictures.');
        return $this->addPage($w);
    }

    private function addPage(array $w, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'hang', 'here' => 'gallery', 'title' => "Add pictures to $w[title]", 'crumbs' => self::way($w), 'action' => "/album/$w[id]/add", 'draft' => '', 'head' => 'Add pictures', 'lead' => $w['title'], 'button' => 'Add pictures', 'back' => album_path($w), 'what' => 'add', 'looks' => $w['who'] === 'me' ? '' : $this->looks('', 'New pictures need approval first.'), 'room' => max(0, $this->app->gallery->each() - $w['n'])] + ['files' => true] + $this->hold(), $wrong, $status, $bad);
    }

    public function add(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $w = $a->gallery->album($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if ($a->stale) return $this->addPage($w, self::STALE, 403);
        if (!$a->gallery->mine($me, $w)) return $this->kept('Only the owner can add pictures.', 403);
        $files = $this->arrived($me);
        $links = $this->linked($me);
        if (!$this->keep()) return $this->addPage($w, '', 422, array_filter(['files' => implode("\n", $files) ?: ($links ? '' : 'Choose pictures first.'), 'links' => $links]));
        try {
            [$n, $wait] = $a->hanging->add($me, $id, $this->keep());
        } catch (HttpError $e) {
            return $this->addPage($w, $e->getMessage(), $e->status);
        }
        // those that worked hang now. Only the others come back
        if ($files || $links) { $this->tray = []; return $this->addPage($a->gallery->album($me, $id), '', 422, array_filter(['files' => implode("\n", $files), 'links' => $links])); }
        say($wait ? many($wait, 'picture', 'pictures') . ' waiting for approval.' : many($n, 'picture', 'pictures') . ' added.');
        return Response::go(album_path($w));
    }

    /* ---------- changing an album ---------- */

    public function editForm(int $id): Response
    {
        $me = $this->me('edit this album');
        if ($me instanceof Response) return $me;
        $w = $this->app->gallery->album($me, $id);
        if (!$this->app->gallery->mayChange($me, $w)) throw new HttpError(403, 'You cannot edit this album.');
        $this->body = (string) $w['about'];
        $this->cover = $w['cover'];
        // while the team looks at it, the form shows what its maker asked for
        $this->who = $this->app->gallery->wish($w);
        $this->names = in_array('some', [$w['who'], $this->who], true) ? implode(', ', array_column($this->app->gallery->folk($id), 'name')) : '';
        $this->tray = array_map(fn ($p) => ['id' => $p['id'], 'title' => $p['title'], 'gone' => false], $this->app->gallery->pictures($id));
        return $this->editPage($w, $w['title'], $this->app->hanging->mark($w));
    }

    private function editPage(array $w, string $title, string $mark, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'hang', 'here' => 'gallery', 'title' => "Edit $w[title]", 'crumbs' => self::way($w), 'action' => "/album/$w[id]/edit", 'draft' => '', 'head' => $w['member'] === ($this->app->me()['id'] ?? 0) ? 'Edit album' : "Edit album by $w[name]", 'lead' => '', 'subject' => $title, 'button' => 'Save', 'back' => album_path($w), 'mark' => $mark, 'what' => 'edit', 'album' => $w, 'own' => $own = $this->app->gallery->mine($this->app->me(), $w), 'who' => $own ? $this->who : null, 'names' => $this->names, 'looks' => $own ? $this->looks($w['who']) : ''] + ['files' => false] + $this->hold($w['id']), $wrong, $status, $bad);
    }

    public function edit(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $w = $a->gallery->album($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if (!$a->gallery->mayChange($me, $w)) return $this->kept('You can no longer edit this album.', 403);
        $mark = $this->r->text('mark', 20);
        $again = fn (string $wrong = '', int $status = 200, array $bad = []) => $this->editPage($w, $this->title(), $mark, $wrong, $status, $bad);
        if ($a->stale) return $again(self::STALE, 403);
        if ($this->previews()) return $again();
        $own = $a->gallery->mine($me, $w);
        [$folk, $no] = $own ? $this->folk($me) : [[], []];
        if ($bad = $a->hanging->problems($this->title(), $this->body) + $no) return $again('', 422, $bad);
        try { $a->hanging->edit($me, $id, $this->title(), $this->body, $this->tray, $this->cover, $mark, $own ? $this->who : null, $folk); } catch (HttpError $e) { return $again($e->getMessage(), $e->status); }
        say('Saved.' . ($own && $a->db->val('SELECT wait FROM {albums} WHERE id = ?', [$id]) ? ' The album is waiting for approval.' : ($own && $a->gallery->countWaiting($id) ? ' New pictures are waiting for approval.' : '')));
        return Response::go("/album/$id");
    }

    /* ---------- the name and the text of one picture ---------- */

    public function nameForm(int $id): Response
    {
        $me = $this->me('edit this picture');
        if ($me instanceof Response) return $me;
        $p = $this->app->gallery->picture($me, $id);
        if (!$this->app->gallery->mayChange($me, $p['in'])) throw new HttpError(403, 'You cannot edit this picture.');
        $this->body = (string) $p['about'];
        return $this->namePage($p, $p['title'], Hanging::pictureMark($p));
    }

    private function namePage(array $p, string $title, string $mark, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'hang', 'here' => 'gallery', 'title' => 'Edit picture', 'crumbs' => self::way($p['in'], $p), 'action' => "/picture/$p[id]/edit", 'draft' => '', 'head' => 'Edit picture', 'lead' => '', 'subject' => $title, 'button' => 'Save', 'back' => "/picture/$p[id]", 'mark' => $mark, 'what' => 'name', 'picture' => $p], $wrong, $status, $bad);
    }

    public function name(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $p = $a->gallery->picture($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if (!$a->gallery->mayChange($me, $p['in'])) return $this->kept('You can no longer edit this picture.', 403);
        $mark = $this->r->text('mark', 20);
        $again = fn (string $wrong = '', int $status = 200, array $bad = []) => $this->namePage($p, $this->title(), $mark, $wrong, $status, $bad);
        if ($a->stale) return $again(self::STALE, 403);
        if ($this->previews()) return $again();
        if ($bad = $a->hanging->nameProblems($this->title(), $this->body)) return $again('', 422, $bad);
        try { $a->hanging->name($me, $id, $this->title(), $this->body, $mark); } catch (HttpError $e) { return $again($e->getMessage(), $e->status); }
        say('Saved.');
        return Response::go("/picture/$id");
    }

    /* ---------- comments ---------- */

    /** For links from the sign-in page, and for a comment that needs another look. */
    public function talkForm(int $id): Response
    {
        $me = $this->me('write a comment');
        if ($me instanceof Response) return $me;
        $p = $this->app->gallery->picture($me, $id);
        if ($no = $this->app->gallery->noTalk($me, $p)) throw new HttpError(403, $no);
        return $this->talkPage($p);
    }

    private function talkPage(array $p, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'hang', 'here' => 'gallery', 'title' => 'Comment', 'crumbs' => self::way($p['in'], $p), 'action' => "/picture/$p[id]/talk", 'draft' => "picture$p[id]", 'head' => 'Your comment', 'lead' => '', 'button' => 'Post comment', 'back' => "/picture/$p[id]", 'what' => 'talk', 'picture' => $p], $wrong, $status, $bad);
    }

    public function talk(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $p = $a->gallery->picture($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if ($a->stale) return $this->talkPage($p, self::STALE, 403);
        if ($no = $a->gallery->noTalk($me, $p)) return $this->talkPage($p, $no, 403);
        if ($this->previews()) return $this->talkPage($p);
        if ($bad = $a->hanging->remarkProblem($this->body)) return $this->talkPage($p, '', 422, ['body' => $bad]);
        try {
            if (!$a->can('gallery.tools') && (!$a->limiter->hit("remark|$me[id]", 8, 60) || !$a->limiter->hit("remarks|$me[id]", 100, 3600))) throw new HttpError(429, 'Too many comments. Wait a minute and try again.');
            $r = $a->hanging->remark($me, $id, $this->body, $this->nonce());
        } catch (HttpError $e) {
            return $this->talkPage($p, $e->getMessage(), $e->status);
        }
        $this->sent("picture$id");
        return Response::go("/comment/$r");
    }

    public function remarkForm(int $id): Response
    {
        $me = $this->me('edit a comment');
        if ($me instanceof Response) return $me;
        $r = $this->app->gallery->remark($me, $id);
        if (!$this->app->gallery->mayEdit($me, $r)) throw new HttpError(403, 'You cannot edit this comment.');
        $this->body = $r['body'];
        return $this->remarkPage($r, Hanging::remarkMark($r));
    }

    private function remarkPage(array $r, string $mark, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'hang', 'here' => 'gallery', 'title' => 'Edit comment', 'crumbs' => self::way($r['of']['in'], $r['of']), 'action' => "/comment/$r[id]/edit", 'draft' => '', 'head' => $r['member'] === ($this->app->me()['id'] ?? 0) ? 'Edit comment' : "Edit comment by $r[name]", 'lead' => '', 'button' => 'Save', 'back' => "/comment/$r[id]", 'mark' => $mark, 'what' => 'talk', 'picture' => $r['of']], $wrong, $status, $bad);
    }

    public function remark(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $r = $a->gallery->remark($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if (!$a->gallery->mayEdit($me, $r)) return $this->kept('You can no longer edit this comment.', 403);
        $mark = $this->r->text('mark', 20);
        $again = fn (string $wrong = '', int $status = 200, array $bad = []) => $this->remarkPage($r, $mark, $wrong, $status, $bad);
        if ($a->stale) return $again(self::STALE, 403);
        if ($this->previews()) return $again();
        if ($bad = $a->hanging->remarkProblem($this->body)) return $again('', 422, ['body' => $bad]);
        try { $a->hanging->editRemark($me, $id, $this->body, $mark); } catch (HttpError $e) { return $again($e->getMessage(), $e->status); }
        say('Saved.');
        return Response::go("/comment/$id");
    }
}
