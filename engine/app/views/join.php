<?php defined('TOWN') || exit ?>
<main id="main" class="wrap join">
  <h1>Join</h1>
  <div class="quay"><?= part('plot', ['of' => $typed, 'near' => $near]) ?>
  <form class="face" method="post" action="<?= e(url('/join')) ?>"><?= app()->csrf->field() ?><input type="hidden" name="clock" value="<?= e($clock) ?>">
    <div class="half">
      <?php if (!empty($bad['form'])): ?><p class="bad big" role="alert"><?= ico('warn') ?><?= e($bad['form']) ?></p><?php endif ?>
      <?= field('name', 'Username', ['value' => $typed['name'], 'more' => 'autocomplete="nickname" required minlength="3" maxlength="24" spellcheck="false" data-sign'], $bad) ?>
      <?= field('mail', 'Email address', ['type' => 'email', 'value' => $typed['mail'], 'hint' => 'Only admins can see it.', 'more' => 'autocomplete="email" required maxlength="190"'], $bad) ?>
      <?= field('password', 'Password', ['type' => 'password', 'hint' => 'At least 10 characters.', 'more' => 'autocomplete="new-password" required minlength="10" maxlength="72"'], $bad) ?>
      <p class="hide" aria-hidden="true"><label>Leave this empty <input name="website" tabindex="-1" autocomplete="off"></label></p>
      <label class="tick"><input type="checkbox" name="rules" value="1" required<?= app()->req->isPost() && app()->req->on('rules') ? ' checked' : '' ?><?= isset($bad['rules']) ? ' aria-invalid="true"' : '' ?>> <span>I agree to the <a href="<?= e(url('/rules')) ?>" target="_blank">rules</a></span></label>
      <?php if (isset($bad['rules'])): ?><p class="bad"><?= ico('warn') ?><?= e($bad['rules']) ?></p><?php endif ?>
      <div class="end"><button class="btn">Join</button><a href="<?= e(url('/signin')) ?>">I have an account</a></div>
    </div>
    <?= part('look', ['of' => $typed]) ?>
  </form></div>
</main><div class="tail"></div>
