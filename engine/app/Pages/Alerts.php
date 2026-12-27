<?php
namespace Town\Pages;

use Town\Core\{App, Response};
use Town\Town\Alerts as Bell;

final class Alerts
{
    public function __construct(private App $app) {}

    /** Whoever opens this page has seen them. They stay on the list, only the number on the bell goes away. */
    public function show(int $page = 1): Response
    {
        $a = $this->app;
        $me = $a->me();
        if (!$me) return Response::go('/signin', ['to' => '/alerts']);
        $list = $page < 1 ? [] : $a->alerts->page($me, Bell::LIST + 1, ($page - 1) * Bell::LIST);
        if (!$list && $page !== 1) return Response::go('/alerts');
        $out = page('alerts', ['title' => 'Alerts', 'here' => 'alerts', 'me' => $me, 'list' => array_slice($list, 0, Bell::LIST), 'more' => count($list) > Bell::LIST, 'number' => $page, 'waiting' => $a->waits->countOf($me)]);
        $a->alerts->seen($me);
        return $out;
    }
}
