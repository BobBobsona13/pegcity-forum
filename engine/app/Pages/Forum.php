<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Kernel, Response};
use Town\Town\{Boards, Clips, Topics};

/** Reading: boards, topics, what is new. */
final class Forum
{
    public function __construct(private App $app) {}

    public function board(int $id, int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $b = $a->boards->open($me, $id);
        $a->presence->here($me, $id);
        $tools = $a->can('topic.tools', $id);
        $pages = max(1, (int) ceil(($b['topics'] + ($tools ? (int) $a->db->val('SELECT COUNT(*) FROM {topics} WHERE board = ? AND hidden = 1', [$id]) : 0)) / Topics::LIST));
        if ($page > $pages || $page < 1) return Response::go(board_path($b, $page < 1 ? 1 : $pages));
        return page('board', [
            'title' => $b['name'], 'here' => 'boards', 'board' => $b, 'mark' => isset(Boards::landmarks()[$b['landmark']]) ? $b['landmark'] : '', 'topics' => $a->topics->inBoard($me, $id, $page),
            'number' => $page, 'pages' => $pages, 'me' => $me, 'start' => $a->can('topic.start', $id), 'new' => $a->topics->newByBoard($me)[$id] ?? 0,
            'folk' => $a->can('members.see') ? $a->presence->members(4, $id) : [], 'follows' => $a->follows->has($me, 'board', $id), 'count' => $a->presence->byBoard()[$id] ?? 0,
        ]);
    }

    public function topic(int $id, int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $t = $a->topics->open($me, $id);
        // it went into another topic
        if ($t['id'] !== $id) return Response::go(topic_path($t), [], 301);
        $pages = $a->topics->pages($t);
        if ($page > $pages || $page < 1) return Response::go(topic_path($t, $page < 1 ? 1 : $pages));
        $a->presence->here($me, $t['board'], $id);
        $posts = $a->topics->page($me, $t, $page);
        $alive = array_column(array_filter($posts, fn ($p) => !$p['hidden']), 'id');
        $seen = $me ? $a->topics->seen($me, [$t])[$id] : PHP_INT_MAX;
        $unread = $me ? $a->topics->firstUnread($me, $t) : null;
        if ($me && $alive && end($alive) > $seen) $a->topics->read($me, $id, end($alive));
        if ($me) $a->alerts->read($me, $id, $alive);
        if (!preg_match('/bot|crawl|spider|slurp|preview|curl|wget/i', $a->req->agent())) Kernel::later(fn () => $a->db->run('UPDATE {topics} SET views = views + 1 WHERE id = ?', [$id]));
        $people = $a->can('members.see');
        $blocked = $a->follows->blocked($me);
        return page('topic', [
            'title' => $t['title'], 'here' => 'boards', 't' => $t, 'starter' => $a->members->byId($t['member']) ?? Topics::nobody($t['name']), 'posts' => $posts, 'signs' => $a->profiles->signs($me, array_column($posts, 'by'), $a->markup), 'number' => $page, 'pages' => $pages, 'me' => $me, 'seen' => $seen, 'unread' => $unread,
            'mark' => isset(Boards::landmarks()[$t['place']['landmark']]) ? $t['place']['landmark'] : '', 'count' => $a->presence->byBoard()[$t['board']] ?? 0,
            'talkers' => $people ? $a->topics->talkers($t, 5) : [], 'reading' => $people ? $a->presence->members(10, 0, $id) : [], 'others' => $a->topics->latest($me, 3, 0, $t['board'], $id),
            'drop' => $a->writing->mayDrop($me, $t), 'follows' => $a->follows->has($me, 'topic', $id), 'blocked' => $blocked, 'clips' => $a->clips->of(array_column($posts, 'id')), 'pics' => $a->clips->inTopic($id, array_keys($blocked)), 'may' => $a->can('post.files', $t['board']), 'closed' => $a->writing->noReply($me, $t), 'tools' => $a->can('topic.tools', $t['board']), 'inNews' => !$t['hidden'] && $a->news->has($t), 'press' => !$t['hidden'] && $a->can('news.write'), 'care' => $a->can('post.tools', $t['board']),
            'to' => $a->can('topic.tools', $t['board']) ? array_filter($a->boards->readableBy($me, 'topic.tools'), fn ($b) => $b['id'] !== $t['board']) : [],
        ]);
    }

