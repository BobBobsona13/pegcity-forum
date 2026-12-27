<?php defined('TOWN') || exit ?>
<?php
$path = fn (int $n) => topic_path($t, $n);
$alive = array_filter($posts, fn ($p) => !$p['hidden']);
// tall houses are for what people liked: five likes at least, and close to the best of this page
$top = array_column($alive, 'likes'); rsort($top);
$tall = max(5, (int) ceil(($top[3] ?? $top[0] ?? 0) * .6));
$floors = fn ($p) => $p['likes'] < 1 ? 2 : ($p['likes'] >= $tall ? 4 : 3);
$last = $number === $pages;
?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/boards#s' . $t['place']['section'])) ?>"><?= e($t['place']['section_name']) ?></a><span>/</span><a href="<?= e(url(board_path($t['place']))) ?>"><?= e($t['place']['name']) ?></a></nav>
<div class="thead"><div><h1><?= e($t['title']) ?></h1><p>Started by <?= who($starter, $t['name']) ?> on <?= at($t['made']) ?>. <span class="num"><?= e(many(max(0, $t['posts'] - 1), 'reply', 'replies')) ?>, <?= e(many($t['views'], 'view', 'views')) ?>.</span></p>
<?php if ($t['pinned'] || $t['locked'] || $t['hidden'] || $inNews): ?><p class="tags"><?php if ($inNews): ?><a class="tag" href="<?= e(url('/news')) ?>"><?= ico('lamp') ?>News</a><?php endif ?><?php if ($t['hidden']): ?><span class="tag"><?= ico('bin') ?>Removed<?= $t['hidden_why'] !== '' ? ': ' . e($t['hidden_why']) : '' ?></span><?php endif ?><?php if ($t['pinned']): ?><span class="tag"><?= ico('pin') ?>Pinned</span><?php endif ?><?php if ($t['locked']): ?><span class="tag"><?= ico('lock') ?>Locked</span><?php endif ?></p><?php endif ?></div>
  <div class="acts"><?php if ($tools || $press): ?>
    <details class="drop"><summary class="btn plain"><?= ico('tools') ?>Tools</summary><div>
<?php if ($press): ?>      <a class="way2" href="<?= e(url("/news/topic/$t[id]")) ?>"><?= ico('lamp') ?><?= $inNews ? 'Edit news entry' : 'Add to news' ?></a>
<?php endif ?><?php if ($tools): ?>
      <div class="two2"><?= press("/topic/$t[id]/tools", '<button>' . ico('pin') . ($t['pinned'] ? 'Unpin' : 'Pin') . '</button>', ['do' => $t['pinned'] ? 'unpin' : 'pin']) ?><?= press("/topic/$t[id]/tools", '<button>' . ico('lock') . ($t['locked'] ? 'Unlock' : 'Lock') . '</button>', ['do' => $t['locked'] ? 'unlock' : 'lock']) ?></div>
      <?= press("/topic/$t[id]/tools", '<label for="t-name">Title</label><input id="t-name" name="subject" value="' . e($t['title']) . '" required maxlength="200"><button>' . ico('edit') . 'Rename</button>', ['do' => 'rename']) ?>
      <?php if ($to): ?><?= press("/topic/$t[id]/tools", '<label for="t-board">Move to</label><select id="t-board" name="board" required><option value="">Choose a board</option>' . implode('', array_map(fn ($b) => "<option value=\"$b[id]\">" . e($b['name']) . '</option>', $to)) . '</select><button>' . ico('out') . 'Move</button>', ['do' => 'move']) ?><?php endif ?>
<?php if (!$t['hidden']): ?>      <div class="two2 ways"><a class="way2" href="<?= e(url("/topic/$t[id]/split", $number > 1 ? ['page' => $number] : [])) ?>"><?= ico('split') ?>Split</a><a class="way2" href="<?= e(url("/topic/$t[id]/merge")) ?>"><?= ico('merge') ?>Merge</a></div>
<?php endif ?>      <?= $t['hidden'] ? press("/topic/$t[id]/tools", '<button>' . ico('reply') . 'Restore topic</button>', ['do' => 'restore']) : press("/topic/$t[id]/tools", '<label for="t-why">Reason (staff only)</label><input id="t-why" name="why" maxlength="200"><button class="red">' . ico('bin') . 'Remove topic</button>', ['do' => 'remove']) ?>

    <?php endif ?></div></details><?php endif ?>
    <?php if ($me): ?><?= press("/topic/$t[id]/follow", '<button class="btn plain" aria-pressed="' . ($follows ? 'true' : 'false') . '">' . ico($follows ? 'check' : 'bell') . '<span data-on="Following" data-off="Follow">' . ($follows ? 'Following' : 'Follow') . '</span></button>', ['on' => $follows ? 0 : 1], 'follow') ?><?php endif ?>

    <?php if ($closed === ''): ?><a class="btn" href="#reply"><?= ico('reply') ?>Reply</a><?php endif ?></div></div>

