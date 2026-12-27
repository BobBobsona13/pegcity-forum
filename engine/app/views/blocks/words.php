<?php defined('TOWN') || exit ?>
<?php $big = $w > 3 && $object !== ''; ?>
<section<?= $tag ?> class="<?= $w === 6 ? 'wrap ' : '' ?>words<?= $object === '' ? '' : ($big ? ' side' : ' tops') ?>"><div class="over"><?php if ($title !== ''): ?><div class="sec"><h2><?= e($title) ?></h2></div><?php endif ?></div>
<div class="quay"><?php if ($object !== ''): ?><?= pic($object, "$object-night", 'class="bld" width="640" height="640" loading="lazy" alt=""') ?><?php endif ?><div class="face"><div class="say"><?= $html ?></div><?php if ($to !== ''): ?><a class="btn" href="<?= e($to) ?>"<?= $far ? ' rel="noopener"' : '' ?>><?= e($button) ?></a><?php endif ?></div></div></section>
