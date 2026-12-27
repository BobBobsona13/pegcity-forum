<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Hall\{Desk, Diary, Frames, Front, Groups, Options, People, Plan, Server, Store};

/** The door of the town hall. Everything the panel can do is in one table, and everything goes through api(). */
final class Hall
{
    /** What it does, and the right it needs next to admin.enter. The action itself asks Ranks about people, groups and rights. */
    public const WAYS = [
        'GET boot' => [Desk::class, 'boot', ''],
        'GET overview' => [Desk::class, 'overview', ''],
        'GET jump' => [Desk::class, 'jump', ''],
        'GET members' => [People::class, 'all', 'admin.members'],
        'POST members/new' => [People::class, 'add', 'admin.members'],
        'GET member/id' => [People::class, 'one', 'admin.members'],
        'POST member/id/save' => [People::class, 'save', 'admin.members'],
        'POST member/id/groups' => [People::class, 'groups', 'admin.members'],
        'POST member/id/close' => [People::class, 'close', 'admin.members'],
        'POST member/id/open' => [People::class, 'open', 'admin.members'],
        'POST member/id/sweep' => [People::class, 'sweep', 'admin.members'],
        'POST member/id/bring' => [People::class, 'bring', 'admin.members'],
        'POST member/id/keys' => [People::class, 'keys', 'admin.members'],
        'POST member/id/link' => [People::class, 'link', 'admin.members'],
        'POST member/id/devices' => [People::class, 'devices', 'admin.members'],
        'POST member/id/clear' => [People::class, 'clear', 'admin.members'],
        'POST member/id/erase' => [People::class, 'erase', 'admin.members'],
        'POST member/id/founder' => [People::class, 'founder', 'admin.members'],
        'POST members/many' => [People::class, 'many', 'admin.members'],
        'GET groups' => [Groups::class, 'all', 'admin.groups'],
        'POST groups/new' => [Groups::class, 'add', 'admin.groups'],
        'POST groups/order' => [Groups::class, 'order', 'admin.groups'],
        'POST group/id/save' => [Groups::class, 'save', 'admin.groups'],
        'POST group/id/remove' => [Groups::class, 'remove', 'admin.groups'],
        'POST rights' => [Groups::class, 'rights', 'admin.groups'],
        'GET eyes' => [Groups::class, 'eyes', 'admin.groups'],
        'GET boards' => [Plan::class, 'all', 'admin.boards'],
        'POST boards/new' => [Plan::class, 'add', 'admin.boards'],
        'POST boards/order' => [Plan::class, 'order', 'admin.boards'],
        'POST board/id/save' => [Plan::class, 'save', 'admin.boards'],
        'POST board/id/remove' => [Plan::class, 'remove', 'admin.boards'],
        'POST sections/new' => [Plan::class, 'addSection', 'admin.boards'],
        'POST section/id/save' => [Plan::class, 'saveSection', 'admin.boards'],
        'POST section/id/remove' => [Plan::class, 'removeSection', 'admin.boards'],
        'GET home' => [Front::class, 'all', 'admin.home'],
        'GET home/id' => [Front::class, 'one', 'admin.home'],
        'POST home/try' => [Front::class, 'try', 'admin.home'],
        'POST home/save' => [Front::class, 'save', 'admin.home'],
        'GET things' => [Store::class, 'all', 'admin.things'],
        'POST things/limits' => [Store::class, 'limits', 'admin.things'],
        'POST shelves/new' => [Store::class, 'add', 'admin.things'],
        'POST shelves/order' => [Store::class, 'order', 'admin.things'],
        'POST shelf/id/save' => [Store::class, 'save', 'admin.things'],
        'POST shelf/id/remove' => [Store::class, 'remove', 'admin.things'],
        'POST thing/id/pick' => [Store::class, 'pick', 'admin.things'],
        'POST thing/id/remove' => [Store::class, 'hide', 'admin.things'],
        'POST thing/id/restore' => [Store::class, 'restore', 'admin.things'],
        'POST thing/id/burn' => [Store::class, 'burn', 'admin.things'],
        'GET gallery' => [Frames::class, 'all', 'admin.gallery'],
        'POST gallery/limits' => [Frames::class, 'limits', 'admin.gallery'],
        'POST album/id/remove' => [Frames::class, 'hide', 'admin.gallery'],
        'POST album/id/restore' => [Frames::class, 'restore', 'admin.gallery'],
        'POST album/id/burn' => [Frames::class, 'burn', 'admin.gallery'],
        'POST picture/id/remove' => [Frames::class, 'take', 'admin.gallery'],
        'POST picture/id/restore' => [Frames::class, 'back', 'admin.gallery'],
        'POST picture/id/burn' => [Frames::class, 'burnPicture', 'admin.gallery'],
        'GET settings' => [Options::class, 'all', 'admin.settings'],
        'POST settings' => [Options::class, 'save', 'admin.settings'],
        'POST settings/mail' => [Options::class, 'mail', 'admin.settings'],
        'GET log' => [Diary::class, 'all', 'admin.log'],
        'GET server' => [Server::class, 'all', 'admin.settings'],
        'POST server/count' => [Server::class, 'count', 'admin.settings'],
        'POST server/errors' => [Server::class, 'clear', 'admin.settings'],
    ];

