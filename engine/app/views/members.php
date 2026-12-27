<?php defined('TOWN') || exit ?>
<?php
$sorts = ['new' => 'Newest', 'name' => 'Name', 'posts' => 'Most posts', 'seen' => 'Last seen'];
$link = fn (array $with) => url('/members', array_filter($with + $ask, fn ($v) => $v !== ''));
?>
<main id="main" class="wrap folkpage">
<div class="thead"><div><h1><?= $team ? 'Staff' : 'Members' ?></h1><p><?= $find !== '' ? e(many($n, 'result', 'results')) . ' for "' . e($find) . '"' : e(many($n, 'member', 'members')) . '. Lit windows are online.' ?></p></div>
<form class="seek" action="<?= e(url('/members')) ?>" role="search"><?= asks('/members') ?><?php foreach (array_diff_key($ask, ['find' => 1]) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?><label class="hide" for="find">Name</label><input id="find" name="find" value="<?= e($find) ?>" placeholder="Find member" maxlength="40" autocomplete="off"><button class="btn plain" aria-label="Find"><?= ico('find') ?></button></form></div>
<nav class="sorts" aria-label="Order"><?php foreach ($sorts as $k => $t): ?><a href="<?= e($link(['sort' => $k === 'new' ? '' : $k])) ?>"<?= $k === $sort ? ' aria-current="true"' : '' ?>><?= $t ?></a><?php endforeach ?><a class="team" href="<?= e($link(['who' => $team ? '' : 'team'])) ?>"<?= $team ? ' aria-current="true"' : '' ?>><?= ico('flag') ?>Staff</a></nav>
<?php foreach (array_chunk($list, 6) as $row): ?>
<section class="quay row"><ul class="face"><?php foreach ($row as $m): $t = $titles[$m['id']] ?? ['title' => '', 'staff' => 0]; $on = isset($now[$m['id']]); ?>
  <li><a class="lot" href="<?= e(url(member_path($m))) ?>" tabindex="-1" aria-hidden="true"><?php if ($t['staff']): ?><i class="mast f<?= $m['floors'] ?>"></i><?php endif ?><?= house($m, 'class="hs1" loading="lazy" alt=""', $on) ?><?= figure($m, 'class="fg1" loading="lazy" alt=""') ?></a>
    <?= face($m) ?><div><h2><?= who($m) ?></h2><?php if ($t['title'] !== ''): ?><span class="role<?= $t['staff'] ? ' team' : '' ?>"><?= e($t['title']) ?></span><?php endif ?><p class="num"><?= $sort === 'seen' ? ($on ? 'Online' : ($m['show_seen'] ? 'Seen ' . e(ago($m['seen'])) : 'Hidden')) : ($sort === 'new' ? 'Joined ' . e(ago($m['joined'])) : e(many($m['posts'], 'post', 'posts'))) ?></p></div></li>
<?php endforeach ?></ul></section>
<?php endforeach ?>
<?php if (!$list): ?><div class="quay"><div class="face"><div class="empty"><h2><?= $team ? 'No staff found' : 'No members found' ?></h2><?php if ($team && $find !== ''): ?><a class="btn" href="<?= e($link(['who' => ''])) ?>">Search all members</a><?php else: ?><a class="btn" href="<?= e(url('/members')) ?>">Show all</a><?php endif ?></div></div></div><?php endif ?>
<?= str_replace('class="pages"', 'class="pages out"', pager($number, $pages, fn ($p) => $p > 1 ? "/members/$p" : '/members', $ask)) ?>
</main><div class="tail"></div>
