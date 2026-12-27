<?php defined('TOWN') || exit ?>
<main id="main" class="wrap place">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url("/boards#s$board[section]")) ?>"><?= e($board['section_name']) ?></a></nav>
<div class="bhead"><h1><?= e($board['name']) ?></h1><?php if ($board['about'] !== ''): ?><p><?= e($board['about']) ?></p><?php endif ?>
  <p class="num"><?= e(many($board['topics'], 'topic', 'topics')) ?>, <?= e(many($board['posts'], 'post', 'posts')) ?><?= $count > 1 ? ', ' . number_format($count) . ' online' : '' ?></p>
  <div class="acts"><?php if ($start): ?><a class="btn" href="<?= e(url("/board/$board[id]/new")) ?>"><?= ico('plus') ?>New topic</a><?php elseif (!$me): ?><a class="btn" href="<?= e(url('/signin', ['to' => "/board/$board[id]/new"])) ?>">Sign in to post</a><?php endif ?>
  <?php if ($me): ?><?= press("/board/$board[id]/follow", '<button class="btn plain" aria-pressed="' . ($follows ? 'true' : 'false') . '">' . ico($follows ? 'check' : 'bell') . '<span data-on="Following" data-off="Follow">' . ($follows ? 'Following' : 'Follow') . '</span></button>', ['on' => $follows ? 0 : 1], 'follow') ?><?php endif ?>
  <?php if ($new): ?><?= press('/read', '<button class="btn plain">' . ico('check') . 'Mark as read</button>', ['board' => $board['id']]) ?><?php endif ?></div></div>
<div class="quay deck">
  <div class="here" aria-hidden="true"><?php foreach ($folk as $m): ?><span><?= e($m['name']) ?><?= figure($m) ?></span><?php endforeach ?><?= $mark ? pic("b-$mark", "b-$mark-night", 'class="bld" width="640" height="640" alt=""') : pic('h-' . $board['id'] % 10 . '-3', 'h-' . $board['id'] % 10 . '-3-n-lit', 'class="bld slim" width="170" height="520" alt=""') ?></div>
  <div class="face">
<?php if ($topics): ?>
    <h2 class="hide">Topics</h2>
    <?php foreach ($topics as $t): ?><?= part('topicrow', ['t' => $t]) ?><?php endforeach ?>
    <?= pager($number, $pages, fn ($n) => board_path($board, $n)) ?>
<?php else: ?>
    <div class="empty"><h2>No topics yet</h2><?php if ($start): ?><a class="btn" href="<?= e(url("/board/$board[id]/new")) ?>">New topic</a><?php endif ?></div>
<?php endif ?>
  </div>
</div>
</main><div class="tail"></div>
