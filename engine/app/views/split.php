<?php defined('TOWN') || exit ?>
<?php $here = array_column($posts, 'id'); $else = count(array_diff($f['picks'], $here)); $n = count($f['picks']); $page = $f['page']; ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url(board_path($t['place']))) ?>"><?= e($t['place']['name']) ?></a><span>/</span><a href="<?= e(url(topic_path($t))) ?>"><?= e($t['title']) ?></a></nav>
<div class="thead"><div><h1>Split topic</h1><p>Select the posts to move.</p></div></div>
<div class="quay list"><div class="face"><form class="sorting" method="post" action="<?= e(url("/topic/$t[id]/split")) ?>" data-else="<?= $else ?>"><?= app()->csrf->field() ?><input type="hidden" name="picks" value="<?= e(implode(',', $f['picks'])) ?>"><input type="hidden" name="shown" value="<?= e(implode(',', $here)) ?>"><input type="hidden" name="page" value="<?= $page ?>">
<button class="hide" name="do" value="move" tabindex="-1" aria-hidden="true">Move</button>
<div class="picks">
<?php foreach ($bad as $k => $b) if (in_array($k, ['form', 'picks'], true)): ?><p class="bad big" role="alert"><?= ico('warn') ?><span><?= e($b) ?></span></p><?php endif ?>
<?php foreach ($posts as $p): $c = $clips[$p['id']] ?? []; $first = $p['id'] === $t['first_post']; $said = app()->markup->plain($p['body'], 240); ?>
  <label class="pickrow<?= $first ? ' stays' : '' ?>"><input type="checkbox" name="p[]" value="<?= $p['id'] ?>"<?= $first ? ' disabled' : (in_array($p['id'], $f['picks'], true) ? ' checked' : '') ?>><?= face($p['by']) ?><span><b><?= e($p['name']) ?></b> <i class="num">Post <?= $p['number'] ?>, <?= at($p['made']) ?></i><span class="bit"><?= e($said !== '' ? $said : ($c ? 'Only pictures or files' : 'Picture or quote')) ?></span><?php if ($c && $said !== ''): ?><i><?= e(many(count($c), 'picture or file', 'pictures and files')) ?></i><?php endif ?><?php if ($first): ?><i>The first post cannot be moved.</i><?php endif ?></span></label>
<?php endforeach ?>
<?php if ($pages > 1): ?>  <div class="pages"><?php $show = array_filter(array_unique([1, $page - 1, $page, $page + 1, $pages]), fn ($x) => $x >= 1 && $x <= $pages); sort($show); foreach ($show as $i => $x): ?><?= $i && $x - $show[$i - 1] > 1 ? '<i>…</i>' : '' ?><?= $x === $page ? "<span aria-current=\"page\">$x</span>" : "<button name=\"go\" value=\"$x\" aria-label=\"Page $x\">$x</button>" ?><?php endforeach ?></div>
<?php endif ?>
</div>
<div class="dest"><div class="stick">
  <h2 class="tally" aria-live="polite"><?= $n ? e(many($n, 'post selected', 'posts selected')) : 'Nothing selected' ?></h2>
  <button class="btn plain" name="do" value="rest"><?= ico('down') ?>Select all posts after the last one</button>
  <fieldset><legend>Move to</legend><div class="pickf"><label><input type="radio" name="where" value="new"<?= $f['where'] === 'new' ? ' checked' : '' ?>><span>New topic</span></label><label><input type="radio" name="where" value="old"<?= $f['where'] === 'old' ? ' checked' : '' ?>><span>Existing topic</span></label></div></fieldset>
  <div class="for-new"><?= field('subject', 'Title', ['value' => $f['subject'], 'more' => 'maxlength="200" autocomplete="off"'], $bad) ?>
  <div class="field"><label for="board">Board</label><select id="board" name="board"><?php foreach ($boards as $b): ?><option value="<?= $b['id'] ?>"<?= $b['id'] === $f['board'] ? ' selected' : '' ?>><?= e($b['name']) ?><?= $b['id'] === $news ? ' (news)' : '' ?></option><?php endforeach ?></select></div></div>
  <div class="for-old"><?= field('into', 'Topic link or number', ['value' => $f['into'], 'hint' => 'Posts are sorted by date.', 'more' => 'autocomplete="off"'], $bad) ?></div>
  <div class="send"><button class="btn" name="do" value="move">Move posts</button><a href="<?= e(url(topic_path($t, $page))) ?>">Cancel</a></div>
</div></div>
</form></div></div>
</main><div class="tail"></div>
