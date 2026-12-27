<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<?php if ($action): ?><form method="post" action="<?= e(url($action)) ?>"><?= app()->csrf->field() ?><input type="hidden" name="once" value="<?= e($once) ?>"><?php if ($mark): ?><input type="hidden" name="mark" value="<?= e($mark) ?>"><?php endif ?><?php foreach ($extra[1] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?><?php else: ?><div class="form"><?php endif ?>
<?php if ($to !== ''): ?><?= field('to', 'To', ['value' => $to]) ?><?php endif ?>
<?php if ($subject !== ''): ?><?= field('subject', 'Title', ['value' => $subject]) ?><?php endif ?>
<?php foreach ($extra[0] as $k => [$label, $v]): ?><?= field($k, $label, ['value' => $v]) ?><?php endforeach ?>
<div class="field"><label for="body">Text</label><textarea id="body" name="body" rows="12"><?= "\n" . e($body) ?></textarea></div>
<?php if ($action): ?><div class="end"><button class="btn">Send again</button><?php if (!app()->me()): ?><a href="<?= e(url('/signin')) ?>" target="_blank">Sign in (new tab)</a><?php endif ?></div></form><?php else: ?></div><?php endif ?>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => 'Your text is still here', 'text' => $why, 'mark' => 'jar', 'form' => $form]) ?>
