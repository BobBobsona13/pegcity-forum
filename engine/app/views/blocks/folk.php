<?php defined('TOWN') || exit ?>
<section<?= $tag ?> class="crowd quay" aria-label="<?= $count > 1 ? 'New members' : 'Members' ?>"><div class="line"><?php foreach ($people as $m): ?><a href="<?= e(url(member_path($m))) ?>"><?= e($m['name']) ?><?= figure($m) ?></a><?php endforeach ?></div></section>
