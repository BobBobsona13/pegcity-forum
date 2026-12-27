<?php defined('TOWN') || exit ?>
<?php /* A small deck with one form on it. $mark is the building beside it. */ ?>
<main id="main" class="wrap door">
  <div class="beside"><h1><?= e($title) ?></h1><?php if ($text): ?><p><?= e($text) ?><?php if (!empty($go)): ?> <a href="<?= e(url($go[0])) ?>"><?= e($go[1]) ?></a><?php endif ?></p><?php endif ?></div>
  <div class="quay"><?= pic("b-$mark", "b-$mark-night", 'class="bld" width="640" height="640" alt=""') ?><div class="face"><?php if (!empty($bad['form'])): ?><p class="bad big" role="alert"><?= ico('warn') ?><?= e($bad['form']) ?></p><?php endif ?><?= $form ?></div></div>
</main><div class="tail"></div>
