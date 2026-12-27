<?php defined('TOWN') || exit ?>
<section<?= $tag ?>><div class="sec"><h2><?= e($title) ?></h2><a class="more" href="<?= e(url($more[0])) ?>"><?= e($more[1]) ?></a></div>
<div class="quay"><div class="face"><?php foreach ($list as $t): ?><?= part('topicrow', ['t' => $t, 'place' => $places[$t['board']] ?? null]) ?><?php endforeach ?></div></div></section>
