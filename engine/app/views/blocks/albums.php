<?php defined('TOWN') || exit ?>
<?php if ($w === 6): ?>
<section<?= $tag ?> class="wrap block hung"><div class="sec"><h2><?= e($title) ?></h2><a class="more" href="<?= e(url('/gallery')) ?>"><?= $all > count($albums) ? 'All ' . number_format($all) . ' albums' : 'All albums' ?></a></div>
<div class="quay"><?= pic('b-camera', 'b-camera-night', 'class="bld" width="640" height="640" loading="lazy" alt=""') ?><div class="face wallp"><?php foreach (wall_plan(count($albums)) as $k => $class): ?><?= part('albumcard', ['a' => $albums[$k], 'class' => $class]) ?><?php endforeach ?></div></div></section>
<?php else: ?>
<section<?= $tag ?>><div class="sec"><h2><?= e($title) ?></h2><a class="more" href="<?= e(url('/gallery')) ?>">All albums</a></div>
<div class="quay"><div class="face wallp"><?php foreach (wall_part(count($albums), $w) as $k => $class): ?><?= part('albumcard', ['a' => $albums[$k], 'class' => $class]) ?><?php endforeach ?></div></div></section>
<?php endif ?>
