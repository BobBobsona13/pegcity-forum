<?php defined('TOWN') || exit ?>
<?php /* The box people write in. Works without scripts: the script only adds the small buttons, the draft and the live preview. */
$e = $editor + ['subject' => null, 'body' => '', 'once' => '', 'mark' => '', 'to' => null, 'near' => [], 'bad' => [], 'wrong' => '', 'preview' => null, 'back' => '', 'draft' => '', 'button' => 'Post', 'button2' => '', 'hint' => '', 'label' => 'Text', 'quiet' => false, 'above' => '', 'middle' => '', 'below' => '', 'files' => false, 'clips' => null, 'must' => true, 'long' => 200, 'need' => true, 'named' => 'Title', 'calls' => false, 'looks' => ''];
$tool = fn (string $do, string $label, string $in) => '<button type="button" data-do="' . $do . '" aria-label="' . $label . '" title="' . $label . '">' . $in . '</button>';
$bad = $e['bad']; ?>
<form class="writer" method="post"<?= $e['files'] || $e['clips'] ? ' enctype="multipart/form-data"' : '' ?> action="<?= e(url($e['action'])) ?>"<?= $e['draft'] ? ' data-draft="' . e(app()->me()['id'] . ':' . $e['draft']) . '"' : '' ?>><?= app()->csrf->field() ?><input type="hidden" name="once" value="<?= e($e['once'] ?: bin2hex(random_bytes(8))) ?>"><?php if ($e['mark']): ?><input type="hidden" name="mark" value="<?= e($e['mark']) ?>"><?php endif ?>

<?php if ($e['wrong']): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($e['wrong']) ?></span></p><?php endif ?>
<?= $e['above'] ?>
<?php if ($e['to'] !== null): ?><div class="whom"><?= field('to', 'To', ['value' => $e['to'], 'hint' => 'Up to ' . Town\Town\Letters::FOLK . ' names, separated by commas.', 'more' => 'required maxlength="300" autocomplete="off" list="names" data-from="' . e(url('/letters/names')) . '"' . ($e['to'] === '' ? ' autofocus' : '')], $bad) ?><datalist id="names"></datalist>
<?php if ($e['near']): ?><p class="near" hidden><span>People you follow</span><?php foreach ($e['near'] as $m): ?><button type="button" data-name="<?= e($m['name']) ?>"><?= face($m, 'xs') ?><?= e($m['name']) ?></button><?php endforeach ?></p><?php endif ?></div><?php endif ?>
<?php if ($e['subject'] !== null): ?><?= field('subject', $e['named'], ['value' => $e['subject'], 'more' => ($e['need'] ? 'required ' : '') . 'maxlength="' . $e['long'] . '" autocomplete="off"' . ($e['subject'] === '' && !($e['to'] === '') ? ' autofocus' : '')], $bad) ?><?php endif ?>
<?= $e['middle'] ?>
<?php if ($e['preview'] !== null): ?><section class="seen" aria-label="Preview"><h2>Preview</h2><div class="say"><?= $e['preview'] ?: '<p>No text yet.</p>' ?></div></section><?php endif ?>
<div class="field"><label for="say"<?= $e['quiet'] ? ' class="hide"' : '' ?>><?= e($e['label']) ?></label>
<div class="edit"><div class="bar" hidden><?= $tool('b', 'Bold', '<b>B</b>') . $tool('i', 'Italic', '<i>I</i>') . $tool('h', 'Heading', '<b>H</b>') . $tool('list', 'List', ico('list')) . $tool('quote', 'Quote', ico('quote')) . $tool('url', 'Link', ico('link')) . $tool('img', 'Picture link', ico('image')) . $tool('code', 'Code', ico('code')) . $tool('spoiler', 'Spoiler', ico('hush')) ?></div>
<textarea id="say" name="body"<?= $e['calls'] && app()->can('members.see') ? ' data-names="' . e(url('/names')) . '" data-me="' . e(app()->me()['name'] ?? '') . '"' : '' ?><?= $e['must'] && !$e['clips'] ? ' required' : '' ?> rows="7"<?= isset($bad['body']) ? ' aria-invalid="true" aria-describedby="body-bad"' : '' ?><?= $e['hint'] ? ' placeholder="' . e($e['hint']) . '"' : '' ?>><?= "\n" . e($e['body']) ?></textarea>
<div class="live say" hidden aria-live="polite"></div>
<?php if ($e['clips']): ?><?= part('clipbox', $e['clips'] + ['bad' => $bad['files'] ?? '']) ?><?php endif ?></div>
<?php if (isset($bad['body'])): ?><p class="bad" id="body-bad"><?= ico('warn') ?><?= e($bad['body']) ?></p><?php endif ?>
<details class="codes"><summary>Formatting</summary><ul><?php foreach (['[b]bold[/b]', '[i]italic[/i]', '[u]underline[/u]', '[s]strike[/s]', '[h]heading[/h]', '[list][*]one[*]two[/list]', '[quote]text[/quote]', '[url=https://...]link[/url]', '[img]https://...[/img]', '[code]text[/code]', '[spoiler]text[/spoiler]'] as $x): ?><li><code><?= $x ?></code></li><?php endforeach ?></ul></details></div>
<?= $e['below'] ?>
<?php if ($e['looks']): ?><p class="looks"><?= ico('clock') ?><?= e($e['looks']) ?></p><?php endif ?>
<div class="send"><button class="btn"><?= $e['button2'] ? '<span class="one">' . e($e['button']) . '</span><span class="two2">' . e($e['button2']) . '</span>' : e($e['button']) ?></button><button class="btn plain" name="do" value="preview" formnovalidate><?= ico('eye') ?><span>Preview</span></button><?php if ($e['back']): ?><a href="<?= e(url($e['back'])) ?>">Cancel</a><?php endif ?><p class="kept" role="status"></p></div>
</form>
