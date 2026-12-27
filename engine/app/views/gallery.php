<?php defined('TOWN') || exit ?>
<main id="main" class="wrap place">
<div class="bhead"><h1>Gallery</h1>
  <p class="num"><?= $total['pictures'] ? e(many($total['pictures'], 'picture', 'pictures')) . ' in ' . e(many($total['albums'], 'album', 'albums')) : 'No pictures yet' ?></p>
  <div class="acts"><?php if ($hang): ?><a class="btn" href="<?= e(url('/album/new')) ?>"><?= ico('plus') ?>New album</a><?php elseif (!$me): ?><a class="btn" href="<?= e(url('/signin', ['to' => '/album/new'])) ?>">Sign in to add pictures</a><?php endif ?>
  <?php if ($total['pictures']): ?><a class="btn plain" href="<?= e(url('/gallery/pictures')) ?>"><?= ico('image') ?>Newest pictures</a><?php endif ?><?php if ($total['pictures'] && app()->can('search.use')): ?><a class="btn plain" href="<?= e(url('/search', ['what' => 'gallery'])) ?>"><?= ico('find') ?>Search</a><?php endif ?></div></div>
<div class="quay deck"><div class="here" aria-hidden="true"><?= pic('b-camera', 'b-camera-night', 'class="bld" width="640" height="640" alt=""') ?></div><div class="face">
<?php foreach ($own as $w): ?><p class="note"><?= ico('image') ?><span>Your album <b><?= e($w['title']) ?></b> is empty and only visible to you. <a href="<?= e(url("/album/$w[id]/add")) ?>">Add pictures</a></span></p><?php endforeach ?>
<?php if ($list): ?>
<nav class="tabs" aria-label="Sort"><?php foreach (Town\Town\Gallery::SORTS as $k => [$name]): ?><a href="<?= e(url($to(1), $k === 'new' ? [] : ['sort' => $k])) ?>"<?= $k === $sort ? ' aria-current="page"' : '' ?>><?= $name ?></a><?php endforeach ?></nav>
<h2 class="hide">Albums</h2>
<?php foreach (array_chunk($list, 7) as $i => $row): ?><div class="wallp"><?php foreach (wall_plan(count($row), $i % 2 === 1) as $k => $class): ?><?= part('albumcard', ['a' => $row[$k], 'class' => $class]) ?><?php endforeach ?></div><?php endforeach ?>
<?= pager($number, $pages, $to, $ask) ?>
<?php else: ?>
<div class="empty"><h2>No albums yet</h2><?php if ($hang): ?><a class="btn" href="<?= e(url('/album/new')) ?>">New album</a><?php endif ?></div>
<?php endif ?>
</div></div>
</main><div class="tail"></div>
