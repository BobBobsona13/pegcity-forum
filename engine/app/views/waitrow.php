<?php defined('TOWN') || exit ?>
<?php /* Something the team looks at before it goes up, or that was refused. $desk: for whoever decides, otherwise for whoever made it. */
use Town\Town\Photos;
$markup = app()->markup; $at = $w['at']; $no = $w['refused_at'] > 0; $id = $w['id'];
$in = $w['in'] ? '<a href="' . e(url(board_path($w['in']))) . '">' . e($w['in']['name']) . '</a>' : 'the boards';
$folk = array_map(fn ($m) => e($m['name']), $w['folk']); $last = array_pop($folk);
$them = $w['wish'] === 'some' ? ($last === null ? 'nobody else' : ($folk ? implode(', ', $folk) . ' and ' : '') . $last) : 'everyone';
$n = $w['n'];
[$icon, $kind] = match ($w['kind']) {
    'topic' => ['plus', "Topic in $in"],
    'post' => ['reply', "Reply in $in"],
    'thing' => ['file', 'Resource' . (isset($at['shelf_name']) ? ' in ' . e($at['shelf_name']) : '')],
    'version' => ['down', 'New version'],
    'album' => ['image', $no ? 'Album' : "Album for $them"],
    default => ['image', $no ? 'Pictures' : many($n, 'picture', 'pictures')],
};
$to = $at && !$no ? match ($w['kind']) { 'post' => topic_path($at), 'thing' => $desk ? thing_path($at) : '', 'version' => thing_path($at), 'album', 'pictures' => album_path($at), default => '' } : '';
$file = in_array($w['kind'], ['thing', 'version'], true) && $at ? $at : null;
$body = (string) ($w['kind'] === 'thing' && !$no ? ($at['body'] ?? '') : ($w['kind'] === 'album' && !$no ? ($at['about'] ?? '') : $w['body']));
$inside = $file ? json_decode((string) $file['inside'], true) : null; ?>
<article class="case held<?= $no ? ' refused' : '' ?>" id="w<?= $id ?>"><div>
<h2><?= ico($icon) ?><?= $to !== '' ? '<a href="' . e(url($to)) . '">' . e($w['title']) . '</a>' : e($w['title']) ?></h2>
<?php if ($desk): ?><div class="asks"><?= face($w['by'], 'xs') ?><p class="what"><b><?= who($w['by'], $w['name']) ?></b>: <?= lcfirst($kind) ?>, <?= e(ago($w['made'])) ?>. <i><?= isset($w['by']['posts']) ? e(many($w['by']['posts'], 'post', 'posts')) . ', joined ' . day($w['by']['joined']) : '' ?></i></p></div>
<?php elseif ($no): ?><p class="what"><?= $kind ?>, sent <?= e(ago($w['made'])) ?>.</p><p class="bad"><?= ico('warn') ?><span>Rejected<?= $w['why'] !== '' ? ': ' . e($w['why']) : '' ?></span></p>
<?php else: ?><p class="what"><?= $kind ?>, sent <?= e(ago($w['made'])) ?>. <?= $w['kind'] === 'album' && !($at && $at['n']) ? 'Add a picture first.' : 'Waiting for approval.' ?></p><?php endif ?>
<?php if ($file && isset($file['line'])): ?><p class="line"><?= e($file['line']) ?></p><?php endif ?>
<?php if (trim($body) !== '' || $w['clips']): ?><div class="sheet2"><div class="say"><?= $no ? $markup->html($body) : told($body, $w['clips']) ?></div></div><?php endif ?>
<?php if ($w['shots']): ?><ul class="peeks"><?php foreach ($w['shots'] as $k => $s): ?><li><a href="<?= e(url("/shot/$s[name]")) ?>"><img src="<?= e(url("/shot/$s[name]/small")) ?>" width="480" height="360" alt="Picture <?= $k + 1 ?>" loading="lazy"></a></li><?php endforeach ?></ul><?php endif ?>
<?php if ($w['pics']): ?><ul class="peeks"><?php foreach ($w['pics'] as $k => $p): ?><li><a href="<?= e($p['link'] !== '' ? $p['link'] : url("/hung/$p[file]" . ($p['moves'] ? '/moving' : ''))) ?>"<?= $p['link'] !== '' ? ' target="_blank" rel="nofollow ugc noopener"' : '' ?>><?= print_img($p, '180px', $p['title'] !== '' ? $p['title'] : 'Picture ' . ($k + 1)) ?><?php if ($p['moves']): ?><span class="gif">GIF</span><?php endif ?></a><?php if ($p['title'] !== '' || (string) $p['about'] !== ''): ?><p><?php if ($p['title'] !== ''): ?><b><?= e($p['title']) ?></b> <?php endif ?><?= e($markup->plain((string) $p['about'], 400)) ?></p><?php endif ?></li><?php endforeach ?></ul><?php if ($n > count($w['pics'])): ?><p class="what">And <?= e(many($n - count($w['pics']), 'more', 'more')) ?>.</p><?php endif ?><?php endif ?>
<?php if ($file): ?><p class="what cargo2"><?php if ((string) $file['link'] !== ''): ?><?= ico('link') ?><span>Link: <a href="<?= e($file['link']) ?>" target="_blank" rel="nofollow ugc noopener"><?= e($file['link']) ?></a></span><?php else: ?><?= ico('file') ?><span>Version <?= e($file['number']) ?>, <?php if ($desk): ?><a href="<?= e(url("/resource/$file[id]/get" . (isset($file['issue']) ? "/$file[issue]" : ''))) ?>"><?= e($file['file_name']) ?></a><?php else: ?><?= e($file['file_name']) ?><?php endif ?>, <?= e(Photos::size((int) $file['size'])) ?><?= $inside && $inside['programs'] ? '. Contains a program.' : '' ?></span><?php endif ?></p><?php endif ?>
<?php if ($no && trim($body) !== ''): ?><details class="more2"><summary>Your text</summary><textarea class="raw" rows="6" readonly aria-label="Your text"><?= "\n" . e(trim($body)) ?></textarea></details><?php endif ?>
</div>
<div class="acts"><?php if ($desk): ?><?= press("/reports/wait/$id/up", '<button class="btn">' . ico('check') . 'Approve</button>', ['mark' => $w['mark']]) ?><details class="drop"><summary class="btn plain">Reject</summary><div><?= press("/reports/wait/$id/no", "<label for=\"wn$id\">Reason (shown to the member)</label><input id=\"wn$id\" name=\"why\" maxlength=\"200\"><p class=\"hint\">" . match ($w['kind']) { 'album' => 'The album stays private.', 'topic', 'post' => 'They can copy their text for 30 days.', default => 'The ' . ($w['kind'] === 'pictures' ? ($n === 1 ? 'picture is' : 'pictures are') : 'file is') . ' deleted.' } . '</p><button class="red">Reject</button>') ?></div></details>
<?php elseif ($no): ?><?= press("/waiting/$id/back", '<button class="btn plain">' . ico('bin') . 'Delete</button>') ?>
<?php elseif ($w['kind'] === 'album'): ?><?= press("/waiting/$id/back", '<button class="btn plain">Keep private</button>') ?>
<?php else: ?><details class="drop"><summary class="btn plain"><?= ico('bin') ?>Delete</summary><div><?= press("/waiting/$id/back", '<p>This cannot be undone.</p><button class="red">' . ico('bin') . 'Delete</button>') ?></div></details><?php endif ?></div></article>
