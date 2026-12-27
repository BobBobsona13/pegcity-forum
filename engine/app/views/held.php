<?php defined('TOWN') || exit ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/alerts')) ?>">Alerts</a></nav>
<div class="thead"><div><h1>Waiting for approval</h1></div></div>
<div class="quay list"><div class="face">
<?php foreach ($list as $w): ?><?= part('waitrow', ['w' => $w, 'desk' => false]) ?><?php endforeach ?>
<?php if (!$list): ?><div class="empty"><h2>Nothing waiting</h2></div><?php endif ?>
</div></div></main><div class="tail"></div>
