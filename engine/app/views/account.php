<?php defined('TOWN') || exit ?>
<?php
use Town\Town\{Photos, Profiles};
$tick = fn (string $n, string $label) => '<label class="tick"><input type="checkbox" name="' . $n . '" value="1"' . ($me[$n] ? ' checked' : '') . '><span>' . $label . '</span></label>';
?>
<main id="main" class="wrap acct">
  <div class="thead"><h1>Account</h1><div class="acts"><?php if ($stored['state'] === 'active'): ?><a class="btn plain" href="<?= e(url(member_path($stored))) ?>"><?= ico('eye') ?>View profile</a><?php endif ?></div></div>
  <nav class="sorts" aria-label="Account"><?php foreach (['' => 'Profile', 'choices' => 'Preferences', 'safety' => 'Security'] as $k => $t): ?><a href="<?= e(url('/account' . ($k ? "/$k" : ''))) ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $t ?></a><?php endforeach ?></nav>
<?php if ($tab === ''): ?>
  <div class="quay with"><?= part('plot', ['of' => $me]) ?>
    <form class="face one" method="post" action="<?= e(url('/account/look')) ?>"><?= app()->csrf->field() ?>
      <div class="half"><h2>House and figure</h2><p>Joined <?= day($me['joined']) ?></p><div class="end"><button class="btn">Save</button></div></div>
      <?= part('look', ['of' => $me]) ?>
    </form></div>

  <div class="quay low" id="about"><div class="face self">
<?php if ($photos): ?>
    <form class="shoot" method="post" enctype="multipart/form-data" action="<?= e(url('/account/photo')) ?>" data-most="<?= Photos::limit() ?>"><?= app()->csrf->field() ?>
      <h2>Avatar</h2><div class="snap"><?= face($me, 'mine') ?><canvas width="640" height="640" hidden></canvas></div>
      <?php if (isset($bad['photo'])): ?><p class="bad" role="alert"><?= ico('warn') ?><?= e($bad['photo']) ?></p><?php endif ?>
      <label class="zoom" hidden><span>Zoom</span><input type="range" min="1" max="4" step="0.01" value="1"></label>
      <p class="hint" data-drag="Drag to position.">JPG, PNG, GIF or WebP, up to <?= Photos::size(Photos::limit()) ?></p>
      <label class="pickfile"><span>Choose picture</span><input type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp"></label>
      <div class="end"><button class="btn">Save avatar</button><?php if ($me['photo'] !== ''): ?><button class="btn plain" name="do" value="remove">Remove</button><?php endif ?></div>
    </form>
<?php endif ?>
    <form class="texts" method="post" action="<?= e(url('/account/profile')) ?>"><?= app()->csrf->field() ?><h2>About you</h2>
      <?php if (isset($bad['profile'])): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($bad['profile']) ?></span></p><?php endif ?>
      <?= field('motto', 'Short bio', ['value' => $me['motto'], 'more' => 'maxlength="160" autocomplete="off"'], $bad) ?>
      <div class="field"><label for="about-text">About me</label><textarea id="about-text" name="about" rows="7"<?= isset($bad['about']) ? ' aria-invalid="true" aria-describedby="about-bad"' : '' ?>><?= "\n" . e((string) $me['about']) ?></textarea><?php if (isset($bad['about'])): ?><p class="bad" id="about-bad"><?= ico('warn') ?><?= e($bad['about']) ?></p><?php endif ?><p class="hint">Up to <?= number_format(Profiles::ABOUT) ?> characters. [b], [i] and links work.</p></div>
<?php if ($signs): ?>
      <div class="field"><label for="sign">Signature</label><textarea id="sign" name="sign" rows="3" class="few"<?= isset($bad['sign']) ? ' aria-invalid="true" aria-describedby="sign-bad"' : '' ?>><?= "\n" . e($me['sign']) ?></textarea><?php if (isset($bad['sign'])): ?><p class="bad" id="sign-bad"><?= ico('warn') ?><?= e($bad['sign']) ?></p><?php endif ?><p class="hint">Up to <?= Profiles::SIGN ?> characters and <?= Profiles::SIGN_LINES ?> lines. [b], [i] and links work.</p></div>
<?php endif ?>
      <div class="cols"><?= field('place', 'Location', ['value' => $me['place'], 'more' => 'maxlength="80" autocomplete="off"'], $bad) ?><?= field('site', 'Website', ['value' => $me['site'], 'more' => 'maxlength="300" inputmode="url" autocomplete="url" placeholder="https://"'], $bad) ?></div>
      <div class="end"><button class="btn">Save profile</button></div>
    </form>
  </div></div>
