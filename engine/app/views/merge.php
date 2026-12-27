<?php defined('TOWN') || exit ?>
<?php $says = fn (array $x) => many($x['posts'], 'post', 'posts') . ' in ' . $x['place']['name'] . ', started by ' . $x['name'] . ' on ' . date('j F Y', $x['made']); ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url(board_path($t['place']))) ?>"><?= e($t['place']['name']) ?></a><span>/</span><a href="<?= e(url(topic_path($t))) ?>"><?= e($t['title']) ?></a></nav>
<section class="reply quay write share"><?= figure(app()->me(), 'class="stand" alt=""') ?><div class="face"><div><h1>Merge topics</h1><?php if ($o): ?><p>Posts are sorted by date. The old link redirects to the merged topic.</p><?php endif ?></div>
<?php if ($o): ?>
<form class="writer" method="post" action="<?= e(url("/topic/$t[id]/merge")) ?>"><?= app()->csrf->field() ?><input type="hidden" name="into" value="<?= $o['id'] ?>">
<?php if ($wrong): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($wrong) ?></span></p><?php endif ?>
<div class="twain"><p class="which"><b><?= e($t['title']) ?></b><?= e($says($t)) ?></p><p class="goesto"><?= ico('down') ?>into</p><p class="which"><b><a href="<?= e(url(topic_path($o))) ?>"><?= e($o['title']) ?></a></b><?= e($says($o)) ?></p></div>
<?= field('subject', 'Title', ['value' => $subject, 'more' => 'required maxlength="200" autocomplete="off"'], []) ?>
<?php if ($out): ?><p class="hint">This removes the topic from the news.</p><?php endif ?>
<div class="send"><button class="btn">Merge</button><a href="<?= e(url("/topic/$o[id]/merge", ['into' => $t['id']])) ?>">Swap</a><a href="<?= e(url("/topic/$t[id]/merge")) ?>">Choose another</a></div></form>
<?php else: ?>
<div class="writer"><p class="which"><b><?= e($t['title']) ?></b><?= e($says($t)) ?></p>
<form class="hunt" action="<?= e(url("/topic/$t[id]/merge")) ?>"><?= asks("/topic/$t[id]/merge") ?><?= field('into', 'Merge into', ['value' => $q, 'hint' => 'Title, link or number.', 'more' => 'required maxlength="300" autocomplete="off" autofocus'], array_filter(['into' => $wrong])) ?><button class="btn"><?= ico('find') ?>Find</button></form>
<?php if ($list): ?><div><h2><?= $found ? 'Results' : ($wide ? 'Newest topics' : 'Newest in ' . e($t['place']['name'])) ?></h2><ul class="lineup"><?php foreach ($list as $x): ?><li><a href="<?= e(url("/topic/$t[id]/merge", ['into' => $x['id']])) ?>"><b><?= e($x['title']) ?></b><span><?= e($x['name']) ?>, <?= e(ago($x['made'])) ?><?= $found || $wide ? ', in ' . e($x['board']) : '' ?></span></a></li><?php endforeach ?></ul></div>
<?php elseif ($found): ?><p>No topics found.</p><?php endif ?>
<div class="send"><a href="<?= e(url(topic_path($t))) ?>">Cancel</a></div></div>
<?php endif ?></div></section>
</main><div class="tail"></div>
