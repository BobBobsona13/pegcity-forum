<?php defined('TOWN') || exit ?>
<?php
$town = app()->config ? app()->settings->get('name') : 'Beyondchat';
$me = $plain ? null : app()->me();
$night = app()->night();
$say = $plain || $still ? '' : said();
$links = $plain ? [] : ['home' => ['/', 'Home'], 'boards' => ['/boards', 'Boards'], 'new' => ['/new', $me ? 'New posts' : 'Latest']] + (app()->things->sees($me) ? ['resources' => ['/resources', 'Resources']] : []) + (app()->can('gallery.see') ? ['gallery' => ['/gallery', 'Gallery']] : []) + (app()->can('members.see') ? ['members' => ['/members', 'Members']] : []);
$keeper = $me ? array_keys(app()->boards->readableBy($me, 'post.tools')) : [];
$cases = ($keeper ? app()->topics->openReports($keeper) : 0) + ($me ? app()->letters->openReports($me) + app()->things->openReports($me) + app()->gallery->openReports($me) : 0);
$desk = $keeper || ($me && (app()->can('member.tools') || app()->can('things.tools') || app()->can('gallery.tools')));
if ($desk) $cases += app()->waits->count($me);
$hall = $me && app()->can('admin.enter');
$post = $me ? app()->letters->count($me) : 0;
$finds = !$plain && app()->can('search.use');
$rings = $me ? app()->alerts->count($me) : 0;
$open = !$plain && app()->settings->get('join') !== 'closed';
$path = app()->req->isPost() ? '/' : app()->req->path;
$light = fn (string $class, string $button, string $text = '') => '<form method="post" action="' . e(url('/light')) . '" class="light' . $class . '">' . app()->csrf->field() . '<input type="hidden" name="back" value="' . e($path) . '"><input type="hidden" name="light" value="' . ($night ? 'day' : 'night') . '"><button' . $button . '>' . ico($night ? 'sun' : 'moon') . $text . '</button></form>';
?>
<!doctype html>
<html lang="en" data-base="<?= e(app()->req->base) ?>" data-theme="<?= $night ? 'night' : 'day' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title !== '' ? "$title, $town" : $town) ?></title>
<link rel="preload" href="<?= e(app()->req->base) ?>/assets/fonts/gabarito.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/town.css')) ?>">
<?php if (in_array($here, ['home', 'news'], true) && app()->rights->can(null, 'town.enter')): ?><link rel="alternate" type="application/rss+xml" title="<?= e("$town, news") ?>" href="<?= e(url('/news/feed')) ?>">
<?php endif ?>
<link rel="icon" href="<?= e(asset('img/icon.svg')) ?>" type="image/svg+xml">
<?php if (app()->config && !$plain): // what other sites show when somebody shares a link ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($town) ?>">
<meta property="og:title" content="<?= e($title !== '' ? $title : $town) ?>">
<?php if (($line = app()->settings->get('headline')) !== '' && app()->rights->can(null, 'town.enter')): ?><meta property="og:description" content="<?= e($line) ?>">
<?php endif ?>
<meta property="og:image" content="<?= e(full_asset('img/town-share.jpg')) ?>">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="A small harbour town">
<meta name="twitter:card" content="summary_large_image">
<?php endif ?>
<script src="<?= e(asset('js/town.js')) ?>" defer></script>
</head>
<body<?= $here ? ' class="at-' . e($here) . '"' : '' ?><?= $still ? ' inert' : '' ?>>
<a class="jump" href="#main">Skip to content</a>
<header class="top">
  <a class="brand" href="<?= e(url('/')) ?>"><?= part('logo') ?><span><?= e($town) ?></span></a>
<?php if (!$plain): ?>
  <nav class="nav" aria-label="Main"><?php foreach ($links as $k => [$to, $name]): ?><a href="<?= e(url($to)) ?>"<?= $k === $here ? ' aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach ?></nav>
  <span class="gap"></span>
<?php if ($finds && $here !== 'search'): ?>
  <form class="find" action="<?= e(url('/search')) ?>" role="search"><?= asks('/search') ?><?= ico('find') ?><input name="q" type="search" aria-label="Search" placeholder="Search" maxlength="<?= Town\Town\Finds::LONGEST ?>" autocomplete="off"></form>
  <a class="icob seekb" href="<?= e(url('/search')) ?>" aria-label="Search" title="Search"><?= ico('find') ?></a>
<?php endif ?>
  <?= $light($me ? ' desk' : '', ' class="icob" aria-label="Switch light or dark mode"') ?>

