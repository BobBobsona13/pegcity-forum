<?php defined('TOWN') || exit ?>
<?php
/* $new: true for something new, false for a change, null for a version, 'review' for a review */
use Town\Town\{Files, Photos, Sharing, Shots, Things};
$say = fn (string $k) => isset($bad[$k]) ? '<p class="bad" id="' . $k . '-bad">' . ico('warn') . e($bad[$k]) . '</p>' : '';
$cargo = $new === true || $new === null;
$files = app()->files;
$above = $middle = $below = '';
if ($cargo) {
    ob_start(); ?>
<fieldset class="way"><legend class="hide">Type</legend><?php foreach (['file' => ['file', 'File'], 'link' => ['link', 'Link']] as $k => [$i, $name]): ?><label><input type="radio" name="kind" value="<?= $k ?>"<?= $f['kind'] === $k ? ' checked' : '' ?>><?= ico($i) ?><span><b><?= $name ?></b></span></label><?php endforeach ?></fieldset>
<div class="cargo for-file<?= isset($bad['file']) ? ' wrongly' : '' ?>" data-url="<?= e(url('/upload')) ?>" data-most="<?= $files->most() ?>" data-kinds="<?= e(implode(' ', $files->kinds())) ?>">
  <input type="hidden" name="upload" value="<?= e($held['token'] ?? '') ?>">
  <div class="have"<?= $held ? '' : ' hidden' ?>><?= ico('check') ?><span><b><?= e($held['name'] ?? '') ?></b><i><?= $held ? e(Photos::size($held['size'])) . ', uploaded' : '' ?></i></span></div>
  <div class="goes" hidden><span><b></b><i></i></span><progress max="100" value="0"></progress><button type="button" class="btn plain">Stop</button></div>
  <label class="pickfile"><?= ico('up') ?><span data-drop="Drop a file here or choose one"><?= $held ? 'Choose another file' : 'Choose file' ?></span><input type="file" name="file"<?= isset($bad['file']) ? ' aria-invalid="true" aria-describedby="file-bad"' : '' ?>></label>
  <?= $say('file') ?>
  <p class="hint" data-with="Up to <?= e(Photos::size($files->most())) ?>. No programs.">Up to <?= e(Photos::size(min($files->most(), Files::once()))) ?>.<?= $files->most() > Files::once() ? ' With JavaScript up to ' . e(Photos::size($files->most())) . '.' : '' ?> No programs.</p>
  <details class="more2"><summary>Allowed file types</summary><p><?= e(implode(', ', array_map('strtoupper', $files->kinds()))) ?></p></details>
</div>
<div class="for-link"><?= field('link', 'Link', ['value' => $f['link'], 'hint' => 'The download page, such as https://itch.io.', 'more' => 'maxlength="480" inputmode="url" autocomplete="off"'], $bad) ?></div>
<?php $above = ob_get_clean();
}
if ($new === null) $middle = field('number', 'Version', ['value' => $f['number'], 'hint' => "Current version: $thing[number]", 'more' => 'required maxlength="' . Sharing::NUMBER . '" autocomplete="off"'], $bad);
if ($new === 'review') $above = part('pickstars', ['on' => $f['stars'], 'bad' => $bad['stars'] ?? '']);
if (is_bool($new)) {
    ob_start(); ?>
<?= field('line', 'Summary', ['value' => $f['line'], 'more' => 'required maxlength="200" autocomplete="off"'], $bad) ?>
<div class="pair"><div class="field"><label for="shelf">Category</label><select id="shelf" name="shelf" required<?= isset($bad['shelf']) ? ' aria-invalid="true" aria-describedby="shelf-bad"' : '' ?>><option value="">Choose one</option><?php foreach ($shelves as $s): ?><option value="<?= $s['id'] ?>"<?= $s['id'] === $f['shelf'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select><?= $say('shelf') ?></div>
<?php if ($new): ?><?= field('number', 'Version', ['value' => $f['number'], 'more' => 'maxlength="' . Sharing::NUMBER . '" autocomplete="off"'], $bad) ?><?php endif ?></div>
<?php $middle = ob_get_clean(); ob_start(); ?>
<?php if ($new): ?><div class="field shotbox" data-url="<?= e(url('/upload/shot')) ?>" data-most="<?= Shots::EACH ?>" hidden><span class="lab" id="shots-lab">Pictures</span><input type="hidden" name="shots" value="<?= e(implode(',', array_column($shots, 'name'))) ?>"><ul aria-labelledby="shots-lab"><?php foreach ($shots as $s): ?><li data-name="<?= e($s['name']) ?>"><img src="<?= e(url("/shot/$s[name]/small")) ?>" alt=""></li><?php endforeach ?></ul><p class="hint">Up to <?= Shots::EACH ?>. The first one is the cover.</p></div>
<noscript><p class="hint">You can add pictures after publishing.</p></noscript><?php endif ?>
<fieldset class="terms"><legend>License</legend><?php foreach (Things::TERMS as $k => $name): ?><label><input type="radio" name="terms" value="<?= $k ?>"<?= $f['terms'] === $k ? ' checked' : '' ?>><span><b><?= e($name) ?></b></span></label><?php endforeach ?><?= $say('terms') ?></fieldset>
<?php $below = ob_get_clean();
}
?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><?php foreach ($crumbs as [$to_, $name]): ?><span>/</span><a href="<?= e(url($to_)) ?>"><?= e($name) ?></a><?php endforeach ?></nav>
<section class="reply quay write share"><?= figure($me, 'class="stand" alt=""') ?><div class="face"><div><h1><?= e($head) ?></h1><?php if ($new !== true): ?><p><?= $new === false ? 'To replace the file, add a new version.' : e($thing['title']) ?></p><?php endif ?></div>
<?= part('editor', ['editor' => ['subject' => is_bool($new) ? $subject : null, 'mark' => $mark ?? '', 'files' => $cargo, 'must' => is_bool($new), 'above' => $above, 'middle' => $middle, 'below' => $below, 'looks' => $looks ?? '',
    'label' => match ($new) { null => 'Changes', 'review' => 'Review', default => 'Description' }] + compact('action', 'draft', 'button', 'back', 'body', 'wrong', 'bad', 'once', 'preview')]) ?></div></section>
<?php if ($new === false): ?>
<section class="quay write part2" id="pictures"><div class="face"><div><h2>Pictures</h2><p>Up to <?= Shots::EACH ?>. The first one is the cover.</p></div><div>
<?php if ($shots): ?><ul class="shotlist"><?php foreach ($shots as $k => $s): ?><li><img src="<?= e(url("/shot/$s[name]/small")) ?>" width="480" height="360" alt="Picture <?= $k + 1 ?>"><div><?php if ($k): ?><?= press("/shot/$s[name]/first", '<button class="btn plain">Set as cover</button>') ?><?php endif ?><?= press("/shot/$s[name]/remove", '<button class="btn plain" aria-label="Delete picture ' . ($k + 1) . '" title="Delete">' . ico('bin') . '</button>') ?></div></li><?php endforeach ?></ul><?php endif ?>
<?php if (count($shots) < Shots::EACH): ?><form class="shotform" method="post" enctype="multipart/form-data" action="<?= e(url("/resource/$thing[id]/shot")) ?>"><?= app()->csrf->field() ?><label class="pickfile"><?= ico('image') ?><span>Choose picture</span><input type="file" name="shot" accept="image/jpeg,image/png,image/webp,image/gif" required></label><button class="btn plain">Add</button><p class="hint">JPG, PNG, WebP or GIF, up to <?= e(Photos::size(Photos::limit(Shots::MOST))) ?>.</p></form><?php endif ?>
</div></div></section>
<?php endif ?>
</main><div class="tail"></div>
