<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Finds, Topics, Writing};

/** For the team: posts that go to another topic, and two topics that become one. */
final class Sort
{
    public function __construct(private App $app) {}

    /** The topic, for somebody who looks after its board. */
    private function open(int $id): array|Response
    {
        $a = $this->app;
        if (!$me = $a->me()) {
            say('Sign in first.');
            return Response::go('/signin', $a->req->isPost() ? [] : ['to' => $a->req->path]);
        }
        $t = $a->topics->open($me, $id);
        if (!$a->can('topic.tools', $t['board'])) throw new HttpError(403, 'You cannot do that in this board.');
        if ($t['id'] !== $id) { say('That topic was merged into this one.'); return Response::go(topic_path($t)); }
        return $t['hidden'] ? throw new HttpError(403, 'This topic is removed. Restore it first.') : $t;
    }

    /** What somebody typed for a topic: its number, its address or that of one of its posts. @return ?array null when it is none of these */
    private function meant(string $q): ?array
    {
        if (!preg_match('~^#?(\d{1,10})$|[/?]topic/(\d{1,10})(?!\d)|[/?](post)/(\d{1,10})(?!\d)~', $q, $m)) return null;
        $a = $this->app;
        return isset($m[4]) ? $a->topics->post($a->me(), (int) $m[4])['in'] : $a->topics->open($a->me(), (int) ($m[1] !== '' ? $m[1] : $m[2]));
    }

    /** The other topic, or a stop that says why not. */
    private function other(array $t, array $o): array
    {
        if ($o['id'] === $t['id']) throw new HttpError(422, 'This is the same topic. Choose another one.');
        if (!$this->app->can('topic.tools', $o['board'])) throw new HttpError(403, 'You do not moderate that board.');
        return $o['hidden'] ? throw new HttpError(403, "\"$o[title]\" is removed. Restore it first.") : $o;
    }

    private function title(): string { return trim(preg_replace('/\s+/u', ' ', $this->app->req->text('subject', 400))); }

    /* ---------- some posts go ---------- */

    /** What the form says. The ticks of other pages travel along in "picks". */
    private function told(array $t): array
    {
        $r = $this->app->req;
        $ids = function (string $s) { preg_match_all('/\d{1,10}/', $s, $m); return array_map('intval', array_slice($m[0], 0, Writing::SPLIT * 2)); };
        $here = array_map('intval', array_filter((array) ($r->post['p'] ?? []), fn ($x) => is_string($x) && ctype_digit($x)));
        $picks = [...array_diff($ids($r->raw('picks')), $ids($r->raw('shown'))), ...$here];
        return ['picks' => $this->app->topics->among($t, $picks), 'page' => max(1, $r->int('go') ?: $r->int('page', 1)), 'where' => $r->raw('where') === 'old' ? 'old' : 'new', 'subject' => $this->title(), 'board' => $r->int('board', $t['board']), 'into' => $r->text('into', 300)];
    }

    private function splitPage(array $t, array $f, array $bad = [], int $status = 200): Response
    {
        $a = $this->app;
        $me = $a->me();
        $pages = $a->topics->pages($t);
        $f['page'] = min($f['page'], $pages);
        $posts = array_values(array_filter($a->topics->page($me, $t, $f['page']), fn ($p) => !$p['hidden']));
        return page('split', ['title' => 'Split topic', 'here' => 'boards', 't' => $t, 'f' => $f, 'posts' => $posts, 'pages' => $pages, 'clips' => $a->clips->of(array_column($posts, 'id')), 'boards' => $a->boards->readableBy($me, 'topic.tools'), 'news' => (int) $a->settings->get('news_board'), 'bad' => $bad], $status);
    }

    public function splitForm(int $id): Response
    {
        $t = $this->open($id);
        return $t instanceof Response ? $t : $this->splitPage($t, $this->told($t));
    }

