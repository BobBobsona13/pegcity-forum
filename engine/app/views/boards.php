<?php defined('TOWN') || exit ?>
<main id="main">
<div class="wrap place"><div class="thead"><div><h1>Boards</h1><p class="num"><?= $topics ? e(many($topics, 'topic', 'topics')) . ', ' . e(many($posts, 'post', 'posts')) : 'No topics yet' ?></p></div>
<div class="acts"><?php if ($fresh): ?><a class="btn" href="<?= e(url('/new')) ?>"><?= ico('bell') ?>New posts</a><?= press('/read', '<button class="btn plain">' . ico('check') . 'Mark all as read</button>') ?><?php endif ?></div></div></div>
<?= $streets ?>
</main><div class="tail"></div>
