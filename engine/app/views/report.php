<?php defined('TOWN') || exit ?>
<?php ob_start() ?>
<blockquote><b><?= e($p['name']) ?> wrote</b><p><?= e(app()->markup->plain($p['body'], 220) ?: 'Picture or quote') ?></p></blockquote>
<form method="post" action="<?= e(url($action)) ?>"><?= app()->csrf->field() ?>
<div class="field"><label for="why">Reason</label><textarea id="why" name="why" rows="4" maxlength="300" required<?= $wrong ? ' aria-invalid="true" aria-describedby="why-bad"' : '' ?>><?= "\n" . e($why) ?></textarea><?php if ($wrong): ?><p class="bad" id="why-bad"><?= ico('warn') ?><?= e($wrong) ?></p><?php endif ?><p class="hint">Only staff can see this.</p></div>
<div class="end"><button class="btn">Send report</button><a href="<?= e(url($back)) ?>">Cancel</a></div></form>
<?php $form = ob_get_clean() ?>
<?= part('door', ['title' => $title, 'text' => $lead, 'mark' => 'mailbox', 'form' => $form]) ?>
