<?php defined('TOWN') || exit ?>
<?php /* Pictures and files of a post that is being written. The script sends them at once and shows them here. */
use Town\Town\{Clips, Files, Photos}; ?>
<fieldset class="clipbox" data-up="<?= e(url('/upload')) ?>"<?php if ($add): ?> data-room="<?= Clips::EACH ?>" data-once="<?= Photos::limit(Clips::MOST) ?>" data-most="<?= app()->files->most() ?>" data-kinds="<?= e(implode(' ', app()->files->kinds())) ?>"<?php endif ?>><legend class="hide">Pictures and files</legend>
<input type="hidden" name="clips" value="<?= e(implode(',', array_column($list, 'id'))) ?>">
<ul><?php foreach ($list as $c): ?><li data-id="<?= $c['id'] ?>"<?= $c['post'] ? ' data-on' : '' ?><?= $c['pic'] ? ' data-src="' . e(print_src($c, 'small')) . '"' : '' ?>><span class="im"><?= $c['pic'] ? '<img src="' . e(print_src($c, 'small')) . '" alt="">' : ico('file') ?></span><span class="nm"><b><?= e($c['file_name']) ?></b><i><?= e(Photos::size($c['size'])) ?><?= $c['moves'] ? ', moving' : '' ?></i></span><label class="byhand"><input type="checkbox" name="x<?= $c['id'] ?>" value="1">Remove</label></li><?php endforeach ?></ul>
<?php if ($bad): ?><p class="bad" id="files-bad"><?= ico('warn') ?><span><?= nl2br(e($bad)) ?></span></p><?php endif ?>
<?php if ($add): ?><div class="byhand"><label class="pickfile"><?= ico('up') ?><span>Add pictures or files</span><input type="file" name="files[]" multiple<?= $bad ? ' aria-describedby="files-bad"' : '' ?>></label><p class="hint">Up to <?= Clips::EACH ?>, <?= e(Photos::size(Files::once())) ?> each.</p></div><?php endif ?>
</fieldset>
