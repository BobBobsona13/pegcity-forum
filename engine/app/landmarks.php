<?php
// The buildings a board can have. pin: where its label sits on the map, wide and phone, in per cent of the picture.
// The phone picture only has room for four.
$marks = json_decode(file_get_contents(__DIR__ . '/../assets/img/marks.json'), true);
$r = [];
foreach ([
    'lamp' => ['Desk lamp', 'news'], 'mailbox' => ['Mailbox', 'hello'], 'mug' => ['Coffee mug', 'offtopic'], 'lifebuoy' => ['Life ring', 'help'],
    'foldmap' => ['Folded map', 'mods'], 'jar' => ['Pencil jar', 'art'], 'boombox' => ['Boombox', 'music'], 'computer' => ['Old computer', 'code'],
    'arcade' => ['Arcade cabinet', 'playing'], 'meeple' => ['Game pieces', 'team'], 'cartridge' => ['Game console', 'old'], 'trophy' => ['Trophy', 'contests'],
    'cabinet' => ['Filing cabinet', 'resources'], 'camera' => ['Camera', 'gallery'],
] as $id => [$name, $mark]) $r[$id] = ['name' => $name, 'wide' => $marks['wide'][$mark] ?? null, 'phone' => in_array($id, ['lifebuoy', 'mug', 'foldmap', 'arcade'], true) ? $marks['phone'][$mark] : null];
if ($r['camera']['wide']) $r['camera']['wide'][0] += 1.2;   // its label would touch the one of the arcade cabinet
return $r;
