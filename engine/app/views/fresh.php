<?php defined('TOWN') || exit ?>
<main id="main" class="wrap">
<div class="thead"><div><h1><?= e($title) ?></h1></div>
<div class="acts"><?php if ($me && $topics): ?><?= press('/read', '<button class="btn plain">' . ico('check') . 'Mark all as read</button>') ?><?php endif ?></div></div>
<div class="quay list"><div class="face">
<?php if ($topics): ?>
<?php foreach ($topics as $t): ?><?= part('topicrow', ['t' => $t, 'place' => $names[$t['board']]]) ?><?php endforeach ?>
<?php if ($number > 1 || $more): ?><nav class="pages" aria-label="Pages"><?php if ($number > 1): ?><a href="<?= e(url($number === 2 ? '/new' : '/new/' . ($number - 1))) ?>" rel="prev">Newer topics</a><?php endif ?><span class="gap"></span><?php if ($more): ?><a href="<?= e(url('/new/' . ($number + 1))) ?>" rel="next">Older topics</a><?php endif ?></nav><?php endif ?>
<?php else: ?>
<div class="empty"><h2><?= $me ? 'No new posts' : 'No posts yet' ?></h2><a class="btn" href="<?= e(url('/boards')) ?>">Browse boards</a></div>
<?php endif ?>
</div></div></main><div class="tail"></div>
