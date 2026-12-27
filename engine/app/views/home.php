<?php defined('TOWN') || exit ?>
<main id="main">
<?php if ($map !== ''): ?><?= $map ?><?php else: ?>
<div class="wrap greet"><h1<?= mb_strlen($headline) > 56 ? ' class="long"' : '' ?>><?= e($headline) ?></h1><?php if (!$me && $open): ?><a class="btn" href="<?= e(url('/join')) ?>">Join</a><?php endif ?></div>
<?php endif ?>

<?php if ($todo): ?>
<section class="wrap first">
  <div class="sec"><div><h2>Finish setup</h2><p>Only admins see this.</p></div></div>
  <div class="quay"><div class="face"><div><h3>Test email, set permissions, arrange boards</h3><a class="btn" href="<?= e(url('/hall')) ?>">Open admin panel</a></div></div></div>
</section>
<?php endif ?>

<?php foreach ($rows as $row): ?>
<?php if ($row['whole']): ?><?= $row['cells'][0] ?>

<?php else: ?>
<div class="wrap two<?= $row['short'] ? ' short' : '' ?><?= ['6' => ' alone', '4-2' => '', '2-4' => ' r24', '3-3' => ' r33', '2-2-2' => ' r222'][implode('-', $row['widths'])] ?>">
<?= implode("\n", $row['cells']) ?>

</div>
<?php endif ?>
<?php endforeach ?>
</main>
<?= $folk !== '' ? $folk : '<div class="tail"></div>' ?>
