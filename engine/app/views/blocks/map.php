<?php defined('TOWN') || exit ?>
<?php
$night = app()->night();
$sea = fn ($v, $n) => asset("img/town-$v-" . ($n ? 'night' : 'day') . '.webp');
$pins = function (string $size) use ($boards, $marks, $busy, $depot, $gallery) {
    $used = []; $i = 0; $out = '';
    foreach ($boards as $b) {
        $at = $marks[$b['landmark']][$size] ?? null;
        if (!$at || isset($used[$b['landmark']])) continue;
        $used[$b['landmark']] = true;
        $n = $busy[$b['id']] ?? 0;
        $out .= '<a class="pin at-' . e($b['landmark']) . "\" href=\"" . e(url(board_path($b))) . "\" style=\"left:$at[0]%;top:$at[1]%;animation-delay:" . 0.15 + $i++ * 0.05 . 's">' . e($b['label'] ?: $b['name']) . ($n ? "<i title=\"$n online\">$n<span class=\"hide\"> online</span></i>" : '') . '</a>';
    }
    // two buildings belong to other parts of the town, unless a board has them
    foreach (($depot ? ['cabinet' => ['/resources', 'Resources']] : []) + ($gallery ? ['camera' => ['/gallery', 'Gallery']] : []) as $k => [$to, $name]) if (($at = $marks[$k][$size] ?? null) && !isset($used[$k])) $out .= '<a class="pin at-' . $k . '" href="' . e(url($to)) . "\" style=\"left:$at[0]%;top:$at[1]%;animation-delay:" . 0.15 + $i++ * 0.05 . "s\">$name</a>";
    return $out;
};
?>
<section<?= $tag ?> class="harbour">
  <div class="map">
    <picture><source media="(max-width: 700px)" srcset="<?= e($sea('phone', $night)) ?>" data-other="<?= e($sea('phone', !$night)) ?>"><img class="sea" src="<?= e($sea('wide', $night)) ?>" data-other="<?= e($sea('wide', !$night)) ?>" alt="Map of the forum"></picture>
    <nav class="pins desk" aria-label="Map"><?= $pins('wide') ?></nav>
    <nav class="pins mob" aria-label="Map"><?= $pins('phone') ?></nav>
  </div>
  <div class="hello"><h1<?= mb_strlen($headline) > 56 ? ' class="long"' : '' ?>><?= e($headline) ?></h1><?php if (!$me && $open): ?><a class="btn" href="<?= e(url('/join')) ?>">Join</a><?php elseif ($me): ?><a class="btn" href="<?= e(url('/account')) ?>">My account</a><?php endif ?></div>
<?php if ($lines): ?>
  <div class="now"><h2><?= $count > 1 || $me ? number_format(max(1, $count)) . ' online' : 'Nobody online' ?></h2><ul>
    <?php foreach ($lines as [$m, $does]): ?><li><?= face($m, 's') ?><span><b><?= e($m['name']) ?></b> <?= e($does) ?></span></li><?php endforeach ?>

  </ul></div>
<?php endif ?>
</section>