<div class="terrace"><nav class="houses" aria-label="Posts on this page"><?php foreach ($alive as $p): $f = $floors($p); $h = "h-{$p['by']['house']}-$f"; $lit = $p['id'] > $seen; ?><a class="f<?= $f ?>" href="#p<?= $p['id'] ?>" aria-label="Post <?= $p['number'] ?> by <?= e($p['name']) ?><?= $lit ? ', unread' : '' ?>"><?php if ($p['staff']): ?><i class="mast"></i><?php endif ?><?= pic($h . ($lit ? '-lit' : ''), "$h-n" . ($lit ? '-lit' : ''), 'width="170" height="520" alt=""') ?><span class="tip" aria-hidden="true"><b>Post <?= $p['number'] ?> by <?= e($p['name']) ?></b><?= $p['likes'] ? e(many($p['likes'], 'like', 'likes')) : 'No likes yet' ?></span></a><?php endforeach ?><?php if ($last && $closed === '' && count($alive) < 20): ?><a class="plotsign" href="#reply">Reply here</a><?php endif ?></nav>
<div class="quay"><div class="face">
  <div class="key"><span>Each house is a post. Taller means more likes<?= $me ? ', lit means unread' : '' ?>.</span><?php if ($unread): ?><a href="<?= e(url("/post/$unread")) ?>">First unread post</a><?php elseif (!$last): ?><a href="<?= e(url("/post/$t[last_post]")) ?>">Last post</a><?php endif ?></div>
  <div class="body"><div class="posts">
<?php if ($pages > 1 && $number > 1): ?><?= pager($number, $pages, $path) ?><?php endif ?>
<?php foreach ($posts as $p): $id = $p['id']; $mine = $me && $p['member'] === $me['id']; $p['in'] = $t; $edit = app()->writing->mayEdit($me, $p); ?>
<?php if ($p['hidden']): ?>
  <article class="post gone" id="p<?= $id ?>"><p><?= ico('bin') ?><span>Post by <b><?= e($p['name']) ?></b>, <?= at($p['made']) ?>. Removed by <?= e($p['remover'] ?: 'staff') ?><?= $p['hidden_why'] !== '' ? ', reason: ' . e($p['hidden_why']) : '' ?>.</span></p><details><summary>Show</summary><div class="say"><?= told($p['body'], $clips[$id] ?? []) ?></div></details><?= press("/post/$id/restore", '<button class="btn plain">Restore</button>') ?></article>
<?php continue; endif ?>
<?php if (isset($blocked[$p['member']])): ?>
  <article class="post gone quiet" id="p<?= $id ?>"><p><?= ico('stop') ?><span>Post by <b><?= who($p['by'], $p['name']) ?></b> (blocked), <?= at($p['made']) ?></span></p><details><summary>Show</summary><div class="say"><?= told($p['body'], $clips[$id] ?? []) ?></div></details></article>
<?php continue; endif ?>
  <article class="post<?= $p['staff'] ? ' staff' : '' ?>" id="p<?= $id ?>" data-post="<?= $id ?>" data-name="<?= e($p['name']) ?>"><div class="who"><?= faced($p['by']) ?><b><?= who($p['by'], $p['name']) ?></b><?php if ($p['staff']): ?><span class="role"><?= e($p['title']) ?></span><?php elseif ($p['member'] === $t['member'] && $p['member']): ?><span class="role maker">Topic starter</span><?php elseif ($p['title'] !== ''): ?><span class="role"><?= e($p['title']) ?></span><?php endif ?><?php if ($p['by']['id']): ?><p>Joined <?= e(date('F Y', $p['by']['joined'])) ?></p><p><?= e(many($p['by']['posts'], 'post', 'posts')) ?></p><?php else: ?><p>Former member</p><?php endif ?></div><div class="tale"><div class="when"><?= at($p['made']) ?><a class="num" href="<?= e(url("/post/$id")) ?>">Post <?= $p['number'] ?></a></div>
    <div class="say"><?= told($p['body'], $clips[$id] ?? []) ?></div>
    <?php if ($p['edited_at']): ?><p class="was">Edited by <?= e($p['edited_by']) ?>, <?= at($p['edited_at']) ?></p><?php endif ?><?php if (isset($signs[$p['member']])): ?><div class="penned"><?= $signs[$p['member']] ?></div><?php endif ?>

    <div class="tools"><?php if ($me && !$mine && app()->can('post.like', $t['board'])): ?><?= press("/post/$id/like", '<button' . ($p['liked'] ? ' class="on"' : '') . ' aria-pressed="' . ($p['liked'] ? 'true' : 'false') . '" aria-label="Like this post">' . ico('heart') . "<span class=\"num\">$p[likes]</span></button>", ['on' => $p['liked'] ? 0 : 1], 'like') ?><?php elseif ($p['likes']): ?><span class="likes" title="<?= e(many($p['likes'], 'like', 'likes')) ?>"><?= ico('heart') ?><span class="num"><?= $p['likes'] ?></span></span><?php endif ?>
    <?php if ($closed === ''): ?><a href="#reply"><?= ico('reply') ?>Reply</a><a class="quote" data-from="<?= e(url("/post/$id/quote")) ?>" href="<?= e(url("/topic/$t[id]/reply", ['quote' => $id])) ?>"><?= ico('quote') ?>Quote</a><?php endif ?>

    <span class="gap"></span><?php if ($edit): ?><a class="bare" href="<?= e(url("/post/$id/edit")) ?>" aria-label="Edit post" title="Edit post"><?= ico('edit') ?></a><?php if ($id === $t['first_post'] && $mine && !$tools): ?><details class="drop"><summary class="bare" aria-label="Remove topic" title="Remove topic"><?= ico('bin') ?></summary><div><?= $drop ? press("/post/$id/remove", '<button class="red">' . ico('bin') . 'Remove topic</button>') : '<p class="hint">Topics with replies can only be removed by staff.</p>' ?></div></details><?php elseif ($id !== $t['first_post']): ?><details class="drop"><summary class="bare" aria-label="Remove post" title="Remove post"><?= ico('bin') ?></summary><div><?= press("/post/$id/remove", ($mine ? '' : "<label for=\"why$id\">Reason (staff only)</label><input id=\"why$id\" name=\"why\" maxlength=\"200\">") . '<button class="red">' . ico('bin') . 'Remove post</button>') ?></div></details><?php endif ?><?php endif ?><?php if ($me && !$mine && app()->can('post.report', $t['board'])): ?><a class="bare" href="<?= e(url("/post/$id/report")) ?>" aria-label="Report post" title="Report post"><?= ico('flag') ?></a><?php endif ?></div></div></article>
