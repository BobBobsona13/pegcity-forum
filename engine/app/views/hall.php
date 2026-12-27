<?php defined('TOWN') || exit ?>
<!doctype html>
<html lang="en" data-theme="<?= $boot['night'] ? 'night' : 'day' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin panel, <?= e($boot['town']) ?></title>
<link rel="preload" href="<?= e(app()->req->base) ?>/assets/fonts/gabarito.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('hall/hall.css')) ?>">
<link rel="icon" href="<?= e(asset('img/icon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('hall/hall.js')) ?>" defer></script>
</head>
<body>
<div id="hall" data-boot="<?= e(json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"></div>
<noscript><p style="padding:2rem;font:1.1rem system-ui">The admin panel needs JavaScript. <a href="<?= e(url('/')) ?>">Back to the forum</a></p></noscript>
</body>
</html>
