<?php defined('TOWN') || exit ?>
<main id="main" class="wrap place">
<?php if ($shelf): ?><nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/resources')) ?>">Resources</a></nav><?php endif ?>
<div class="bhead"><h1><?= e($title) ?></h1><?php if ($shelf && $shelf['about'] !== ''): ?><p><?= e($shelf['about']) ?></p><?php endif ?>
  <p class="num"><?= $n ? e(many($n, 'resource', 'resources')) . ($shelf ? '' : ' in ' . e(many(count($shelves), 'category', 'categories'))) : 'Nothing here yet' ?></p>
  <div class="acts"><?php if ($share): ?><a class="btn" href="<?= e(url('/resource/new', $shelf ? ['shelf' => $shelf['id']] : [])) ?>"><?= ico('up') ?>Add resource</a><?php elseif (!$me): ?><a class="btn" href="<?= e(url('/signin', ['to' => '/resource/new'])) ?>">Sign in to add</a><?php endif ?>
  <?php if (app()->can('search.use') && $n): ?><a class="btn plain" href="<?= e(url('/search', ['what' => 'things'] + ($shelf ? ['shelf' => $shelf['id']] : []))) ?>"><?= ico('find') ?>Search</a><?php endif ?></div></div>
<?php if (!$shelf): ?>
<nav class="rack" aria-label="Categories"><?php $wide = (int) ceil(count($shelves) / max(1, ceil(count($shelves) / 7))); foreach (array_chunk($shelves, max(1, $wide)) as $row): ?><div class="quay"><ul class="face" style="--n:<?= max(4, $wide) ?>"><?php foreach ($row as $s): ?><li><a href="<?= e(url(shelf_path($s))) ?>"><?= shelf_pic($s['object'], 'class="bld" alt=""') ?><span><b><?= e($s['name']) ?></b><i class="num"><?= $s['n'] ? e(many($s['n'], 'resource', 'resources')) : 'Empty' ?></i></span></a></li><?php endforeach ?></ul></div><?php endforeach ?></nav>
<?php endif ?>
<?php if ($picked): ?>
<section class="window"><div class="sec"><div><h2>Featured</h2></div></div>
<div class="quay"><div class="face n<?= count($picked) ?>"><?php foreach ($picked as $t): ?><article><a class="im" href="<?= e(url(thing_path($t))) ?>" tabindex="-1" aria-hidden="true"><?php if ($t['cover'] !== ''): ?><img src="<?= e(url("/shot/$t[cover]")) ?>" width="1600" height="1000" alt=""><?php else: ?><span class="k-<?= thing_kind($t)[1] ?>"><?= shelf_pic($t['object']) ?></span><?php endif ?></a><h3><a href="<?= e(url(thing_path($t))) ?>"><?= e($t['title']) ?></a></h3><p><?= e($t['line']) ?></p><p class="made"><?= face($t['by'], 'xs') ?><?= who($t['by'], $t['name']) ?><?php if ($t['rated']): ?><span class="rate num"><?= ico('star') ?><?= mean($t) ?></span><?php endif ?></p></article><?php endforeach ?></div></div></section>
<?php endif ?>
<section class="depot<?= $shelf ? ' deck' : '' ?>"><?php if (!$shelf): ?><div class="sec"><h2>All resources</h2></div><?php else: ?><h2 class="hide">Resources</h2><?php endif ?>
<div class="quay<?= $shelf ? ' deck' : '' ?>"><?php if ($shelf): ?><div class="here" aria-hidden="true"><?php foreach ($makers as $m): ?><span><?= e($m['name']) ?><?= figure($m) ?></span><?php endforeach ?><?= shelf_pic($shelf['object'], 'class="bld" alt=""') ?></div><?php endif ?>
<div class="face">
<?php if ($list): ?>
<nav class="tabs" aria-label="Sort"><?php foreach (Town\Town\Things::SORTS as $k => [$name]): ?><a href="<?= e(url($to(1), $k === 'new' ? [] : ['sort' => $k])) ?>"<?= $k === $sort ? ' aria-current="page"' : '' ?>><?= $name ?></a><?php endforeach ?></nav>
<ul class="files one"><?php foreach ($list as $t): ?><?= part('thingrow', ['t' => $shelf ? ['shown' => $t['picked'] > 0] + $t : $t]) ?><?php endforeach ?></ul>
<?= pager($number, $pages, $to, $ask) ?>
<?php else: ?>
<div class="empty"><h2>No resources yet</h2><?php if ($share): ?><a class="btn" href="<?= e(url('/resource/new', $shelf ? ['shelf' => $shelf['id']] : [])) ?>">Add resource</a><?php endif ?></div>
<?php endif ?>
</div></div></section>
</main><div class="tail"></div>
