<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Finds, Members};

final class Search
{
    public function __construct(private App $app) {}

    public function page(int $page = 1): Response
    {
        $a = $this->app;
        $r = $a->req;
        $me = $a->me();
        if (!$a->can('search.use')) throw new HttpError(403, 'You cannot search.');
        $words = trim(preg_replace('/\s+/u', ' ', $r->text('q', 400)));
        $by = trim($r->text('by', 40));
        $in = $r->int('in');
        $titles = $r->text('titles', 1) === '1';
        $boards = $a->boards->readableBy($me);
        $sees = $a->things->sees($me);
        $can = ['posts' => true] + ($sees ? ['things' => true] : []) + ($a->gallery->sees($me) ? ['gallery' => true] : []);
        $what = isset($can[$r->text('what', 10)]) ? $r->text('what', 10) : 'posts';
        $shelves = $sees ? $a->things->within($me) : [];
        $shelf = $r->int('shelf');
        if (!isset($shelves[$shelf])) $shelf = 0;
        if (!isset($boards[$in])) $in = 0;
        $needles = Finds::needles($words);
        $member = $by !== '' ? $a->db->one('SELECT * FROM {members} WHERE name_key = ?', [Members::nameKey($by)]) : null;
        $asked = $words !== '' || $by !== '';
        $wrong = match (true) {
            !$asked => '',
            mb_strlen($words) > Finds::LONGEST || count($needles) > Finds::MOST => Finds::MOST . ' words at most.',
            $words !== '' && !$needles => 'Enter letters or numbers.',
            $by !== '' && !$member => "No member named \"$by\".",
            !$a->limiter->hit('find|' . ($me['id'] ?? $r->net()), 40, 60) => 'Too many searches. Wait a minute.',
            default => '',
        };
        $q = ['needles' => $needles, 'titles' => $titles, 'member' => $member['id'] ?? null];
        $skip = ($page - 1) * Finds::PAGE;
        $list = !$asked || $wrong !== '' || $page < 1 || $page > 500 ? [] : match ($what) { 'posts' => $a->finds->posts($me, $q + ['boards' => $in ? [$in] : null], Finds::PAGE + 1, $skip), 'things' => $a->things->byIds($a->finds->things($me, $q + ['shelf' => $shelf], Finds::PAGE + 1, $skip)), 'gallery' => $a->gallery->byIds($a->finds->albums($me, $q, Finds::PAGE + 1, $skip)) };
        $ask = array_filter(['what' => $what === 'posts' ? '' : $what, 'q' => $words, 'by' => $by, 'in' => $what === 'posts' && $in ? $in : '', 'shelf' => $what === 'things' && $shelf ? $shelf : '', 'titles' => $titles ? '1' : ''], fn ($v) => $v !== '');
        if (!$list && $page !== 1) return Response::go('/search', $ask);
        $a->presence->here($me);
        return page('search', ['title' => $words !== '' ? "Search: $words" : 'Search', 'here' => 'search', 'ask' => $ask, 'what' => $what, 'can' => $can, 'shelves' => $shelves, 'shelf' => $shelf, 'words' => $words, 'by' => $by, 'in' => $in, 'titles' => $titles, 'needles' => $needles, 'boards' => $boards, 'asked' => $asked, 'wrong' => $wrong, 'list' => array_slice($list, 0, Finds::PAGE), 'more' => count($list) > Finds::PAGE, 'number' => $page, 'behind' => $what === 'posts' && $a->finds->behind()], str_starts_with($wrong, 'Too many') ? 429 : 200);
    }
}
