<?php defined('TOWN') || exit ?>
<?php /* Which picture of a post stands in the lists. */ ?>
<fieldset class="covers"><legend>Cover picture</legend>
<label><input type="radio" name="cover" value="0"<?= !in_array($cover, [-1, ...array_column($pics, 'id')], true) ? ' checked' : '' ?>><span>First picture</span></label>
<?php foreach ($pics as $i => $c): ?><label class="im"><input type="radio" name="cover" value="<?= $c['id'] ?>"<?= $cover === $c['id'] ? ' checked' : '' ?>><img src="<?= e(print_src($c, 'small')) ?>" alt="<?= e($c['file_name']) ?>"></label><?php endforeach ?>
<label><input type="radio" name="cover" value="-1"<?= $cover === -1 ? ' checked' : '' ?>><span>None</span></label></fieldset>
