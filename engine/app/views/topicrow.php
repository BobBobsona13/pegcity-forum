<?php defined('TOWN') || exit ?>
<?php /* One topic in a list. $place: the board to name, or nothing on the board's own page. */
$place ??= null; $plain ??= false; $n = max(0, $t['posts'] - 1); ?>
<div class="topic<?= $t['hidden'] ? ' gone' : '' ?>"><?= $plain ? face($t['starter']) : faced($t['starter']) ?>
  <div><h3><?php if ($t['hidden']): ?><span class="tag"><?= ico('bin') ?>Removed</span> <?php endif ?><?php if ($t['pinned'] && !$place): ?><span class="tag"><?= ico('pin') ?>Pinned</span> <?php endif ?><?php if ($t['locked']): ?><span class="tag"><?= ico('lock') ?>Locked</span> <?php endif ?><a href="<?= e(url(topic_path($t))) ?>"><?= e($t['title']) ?></a><?php if ($t['new']): ?> <a class="new" href="<?= e(url("/topic/$t[id]/unread")) ?>"><?= number_format($t['new']) ?> new</a><?php endif ?></h3>
  <p><?php if ($plain): ?><?= e(ago($t['made'])) ?><?php else: ?><?= who($t['starter'], $t['name']) ?><?php endif ?><?php if ($place): ?> in <a href="<?= e(url(board_path($place))) ?>"><?= e($place['name']) ?></a><?php elseif ($n): ?>, last reply by <?= who($t['last'], $t['last_name']) ?><?php endif ?></p></div>
  <div class="lane" aria-hidden="true"><?php foreach (array_slice($t['street'], -9) as $m): ?><?= house($m, 'loading="lazy" alt=""') ?><?php endforeach ?></div>
  <a class="end" href="<?= e(url("/post/$t[last_post]")) ?>" title="Last post by <?= e($t['last_name']) ?>"><b class="num"><?= number_format($n) ?></b><span class="hide"> <?= $n === 1 ? 'reply' : 'replies' ?>, last post </span><?= e(ago($t['last_at'], true)) ?></a>
</div>
