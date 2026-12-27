<?php defined('TOWN') || exit ?>
<?php /* What hangs under a post. */ ?>
<?php if ($pics): ?><div class="pinned"><?php foreach ($pics as $c): ?><?= clip_link($c, count($pics) > 1 ? '(min-width: 1100px) 400px, 50vw' : '(min-width: 1100px) 780px, 92vw') ?><?php endforeach ?></div><?php endif ?>
<?php if ($files): ?><div class="docks"><?php foreach ($files as $c): ?><a class="dock" href="<?= e(url("/clip/$c[id]")) ?>" rel="nofollow"><?= ico('file') ?><b><?= e($c['file_name']) ?></b><span><?= e(Town\Town\Photos::size($c['size'])) ?><?= $c['got'] ?? 0 ? ', ' . e(many($c['got'], 'download', 'downloads')) : '' ?></span></a><?php endforeach ?></div><?php endif ?>
