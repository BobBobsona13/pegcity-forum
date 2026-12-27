<?php defined('TOWN') || exit ?>
<?php $x = fn (string $s) => htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); $town = app()->settings->get('name'); ?>
<?= '<?xml version="1.0" encoding="UTF-8"?>' ?>

<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>
<title><?= $x("$town, news") ?></title><link><?= $x(full_url('/news')) ?></link><description><?= $x(app()->settings->get('headline')) ?></description><atom:link href="<?= $x(full_url('/news/feed')) ?>" rel="self" type="application/rss+xml"/>
<?php foreach ($list as $t): ?>
<item><title><?= $x($t['title']) ?></title><link><?= $x(full_url(topic_path($t))) ?></link><guid isPermaLink="false"><?= $x(full_url("/topic/$t[id]")) ?></guid><pubDate><?= gmdate('D, d M Y H:i:s', $t['when']) ?> GMT</pubDate><description><?= $x(app()->news->says($t, 400)) ?></description></item>
<?php endforeach ?>
</channel></rss>