<?php if ($me): ?>
  <?php if ($desk): ?><a class="icob desk" href="<?= e(url('/reports')) ?>" aria-label="Reports<?= $cases ? ", $cases open" : '' ?>" title="Reports"><?= ico('flag') ?><?php if ($cases): ?><b><?= $cases ?></b><?php endif ?></a><?php endif ?>

  <?php if ($hall): ?><a class="icob desk" href="<?= e(url('/hall')) ?>" aria-label="Admin panel" title="Admin panel"><?= ico('hall') ?></a><?php endif ?>

  <a class="icob" href="<?= e(url('/letters')) ?>" aria-label="Messages<?= $post ? ", $post new" : '' ?>" title="Messages"><?= ico('mail') ?><?php if ($post): ?><b><?= $post > 99 ? '99+' : $post ?></b><?php endif ?></a>
  <a class="icob" href="<?= e(url('/alerts')) ?>" aria-label="Alerts<?= $rings ? ", $rings new" : '' ?>" title="Alerts"><?= ico('bell') ?><?php if ($rings): ?><b><?= $rings > 99 ? '99+' : $rings ?></b><?php endif ?></a>
  <a class="me" href="<?= e(url($me['state'] === 'active' ? member_path($me) : '/account')) ?>" title="<?= e($me['name']) ?>" aria-label="<?= e($me['name']) ?>"<?= $here === 'account' ? ' aria-current="page"' : '' ?>><?= face($me) ?><span class="desk"><?= e($me['name']) ?></span></a>
  <form method="post" action="<?= e(url('/signout')) ?>" class="desk"><?= app()->csrf->field() ?><button class="icob" aria-label="Sign out" title="Sign out"><?= ico('out') ?></button></form>
<?php else: ?>
  <a class="in desk" href="<?= e(url('/signin')) ?>">Sign in</a><?php if ($open): ?><a class="btn plain desk" href="<?= e(url('/join')) ?>">Join</a><?php endif ?>

<?php endif ?>
  <details class="burger"><summary class="icob" aria-label="Menu"><?= ico('menu') ?></summary><div>
    <?php if ($finds): ?><a href="<?= e(url('/search')) ?>">Search</a><?php endif ?>
    <?php foreach ($links as $k => [$to, $name]): ?><a href="<?= e(url($to)) ?>"><?= e($name) ?></a><?php if ($k === 'boards'): ?><a href="<?= e(url('/news')) ?>">News</a><?php endif ?><?php endforeach ?>

    <?php if ($desk): ?><a href="<?= e(url('/reports')) ?>">Reports<?= $cases ? " ($cases)" : '' ?></a><?php endif ?>
    <?php if ($hall): ?><a href="<?= e(url('/hall')) ?>">Admin panel</a><?php endif ?>
    <a href="<?= e(url('/rules')) ?>">Rules</a>
    <?php if ($me): ?><?= $light(' mob', '', 'Light or dark mode') ?><a href="<?= e(url('/account')) ?>">Account</a><form method="post" action="<?= e(url('/signout')) ?>"><?= app()->csrf->field() ?><button>Sign out</button></form>
    <?php else: ?><a href="<?= e(url('/signin')) ?>">Sign in</a><?php if ($open): ?><a href="<?= e(url('/join')) ?>">Join</a><?php endif ?><?php endif ?>

  </div></details>
<?php endif ?>
</header>
<?php if ($say !== ''): ?><p class="said" role="status"><?= ico('check') ?><span><?= e($say) ?></span></p><?php endif ?>
<?php if ($hall && !$still && app()->settings->get('closed') !== ''): ?><p class="said wait"><?= ico('warn') ?><span>The forum is closed. Only staff can see it.</span><?php if (app()->can('admin.settings')): ?><a class="btn plain" href="<?= e(url('/hall')) ?>#settings/closed">Change</a><?php endif ?></p>
<?php endif ?>
<?php if ($me && $me['state'] === 'waiting'): ?>
<form class="said wait" method="post" action="<?= e(url('/confirm/again')) ?>"><?= app()->csrf->field() ?><?= ico('warn') ?><span>Confirm your email. We sent a link to <b><?= e($me['mail']) ?></b>.</span><button class="btn plain">Resend</button></form>
<?php endif ?>
<?= $body ?>
<?php if (!$plain): $n = app()->members->count(); $all = app()->boards->readableBy($me); $shared = app()->things->total($me); $hung = app()->can('gallery.see') ? app()->gallery->total($me)['pictures'] : 0; $sums = [many($n, 'member', 'members'), many(array_sum(array_column($all, 'topics')), 'topic', 'topics'), many(array_sum(array_column($all, 'posts')), 'post', 'posts')]; if ($shared) $sums[] = many($shared, 'resource', 'resources'); if ($hung) $sums[] = many($hung, 'picture', 'pictures'); ?>
<footer class="foot"><div class="wrap">
  <div><h3><?= e($town) ?></h3><p><?= e(implode(', ', $sums)) ?></p></div>
  <ul><li><b>Browse</b></li><?php foreach ($links as $k => [$to, $name]): ?><li><a href="<?= e(url($to)) ?>"><?= e($name) ?></a></li><?php if ($k === 'boards'): ?><li><a href="<?= e(url('/news')) ?>">News</a></li><?php endif ?><?php endforeach ?></ul>
  <ul><li><b>Info</b></li><li><a href="<?= e(url('/rules')) ?>">Rules</a></li><li><a href="<?= e(url('/privacy')) ?>">Privacy</a></li><li>Made by Beyondchat Team</li></ul>
</div></footer>
<?php endif ?>
</body>
</html>
