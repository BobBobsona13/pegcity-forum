<?php defined('TOWN') || exit ?>
<?php
use Town\Town\Topics;
$home = member_path($m);
// one very busy week should not make all the others look small, so the third tallest sets the scale
$tall = array_column($weeks, 1); rsort($tall);
$per = max(1, (int) ceil(($tall[2] ?: $tall[0]) / 9));
$wrote = array_sum($tall);
$css = fn (string $k) => "--$k:url(" . asset("img/t-$m[house]-$k.webp") . ");--{$k}n:url(" . asset("img/t-$m[house]-$k-n.webp") . ')';
$markup = app()->markup;
$says = fn (array $p) => '<li><a href="' . e(url("/post/$p[id]")) . '">' . e($p['title']) . '</a><p>' . e($markup->plain($p['body'], 220) ?: 'Picture or quote') . '</p><span>' . (isset($boards[$p['board']]) ? 'In ' . e($boards[$p['board']]['name']) . ', ' : '') . e(ago($p['made'])) . ($p['likes'] ? ', ' . e(many($p['likes'], 'like', 'likes')) : '') . '</span></li>';
$site = $m['site'] !== '' ? $markup->address($m['site']) : '';
?>
<main id="main" class="wrap person">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><span>/</span><a href="<?= e(url('/members')) ?>">Members</a></nav>
<section class="quay isle"><div class="stage" style="<?= e(implode(';', array_map($css, ['r', 'm', 'g']))) ?>">
  <?= house($m, 'class="big" alt=""', $here_now) ?><?= figure($m, 'class="fig" alt=""') ?>
  <ol class="sky" aria-label="Posts per week"><?php foreach ($weeks as [$w, $n]): $f = min(12, (int) ceil($n / $per)); ?><li<?= $n ? " tabindex=\"0\" style=\"--f:$f\"" : '' ?>><?php if ($n): ?><i></i><span class="tip"><b><?= e(many($n, 'post', 'posts')) ?></b>Week of <?= e(date('j F', $w)) ?></span><?php endif ?></li><?php endforeach ?></ol>
</div>
<div class="face">
  <div class="card"><?= face($m, 'pic') ?>
    <div class="name"><h1><?= e($m['name']) ?></h1><?php if ($group['title'] !== '' || $m['state'] !== 'active'): ?><p class="role<?= $group['staff'] ? ' team' : '' ?>"><?= $m['state'] === 'banned' ? 'Banned' : ($m['state'] === 'waiting' ? 'Not confirmed' : e($group['title'])) ?></p><?php endif ?><?php if ($m['motto'] !== ''): ?><p class="motto"><?= e($m['motto']) ?></p><?php endif ?></div>
    <div class="acts">
<?php if ($mine): ?>
      <a class="btn" href="<?= e(url('/account')) ?>"><?= ico('edit') ?>Edit profile</a>
<?php elseif ($me): ?>
      <?php if (!$blocked): ?><?= press("/member/$m[id]/follow", '<button class="btn' . ($follows ? ' plain' : '') . '" aria-pressed="' . ($follows ? 'true' : 'false') . '">' . ico($follows ? 'check' : 'bell') . '<span data-on="Following" data-off="Follow">' . ($follows ? 'Following' : 'Follow') . '</span></button>', ['on' => $follows ? 0 : 1], 'follow') ?><?php endif ?>
      <?php if ($writes): ?><a class="btn plain" href="<?= e(url('/letters/new', ['to' => $m['id']])) ?>"><?= ico('mail') ?>Message</a><?php endif ?>

