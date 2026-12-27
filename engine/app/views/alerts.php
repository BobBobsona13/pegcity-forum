<?php defined('TOWN') || exit ?>
<?php use Town\Town\Alerts ?>
<main id="main" class="wrap">
<div class="thead"><div><h1>Alerts</h1></div><div class="acts"><a class="btn plain" href="<?= e(url('/account/choices')) ?>"><?= ico('tools') ?>Preferences</a></div></div>
<?php if ($waiting): ?><p class="queue"><?= ico('clock') ?><span>Waiting for approval: <?= number_format($waiting) ?></span><a href="<?= e(url('/waiting')) ?>">View</a></p><?php endif ?>
<div class="quay list"><div class="face">
<?php foreach ($list as $a): ?>
  <a class="ring<?= $a['seen_at'] ? '' : ' fresh' ?>" href="<?= e(url(Alerts::leads($a))) ?>"><span class="by"><?= face($a['by']) ?><i class="k-<?= e($a['kind']) ?>"><?= ico(Alerts::MARKS[$a['kind']]) ?></i></span><span class="what"><?= Alerts::says($a) ?><?php if (in_array($a['kind'], ['quote', 'name', 'answer', 'review', 'remark', 'tag'], true) && $a['body'] !== null && ($x = app()->markup->plain($a['body'], 130))): ?><em><?= e($x) ?></em><?php endif ?></span><span class="ago"><?= e(ago($a['made'], true)) ?><?php if (!$a['seen_at']): ?><b class="new">new</b><?php endif ?></span></a>
<?php endforeach ?>
<?php if (!$list): ?><div class="empty"><h2>No alerts yet</h2><a class="btn" href="<?= e(url('/boards')) ?>">Browse boards</a></div><?php endif ?>
<?php if ($number > 1 || $more): ?><nav class="pages" aria-label="Pages"><?php if ($number > 1): ?><a href="<?= e(url($number > 2 ? '/alerts/' . ($number - 1) : '/alerts')) ?>" rel="prev">Newer</a><?php endif ?><span class="gap"></span><?php if ($more): ?><a href="<?= e(url('/alerts/' . ($number + 1))) ?>" rel="next">Older</a><?php endif ?></nav><?php endif ?>
</div></div></main><div class="tail"></div>