    public function __construct(private App $app) {}

    /** One small page. The panel does the rest. */
    public function show(): Response
    {
        $a = $this->app;
        $me = $a->me();
        if (!$me) return Response::go('/signin', ['to' => '/hall']);
        if (!$a->can('admin.enter')) throw new HttpError(403, 'You do not have access to the admin panel.');
        return new Response(part('hall', ['boot' => (new Desk($a, $me))->boot(0, [])]));
    }

    /** The password once more, so a device somebody left open is not enough. */
    public function open(): Response
    {
        $a = $this->app;
        $me = $a->me() ?? throw new HttpError(401, 'You are signed out.', 'signedout');
        if (!$a->can('admin.enter')) throw new HttpError(403, 'You do not have access to the admin panel.', 'forbidden');
        if (!$a->limiter->hit("hall|$me[id]", 8, 900)) throw new HttpError(429, 'Too many tries. Wait 15 minutes.');
        if (!$a->members->passwordFits($me, $a->req->raw('password'))) {
            $a->log->add($me['id'], 'hall.refused', '', ['from' => $a->req->ip()]);
            throw new HttpError(422, 'Wrong password.', 'wrong');
        }
        $a->limiter->clear("hall|$me[id]");
        $a->session->setHall(true);
        $a->log->add($me['id'], 'hall.open', '', ['from' => $a->req->ip()]);
        return Response::json((new Desk($a, $me))->boot(0, []));
    }

    public function shut(): Response
    {
        $this->app->session->setHall(false);
        return $this->app->req->wantsJson() ? Response::json(['open' => 0]) : Response::go('/');
    }

    public function api(string $name, string $id = '', string $do = ''): Response
    {
        $a = $this->app;
        $me = $a->me() ?? throw new HttpError(401, 'You are signed out.', 'signedout');
        if (!$a->can('admin.enter')) throw new HttpError(403, 'You no longer have access to the admin panel.', 'forbidden');
        $way = self::WAYS[($a->req->isPost() ? 'POST ' : 'GET ') . $name . ($id === '' ? '' : '/id') . ($do === '' ? '' : "/$do")] ?? throw new HttpError(404, 'Unknown request.', 'unknown');
        if (!$a->session->hall()) throw new HttpError(401, 'Locked. Enter your password.', 'locked');
        if ($way[2] !== '' && !$a->can($way[2])) throw new HttpError(403, 'You do not have permission for this.', 'forbidden');
        // what the page loads by itself does not keep the hall open
        if (($a->req->server['HTTP_X_QUIET'] ?? '') === '') $a->session->setHall(true);
        try {
            $r = (new $way[0]($a, $me))->{$way[1]}((int) $id, $a->req->isPost() ? $a->req->data() : $a->req->get);
        } catch (HttpError $e) {
            // somebody else threw it away a moment ago
            throw $e->status === 404 && $e->what === '' ? new HttpError(404, $e->getMessage(), 'gone') : $e;
        }
        return Response::json($r + ['open' => $a->session->hall()]);
    }
}