<?php $can = [$blocked || !$group['staff'], $care && $m['photo'] !== '', $care && $m['motto'] . $m['about'] . $m['site'] . $m['place'] . $m['sign'] !== '']; if (array_filter($can)): ?>
      <details class="drop"><summary class="btn plain" aria-label="More" title="More"><?= ico('tools') ?></summary><div>
        <?php if ($can[0]): ?><?= press("/member/$m[id]/block", '<button>' . ico('stop') . ($blocked ? 'Unblock' : 'Block') . '</button>' . ($blocked ? '' : '<p class="hint">No messages or alerts from them. Their posts are hidden.</p>'), ['on' => $blocked ? 0 : 1]) ?><?php endif ?>

        <?php if ($can[1]): ?><?= press("/member/$m[id]/clear", '<button class="red">' . ico('photo') . 'Remove avatar</button>', ['what' => 'photo']) ?><?php endif ?>
        <?php if ($can[2]): ?><?= press("/member/$m[id]/clear", '<button class="red">' . ico('bin') . 'Clear profile and signature</button>', ['what' => 'texts']) ?><?php endif ?>

      </div></details>
<?php endif ?>
<?php endif ?></div>
  </div>
  <?php if ($blocked): ?><p class="note"><?= ico('stop') ?>You blocked <?= e($m['name']) ?>.</p><?php endif ?>
  <dl class="facts num">
    <div><dt>Joined</dt><dd><?= day($m['joined']) ?></dd></div>
    <div><dt>Posts</dt><dd><?= number_format($m['posts']) ?></dd></div>
    <div><dt>Likes</dt><dd><?= number_format($likes) ?></dd></div>
    <div><dt>Followers</dt><dd><?= number_format($fans) ?></dd></div>
    <?php if ($here_now): ?><div class="on"><dt>Online</dt><dd><?= $in ? '<a href="' . e(url(board_path($in))) . '">' . e($in['name']) . '</a>' : 'Now' ?></dd></div><?php elseif ($m['show_seen'] && $m['seen']): ?><div><dt>Last seen</dt><dd><?= e(ago($m['seen'])) ?></dd></div><?php endif ?>

  </dl>
  <p class="key"><span><?= $wrote ? 'Posts per week, last 6 months. One floor is ' . many($per, 'post', 'posts') . '.' : 'No posts in the last 6 months.' ?></span></p>
  <nav class="tabs" aria-label="Profile"><?php foreach (['' => 'Profile', 'topics' => 'Topics', 'posts' => 'Posts'] + ($shared || $tab === 'resources' ? ['resources' => 'Resources'] : []) + ($hung || $tab === 'pictures' ? ['pictures' => 'Pictures'] : []) as $k => $t): ?><a href="<?= e(url($home . ($k ? "/$k" : ''))) ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $t ?></a><?php endforeach ?></nav>
