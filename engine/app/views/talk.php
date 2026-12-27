<?php defined('TOWN') || exit ?>
<?php
$rest = array_filter($t['folk'], fn ($m) => $m['id'] !== $me['id']);
$gone = array_filter($rest, fn ($m) => $m['left']);
$names = array_map(fn ($m) => '<b>' . who($m) . '</b>', array_diff_key($rest, $gone));
$end = array_pop($names);
$fresh = false;
?>
<main id="main" class="wrap place">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/letters')) ?>">Messages</a></nav>
<header class="bhead"><h1><?= e($t['title']) ?></h1><p><?= $end === null ? 'Everyone else has left.' : 'With ' . ($names ? implode(', ', $names) . ' and ' : '') . "$end." ?><?php if ($gone): ?> <?= e(implode(', ', array_column($gone, 'name'))) ?> left.<?php endif ?></p>
<div class="acts"><?php if ($closed === ''): ?><a class="btn" href="#reply"><?= ico('reply') ?>Reply</a><?php endif ?><details class="drop left"><summary class="btn plain"><?= ico('out') ?>Leave</summary><div><p>You will no longer see this conversation.<?= $end === null ? ' It will be deleted.' : '' ?></p><?= press("/letters/$t[id]/leave", '<button class="red">Leave conversation</button>') ?></div></details></div></header>
<div class="quay deck folks"><div class="here" aria-hidden="true"><?php foreach (array_diff_key($t['folk'], $gone) as $m): ?><span><?= e($m['id'] === $me['id'] ? 'You' : $m['name']) ?><?= figure($m) ?></span><?php endforeach ?></div>
<div class="face mail">
<?php if ($number > 1): ?><?= pager($number, $pages, fn ($p) => "/letters/$t[id]/$p") ?><?php endif ?>
<?php foreach ($list as $l): $m = $t['folk'][$l['member']] ?? Town\Town\Topics::nobody($l['name']); $mine = $l['member'] === $me['id']; ?>
<?php if (isset($blocked[$l['member']])): ?>
  <article class="letter hushed" id="l<?= $l['id'] ?>"><?= face($m) ?><details><summary>Message from <?= e($l['name']) ?> (blocked)</summary><div class="say"><?= told($l['body'], $clips[$l['id']] ?? []) ?></div></details></article>
<?php continue; endif ?>
<?php if (!$fresh && !$mine && $l['id'] > $t['mine']): $fresh = true; ?><p class="since" id="new"><span>New</span></p><?php endif ?>
  <article class="letter<?= $mine ? ' own' : '' ?>" id="l<?= $l['id'] ?>" data-name="<?= e($l['name']) ?>"><?= faced($m) ?><div class="sheet"><p class="from"><b><?= $mine ? 'You' : who($m, $l['name']) ?></b><?= at($l['made']) ?></p>
    <div class="say"><?= told($l['body'], $clips[$l['id']] ?? []) ?></div>
    <?php if ($closed === '' || !$mine): ?><p class="do"><?php if ($closed === ''): ?><a class="quote" data-from="<?= e(url("/letter/$l[id]/quote")) ?>" href="<?= e(url("/letters/$t[id]/reply", ['quote' => $l['id']])) ?>"><?= ico('quote') ?>Quote</a><?php endif ?><?php if (!$mine): ?><a href="<?= e(url("/letter/$l[id]/report")) ?>"><?= ico('flag') ?>Report</a><?php endif ?></p><?php endif ?></div></article>
<?php endforeach ?>
<?= pager($number, $pages, fn ($p) => "/letters/$t[id]/$p") ?>
</div></div>
<?php if ($closed === ''): ?>
<section class="reply quay" id="reply"><?= figure($me, 'class="stand" alt=""') ?><div class="face"><div><h2>Your reply</h2></div>
  <?= part('editor', ['editor' => ['action' => "/letters/$t[id]/reply", 'draft' => "talk$t[id]", 'button' => 'Send', 'hint' => 'Write a reply', 'label' => 'Your reply', 'quiet' => true, 'clips' => app()->letters->files($me) ? ['list' => [], 'add' => true] : null]]) ?></div></section>
<?php else: ?><section class="noreply" id="reply"><p><?= ico('lock') ?><?= e($closed) ?></p></section><?php endif ?>
</main><div class="tail"></div>
