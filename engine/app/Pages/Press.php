<?php
namespace Town\Pages;
defined('TOWN') || exit;

use Town\Core\{App, HttpError, Response};
use Town\Town\{News, Writing};

/** Writing news: a new story, one that waits for its time, and what a topic says about itself in the news. */
final class Press extends Poster
{
    private const NO = 'You cannot write news.';

    private string $line;
    /** now, later or draft */
    private string $when;
    private string $at;
    private int $cover;
    private bool $lamp;
    private ?string $name = null;

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->line = trim(preg_replace('/\s+/u', ' ', $this->r->text('line', 500)));
        $this->when = in_array($w = $this->r->raw('when'), ['later', 'draft'], true) ? $w : 'now';
        $this->at = substr($this->r->raw('at'), 0, 20);
        $this->cover = max(-1, (int) $this->r->raw('cover'));
        $this->lamp = $this->r->on('lamp');
    }

    protected function extra(): array
    {
        [, $more] = parent::extra();
        return [['line' => ['Summary', $this->line]], $more + ['when' => $this->when, 'at' => $this->at, 'cover' => $this->cover] + ($this->lamp ? ['lamp' => 1] : [])];
    }

    /** The time somebody chose, in UTC, or 0 when it is none. The script turns the time of the reader into UTC. */
    private function time(): int
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($this->at, 0, 16));
        return $d && $d->format('Y-m-d\TH:i') === substr($this->at, 0, 16) ? $d->getTimestamp() : 0;
    }

    /** The news board, when this person can post there. @return array|string why not */
    private function place(?array $me): array|string
    {
        if (!$this->app->can('news.write')) return self::NO;
        if (!$b = $this->app->news->board($me)) return $this->app->settings->get('news_board') ? 'You cannot view the news board.' : 'No news board set. Choose one in the admin panel under Boards.';
        $this->board = $b['id'];
        return $this->app->can('topic.start', $b['id']) ? $b : "You cannot start topics in the news board, $b[name].";
    }

    private function problems(string $files): array
    {
        $n = mb_strlen($this->line);
        $at = $this->time();
        return array_filter([
            'subject' => Writing::titleProblem($this->title()),
            'body' => $this->app->writing->bodyProblem($this->body, $this->ids || $this->when === 'draft'),
            'line' => $n > News::LINE ? News::LINE . " characters at most. This has $n." : '',
            'at' => $this->when !== 'later' ? '' : (!$at ? 'Choose a date and time.' : ($at <= now() ? 'This time is in the past.' : ($at > now() + 86400 * 366 ? 'Choose a time within 12 months.' : ''))),
            'files' => $files,
        ]);
    }

    private function page(array $with, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->form($with + ['view' => 'press', 'here' => 'news', 'subject' => $this->name ?? $this->title(), 'line' => $this->line, 'when' => $this->when, 'at' => $this->at, 'cover' => $this->cover, 'lamp' => $this->lamp], $wrong, $status, $bad);
    }

    /** A chosen picture has to be on the story. Everything else means the first one. */
    private function cover(array $clips): int { return $this->cover < 0 || in_array($this->cover, array_column(array_filter($clips, fn ($c) => $c['pic']), 'id'), true) ? $this->cover : 0; }

    /** What the form says, ready to be kept. */
    private function told(): array
    {
        return ['title' => $this->title(), 'body' => $this->body, 'line' => $this->line, 'cover' => $this->cover($this->app->clips->held($this->app->me(), $this->ids, $this->post)), 'lamp' => $this->lamp, 'up_at' => $this->when === 'later' ? $this->time() : 0];
    }

    private function after(string $title): Response
    {
        say($this->when === 'later' ? 'News scheduled.' : 'Draft saved.');
        return Response::go('/news/waiting');
    }

    /* ---------- something new ---------- */

    private function newPage(array $b, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        return $this->page(['title' => 'Write news', 'crumbs' => [['/news', 'News']], 'action' => '/news/new', 'draft' => 'news', 'head' => 'Write news', 'place' => $b, 'back' => '/news'], $wrong, $status, $bad);
    }

    public function newForm(): Response
    {
        $me = $this->me('write news');
        if ($me instanceof Response) return $me;
        $b = $this->place($me);
        return is_string($b) ? throw new HttpError(403, $b) : $this->newPage($b);
    }

    public function make(): Response
    {
        $me = $this->app->me();
        if ($stop = $this->stopped($me)) return $stop;
        if (is_string($b = $this->place($me))) return $this->kept($b, 403);
        if ($this->app->stale) return $this->newPage($b, self::STALE, 403);
        $key = $this->key();
        $files = $this->arrived($me);
        if ($this->previews()) return $this->newPage($b, '', $files ? 422 : 200, array_filter(['files' => $files]));
        if ($bad = $this->problems($files)) return $this->newPage($b, '', 422, $bad);
        try {
            if (!$this->app->limiter->hit("news|$me[id]", 30, 3600)) throw new HttpError(429, 'Too many posts. Try again in an hour.');
            $f = $this->told();
            if ($this->when !== 'now') {
                $this->app->news->keep($me, 0, $f, $this->ids, $key);
                $this->sent('news');
                return $this->after($f['title']);
            }
            $p = $this->app->writing->start($me, $b['id'], $f['title'], $this->body, $key, $this->ids, true);
        } catch (HttpError $e) {
            return $this->newPage($b, $e->getMessage(), $e->status);
        }
        // the same form sent twice finds the topic there already, and its pictures are not in the form any more
        $t = $this->app->topics->post($me, $p)['in'];
        $cover = $this->cover($this->app->clips->of([$p])[$p] ?? []);
        if (($f['line'] !== '' || $cover || $f['lamp']) && !$this->app->news->row($t['id'])) $this->app->news->tell($me, $t, $f['line'], $cover, $f['lamp']);
        $this->sent('news');
        return Response::go("/post/$p");
    }

    /* ---------- a draft, or a story that waits ---------- */

    private function editPage(array $s, string $mark, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        $own = $s['member'] === ($this->app->me()['id'] ?? 0);
        return $this->page(['title' => 'Edit news', 'crumbs' => [['/news', 'News'], ['/news/waiting', 'Drafts']], 'action' => "/news/$s[id]/edit", 'draft' => '', 'head' => $own ? 'Edit news' : "Edit news by $s[name]", 'back' => '/news/waiting', 'mark' => $mark, 'by' => $own ? '' : $s['name'], 'why' => $s['why'], 'id' => $s['id']], $wrong, $status, $bad);
    }

    public function editForm(int $id): Response
    {
        $me = $this->me('edit news');
        if ($me instanceof Response) return $me;
        if (!$this->app->can('news.write')) throw new HttpError(403, self::NO);
        $s = $this->app->news->draft($id);
        if ($s['topic'] !== null) return Response::go("/topic/$s[topic]");
        $this->post = -$id;
        $this->ids = array_column($this->app->clips->of([-$id])[-$id] ?? [], 'id');
        $this->board = (int) $this->app->settings->get('news_board');
        [$this->body, $this->line, $this->cover, $this->lamp] = [(string) $s['body'], $s['line'], $s['cover'], (bool) $s['lamp']];
        [$this->when, $this->at] = $s['up_at'] ? ['later', gmdate('Y-m-d\TH:i', $s['up_at'])] : ['draft', ''];
        $this->name = $s['title'];
        return $this->editPage($s, News::mark($s));
    }

    public function edit(int $id): Response
    {
        $me = $this->app->me();
        if ($stop = $this->stopped($me)) return $stop;
        if (!$this->app->can('news.write')) return $this->kept(self::NO, 403);
        try {
            $s = $this->app->news->draft($id);
            if ($s['topic'] !== null) throw new HttpError(409, 'This is already published. Edit the post instead.');
        } catch (HttpError $e) {
            return $this->kept($e->getMessage(), $e->status);
        }
        $this->post = -$id;
        $this->board = (int) $this->app->settings->get('news_board');
        $mark = $this->r->text('mark', 20);
        $again = fn (string $wrong = '', int $status = 200, array $bad = []) => $this->editPage($s, $mark, $wrong, $status, $bad);
        if ($this->app->stale) return $again(self::STALE, 403);
        $files = $this->arrived($me);
        if ($this->previews()) return $again('', $files ? 422 : 200, array_filter(['files' => $files]));
        if ($bad = $this->problems($files)) return $again('', 422, $bad);
        $f = $this->told();
        try {
            $this->app->news->keep($me, $id, $f, $this->ids, '', $mark);
        } catch (HttpError $e) {
            return $again($e->getMessage(), $e->status);
        }
        if ($this->when !== 'now') return $this->after($f['title']);
        try {
            $p = $this->app->news->up($id, true);
        } catch (HttpError $e) {
            $s = $this->app->news->draft($id);
            $mark = News::mark($s);
            return $again('Saved, but not published. ' . $e->getMessage(), $e->status);
        }
        return Response::go($p ? "/post/$p" : '/news');
    }

    /* ---------- what a topic says about itself ---------- */

    private function topicPage(array $t, string $wrong = '', int $status = 200, array $bad = []): Response
    {
        $s = $this->app->news->row($t['id']);
        $here = $t['board'] === (int) $this->app->settings->get('news_board');
        return page('pressed', ['here' => 'news', 'title' => $here || ($s['picked'] ?? 0) ? 'News entry' : 'Add to news', 't' => $t, 'home' => $here, 'on' => $here || ($s['picked'] ?? 0), 'line' => $this->line, 'cover' => $this->cover, 'lamp' => $this->lamp, 'clips' => $this->app->clips->of([$t['first_post']])[$t['first_post']] ?? [], 'wrong' => $wrong, 'bad' => $bad], $status);
    }

    public function topicForm(int $id): Response
    {
        $me = $this->me('add a topic to the news');
        if ($me instanceof Response) return $me;
        if (!$this->app->can('news.write')) throw new HttpError(403, self::NO);
        $t = $this->app->topics->open($me, $id);
        if ($t['hidden']) throw new HttpError(403, 'This topic is removed. Restore it first.');
        if ($s = $this->app->news->row($t['id'])) [$this->line, $this->cover, $this->lamp] = [$s['line'], $s['cover'], (bool) $s['lamp']];
        return $this->topicPage($t);
    }

    public function topic(int $id): Response
    {
        $me = $this->app->me();
        if ($stop = $this->stopped($me)) return $stop;
        if (!$this->app->can('news.write')) return $this->kept(self::NO, 403);
        try { $t = $this->app->topics->open($me, $id); } catch (HttpError $e) { return $this->kept($e->getMessage(), $e->status); }
        if ($this->app->stale) return $this->topicPage($t, 'This page has expired. Please send it again.', 403);
        if (($n = mb_strlen($this->line)) > News::LINE) return $this->topicPage($t, '', 422, ['line' => News::LINE . " characters at most. This has $n."]);
        try {
            $this->app->news->tell($me, $t, $this->line, $this->cover($this->app->clips->of([$t['first_post']])[$t['first_post']] ?? []), $this->lamp);
        } catch (HttpError $e) {
            return $this->topicPage($t, $e->getMessage(), $e->status);
        }
        say('Added to the news.');
        return Response::go('/news');
    }
}