    /** One post: jumps to the page it is on. */
    public function post(int $id): Response
    {
        $p = $this->app->topics->post($this->app->me(), $id);
        return Response::go(topic_path($p['in'], $this->app->topics->pageOf($p), $id));
    }

    /** What hangs on a post is there for exactly those who can read the post, and before it is sent for whoever writes it. */
    private function mayClip(array $c): array
    {
        $me = $this->app->me();
        if ($c['wait']) { if (!$this->app->waits->sees($me, $c['wait'])) throw new HttpError(404, 'Not found.'); }
        elseif ($c['letter']) { if (!$this->app->letters->sees($me, $c['letter'])) throw new HttpError(404, 'Not found.'); }
        elseif ($c['post'] > 0) $this->app->topics->post($me, $c['post']);
        elseif ($c['post'] < 0 ? !$this->app->can('news.write') : $c['member'] !== ($me['id'] ?? 0)) throw new HttpError(404, 'Not found.');
        return $c;
    }

    /** A picture on a post. */
    public function clip(string $name, string $size = 'large'): Response
    {
        $gone = new HttpError(404, 'Not found.');
        $this->mayClip($this->app->db->one('SELECT * FROM {clips} WHERE file = ? AND pic = 1', [$name]) ?? throw $gone);
        return Walls::shown($this->app->prints->find($name, $size)) ?? throw $gone;
    }

    /** A file on a post. */
    public function file(int $id): Response
    {
        $a = $this->app;
        $c = $this->mayClip($a->clips->one($id));
        if ($c['pic']) return Response::go("/clip/$c[file]");
        if (!is_file($path = $a->files->path($c['file']))) throw new HttpError(404, 'This file is missing on the server.');
        $r = Response::file($path, $c['file_name'], $c['hash'], $a->req->server['HTTP_RANGE'] ?? '', $a->req->server['HTTP_IF_RANGE'] ?? '');
        if ($a->req->method !== 'HEAD' && $c['post'] > 0 && $c['post'] < Clips::AWAY && $r->status === 200) $a->clips->got($id);
        return $r;
    }

    public function unread(int $id): Response
    {
        $a = $this->app;
        $t = $a->topics->open($me = $a->me(), $id);
        $p = $me ? $a->topics->firstUnread($me, $t) : null;
        return Response::go('/post/' . ($p ?? $t['last_post']));
    }

    /** New for members, latest for guests. */
    public function fresh(int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        $a->presence->here($me);
        $list = $me ? $a->topics->unread($me, Topics::LIST + 1, ($page - 1) * Topics::LIST) : $a->topics->latest(null, Topics::LIST + 1, ($page - 1) * Topics::LIST);
        if (!$list && $page > 1) return Response::go('/new');
        return page('fresh', ['title' => $me ? 'New posts' : 'Latest topics', 'here' => 'new', 'topics' => array_slice($list, 0, Topics::LIST), 'more' => count($list) > Topics::LIST, 'number' => $page, 'me' => $me, 'names' => array_column($a->boards->visibleTo($me), null, 'id')]);
    }

    public function read(): Response
    {
        $a = $this->app;
        $me = $a->me() ?? throw new HttpError(403, 'Sign in first.');
        $b = $a->req->int('board');
        $a->topics->readAll($me, $b ? [$a->boards->open($me, $b)['id']] : array_keys($a->boards->readableBy($me)));
        say($b ? 'Board marked as read.' : 'All marked as read.');
        return $b ? Response::go("/board/$b") : Response::go('/new');
    }
}
