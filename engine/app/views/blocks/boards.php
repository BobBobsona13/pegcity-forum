<?php defined('TOWN') || exit ?>
<div<?= $tag ?> class="wrap streets" id="boards">
<?php foreach ($streets as $s => $list): ?>
  <section class="street" id="s<?= $list[0]['section'] ?>"><h2><?= e($list[0]['section_name']) ?></h2>
  <?php foreach (Town\Town\Boards::rows($list) as $row): ?>
    <div class="quay"><div class="face" style="--n:<?= count($row) ?>">
    <?php foreach ($row as $b): $mark = isset($marks[$b['landmark']]) ? $b['landmark'] : ''; ?>
      <article class="board" id="b<?= $b['id'] ?>"><?= $mark ? pic("b-$mark", "b-$mark-night", 'class="bld" width="640" height="640" loading="lazy" alt=""') : pic('h-' . $b['id'] % 10 . '-' . (2 + $b['id'] % 2), 'h-' . $b['id'] % 10 . '-' . (2 + $b['id'] % 2) . '-n', 'class="bld plainhouse" width="170" height="520" loading="lazy" alt=""') ?>
        <h3><a href="<?= e(url(board_path($b))) ?>"><?= e($b['name']) ?></a><?php if ($n = $fresh[$b['id']] ?? 0): ?><span class="new"><?= $n ?> new</span><?php endif ?></h3><?php if ($b['about'] !== ''): ?><p><?= e($b['about']) ?></p><?php endif ?>
        <?php if ($l = $last[$b['id']] ?? null): ?><div class="last"><?= faced($l['last']) ?><a href="<?= e(url("/post/$l[last_post]")) ?>"><?= e($l['title']) ?></a><span><?= who($l['last'], $l['last_name']) ?>, <?= e(ago($l['last_at'])) ?></span></div><?php elseif (!isset($readable[$b['id']])): ?><p class="none"><?= $me ? 'You cannot view this board.' : 'Sign in to view this board.' ?></p><?php else: ?><p class="none">No topics yet.</p><?php endif ?><?php if ($b['topics'] && isset($readable[$b['id']])): ?><p class="count num"><?= e(many($b['topics'], 'topic', 'topics')) ?>, <?= e(many($b['posts'], 'post', 'posts')) ?></p><?php endif ?>

      </article>
    <?php endforeach ?>
    </div></div>
  <?php endforeach ?>
  </section>
<?php endforeach ?>
<?php if (!$streets): ?><section class="street"><h2>No boards yet</h2></section><?php endif ?>
</div>
