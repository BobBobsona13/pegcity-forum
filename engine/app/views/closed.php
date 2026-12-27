<?php defined('TOWN') || exit ?>
<?php
$me = app()->me();
$in = $me ? '<form method="post" action="' . e(url('/signout')) . '">' . app()->csrf->field() . '<p>You are signed in as ' . e($me['name']) . '.</p><p><button class="btn plain">Sign out</button></p></form>'
    : '<p><a class="btn" href="' . e(url('/signin')) . '">Sign in</a></p>';
echo part('door', ['title' => $title, 'text' => '', 'mark' => 'mug', 'form' => '<p class="lead">' . nl2br(e($text)) . "</p>$in"]);
