<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<form method="post" action="<?= e(url('/reset')) ?>"><?= app()->csrf->field() ?><input type="hidden" name="ticket" value="<?= e($ticket) ?>">
<?= field('password', 'New password', ['type' => 'password', 'hint' => 'At least 10 characters.', 'more' => 'autocomplete="new-password" required minlength="10" maxlength="72" autofocus'], $bad) ?>
<div class="end"><button class="btn">Save and sign in</button></div></form>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => $title, 'text' => 'This signs out all your devices.', 'mark' => 'mailbox', 'form' => $form]) ?>
