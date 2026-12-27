<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};

/** What the team looks at before it goes up: the list of whoever made it, and the buttons of whoever decides. Their list is on the page with the reports. */
final class Waiting
{
    public function __construct(private App $app) {}

    private function me(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    public function mine(): Response
    {
        $a = $this->app;
        if (!$me = $a->me()) { say('Sign in to see your posts.'); return Response::go('/signin', ['to' => '/waiting']); }
        $a->presence->here($me);
        $a->alerts->readWaits($me);      // before the bell counts what is new
        return page('held', ['title' => 'Waiting for approval', 'here' => 'alerts', 'me' => $me, 'list' => $a->waits->of($me)]);
    }

    public function back(int $id): Response
    {
        say($this->app->waits->back($this->me(), $id) === 'album' ? 'The album stays private.' : 'Deleted.');
        return Response::go('/waiting');
    }

    /* ---------- for the team ---------- */

    public function up(int $id): Response
    {
        $this->app->waits->through($this->me(), $id, $this->app->req->text('mark', 20));
        say('Approved.');
        return Response::go('/reports');
    }

    public function no(int $id): Response
    {
        $this->app->waits->refuse($this->me(), $id, $this->app->req->text('why', 300));
        say('Rejected.');
        return Response::go('/reports');
    }
}
