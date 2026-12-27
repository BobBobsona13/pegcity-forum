<?php defined('TOWN') || exit ?>
<main id="main" class="wrap paper"><h1><?= e($title) ?></h1>
<div class="quay"><div class="face"><div class="say"><?php foreach (preg_split('/\n\s*\n/', trim($text)) as $p): ?><p><?= nl2br(e($p), false) ?></p><?php endforeach ?></div></div></div></main><div class="tail"></div>
