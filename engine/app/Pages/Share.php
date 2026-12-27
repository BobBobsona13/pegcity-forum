<?php
namespace Town\Pages;
defined('TOWN') || exit;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Sharing, Things};

/** Forms for shared things: a new one, a change, a new version, a review and an answer. Only what takes a text is here, see Writer. */
final class Share extends Writer
{
    /** Everything the form has besides the title and the text. */
    private array $f;

    public function __construct(App $app)
    {
        parent::__construct($app);
        $r = $this->r;
        $hex = fn (string $s, int $n) => preg_match("/^[a-f0-9]{{$n}}$/D", $s) ? $s : '';
        $this->f = [
            'kind' => $r->raw('kind') === 'link' ? 'link' : 'file', 'shelf' => $r->int('shelf'), 'line' => Sharing::line($r->text('line', 400)), 'terms' => $r->text('terms', 10) ?: 'free', 'number' => Sharing::line($r->text('number', 60)),
            'link' => $r->text('link', 600), 'upload' => $hex($r->raw('upload'), 40), 'shots' => array_values(array_filter(array_map(fn ($s) => $hex($s, 32), explode(',', $r->text('shots', 600))))), 'stars' => $r->int('stars'),
        ];
    }

    /** What else comes back when a page is lost. */
    protected function extra(): array
    {
        $f = $this->f;
        return [array_filter(['line' => ['Summary', $f['line']], 'link' => ['Link', $f['link']], 'number' => ['Version', $f['number']]], fn ($x) => $x[1] !== ''), array_filter(['kind' => $f['kind'], 'shelf' => $f['shelf'], 'terms' => $f['terms'], 'upload' => $f['upload'], 'shots' => implode(',', $f['shots']), 'stars' => $f['stars']])];
    }

    private static function way(?array $t = null): array { return [['/resources', 'Resources'], ...($t ? [[shelf_path(['id' => $t['shelf'], 'name' => $t['shelf_name']]), $t['shelf_name']], [thing_path($t), $t['title']]] : [])]; }

    private function fields(): array { return $this->f + ['title' => $this->title(), 'body' => $this->body]; }

