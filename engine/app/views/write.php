<?php defined('TOWN') || exit ?>
<main id="main" class="wrap">
<nav class="crumb" aria-label="Where you are"><a href="<?= e(url('/')) ?>">Home</a><?php foreach ($crumbs as [$to_, $name]): ?><span>/</span><a href="<?= e(url($to_)) ?>"><?= e($name) ?></a><?php endforeach ?></nav>
<section class="reply quay write"><?= figure($me, 'class="stand" alt=""') ?><div class="face"><div><h1><?= e($head) ?></h1></div>
<?= part('editor', ['editor' => ['subject' => $subject ?? null, 'hint' => $hint ?? '', 'mark' => $mark ?? '', 'to' => $to ?? null, 'near' => $near ?? [], 'calls' => !isset($to), 'clips' => $clips ?? null, 'looks' => $looks ?? ''] + compact('action', 'draft', 'button', 'back', 'body', 'wrong', 'bad', 'once', 'preview')]) ?></div></section>
</main><div class="tail"></div>
