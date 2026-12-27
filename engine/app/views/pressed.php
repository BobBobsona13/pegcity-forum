<?php defined('TOWN') || exit ?>
<?php $pics = array_values(array_filter($clips, fn ($c) => $c['pic'])); ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/news')) ?>">News</a><span>/</span><a href="<?= e(url(topic_path($t))) ?>"><?= e($t['title']) ?></a></nav>
<section class="reply quay write share story"><?= figure(app()->me(), 'class="stand" alt=""') ?><div class="face"><div><h1><?= e($title) ?></h1><?php if (!$home): ?><p>The topic stays in its board and also shows in the news.</p><?php endif ?></div>
<form class="writer" method="post" action="<?= e(url("/news/topic/$t[id]")) ?>"><?= app()->csrf->field() ?>
<?php if ($wrong): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($wrong) ?></span></p><?php endif ?>
<p class="which"><b><?= e($t['title']) ?></b>By <?= e($t['name']) ?>, <?= at($t['made']) ?></p>
<?= field('line', 'Summary', ['value' => $line, 'hint' => 'Leave empty to use the first lines.', 'more' => 'maxlength="' . Town\Town\News::LINE . '" autocomplete="off" autofocus'], $bad) ?>
<?= part('coverpick', ['pics' => $pics, 'cover' => $cover]) ?>
<label class="tick"><input type="checkbox" name="lamp" value="1"<?= $lamp ? ' checked' : '' ?>><span>Pin to the top</span></label>
<div class="send"><button class="btn"><?= $on ? 'Save' : 'Add to news' ?></button><a href="<?= e(url(topic_path($t))) ?>">Cancel</a></div></form>
<?php if ($on && !$home): ?><?= press("/news/topic/$t[id]/out", '<button class="btn plain">' . ico('out') . 'Remove from news</button>', [], 'apart') ?><?php endif ?></div></section>
</main><div class="tail"></div>
