<?php defined('TOWN') || exit ?>
<?php
$lead = $number === 1 ? array_shift($list) : null;
$talk = fn (array $t) => $t['posts'] > 1 ? many($t['posts'] - 1, 'reply', 'replies') : 'No replies yet';
$wide = '(max-width: 700px) 94vw, 720px';
?>
<main id="main" class="wrap place">
<div class="bhead"><h1>News</h1>
  <div class="acts"><?php if ($write): ?><a class="btn" href="<?= e(url('/news/new')) ?>"><?= ico('edit') ?>Write news</a><a class="btn plain" href="<?= e(url('/news/waiting')) ?>"><?= ico('clock') ?>Drafts<?= $waits ? " ($waits)" : '' ?></a><?php endif ?><?php if ($feed): ?><a class="btn plain" href="<?= e(url('/news/feed')) ?>"><?= ico('feed') ?>RSS</a><?php endif ?></div></div>
<div class="quay <?= $lead ? 'lit' : 'deck' ?>">
<?php if ($lead): ?>
  <div class="stands"><a class="print" href="<?= e(url(topic_path($lead))) ?>" tabindex="-1" aria-hidden="true"><?= story_pic($lead, $wide, 'fetchpriority="high"') ?></a><div class="lamp" aria-hidden="true"><i class="beam"></i><?= pic('b-lamp', 'b-lamp-night', 'width="640" height="640" alt=""') ?></div></div>
<?php else: ?>
  <div class="here" aria-hidden="true"><?= pic('b-lamp', 'b-lamp-night', 'class="bld" width="640" height="640" alt=""') ?></div>
<?php endif ?>
  <div class="face">
<?php if ($lead): ?>
  <article class="topstory"><div><h2><a href="<?= e(url(topic_path($lead))) ?>"><?= e($lead['title']) ?></a></h2><?php if ($x = app()->news->says($lead, 320)): ?><p><?= e($x) ?></p><?php endif ?></div>
  <div class="by2"><?= faced($lead['by']) ?><p><b><?= who($lead['by'], $lead['name']) ?></b><?= at($lead['when']) ?><span class="num"><?= e($talk($lead)) ?></span></p><a class="btn" href="<?= e(url(topic_path($lead))) ?>">Read more</a></div></article>
<?php endif ?>
<?php if ($list): ?>
  <?php if ($lead): ?><h2 class="hide">Older news</h2><?php endif ?>
  <ol class="briefs"><?php foreach ($list as $t): $im = $t['pic'] || $t['picked']; ?><li<?= $im ? '' : ' class="bare"' ?>><time datetime="<?= gmdate('Y-m-d\TH:i:s\Z', $t['when']) ?>" data-day><b class="num"><?= date('j', $t['when']) ?></b><?= date(now() - $t['when'] < 86400 * 300 ? 'F' : 'F Y', $t['when']) ?></time>
    <div><h3><a href="<?= e(url(topic_path($t))) ?>"><?= e($t['title']) ?></a></h3><?php if ($x = app()->news->says($t, 190)): ?><p><?= e($x) ?></p><?php endif ?><p class="byline num"><?= who($t['by'], $t['name']) ?><?php if ($t['picked']): ?> in <a href="<?= e(url(board_path($t['place']))) ?>"><?= e($t['place']['name']) ?></a><?php endif ?>, <?= e(lcfirst($talk($t))) ?></p></div>
    <?php if ($im): ?><a class="im" href="<?= e(url(topic_path($t))) ?>" tabindex="-1" aria-hidden="true"><?= story_pic($t, '(max-width: 700px) 94vw, 280px') ?></a><?php endif ?></li><?php endforeach ?></ol>
  <?= pager($number, $pages, fn ($n) => $n > 1 ? "/news/$n" : '/news') ?>
<?php elseif (!$lead): ?>
  <div class="empty"><h2>No news yet</h2><?php if ($write): ?><a class="btn" href="<?= e(url('/news/new')) ?>">Write news</a><?php endif ?></div>
<?php endif ?>
  </div>
</div>
</main><div class="tail"></div>