    public function split(int $id): Response
    {
        $t = $this->open($id);
        if ($t instanceof Response) return $t;
        $a = $this->app;
        $f = $this->told($t);
        if ($a->req->raw('do') === 'rest') {
            if (!$f['picks']) return $this->splitPage($t, $f, ['picks' => 'Select a post first.'], 422);
            $f['picks'] = [...$f['picks'], ...$a->topics->after($t, max($f['picks']), Writing::SPLIT + 1)];
            return $this->splitPage($t, $f);
        }
        if ($a->req->raw('do') !== 'move') return $this->splitPage($t, $f);
        $into = 0;
        $bad = array_filter(['picks' => $f['picks'] ? '' : 'Select posts first.']);
        try {
            if ($f['where'] === 'old') $into = $this->other($t, $this->meant($f['into']) ?? throw new HttpError(422, 'Enter a topic link or number.'))['id'];
            elseif ($p = Writing::titleProblem($f['subject'])) $bad['subject'] = $p;
        } catch (HttpError $e) { $bad['into'] = $e->getMessage(); }
        if ($bad) return $this->splitPage($t, $f, $bad, 422);
        try {
            $to = $a->writing->split($a->me(), $t['id'], $f['picks'], $f['board'], $f['subject'], $into);
        } catch (HttpError $e) {
            // some of the ticks may be gone
            return $this->splitPage($t, ['picks' => $a->topics->among($t, $f['picks'])] + $f, ['form' => $e->getMessage()], $e->status);
        }
        $n = count($f['picks']);
        say(many($n, 'post', 'posts') . ' moved.');
        return Response::go("/topic/$to");
    }

    /* ---------- two become one ---------- */

    public function mergeForm(int $id): Response
    {
        $t = $this->open($id);
        if ($t instanceof Response) return $t;
        $q = $this->app->req->text('into', 300);
        if ($q === '') return $this->choose($t, '');
        try {
            if ($o = $this->meant($q)) return $this->confirm($t, $this->other($t, $o), '');
        } catch (HttpError $e) { return $this->choose($t, $q, $e->getMessage(), $e->status); }
        return $this->choose($t, $q);
    }

    /** Topics to choose from: the newest of the board, or those with these words in their title. */
    private function choose(array $t, string $q, string $wrong = '', int $status = 200): Response
    {
        $a = $this->app;
        $me = $a->me();
        $list = [];
        $words = $wrong === '' && $q !== '' ? array_slice(Finds::needles(mb_substr($q, 0, Finds::LONGEST)), 0, Finds::MOST) : [];
        $boards = $a->boards->readableBy($me, 'topic.tools');
        $near = $words ? [] : $a->topics->latest($me, 8, 0, $t['board'], $t['id']);
        // nothing else in this board: look around
        $wide = !$words && !$near;
        if ($wide) $near = array_slice(array_filter($a->topics->latest($me, 60, 0, 0, $t['id']), fn ($x) => isset($boards[$x['board']])), 0, 8);
        foreach ($words ? $a->finds->posts($me, ['needles' => $words, 'titles' => true, 'member' => null, 'boards' => array_keys($boards)], 13) : $near as $x)
            if (($n = $words ? $x['topic'] : $x['id']) !== $t['id']) $list[] = ['id' => $n, 'title' => $x['title'], 'name' => $x['name'], 'made' => $x['made'], 'board' => $boards[$x['board']]['name'] ?? ''];
        return page('merge', ['title' => 'Merge topics', 'here' => 'boards', 't' => $t, 'o' => null, 'q' => $q, 'list' => array_slice($list, 0, 12), 'found' => (bool) $words, 'wide' => $wide, 'wrong' => $wrong], $status);
    }

    private function confirm(array $t, array $o, string $wrong, int $status = 200, ?string $title = null): Response
    {
        $a = $this->app;
        return page('merge', ['title' => 'Merge topics', 'here' => 'boards', 't' => $t, 'o' => $o, 'subject' => $title ?? $o['title'], 'wrong' => $wrong, 'out' => $a->news->has($t) && !$a->news->has($o) && !($a->news->row($t['id'])['picked'] ?? 0)], $status);
    }

    public function merge(int $id): Response
    {
        $t = $this->open($id);
        if ($t instanceof Response) return $t;
        $a = $this->app;
        try { $o = $this->other($t, $a->topics->open($a->me(), $a->req->int('into'))); } catch (HttpError $e) { return $this->choose($t, '', $e->getMessage(), $e->status); }
        // what was chosen is part of another topic by now, and nobody has seen that one yet
        if ($o['id'] !== $a->req->int('into')) return $this->confirm($t, $o, 'That topic was just merged into this one. Check again.', 409);
        try {
            $a->writing->merge($a->me(), $t['id'], $o['id'], $this->title());
        } catch (HttpError $e) {
            return $this->confirm($t, $o, $e->getMessage(), $e->status, $this->title());
        }
        say('Topics merged.');
        return Response::go("/topic/$o[id]");
    }
}
