<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<?php if ($on): ?>
<form method="post" action="<?= e(url($to)) ?>"><p class="lead">Turn off email alerts for <?= e($m['name']) ?>?</p><div class="end"><button class="btn">Turn off</button></div></form>
<?php else: ?>
<p class="lead">Email alerts are off for <?= e($m['name']) ?>.</p><p>You can turn them back on under Account, Preferences.</p>
<?php endif ?>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => $title, 'text' => '', 'mark' => 'mailbox', 'form' => $form]) ?>
