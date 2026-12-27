<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<form method="post" action="<?= e(url('/signin')) ?>"><?= app()->csrf->field() ?><input type="hidden" name="to" value="<?= e($to) ?>">
<?= field('who', 'Username or email', ['value' => $who, 'more' => 'autocomplete="username" required maxlength="200" autocapitalize="none" spellcheck="false"' . ($who === '' ? ' autofocus' : '')]) ?>
<?= field('password', 'Password', ['type' => 'password', 'more' => 'autocomplete="current-password" required' . ($who !== '' ? ' autofocus' : '')]) ?>
<label class="tick"><input type="checkbox" name="keep" value="1"> Keep me signed in on this device</label>
<div class="end"><button class="btn">Sign in</button><a href="<?= e(url('/forgot')) ?>">Forgot password?</a></div></form>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => 'Sign in', 'text' => app()->settings->get('join') === 'closed' ? '' : 'No account?', 'go' => ['/join', 'Join'], 'mark' => 'lamp', 'bad' => $bad, 'form' => $form]) ?>
