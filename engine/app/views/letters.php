<?php defined('TOWN') || exit ?>
<main id="main" class="wrap place post-office">
<header class="bhead"><h1>Messages</h1>
<?php if ($barred === ''): ?><div class="acts"><a class="btn" href="<?= e(url('/letters/new')) ?>"><?= ico('edit') ?>New message</a></div><?php else: ?><p><?= e($barred) ?></p><?php endif ?></header>
<div class="quay deck"><div class="here"><?= pic('b-mailbox', 'b-mailbox-night', 'class="bld" width="640" height="640" alt=""') ?></div><div class="face">
<?php foreach ($list as $t): $rest = array_filter($t['folk'], fn ($m) => $m['id'] !== $me['id']); $names = array_column($rest, 'name'); $mute = isset($blocked[$t['last_member']]); ?>
  <a class="talk<?= $t['new'] ? ' fresh' : '' ?>" href="<?= e(url("/letters/$t[id]" . ($t['new'] ? '#new' : "#l$t[last_letter]"))) ?>"><span class="pile p<?= min(3, count($rest)) ?>"><?php foreach (array_slice($rest, 0, 3) as $m): ?><?= face($m) ?><?php endforeach ?></span>
    <span class="what"><span class="with"><?= e(implode(', ', array_slice($names, 0, 4))) ?><?= count($names) > 4 ? ' and ' . e(many(count($names) - 4, 'other', 'others')) : '' ?></span><b><?= e($t['title']) ?></b><em><?php if ($mute): ?>Message from a blocked member<?php else: ?><?= $t['last_member'] === $me['id'] ? 'You: ' : (count($rest) > 1 ? e($t['last_name']) . ': ' : '') ?><?= e(app()->markup->plain($t['body'], 130) ?: 'Picture, file or quote') ?><?php endif ?></em></span>
    <span class="ago"><?= e(ago($t['last_at'], true)) ?><?php if ($t['new']): ?><b class="new"><?= number_format($t['new']) ?> new</b><?php endif ?></span></a>
<?php endforeach ?>
<?php if (!$list): ?><div class="empty"><h2>No messages yet</h2></div><?php endif ?>
<?php if ($number > 1 || $more): ?><nav class="pages" aria-label="Pages"><?php if ($number > 1): ?><a href="<?= e(url($number > 2 ? '/letters/page/' . ($number - 1) : '/letters')) ?>" rel="prev">Newer</a><?php endif ?><span class="gap"></span><?php if ($more): ?><a href="<?= e(url('/letters/page/' . ($number + 1))) ?>" rel="next">Older</a><?php endif ?></nav><?php endif ?>
</div></div></main><div class="tail"></div>