    /** A file that came with the form itself, because there are no scripts. It stays when something else is wrong. */
    private function arrived(array $me): string
    {
        if ($this->f['kind'] !== 'file' || ($this->r->files['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
        try {
            if ($this->f['upload'] !== '') { try { $this->app->uploads->drop($me, $this->f['upload']); } catch (HttpError) {} }
            $this->f['upload'] = '';
            $this->f['upload'] = $this->app->uploads->whole($me, $this->r->files['file'])['token'];
            return '';
        } catch (HttpError $e) {
            return $e->getMessage();
        }
    }

    /** @return array<string,string> what is wrong with the file or the link, and the number of the version */
    private function cargo(array $me, string $file): array
    {
        $f = &$this->f;
        if ($f['number'] === '') $f['number'] = '1.0';
        if ($f['kind'] === 'link') {
            $f['upload'] = '';
            $link = $f['link'] !== '' && !preg_match('~^[a-z][a-z0-9+.-]*:~i', $f['link']) ? "https://$f[link]" : $f['link'];
            $whole = $this->app->sharing->address($link);
            if ($whole !== '') $f['link'] = $whole;
        } else $f['link'] = '';
        return array_filter([
            'link' => $f['kind'] === 'link' && ($whole ?? '') === '' ? ($f['link'] === '' ? 'Enter a link.' : 'Invalid link. It must start with https://') : '',
            'file' => $f['kind'] === 'file' ? ($file ?: ($this->app->uploads->finished($me, $f['upload']) ? '' : 'Choose a file first.')) : '',
            'number' => Sharing::numberProblem($f['number']),
        ]);
    }

    /** What both forms with a file need to draw it. */
    private function hold(): array
    {
        $me = $this->app->me();
        return ['f' => $this->f, 'held' => $me ? $this->app->uploads->finished($me, $this->f['upload']) : null];
    }

    /* ---------- something new ---------- */

    public function newForm(): Response
    {
        $me = $this->me('add a resource');
        if ($me instanceof Response) return $me;
        $this->app->things->enter($me);
        if (!$this->app->things->targets($me)) throw new HttpError(403, $this->why($me, 'You cannot add resources.'));
        if ($this->f['number'] === '') $this->f['number'] = '1.0';
        return $this->sharePage();
    }

    private function sharePage(string $wrong = '', int $status = 200, array $bad = []): Response
    {
        $loose = $this->f['shots'] ? $this->app->db->all('SELECT * FROM {shots} WHERE thing = 0 AND member = ? AND name IN ' . \Town\Core\Db::in($this->f['shots']), [$this->app->me()['id'] ?? 0, ...$this->f['shots']]) : [];
        $me = $this->app->me();
        $all = $this->app->things->targets($me);
        $first = $me ? array_filter($all, fn ($s) => $this->app->check->thing($me, $s['id'])) : [];
        $looks = $first ? (count($first) === count($all) ? 'It needs approval first.' : 'Needs approval in: ' . implode(', ', array_column($first, 'name')) . '.') : '';
        return $this->form(['looks' => $looks, 'view' => 'share', 'here' => 'resources', 'title' => 'Add resource', 'crumbs' => self::way(), 'action' => '/resource/new', 'draft' => 'resource', 'head' => 'Add resource', 'subject' => $this->title(), 'button' => 'Publish', 'back' => '/resources', 'new' => true, 'shelves' => $all, 'shots' => $loose] + $this->hold(), $wrong, $status, $bad);
    }

    public function share(): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        if ($a->stale) return $this->sharePage(self::STALE, 403);
        if (!$a->things->targets($me)) return $this->sharePage($this->why($me, 'You cannot add resources.'), 403);
        $done = function (int $id = 0) use ($a, $me) {
            $id = $id ?: $a->sharing->twin($me, $this->nonce(), $this->title());
            if ($a->db->val('SELECT wait FROM {things} WHERE id = ?', [$id])) return $this->queued('resource');
            $this->sent('resource');
            say('Resource published.');
            return Response::go(thing_path($a->things->open($me, $id)));
        };
        if ($a->sharing->twin($me, $this->nonce(), $this->title())) return $done();
        $file = $this->arrived($me);
        if ($this->previews()) return $this->sharePage();
        $bad = $a->sharing->problems($me, $this->fields()) + $this->cargo($me, $file);
        if ($bad) return $a->sharing->twin($me, $this->nonce(), $this->title()) ? $done() : $this->sharePage('', 422, $bad);
        try {
            if (!$a->can('things.tools') && !$a->limiter->hit("share|$me[id]", 20, 3600)) throw new HttpError(429, 'Too many resources. Try again in an hour.');
            $id = $a->sharing->share($me, $this->fields(), $this->nonce());
        } catch (HttpError $e) {
            return $a->sharing->twin($me, $this->nonce(), $this->title()) ? $done() : $this->sharePage($e->getMessage(), $e->status);
        }
        return $done($id);
    }

    /* ---------- changing ---------- */

    public function editForm(int $id): Response
    {
        $me = $this->me('edit this');
        if ($me instanceof Response) return $me;
        $t = $this->app->things->open($me, $id);
        if (!$this->app->things->mayChange($me, $t)) throw new HttpError(403, 'You cannot edit this.');
        $this->f = ['shelf' => $t['shelf'], 'line' => $t['line'], 'terms' => $t['terms']] + $this->f;
        $this->body = $t['body'];
        return $this->editPage($t, $t['title'], Sharing::mark($t));
    }

    private function editPage(array $t, string $title, string $mark, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'share', 'here' => 'resources', 'title' => "Edit $t[title]", 'crumbs' => self::way($t), 'action' => "/resource/$t[id]/edit", 'draft' => '', 'head' => $t['member'] === ($this->app->me()['id'] ?? 0) ? 'Edit resource' : "Edit resource by $t[name]", 'subject' => $title, 'button' => 'Save', 'back' => thing_path($t), 'mark' => $mark, 'new' => false, 'thing' => $t, 'shelves' => $this->app->things->targets($this->app->me(), $t), 'shots' => $this->app->things->shots($t['id']), 'mine' => $this->app->things->mine($this->app->me(), $t), 'issues' => $this->app->things->issues($t['id'])] + $this->hold(), $wrong, $status, $bad);
    }

    public function edit(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $t = $a->things->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if (!$a->things->mayChange($me, $t)) return $this->kept('You can no longer edit this.', 403);
        $mark = $this->r->text('mark', 20);
        $again = fn (string $wrong = '', int $status = 200, array $bad = []) => $this->editPage($t, $this->title(), $mark, $wrong, $status, $bad);
        if ($a->stale) return $again(self::STALE, 403);
        if ($this->previews()) return $again();
        if ($bad = $a->sharing->problems($me, $this->fields(), $t)) return $again('', 422, $bad);
        try { $a->sharing->edit($me, $id, $this->fields(), $mark); } catch (HttpError $e) { return $again($e->getMessage(), $e->status); }
        say('Saved.');
        return Response::go(thing_path($a->things->open($me, $id)));
    }

    /* ---------- a new version ---------- */

    public function issueForm(int $id): Response
    {
        $me = $this->me('add a version');
        if ($me instanceof Response) return $me;
        $t = $this->app->things->open($me, $id);
        if (!$this->app->things->mine($me, $t)) throw new HttpError(403, 'Only the owner can add a version.');
        $this->f['kind'] = $t['link'] !== '' ? 'link' : 'file';
        if ($t['link'] !== '') $this->f['link'] = $t['link'];
        return $this->issuePage($t);
    }