<?php if ($tab === ''): ?>
  <div class="body"><div class="tells">
    <?php if ($m['about']): ?><section><h2>About <?= e($m['name']) ?></h2><div class="say"><?= $markup->html($m['about']) ?></div></section>
    <?php elseif ($mine): ?><section><h2>About you</h2><a class="btn plain" href="<?= e(url('/account#about')) ?>">Add a bio</a></section><?php endif ?>

    <?php if ($made): ?><section class="flush"><h2>Resources</h2><ul class="files one"><?php foreach ($made as $t): ?><?= part('thingrow', ['t' => $t, 'plain' => true]) ?><?php endforeach ?></ul></section><?php endif ?>

    <?php if ($albums): ?><section class="flush"><h2>Pictures</h2><div class="wallp <?= count($albums) < 3 ? 'pair' : 'even' ?>"><?php foreach ($albums as $w): ?><?= part('albumcard', ['a' => $w, 'plain' => true]) ?><?php endforeach ?></div></section><?php endif ?>

    <?php if ($best): ?><section><h2>Most liked posts</h2><ul class="wrote"><?= implode('', array_map($says, $best)) ?></ul></section>
    <?php elseif ($newest): ?><section><h2>Latest posts</h2><ul class="wrote"><?= implode('', array_map($says, $newest)) ?></ul></section><?php endif ?>

    <?php if ($topics): ?><section class="flush"><h2>Latest topics</h2><?php foreach ($topics as $t): ?><?= part('topicrow', ['t' => $t, 'place' => $boards[$t['board']] ?? null, 'plain' => true]) ?><?php endforeach ?></section><?php endif ?>

    <?php if (!$m['about'] && !$mine && !$best && !$newest && !$made && !$albums): ?><section><h2>Nothing here yet</h2></section><?php endif ?>

  </div>
  <?php if ($m['place'] !== '' || $site !== '' || $haunts || $folk): ?><aside class="rail">
    <?php if ($m['place'] !== '' || $site !== ''): ?><section><h2>Info</h2><ul class="find2"><?php if ($m['place'] !== ''): ?><li><?= ico('home') ?><span><?= e($m['place']) ?></span></li><?php endif ?><?php if ($site !== ''): ?><li><?= ico('link') ?><a href="<?= e($site) ?>" rel="nofollow ugc noopener"><?= e(preg_replace('~^https?://(www\.)?~i', '', rtrim($site, '/'))) ?></a></li><?php endif ?></ul></section><?php endif ?>

    <?php if ($haunts): ?><section class="haunts"><h2>Most active in</h2><ul><?php foreach ($haunts as [$b, $n]): $mark = isset(Town\Town\Boards::landmarks()[$b['landmark']]) ? $b['landmark'] : ''; ?><li><?= $mark ? pic("b-$mark", "b-$mark-night", 'width="640" height="640" loading="lazy" alt=""') : pic('h-' . $b['id'] % 10 . '-2', 'h-' . $b['id'] % 10 . '-2-n', 'class="slim" width="170" height="520" loading="lazy" alt=""') ?><a href="<?= e(url(board_path($b))) ?>"><?= e($b['name']) ?></a><span><?= e(many($n, 'post', 'posts')) ?></span></li><?php endforeach ?></ul></section><?php endif ?>

    <?php if ($folk): ?><section><h2>Following</h2><div class="heads"><?php foreach ($folk as $o): ?><?php if (app()->can('members.see')): ?><a href="<?= e(url(member_path($o))) ?>" title="<?= e($o['name']) ?>"><?= face($o) ?><span class="hide"><?= e($o['name']) ?></span></a><?php endif ?><?php endforeach ?></div></section><?php endif ?>

  </aside><?php endif ?></div>
<?php else: ?>
  <?php if (!$list): ?><div class="empty"><h2><?= ['topics' => 'No topics yet', 'posts' => 'No posts yet', 'resources' => 'No resources yet', 'pictures' => 'No albums yet'][$tab] ?></h2></div>
  <?php elseif ($tab === 'topics'): ?><?php foreach ($list as $t): ?><?= part('topicrow', ['t' => $t, 'place' => $boards[$t['board']] ?? null, 'plain' => true]) ?><?php endforeach ?>
  <?php elseif ($tab === 'resources'): ?><ul class="files one"><?php foreach ($list as $t): ?><?= part('thingrow', ['t' => $t, 'plain' => true]) ?><?php endforeach ?></ul>
  <?php elseif ($tab === 'pictures'): ?><div class="wallp even"><?php foreach ($list as $w): ?><?= part('albumcard', ['a' => $w, 'plain' => true]) ?><?php endforeach ?></div>
  <?php else: ?><ul class="wrote all"><?= implode('', array_map($says, $list)) ?></ul><?php endif ?>
  <?php if ($number > 1 || $more): ?><nav class="pages" aria-label="Pages"><?php if ($number > 1): ?><a href="<?= e(url("$home/$tab" . ($number > 2 ? '/' . ($number - 1) : ''))) ?>" rel="prev">Newer</a><?php endif ?><span class="gap"></span><?php if ($more): ?><a href="<?= e(url("$home/$tab/" . ($number + 1))) ?>" rel="next">Older</a><?php endif ?></nav><?php endif ?>
<?php endif ?>
</div></section>
</main><div class="tail"></div>
