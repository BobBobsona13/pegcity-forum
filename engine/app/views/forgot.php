<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<?php if ($sent): ?><p class="lead">If that email is registered, we sent a reset link. It works for one hour.</p><p>Check your spam folder too.</p><p><a class="btn" href="<?= e(url('/signin')) ?>">Back to sign in</a></p>
<?php else: ?><form method="post" action="<?= e(url('/forgot')) ?>"><?= app()->csrf->field() ?>
<?= field('mail', 'Email address', ['type' => 'email', 'value' => $mail ?? '', 'more' => 'autocomplete="email" required maxlength="200" autofocus'], $bad) ?>
<div class="end"><button class="btn">Send reset link</button><a href="<?= e(url('/signin')) ?>">Back to sign in</a></div></form><?php endif ?>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => $title, 'text' => '', 'mark' => 'mailbox', 'form' => $form]) ?>
