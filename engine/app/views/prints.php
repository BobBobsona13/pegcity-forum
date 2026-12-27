<?php defined('TOWN') || exit ?>
<main id="main" class="wrap place">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/gallery')) ?>">Gallery</a></nav>
<div class="bhead"><h1>Newest pictures</h1><?php if ($hang): ?><div class="acts"><a class="btn" href="<?= e(url('/album/new')) ?>"><?= ico('plus') ?>New album</a></div><?php endif ?></div>
<div class="quay deck"><div class="here" aria-hidden="true"><?= pic('b-camera', 'b-camera-night', 'class="bld" width="640" height="640" alt=""') ?></div><div class="face">
<?php if ($list): ?><h2 class="hide">Pictures</h2><ul class="hang named"><?php foreach ($list as $p): ?><?= part('printrow', ['p' => $p, 'named' => true]) ?><?php endforeach ?></ul>
<?php if ($number > 1 || $more): ?><nav class="pages" aria-label="Pages"><?php if ($number > 1): ?><a href="<?= e(url('/gallery/pictures' . ($number > 2 ? '/' . ($number - 1) : ''))) ?>" rel="prev">Newer</a><?php endif ?><span class="gap"></span><?php if ($more): ?><a href="<?= e(url('/gallery/pictures/' . ($number + 1))) ?>" rel="next">Older</a><?php endif ?></nav><?php endif ?>
<?php else: ?><div class="empty"><h2>No pictures yet</h2></div><?php endif ?>
</div></div>
</main><div class="tail"></div>
