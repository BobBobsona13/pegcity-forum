<?php defined('TOWN') || exit ?>
<?php /* Pictures that go to another album of the same maker. */ $said = ['all' => '', 'some' => ' (private)', 'me' => ' (only you)']; $n = count(array_intersect($f['ids'], array_column($list, 'id'))); ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/gallery')) ?>">Gallery</a><span>/</span><a href="<?= e(url(album_path($a))) ?>"><?= e($a['title']) ?></a></nav>
<div class="thead"><div><h1>Move pictures</h1><p>Likes and comments move with them.</p></div></div>
<div class="quay list"><div class="face"><form class="sorting" method="post" action="<?= e(url("/album/$a[id]/move")) ?>" data-one="picture selected" data-many="pictures selected"><?= app()->csrf->field() ?>
<div class="picks">
<?php if (isset($bad['form'])): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($bad['form']) ?></span></p><?php endif ?>
<?php if ($list): ?><ul class="hang takes"><?php foreach ($list as $i => $p): $r = $p['w'] && $p['h'] ? max(.55, min(2.6, $p['w'] / $p['h'])) : 1.333; ?><li style="--r:<?= round($r, 3) ?>"><label><input type="checkbox" name="p[]" value="<?= $p['id'] ?>"<?= in_array($p['id'], $f['ids'], true) ? ' checked' : '' ?>><span class="im"><?= print_img($p, '(max-width: 700px) 50vw, ' . (int) round(200 * $r) . 'px', $p['title'] !== '' ? $p['title'] : 'Picture ' . ($i + 1)) ?></span></label></li><?php endforeach ?></ul>
<?php else: ?><div class="empty"><h2>No pictures</h2></div><?php endif ?>
</div>
<div class="dest"><div class="stick">
  <h2 class="tally" aria-live="polite"><?= $n ? e(many($n, 'picture selected', 'pictures selected')) : 'Nothing selected' ?></h2>
<?php if ($mine && $all): ?>  <fieldset><legend>Move to</legend><div class="pickf"><label><input type="radio" name="where" value="old"<?= $f['where'] === 'old' ? ' checked' : '' ?>><span>Existing album</span></label><label><input type="radio" name="where" value="new"<?= $f['where'] === 'new' ? ' checked' : '' ?>><span>New album</span></label></div></fieldset>
<?php else: ?>  <input type="hidden" name="where" value="<?= $f['where'] ?>"><?php endif ?>
<?php if ($all): ?>  <div class="for-old field"><label for="into">Album</label><select id="into" name="into"<?= isset($bad['into']) ? ' aria-invalid="true" aria-describedby="into-bad"' : ' aria-describedby="into-hint"' ?>><option value="">Choose one</option><?php foreach ($all as $x): ?><option value="<?= $x['id'] ?>"<?= $x['id'] === $f['into'] ? ' selected' : '' ?>><?= e($x['title']) . $said[$x['who']] ?></option><?php endforeach ?></select><?php if (isset($bad['into'])): ?><p class="bad" id="into-bad"><?= ico('warn') ?><?= e($bad['into']) ?></p><?php endif ?><p class="hint" id="into-hint">Everyone who can see that album can see them.</p></div><?php endif ?>
<?php if ($mine): ?>  <div class="for-new"><?= field('subject', 'Album title', ['value' => $f['subject'], 'hint' => ['all' => '', 'some' => 'The same people can see it.', 'me' => 'Only you can see it.'][$a['who']], 'more' => 'maxlength="' . Town\Town\Hanging::TITLE . '" autocomplete="off"'], $bad) ?></div><?php endif ?>
  <div class="send"><button class="btn"<?= $list ? '' : ' disabled' ?>>Move</button><a href="<?= e(url(album_path($a))) ?>">Cancel</a></div>
</div></div>
</form></div></div>
</main><div class="tail"></div>
