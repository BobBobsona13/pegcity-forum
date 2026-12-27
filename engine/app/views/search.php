<?php defined('TOWN') || exit ?>
<main id="main" class="wrap place searching">
<header class="bhead"><h1>Search</h1><p>Use "quotes" to find an exact phrase.</p></header>
<div class="quay deck"><div class="here"><?= pic('b-lamp', 'b-lamp-night', 'class="bld" width="640" height="640" alt=""') ?></div><div class="face">
<form class="ask" action="<?= e(url('/search')) ?>" role="search"><?= asks('/search') ?>
<?php if (count($can) > 1): ?>  <fieldset class="way small"><legend class="hide">Search in</legend><?php foreach (array_intersect_key(['posts' => ['reply', 'Posts'], 'things' => ['file', 'Resources'], 'gallery' => ['image', 'Gallery']], $can) as $k => [$i, $name]): ?><label><input type="radio" name="what" value="<?= $k === 'posts' ? '' : $k ?>"<?= $k === $what ? ' checked' : '' ?>><?= ico($i) ?><span><?= $name ?></span></label><?php endforeach ?></fieldset><?php endif ?>
  <div class="field big"><label for="q">Keywords</label><input id="q" name="q" type="search" value="<?= e($words) ?>" maxlength="<?= Town\Town\Finds::LONGEST ?>" autocomplete="off"<?= $asked ? '' : ' autofocus' ?><?= $wrong ? ' aria-describedby="q-bad"' : '' ?>></div>
  <div class="field"><label for="by">By</label><input id="by" name="by" value="<?= e($by) ?>" maxlength="40" autocomplete="off" placeholder="Any member"></div>
  <div class="field for-posts"><label for="in">Board</label><select id="in" name="in"><option value="">All boards</option><?php $s = null; foreach ($boards as $b): if ($b['section_name'] !== $s): ?><?= $s !== null ? '</optgroup>' : '' ?><optgroup label="<?= e($s = $b['section_name']) ?>"><?php endif ?><option value="<?= $b['id'] ?>"<?= $b['id'] === $in ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach ?><?= $s !== null ? '</optgroup>' : '' ?></select></div>
<?php if ($shelves): ?>  <div class="field for-things"><label for="shelf">Category</label><select id="shelf" name="shelf"><option value="">All categories</option><?php foreach ($shelves as $s): ?><option value="<?= $s['id'] ?>"<?= $s['id'] === $shelf ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select></div><?php endif ?>
  <button class="btn"><?= ico('find') ?>Search</button>
  <label class="tick"><input type="checkbox" name="titles" value="1"<?= $titles ? ' checked' : '' ?>><span>Titles only</span></label>
</form>
<?php if ($wrong): ?><p class="bad big" id="q-bad" role="alert"><?= ico('warn') ?><?= e($wrong) ?></p><?php endif ?>
<?php if ($behind): ?><p class="hint slow">Older posts are still being indexed.</p><?php endif ?>
<?php if ($what === 'things'): ?><?php if ($list): ?><ul class="files one"><?php foreach ($list as $t): ?><?= part('thingrow', ['t' => $t, 'needles' => $needles]) ?><?php endforeach ?></ul><?php endif ?>
<?php elseif ($what === 'gallery'): ?><?php if ($list): ?><div class="wallp even"><?php foreach ($list as $a): ?><?= part('albumcard', ['a' => $a, 'needles' => $needles]) ?><?php endforeach ?></div><?php endif ?>
<?php else: foreach ($list as $p): $first = $p['first_post'] === $p['id']; ?>
<article class="hit"><?= faced($p['by']) ?><div><h2><a href="<?= e(url("/post/$p[id]")) ?>"><?= $first ? '' : '<span class="soft">Reply in</span> ' ?><?= Town\Town\Finds::marked($p['title'], $needles) ?></a></h2>
  <p class="bit"><?= app()->finds->excerpt($p['body'], $needles) ?></p>
  <p class="soft"><?= who($p['by'], $p['name']) ?> in <a href="<?= e(url(board_path($boards[$p['board']]))) ?>"><?= e($boards[$p['board']]['name']) ?></a>, <?= e(ago($p['made'])) ?></p></div></article>
<?php endforeach; endif ?>
<?php if ($asked && !$list && !$wrong): ?><div class="empty"><h2>Nothing found</h2></div><?php endif ?>
<?php if ($number > 1 || $more): ?><nav class="pages" aria-label="Pages"><?php if ($number > 1): ?><a href="<?= e(url($number > 2 ? '/search/' . ($number - 1) : '/search', $ask)) ?>" rel="prev"><?= $what === 'posts' ? 'Newer' : 'Back' ?></a><?php endif ?><span class="gap"></span><?php if ($more): ?><a href="<?= e(url('/search/' . ($number + 1), $ask)) ?>" rel="next"><?= $what === 'posts' ? 'Older' : 'More' ?></a><?php endif ?></nav><?php endif ?>
</div></div></main><div class="tail"></div>
