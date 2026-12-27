<?php defined('TOWN') || exit ?>
<?php $f = fn ($n, $l, $h = '', $more = '', $type = 'text') => field($n, $l, ['value' => $typed[$n] ?? '', 'hint' => $h, 'more' => $more, 'type' => $type], $bad); $mysql = extension_loaded('pdo_mysql'); $lite = extension_loaded('pdo_sqlite'); ?>
<main id="main">
<section class="harbour raw">
  <div class="map"><picture><source media="(max-width: 700px)" srcset="<?= e(asset('img/town-phone-clay.webp')) ?>"><img class="sea" src="<?= e(asset('img/town-wide-clay.webp')) ?>" alt=""></picture></div>
  <div class="hello"><h1>Install PegCity</h1><p>You need an empty database.</p><a class="btn" href="#build">Start</a></div>
</section>
<div class="wrap build" id="build">
  <form class="quay" method="post" action="<?= e(url('/install')) ?>" data-ping="<?= e(app()->req->base) ?>/ping" data-probe="<?= e($probe) ?>" data-inside="<?= e(strtr($inside, '\\', '/')) ?>"><?= app()->csrf->field() ?><input type="hidden" name="pretty" value="<?= e($typed['pretty']) ?>"><input type="hidden" name="exposed" value="<?= e($typed['exposed']) ?>">
  <div class="face">
    <?php if (!empty($bad['form'])): ?><p class="bad big" role="alert"><?= ico('warn') ?><?= e($bad['form']) ?></p><?php elseif ($bad): ?><p class="bad big" role="alert"><?= ico('warn') ?>Check the marked fields and enter the passwords again.</p><?php endif ?>

    <section><div><h2>Server</h2></div>
      <ul class="checks"><?php foreach ($checks as [$fine, $what, $do, $need]): ?><li class="<?= $fine ? 'yes' : ($need ? 'no' : 'maybe') ?>"><?= ico($fine ? 'check' : 'warn') ?><div><b><?= e($what) ?></b><?php if (!$fine): ?><span><?= e($do) ?></span><?php endif ?></div></li><?php endforeach ?></ul></section>

    <section><div><h2>Database</h2></div><div class="cols">
      <?php if (isset($bad['db'])): ?><p class="bad big" role="alert"><?= ico('warn') ?><?= e($bad['db']) ?></p><?php endif ?>
      <fieldset class="pickf wide"><legend>Type</legend><label><input type="radio" name="type" value="mysql"<?= $typed['type'] === 'mysql' ? ' checked' : '' ?><?= $mysql ? '' : ' disabled' ?>><span>MySQL or MariaDB</span></label><label><input type="radio" name="type" value="sqlite"<?= $typed['type'] === 'sqlite' ? ' checked' : '' ?><?= $lite ? '' : ' disabled' ?>><span>SQLite (for testing)</span></label></fieldset>
      <div class="my"><?= $f('db_name', 'Database name', '', 'autocomplete="off" spellcheck="false"') ?></div>
      <div class="my"><?= $f('db_host', 'Host', 'Usually localhost.', 'autocomplete="off" spellcheck="false"') ?></div>
      <div class="my"><?= $f('db_user', 'Username', '', 'autocomplete="off" spellcheck="false"') ?></div>
      <div class="my"><?= $f('db_password', 'Password', '', 'autocomplete="new-password"', 'password') ?></div>
      <?= $f('prefix', 'Table prefix', '', 'required maxlength="16" spellcheck="false"') ?>
      <?= $f('data', 'Data folder', 'For uploads and logs. Best outside the web root.', 'required spellcheck="false"') ?>
    </div></section>

    <section><div><h2>Forum</h2></div><div class="cols">
      <?= $f('town', 'Forum name', '', 'required maxlength="40"') ?>
      <?= $f('address', 'Forum address', '', 'required inputmode="url" spellcheck="false"') ?>
      <div class="wide"><?= $f('headline', 'Headline', '', 'maxlength="90"') ?></div>
      <?= $f('mail_from', 'Sender email', 'Use an address on your domain.', 'required spellcheck="false"', 'email') ?>
    </div></section>

    <section><div><h2>Admin account</h2></div><div class="cols">
      <?= $f('name', 'Username', '', 'required minlength="3" maxlength="24" autocomplete="nickname" spellcheck="false" data-sign') ?>
      <?= $f('mail', 'Email address', '', 'required autocomplete="email"', 'email') ?>
      <div class="wide"><?= $f('password', 'Password', 'At least 10 characters.', 'required minlength="10" maxlength="72" autocomplete="new-password"', 'password') ?></div>
      <div class="wide"><?= part('look', ['of' => $typed]) ?></div>
    </div></section>
    <div class="go"><button class="btn huge">Install</button></div>
  </div></form>
</div></main><div class="tail"></div>
