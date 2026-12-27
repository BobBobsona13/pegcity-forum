<?php defined('TOWN') || exit ?>
<?php
// A short street with your house in the middle. Changes while you pick.
$near = array_values($near ?? []);
$left = array_slice($near, 0, 4); $right = array_slice($near, 4, 4);
$row = fn ($list) => implode('', array_map(fn ($m) => '<span title="' . e($m['name']) . '">' . house($m) . '</span>', $list));
?>
<div class="plot" data-img="<?= e(app()->req->base) ?>/assets/img/"><div class="hs l"><?= $row($left) ?></div><div class="yours"><?= house($of, 'class="yh" alt="Your house"') ?><div class="you"><b class="sign" data-empty="Your name"><?= e($of['name'] !== '' ? $of['name'] : 'Your name') ?></b><?= figure($of, 'class="yf" alt="Your figure"') ?></div></div><div class="hs r"><?= $row($right) ?></div></div>
