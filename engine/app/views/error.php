<?php defined('TOWN') || exit ?>
<?php $home = app()->config ? '/' : '/install'; ?>
<?= part('door', ['title' => $title, 'text' => '', 'mark' => 'lifebuoy', 'form' => '<p class="lead">' . e($text) . '</p><p><a class="btn" href="' . e(url($home)) . '">Back to the forum</a></p>']) ?>
