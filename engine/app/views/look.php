<?php defined('TOWN') || exit ?>
<?php /* Pick a house and a figure. Plain radio buttons, so it works without scripts. */ ?>
<div class="look">
  <fieldset><legend>House</legend><div class="pickh"><?php for ($i = 0; $i < 10; $i++): ?><label><input type="radio" name="house" value="<?= $i ?>"<?= (int) $of['house'] === $i ? ' checked' : '' ?>><?= pic("h-$i-3", "h-$i-3-n-lit", 'width="170" height="520" alt="House ' . ($i + 1) . '"') ?></label><?php endfor ?></div></fieldset>
  <fieldset><legend>Height</legend><div class="pickf"><?php foreach ([2 => '2 floors', 3 => '3 floors', 4 => '4 floors'] as $i => $t): ?><label><input type="radio" name="floors" value="<?= $i ?>"<?= (int) $of['floors'] === $i ? ' checked' : '' ?>><span><?= $t ?></span></label><?php endforeach ?></div></fieldset>
  <fieldset><legend>Figure</legend><div class="pickp"><?php foreach (Town\Town\Members::FIGURES as $i => $f): ?><label><input type="radio" name="figure" value="<?= $f ?>"<?= $of['figure'] === $f ? ' checked' : '' ?>><img src="<?= e(asset("img/a-$f.webp")) ?>" width="320" height="320" alt="Figure <?= $i + 1 ?>"></label><?php endforeach ?></div></fieldset>
</div>
