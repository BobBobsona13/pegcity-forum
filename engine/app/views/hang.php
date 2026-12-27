<?php defined('TOWN') || exit ?>
<?php /* $what: new, add or edit for an album, name for one picture, talk for a comment. */
$bad ??= []; $above = '';
if (in_array($what, ['new', 'add', 'edit'], true)) $above = part('tray', ['own' => $own ?? true, 'room' => $room ?? null] + compact('tray', 'cover', 'links', 'files', 'bad', 'what'));
$below = '';
if (in_array($what, ['new', 'edit'], true) && ($who ?? null) !== null) {
    ob_start(); ?>
<fieldset class="way" id="who"><legend>Who can see it?</legend><?php foreach (Town\Town\Gallery::WHO as $k => [$i, $name]): ?><label><input type="radio" name="who" value="<?= $k ?>"<?= $who === $k ? ' checked' : '' ?>><?= ico($i) ?><span><b><?= $name ?></b></span></label><?php endforeach ?></fieldset>
<div class="for-some whom"><?= field('names', 'Names', ['value' => $names, 'hint' => 'Up to ' . Town\Town\Gallery::FOLK . ' names, separated by commas.', 'more' => 'maxlength="2000" autocomplete="off" list="folk"' . (app()->can('members.see') ? ' data-from="' . e(url('/names')) . '"' : '')], $bad) ?><datalist id="folk"></datalist></div>
<p class="hint for-few">Staff can still open it to check reports.</p>
<?php $below = ob_get_clean();
}
if ($above === '' && isset($picture)) $above = '<div class="shown">' . print_img($picture, '320px', 'Picture', '') . '</div>'; ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><?php foreach ($crumbs as [$to_, $name]): ?><span>/</span><a href="<?= e(url($to_)) ?>"><?= e($name) ?></a><?php endforeach ?></nav>
<section class="reply quay write hanging"><?= figure($me, 'class="stand" alt=""') ?><div class="face"><div><h1><?= e($head) ?></h1><?php if ($lead !== ''): ?><p><?= e($lead) ?></p><?php endif ?></div>
<?php if ($what === 'add'): ?>
<form class="writer" method="post" enctype="multipart/form-data" action="<?= e(url($action)) ?>"><?= app()->csrf->field() ?>
<?php if ($wrong): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($wrong) ?></span></p><?php endif ?>
<?= $above ?><?php if ($looks ?? ''): ?><p class="looks"><?= ico('clock') ?><?= e($looks) ?></p><?php endif ?><div class="send"><button class="btn"><?= e($button) ?></button><a href="<?= e(url($back)) ?>">Cancel</a><p class="kept" role="status"></p></div></form>
<?php else: ?>
<?= part('editor', ['editor' => ['subject' => $subject ?? null, 'long' => Town\Town\Hanging::TITLE, 'need' => $what !== 'name', 'named' => 'Title', 'mark' => $mark ?? '', 'must' => $what === 'talk', 'calls' => $what === 'talk', 'above' => $above, 'below' => $below, 'looks' => $looks ?? '',
    'label' => match ($what) { 'talk' => 'Your comment', default => 'Description' }, 'hint' => $what === 'talk' ? 'Write a comment' : ''] + compact('action', 'draft', 'button', 'back', 'body', 'wrong', 'bad', 'once', 'preview')]) ?>
<?php endif ?></div></section>
</main><div class="tail"></div>
