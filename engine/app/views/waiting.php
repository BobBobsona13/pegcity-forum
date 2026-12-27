<?php defined('TOWN') || exit ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/news')) ?>">News</a></nav>
<div class="thead"><div><h1>Drafts</h1></div><div class="acts"><a class="btn" href="<?= e(url('/news/new')) ?>"><?= ico('edit') ?>Write news</a></div></div>
<div class="quay list"><div class="face">
<?php if (!$place): ?><p class="note"><?= ico('warn') ?><span>No news board set. Choose one in the admin panel first.</span></p><?php endif ?>
<?php if ($list): ?><ul class="waits"><?php foreach ($list as $s): $pic = app()->news->cover($s['cover'], $clips[-$s['id']] ?? [], (string) $s['body']); ?>
  <li<?= $s['why'] !== '' ? ' class="gone"' : '' ?>><a class="im" href="<?= e(url("/news/$s[id]/edit")) ?>" tabindex="-1" aria-hidden="true"><?= $pic ? print_img($pic, '160px') : ico('image') ?></a>
  <div><h3><a href="<?= e(url("/news/$s[id]/edit")) ?>"><?= e($s['title']) ?></a><?php if ($s['lamp']): ?> <span class="tag"><?= ico('lamp') ?>Pinned</span><?php endif ?></h3>
  <p><?php if ($s['why'] !== ''): ?><b>Not published.</b> <?= e($s['why']) ?><?php elseif ($s['up_at']): ?><?= ico('clock') ?>Scheduled for <?= at($s['up_at']) ?><?php else: ?>Draft<?php endif ?></p><p>By <?= isset($who[$s['member']]) ? who($who[$s['member']], $s['name']) : e($s['name']) ?>, edited <?= e(ago($s['changed_at'])) ?></p></div>
  <div class="acts"><a class="btn plain" href="<?= e(url("/news/$s[id]/edit")) ?>"><?= ico('edit') ?>Edit</a><details class="drop"><summary class="btn plain" aria-label="Delete draft" title="Delete draft"><?= ico('bin') ?></summary><div><?= press("/news/$s[id]/drop", '<p>This cannot be undone.</p><button class="red">' . ico('bin') . 'Delete draft</button>') ?></div></details></div></li>
<?php endforeach ?></ul>
<?php else: ?><div class="empty"><h2>No drafts</h2></div><?php endif ?>
</div></div></main><div class="tail"></div>
