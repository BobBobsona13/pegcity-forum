<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<form method="post" action="<?= e(url('/confirm')) ?>"><?= app()->csrf->field() ?><input type="hidden" name="ticket" value="<?= e($ticket) ?>"><div class="end"><button class="btn">Confirm email</button></div></form>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => $title, 'text' => '', 'mark' => 'mailbox', 'form' => $form]) ?>