<?php elseif ($tab === 'choices'): ?>
  <div class="quay low"><form class="face opts" method="post" action="<?= e(url('/account/choices')) ?>"><?= app()->csrf->field() ?>
    <div><h2>Privacy</h2><?= $tick('show_seen', 'Show my online status and last visit') ?></div>
    <div><h2>Alerts</h2><?= $tick('auto_follow', 'Follow topics I post in') ?></div>
    <div><h2>Posts</h2><?= $tick('show_signs', 'Show signatures') ?></div>
    <fieldset><legend>Who can message you</legend><div class="pickf"><?php foreach (['all' => 'Everyone', 'known' => 'People I follow', 'none' => 'Nobody'] as $k => $t): ?><label><input type="radio" name="letters_from" value="<?= $k ?>"<?= $me['letters_from'] === $k ? ' checked' : '' ?>><span><?= $t ?></span></label><?php endforeach ?></div><p class="hint">Staff can always message you.</p></fieldset>
<?php if ($mails): ?>
    <fieldset id="mails"><legend>Email alerts</legend><div class="pickf"><?php foreach (['none' => 'Off', 'soon' => 'Right away', 'day' => 'Once a day', 'week' => 'Once a week'] as $k => $t): ?><label><input type="radio" name="mails" value="<?= $k ?>"<?= $me['mails'] === $k ? ' checked' : '' ?>><span><?= $t ?></span></label><?php endforeach ?></div><p class="hint">Sent to <?= e($stored['mail']) ?></p>
<?php if ($stored['mails'] !== 'none' && !$stored['mail_sure']): ?><div class="note"><?= ico('mail') ?><p>Confirm your email first. We sent a link to <?= e($stored['mail']) ?>.</p><button class="btn plain" name="do" value="link">Resend link</button></div><?php endif ?></fieldset>
    <fieldset><legend>Email me about</legend><div class="pickf"><?php foreach (['all' => 'All alerts', 'me' => 'Only personal ones'] as $k => $t): ?><label><input type="radio" name="mails_for" value="<?= $k ?>"<?= $me['mails_for'] === $k ? ' checked' : '' ?>><span><?= $t ?></span></label><?php endforeach ?></div><p class="hint">Personal: messages, quotes, @mentions and replies to your resources, pictures and reviews.</p></fieldset>
<?php endif ?>
    <div class="end"><button class="btn">Save</button></div>
  </form></div>
  <div class="quay low"><div class="face devs"><h2>Blocked members</h2><?php if ($blocked): ?><ul><?php foreach ($blocked as $m): ?><li><?= face($m) ?><div><b><?= who($m) ?></b></div><?= press("/member/$m[id]/block", '<button class="btn plain">Unblock</button>', ['on' => 0, 'back' => '/account/choices']) ?></li><?php endforeach ?></ul><?php else: ?><p class="soft">None</p><?php endif ?></div></div>
<?php else: ?>
  <div class="quay low"><div class="face pair">
    <form method="post" action="<?= e(url('/account/mail')) ?>"><?= app()->csrf->field() ?><h2>Email</h2>
      <?= field('mail', 'Email address', ['type' => 'email', 'value' => $me['mail'], 'more' => 'autocomplete="email" required maxlength="190"'], $bad) ?>
      <?= field('mail_password', 'Current password', ['type' => 'password', 'more' => 'autocomplete="current-password" required'], $bad) ?>
      <div class="end"><button class="btn plain">Change email</button></div></form>
    <form method="post" action="<?= e(url('/account/password')) ?>"><?= app()->csrf->field() ?><h2>Password</h2><input type="text" name="user" value="<?= e($me['name']) ?>" autocomplete="username" hidden>
      <?= field('old', 'Current password', ['type' => 'password', 'more' => 'autocomplete="current-password" required'], $bad) ?>
      <?= field('password', 'New password', ['type' => 'password', 'hint' => 'At least 10 characters. Signs out your other devices.', 'more' => 'autocomplete="new-password" required minlength="10" maxlength="72"'], $bad) ?>
      <div class="end"><button class="btn plain">Change password</button></div></form>
  </div></div>

  <div class="quay low" id="devices"><form class="face devs" method="post" action="<?= e(url('/account/devices')) ?>"><?= app()->csrf->field() ?>
    <h2>Devices</h2>
    <ul><?php foreach ($devices as $d): [$what, $phone] = device($d['agent']); ?><li><?= ico($phone ? 'phone' : 'screen') ?><div><b><?= e($what) ?></b><span><?= $d['id'] === $this_one ? 'This device' : 'Last used ' . e(ago($d['seen'])) ?>, from <?= e($d['ip']) ?></span></div><?php if ($d['id'] !== $this_one): ?><button class="btn plain" name="device" value="<?= $d['id'] ?>">Sign out</button><?php endif ?></li><?php endforeach ?></ul>
    <?php if (count($devices) > 1): ?><div class="end"><button class="btn plain">Sign out all other devices</button></div><?php endif ?>
  </form></div>
<?php endif ?>
</main><div class="tail"></div>