    private function issuePage(array $t, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'share', 'here' => 'resources', 'title' => "New version of $t[title]", 'crumbs' => self::way($t), 'action' => "/resource/$t[id]/version", 'draft' => "version$t[id]", 'head' => 'New version', 'button' => 'Publish', 'back' => thing_path($t), 'new' => null, 'thing' => $t, 'looks' => ($me = $this->app->me()) && $this->app->check->thing($me, $t['shelf']) ? 'It needs approval first.' : ''] + $this->hold(), $wrong, $status, $bad);
    }

    public function issue(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $t = $a->things->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if (!$a->things->mine($me, $t)) return $this->kept('Only the owner can add a version.', 403);
        if ($a->stale) return $this->issuePage($t, self::STALE, 403);
        $file = $this->arrived($me);
        if ($this->previews()) return $this->issuePage($t);
        $empty = $this->f['number'] === '';
        $bad = $this->cargo($me, $file);
        $done = function () use ($a, $t, $id) { if ($a->db->val('SELECT wait FROM {issues} WHERE thing = ? AND number = ?', [$id, $this->f['number']])) return $this->queued("version$id"); $this->sent("version$id"); say('New version published.'); return Response::go(thing_path($t)); };
        $twice = fn () => $a->sharing->came($me, $id, ['notes' => $this->body] + $this->fields());
        if (!$empty && $twice()) return $done();
        if ($empty) { $this->f['number'] = ''; $bad['number'] = "Enter a version. The current one is $t[number]."; }
        if (mb_strlen($this->body) > 5000) $bad['body'] = '5,000 characters at most.';
        if ($bad) return $this->issuePage($t, '', 422, $bad);
        try {
            if (!$a->limiter->hit("share|$me[id]", 20, 3600)) throw new HttpError(429, 'Too many resources. Try again in an hour.');
            $a->sharing->issue($me, $id, ['notes' => $this->body] + $this->fields());
        } catch (HttpError $e) {
            if ($twice()) return $done();
            return $e->what === 'twin' ? $this->issuePage($t, '', 422, ['number' => $e->getMessage()]) : $this->issuePage($t, $e->getMessage(), $e->status);
        }
        return $done();
    }

    /* ---------- a review, and what the maker says to it ---------- */

    public function rateForm(int $id): Response
    {
        $me = $this->me('rate this');
        if ($me instanceof Response) return $me;
        $t = $this->app->things->open($me, $id);
        if ($no = $this->app->things->noRate($me, $t)) throw new HttpError(403, $no);
        if ($old = $this->app->things->myRating($me, $id)) { $this->body = (string) $old['body']; $this->f['stars'] = $old['stars']; }
        return $this->ratePage($t);
    }

    private function ratePage(array $t, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form(['view' => 'share', 'here' => 'resources', 'title' => "Rate $t[title]", 'crumbs' => self::way($t), 'action' => "/resource/$t[id]/rate", 'draft' => "review$t[id]", 'head' => 'Your review', 'button' => 'Post review', 'back' => thing_path($t), 'new' => 'review', 'thing' => $t] + $this->hold(), $wrong, $status, $bad);
    }

    public function rate(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        try { $t = $a->things->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if ($a->stale) return $this->ratePage($t, self::STALE, 403);
        if ($no = $a->things->noRate($me, $t)) return $this->ratePage($t, $no, 403);
        if ($this->previews()) return $this->ratePage($t);
        $n = mb_strlen($this->body);
        $body = $this->body !== '' && $a->markup->blank($this->body) ? '' : $this->body;
        $bad = array_filter(['stars' => $this->f['stars'] < 1 || $this->f['stars'] > 5 ? 'Choose 1 to 5 stars.' : '', 'body' => $n > Sharing::REVIEW ? number_format(Sharing::REVIEW) . ' characters at most. This has ' . number_format($n) . '.' : '']);
        if ($bad) return $this->ratePage($t, '', 422, $bad);
        try {
            if (!$a->limiter->hit("rate|$me[id]", 30, 3600)) throw new HttpError(429, 'Too many reviews. Try again in an hour.');
            $r = $a->sharing->rate($me, $id, $this->f['stars'], $body);
        } catch (HttpError $e) {
            return $this->ratePage($t, $e->getMessage(), $e->status);
        }
        $this->sent("review$id");
        say('Review posted.');
        return Response::go("/review/$r");
    }

    public function answer(int $id): Response
    {
        $a = $this->app;
        $me = $a->me();
        if ($stop = $this->stopped($me)) return $stop;
        if ($a->stale) return $this->kept(self::STALE, 403, true);
        if (mb_strlen($this->body) > Sharing::REVIEW) return $this->kept(number_format(Sharing::REVIEW) . ' characters at most.', 422, true);
        try {
            if (!$a->limiter->hit("rate|$me[id]", 30, 3600)) throw new HttpError(429, 'Too many replies. Try again in an hour.');
            $a->sharing->answer($me, $id, $this->body !== '' && $a->markup->blank($this->body) ? '' : $this->body);
        } catch (HttpError $e) {
            return $this->kept($e->getMessage(), $e->status, true);
        }
        say($this->body === '' ? 'Reply deleted.' : 'Reply posted.');
        return Response::go("/review/$id");
    }
}
