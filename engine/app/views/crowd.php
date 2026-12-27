<?php defined('TOWN') || exit ?>
<?php /* Those who like a picture stand in front of it. */ ?>
<ul class="fans" aria-label="<?= $crowd ? 'Liked by' : '' ?>"<?= $crowd ? '' : ' hidden' ?>><?php foreach ($crowd as $m): ?><li<?= $me && $m['id'] === $me['id'] ? ' class="self"' : '' ?>><a href="<?= e(url(member_path($m))) ?>"><img src="<?= e(asset("img/v-$m[figure].webp")) ?>" width="400" height="420" alt=""><span class="tip"><?= e($m['name']) ?></span></a></li><?php endforeach ?></ul>
