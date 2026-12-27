<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Kernel, Response};
use Town\Town\{Boards, Profiles};

/** The people of the town: the list, their profiles and pictures, following and blocking. */
final class People
{
    public function __construct(private App $app) {}

    private function me(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    public function all(int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        if (!$a->can('members.see')) {
            if (!$me) { say('Sign in to see the members.'); return Response::go('/signin', ['to' => '/members']); }
            throw new HttpError(403, 'You cannot see the member list.');
        }
        $a->presence->here($me);
        $sort = $a->req->text('sort', 8);
        if (!isset(Profiles::SORTS[$sort])) $sort = 'new';
        $find = $a->req->text('find', 40);
        $team = $a->req->text('who', 8) === 'team';
        [$list, $n] = $a->profiles->all($sort, $find, $team, max(1, $page));
        $pages = max(1, (int) ceil($n / Profiles::LIST));
        $ask = array_filter(['sort' => $sort === 'new' ? '' : $sort, 'find' => $find, 'who' => $team ? 'team' : ''], fn ($v) => $v !== '');
        if ($page < 1 || $page > $pages) return Response::go($pages > 1 ? "/members/$pages" : '/members', $ask);
        return page('members', ['title' => 'Members', 'here' => 'members', 'me' => $me, 'list' => $list, 'n' => $n, 'number' => $page, 'pages' => $pages, 'sort' => $sort, 'find' => $find, 'team' => $team, 'ask' => $ask,
            'titles' => $a->members->titles(array_column($list, 'id')), 'now' => $a->presence->among($list)]);
    }

    public function profile(int $id, string $tab = '', int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        if (!$me && !$a->can('members.see')) { say('Sign in to see the members.'); return Response::go('/signin', ['to' => $a->req->path]); }
        $m = $a->profiles->open($me, $id);
        $a->presence->here($me);
        $mine = $me && $me['id'] === $id;
        $on = $a->presence->among([$m]);
        $with = ['title' => $m['name'], 'here' => $mine ? 'account' : 'members', 'm' => $m, 'me' => $me, 'mine' => $mine, 'tab' => $tab, 'group' => $a->members->titles([$id])[$id] ?? ['title' => '', 'staff' => 0],
            'here_now' => isset($on[$id]), 'in' => array_column($a->boards->visibleTo($me), null, 'id')[$on[$id] ?? 0] ?? null, 'boards' => array_column($a->boards->visibleTo($me), null, 'id'),
            'weeks' => $a->profiles->weeks($me, $id), 'likes' => $a->profiles->likes($me, $id), 'fans' => $a->follows->fans($id), 'follows' => $a->follows->has($me, 'member', $id),
            'blocked' => isset($a->follows->blocked($me)[$id]), 'writes' => $me && !$mine && !$a->letters->barred($me) && !$a->letters->refuse($me, $m), 'care' => !$mine && $a->can('member.tools') && !$a->ranks->noChange($me, $m)];
        $with['shared'] = $a->things->sees($me) ? $a->things->countBy($me, $id) : 0;
        if ($tab === 'resources' && !$a->things->sees($me)) return Response::go(member_path($m));
        $sees = $a->gallery->sees($me);
        $with['hung'] = $sees ? $a->gallery->countBy($me, $id) : 0;
        if ($tab === 'pictures' && !$sees) return Response::go(member_path($m));
        if ($tab === '') $with += ['albums' => $with['hung'] ? $a->gallery->by($me, $id, 4) : [], 'made' => $with['shared'] ? $a->things->by($me, $id, 3) : [], 'haunts' => $a->profiles->haunts($me, $id, 4), 'topics' => $a->topics->by($me, $id, 4), 'best' => $a->profiles->best($me, $id, 3), 'newest' => $a->profiles->wrote($me, $id, 3), 'folk' => $a->follows->folk($id, 12)];
        else {
            $size = match ($tab) { 'posts' => Profiles::PAGE, 'topics' => \Town\Town\Topics::LIST, 'pictures' => 16, default => \Town\Town\Things::LIST };
            $list = $page < 1 ? [] : match ($tab) { 'posts' => $a->profiles->wrote($me, $id, $size + 1, ($page - 1) * $size), 'topics' => $a->topics->by($me, $id, $size + 1, ($page - 1) * $size), 'pictures' => $a->gallery->by($me, $id, $size + 1, ($page - 1) * $size, 0, (bool) $mine), default => $a->things->by($me, $id, $size + 1, ($page - 1) * $size) };
            if (!$list && $page !== 1) return Response::go(member_path($m) . "/$tab");
            $with += ['list' => array_slice($list, 0, $size), 'more' => count($list) > $size, 'number' => $page];
        }
        return page('member', $with);
    }

    /** Names of pictures are long and random, and a new picture gets a new one, so a browser asks for each only once. */
    public function photo(string $name): Response
    {
        $p = $this->app->photos->read($name) ?? throw new HttpError(404, 'Picture not found.');
        return (new Response($p))->with('Content-Type', 'image/webp')->with('Cache-Control', 'private, max-age=31536000, immutable')->with('Content-Security-Policy', "default-src 'none'");
    }

    /** People whose name starts like this, for whoever types an @. */
    public function names(): Response
    {
        $a = $this->app;
        $me = $this->me();
        $q = \Town\Town\Members::nameKey($a->req->text('q', 40));
        if ($q === '' || !$a->can('members.see')) return Response::json([]);
        $list = $a->db->all("SELECT * FROM {members} WHERE state = 'active' AND id <> ? AND name_key LIKE ? ESCAPE '!' ORDER BY name_key LIMIT 6", [$me['id'], strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%']);
        return Response::json(array_map(fn ($m) => ['name' => $m['name'], 'face' => face_src($m)], $list));
    }

    /* ---------- following and blocking ---------- */

    private function turn(string $kind, int $target, string $to, string $yes, string $no): Response
    {
        $a = $this->app;
        $me = $this->me();
        if (!$a->limiter->hit("follow|$me[id]", 60, 600)) throw new HttpError(429, 'Too many clicks. Wait a few minutes.');
        $on = $a->req->raw('on') === '1';
        $a->follows->set($me, $kind, $target, $on);
        if ($on && $kind === 'member') Kernel::later(fn () => $a->alerts->followed($me['id'], $target));
        if ($a->req->wantsJson()) return Response::json(['on' => $on]);
        say($on ? $yes : $no);
        return Response::go($to);
    }

    public function followTopic(int $id): Response { $t = $this->app->topics->open($this->me(), $id); return $this->turn('topic', $t['id'], topic_path($t), 'Following this topic.', 'Topic unfollowed.'); }

    public function followBoard(int $id): Response { $b = $this->app->boards->open($this->me(), $id); return $this->turn('board', $id, board_path($b), 'Following this board.', 'Board unfollowed.'); }

    public function follow(int $id): Response { $m = $this->app->profiles->open($this->me(), $id); return $this->turn('member', $id, member_path($m), "Following $m[name].", "Unfollowed $m[name]."); }

    public function block(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $on = $a->req->raw('on') === '1';
        // somebody whose account was closed can still be taken off the list
        $m = $on ? $a->profiles->open($me, $id) : ($a->members->byId($id) ?? throw new HttpError(404, 'Member not found.'));
        $a->follows->block($me, $m, $on);
        say($on ? "$m[name] blocked." : "$m[name] unblocked.");
        return $a->req->raw('back') === '/account/choices' ? Response::go('/account/choices') : Response::go(member_path($m));
    }

    /** For the team. */
    public function clear(int $id): Response
    {
        $a = $this->app;
        $me = $this->me();
        $m = $a->profiles->open($me, $id);
        say($a->profiles->clear($me, $m, $a->req->text('what', 10)));
        return Response::go(member_path($m));
    }
}