<?php endforeach ?>
  <?= pager($number, $pages, $path) ?>
  </div>
  <aside class="rail">
    <section><?= $mark ? pic("b-$mark", "b-$mark-night", 'class="bld" width="640" height="640" alt=""') : '' ?><h2><a href="<?= e(url(board_path($t['place']))) ?>">In <?= e($t['place']['name']) ?></a></h2><p><?= $count > 1 ? number_format($count) . ' online. ' : '' ?><?= e($t['place']['about']) ?></p></section>
    <?php if (count($pics) > 1): ?><section class="topic-pics"><h2>Pictures in this topic</h2><ul><?php foreach ($pics as $c): ?><li><a href="<?= e(url("/post/$c[post]")) ?>"><?= print_img($c, '110px', 'Picture') ?></a></li><?php endforeach ?></ul></section><?php endif ?>
    <?php if ($talkers): ?><section><h2>Participants</h2><ul class="rows"><?php foreach ($talkers as [$m, $n]): ?><li><?= faced($m) ?><div><b><?= who($m) ?></b><span><?= e(many($n, 'post', 'posts')) ?></span></div></li><?php endforeach ?></ul></section><?php endif ?>

    <?php if (count($reading) > 1): ?><section><h2>Reading now</h2><div class="heads"><?php foreach ($reading as $m): ?><a href="<?= e(url(member_path($m))) ?>" title="<?= e($m['name']) ?>"><?= face($m) ?><span class="hide"><?= e($m['name']) ?></span></a><?php endforeach ?></div></section><?php endif ?>

    <?php if ($others): ?><section><h2>More in this board</h2><ul class="rel"><?php foreach ($others as $o): ?><li><a href="<?= e(url(topic_path($o))) ?>"><?= e($o['title']) ?></a><span><?= e($o['name']) ?>, <?= e(many(max(0, $o['posts'] - 1), 'reply', 'replies')) ?></span></li><?php endforeach ?></ul></section><?php endif ?>

  </aside></div>
</div></div></div>

<?php if ($closed === ''): ?>
<section class="reply quay" id="reply"><?= figure($me, 'class="stand" alt=""') ?><div class="face"><div><h2>Your reply</h2></div>
  <?= part('editor', ['editor' => ['action' => "/topic/$t[id]/reply", 'draft' => "topic$t[id]", 'button' => 'Post reply', 'hint' => 'Write a reply', 'label' => 'Your reply', 'quiet' => true, 'calls' => true, 'looks' => app()->check->post($me, $t['board']) ? 'Your post needs approval.' : '', 'clips' => $may ? ['list' => [], 'add' => true] : null]]) ?></div></section>
<?php else: ?>
<section class="noreply" id="reply"><p><?= $t['locked'] ? ico('lock') : '' ?><?= e($closed) ?></p><?php if (!$me && !$t['locked']): ?><div class="acts"><a class="btn" href="<?= e(url('/signin', ['to' => topic_path($t, $pages)])) ?>">Sign in</a><?php if (app()->settings->get('join') !== 'closed'): ?><a class="btn plain" href="<?= e(url('/join')) ?>">Join</a><?php endif ?></div><?php endif ?></section>
<?php endif ?>
</main><div class="tail"></div>
