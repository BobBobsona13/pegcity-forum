<?php defined('TOWN') || exit ?>
<section<?= $tag ?> class="around"><div class="over"><div class="sec"><h2><?= e($title) ?></h2></div>
<?php if ($folk): ?><div class="line" aria-hidden="true"><?php foreach (array_slice($folk, 0, $w === 2 ? 5 : 8) as $m): ?><?= figure($m, 'loading="lazy" alt=""') ?><?php endforeach ?></div><?php endif ?></div>
<div class="quay"><div class="face"><p class="num"><?= $count > 1 || $me ? number_format(max(1, $count)) . ' online' : 'Nobody online' ?></p>
<?php if ($folk): ?><ul><?php foreach ($folk as $m): ?><li><?= faced($m, 's') ?><span><?= who($m) ?><?php if ($place = $places[$m['board']] ?? null): ?> <i>in <?= e($place) ?></i><?php endif ?></span></li><?php endforeach ?></ul><?php endif ?></div></div></section>
