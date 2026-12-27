<?php defined('TOWN') || exit ?>
<?php $r = $p['w'] && $p['h'] ? $p['w'] / $p['h'] : 1.5; $name = $p['title'] !== '' ? $p['title'] : 'Untitled'; $to = url("/picture/$p[id]"); ?>
<section<?= $tag ?> class="solo"><div class="over"><div class="sec"><h2><?= e($title) ?></h2></div>
<a class="print" style="--r:<?= round($r, 4) ?>;--w:<?= $p['w'] ?: 1200 ?>px" href="<?= e($to) ?>"><?= print_img($p, '(max-width: 700px) 92vw, 760px', $p['title'] !== '' ? $p['title'] : "Picture by $p[name]") ?><?php if ($p['moves'] ?? 0): ?><span class="gif">GIF</span><?php endif ?></a></div>
<div class="quay"><?= part('crowd', ['crowd' => $crowd, 'likes' => $p['likes'], 'me' => $me]) ?><div class="face"><h3><a href="<?= e($to) ?>"><?= e($name) ?></a></h3><p>By <?= who($p['by'], $p['name']) ?> in <a href="<?= e(url("/album/$p[album]")) ?>"><?= e($p['album_title']) ?></a><?= $p['likes'] ? ', ' . e(many($p['likes'], 'like', 'likes')) : '' ?></p></div></div></section>
