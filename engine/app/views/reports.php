<?php defined('TOWN') || exit ?>
<main id="main" class="wrap">
<div class="thead"><div><h1>Reports</h1></div></div>
<?php $calm = !$list && !$letters && !$things && !$hung ?>
<?php if (!$calm || !$waits): ?>
<div class="quay list"><div class="face">
<?php foreach ($list as $r): ?>
  <article class="case"><div><h2><a href="<?= e(url("/post/$r[post]")) ?>"><?= e($r['title']) ?></a></h2><p class="what"><b><?= e($r['author']) ?></b> <?php $said = app()->markup->plain($r['body'], 260) ?><?= $said === '' && isset($clips[$r['post']]) ? 'posted this' : 'wrote: ' . e($said ?: 'picture or quote') ?><?= $r['hidden'] ? ' (removed)' : '' ?></p>
<?php if ($c = $clips[$r['post']] ?? []): ?>  <p class="with"><?php foreach ($c as $x): ?><?= $x['pic'] ? '<img src="' . e(print_src($x, 'small')) . '" alt="">' : '<span>' . ico('file') . e($x['file_name']) . '</span>' ?><?php endforeach ?></p><?php endif ?>
  <ul><?php foreach ($r['said'] as [$who, $why, $made]): ?><li><?= ico('flag') ?><span><?= e($why) ?> <i><?= e($who) ?>, <?= e(ago($made)) ?></i></span></li><?php endforeach ?></ul></div>
  <div class="acts"><a class="btn" href="<?= e(url("/post/$r[post]")) ?>">View post</a><?= press("/reports/$r[post]", '<button class="btn plain">' . ico('check') . 'Done</button>') ?></div></article>
<?php endforeach ?>
<?php foreach ($things as $r): $to = $r['rating'] ? "/review/$r[rating]" : "/resource/$r[thing]"; ?>
  <article class="case"><div><h2><?= ico($r['rating'] ? 'star' : 'file') ?><a href="<?= e(url($to)) ?>"><?= $r['rating'] ? 'Review of ' : '' ?><?= e($r['title']) ?></a></h2><p class="what"><?php if ($r['rating']): ?><b><?= e($r['reviewer'] ?? 'Former member') ?></b> gave <?= e(many((int) $r['stars'], 'star', 'stars')) ?><?= $r['said_there'] ? ' and wrote: ' . e(app()->markup->plain($r['said_there'], 260)) : '' ?><?= $r['review_hidden'] ? ' (removed)' : '' ?><?php else: ?>Shared by <b><?= e($r['author']) ?></b>. <?= e($r['line']) ?><?= $r['hidden'] ? ' (removed)' : '' ?><?php endif ?></p>
  <ul><?php foreach ($r['said'] as [$who, $why, $made]): ?><li><?= ico('flag') ?><span><?= e($why) ?> <i><?= e($who) ?>, <?= e(ago($made)) ?></i></span></li><?php endforeach ?></ul></div>
  <div class="acts"><a class="btn" href="<?= e(url($to)) ?>">View</a><?= press("/reports/resource/$r[thing]" . ($r['rating'] ? "/$r[rating]" : ''), '<button class="btn plain">' . ico('check') . 'Done</button>') ?></div></article>
<?php endforeach ?>
<?php foreach ($hung as $r): $what = $r['remark'] ? 'comment' : ($r['picture'] ? 'picture' : 'album'); $to = "/$what/" . ($r['remark'] ?: ($r['picture'] ?: $r['album'])); $off = $r['remark'] ? $r['remark_hidden'] : ($r['picture'] ? $r['picture_hidden'] : $r['album_hidden']); $name = (string) $r['picture_title'] !== '' ? $r['picture_title'] : $r['title']; ?>
  <article class="case"><div><h2><?= ico($r['remark'] ? 'reply' : 'image') ?><a href="<?= e(url($to)) ?>"><?= ['comment' => 'Comment on ', 'picture' => 'Picture in ', 'album' => 'Album '][$what] ?><?= e($r['remark'] ? $name : $r['title']) ?></a></h2><?php if ($r['picture'] && !$r['remark'] && (string) $r['file'] . $r['link'] !== ''): ?><a class="peep" href="<?= e(url($to)) ?>" tabindex="-1" aria-hidden="true"><?= print_img($r, '240px') ?></a><?php endif ?><p class="what"><?php if ($r['remark']): ?><b><?= e($r['writer'] ?? 'Former member') ?></b> wrote: <?= e(app()->markup->plain((string) $r['said_there'], 260) ?: 'picture or quote') ?><?php else: ?>Added by <b><?= e($r['maker']) ?></b>.<?php $x = app()->markup->plain((string) ($r['picture'] ? $r['picture_about'] : $r['about']), 260); ?> <?= e(($r['picture'] && $r['picture_title'] !== '' ? "$r[picture_title]. " : '') . $x) ?><?php endif ?><?= $off ? ' (removed)' : '' ?></p>
  <ul><?php foreach ($r['said'] as [$who, $why, $made]): ?><li><?= ico('flag') ?><span><?= e($why) ?> <i><?= e($who) ?>, <?= e(ago($made)) ?></i></span></li><?php endforeach ?></ul></div>
  <div class="acts"><a class="btn" href="<?= e(url($to)) ?>">View</a><?= press("/reports$to", '<button class="btn plain">' . ico('check') . 'Done</button>') ?></div></article>
<?php endforeach ?>
<?php foreach ($letters as $l): ?>
  <article class="case"><div><h2><?= ico('mail') ?>Message from <?= who($l['by'], $l['name']) ?></h2><p class="what"><?= at($l['made']) ?>, conversation between <?= (int) $l['folk'] ?> people. You only see this message.</p><blockquote><div class="say"><?= told($l['body'], $l['clips']) ?></div></blockquote>
  <ul><?php foreach ($l['said'] as [$who, $why, $made]): ?><li><?= ico('flag') ?><span><?= e($why) ?> <i><?= e($who) ?>, <?= e(ago($made)) ?></i></span></li><?php endforeach ?></ul></div>
  <div class="acts"><?= press("/reports/letter/$l[letter]", '<button class="btn plain">' . ico('check') . 'Done</button>') ?></div></article>
<?php endforeach ?>
<?php if ($calm): ?><div class="empty"><h2>No reports</h2></div><?php endif ?>
</div></div>
<?php endif ?>
<?php if ($waits): ?><section class="gate" id="waits"><div class="sec"><div><h2>Waiting for approval</h2></div></div>
<div class="quay list"><div class="face"><?php foreach ($waits as $w): ?><?= part('waitrow', ['w' => $w, 'desk' => true]) ?><?php endforeach ?></div></div></section><?php endif ?>
</main><div class="tail"></div>
