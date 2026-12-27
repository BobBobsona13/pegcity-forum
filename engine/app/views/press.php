<?php defined('TOWN') || exit ?>
<?php
$say = fn (string $k) => isset($bad[$k]) ? '<p class="bad" id="' . $k . '-bad">' . ico('warn') . e($bad[$k]) . '</p>' : '';
$pics = array_values(array_filter($clips['list'] ?? [], fn ($c) => $c['pic']));
$above = ($why ?? '') !== '' ? '<p class="bad big">' . ico('warn') . '<span>Not published. ' . e($why) . '</span></p>' : '';
$middle = field('line', 'Summary', ['value' => $line, 'hint' => 'Leave empty to use the first lines.', 'more' => 'maxlength="' . Town\Town\News::LINE . '" autocomplete="off"'], $bad);
ob_start(); ?>
<?= part('coverpick', ['pics' => $pics, 'cover' => $cover]) ?>
<fieldset class="way when"><legend>Publish</legend><?php foreach (['now' => ['lamp', 'Now'], 'later' => ['clock', 'Schedule'], 'draft' => ['edit', 'Save as draft']] as $k => [$i, $name]): ?><label><input type="radio" name="when" value="<?= $k ?>"<?= $when === $k ? ' checked' : '' ?>><?= ico($i) ?><span><b><?= $name ?></b></span></label><?php endforeach ?></fieldset>
<div class="field at"><label for="at">Date and time</label><input id="at" name="at" type="datetime-local" value="<?= e(substr($at, 0, 16)) ?>"<?= isset($bad['at']) ? ' aria-invalid="true" aria-describedby="at-bad at-hint"' : ' aria-describedby="at-hint"' ?> data-utc><?= $say('at') ?><p class="hint" id="at-hint" data-here="Your local time.">In UTC. It is now <?= gmdate('H:i', now()) ?>.</p></div>
<label class="tick"><input type="checkbox" name="lamp" value="1"<?= $lamp ? ' checked' : '' ?>><span>Pin to the top</span></label>
<?php $below = ob_get_clean(); ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><?php foreach ($crumbs as [$to_, $name]): ?><span>/</span><a href="<?= e(url($to_)) ?>"><?= e($name) ?></a><?php endforeach ?></nav>
<section class="reply quay write share story"><?= figure($me, 'class="stand" alt=""') ?><div class="face"><div><h1><?= e($head) ?></h1><p>Posting as <?= e(($by ?? '') !== '' ? $by : $me['name']) ?></p></div>
<?= part('editor', ['editor' => ['subject' => $subject, 'long' => Town\Town\Writing::TITLE, 'mark' => $mark ?? '', 'clips' => $clips ?? null, 'label' => 'Text', 'button' => 'Publish', 'button2' => 'Save'] + compact('above', 'middle', 'below', 'action', 'draft', 'back', 'body', 'wrong', 'bad', 'once', 'preview')]) ?></div></section>
</main><div class="tail"></div>
