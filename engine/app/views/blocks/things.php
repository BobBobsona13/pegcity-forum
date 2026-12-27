<?php defined('TOWN') || exit ?>
<?php $to = $shelf ? shelf_path($shelf) : '/resources'; $all = $shelf ? $shelf['name'] : ($shared > count($files) ? 'All ' . number_format($shared) . ' resources' : 'All resources'); ?>
<?php if ($w === 6): ?>
<section<?= $tag ?> class="wrap block depot"><div class="sec"><h2><?= e($title) ?></h2><a class="more" href="<?= e(url($to)) ?>"><?= e($all) ?></a></div>
<div class="quay"><?= pic('b-cabinet', 'b-cabinet-night', 'class="bld" width="640" height="640" loading="lazy" alt=""') ?><div class="face files"><ul><?php foreach ($files as $t): ?><?= part('thingrow', ['t' => $t]) ?><?php endforeach ?></ul>
<aside class="shelves"><h3>Categories</h3><ul><?php foreach ($shelves as $s): ?><li><a href="<?= e(url(shelf_path($s))) ?>"><?= e($s['name']) ?></a><span class="num"><?= number_format($s['n']) ?></span></li><?php endforeach ?></ul><?php if ($share): ?><a class="btn" href="<?= e(url('/resource/new')) ?>">Upload a file</a><a class="btn plain" href="<?= e(url('/resource/new', ['kind' => 'link'])) ?>">Share a link</a><?php endif ?></aside></div></div></section>
<?php else: ?>
<section<?= $tag ?>><div class="sec"><h2><?= e($title) ?></h2><a class="more" href="<?= e(url($to)) ?>"><?= $shelf ? 'View all' : 'All resources' ?></a></div>
<div class="quay"><div class="face"><ul><?php foreach ($files as $t): ?><?= part('thingrow', ['t' => $t]) ?><?php endforeach ?></ul></div></div></section>
<?php endif ?>
