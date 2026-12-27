<?php
namespace Town\Hall;
defined('TOWN') || exit;

/** What the team did. It can be read here and nothing else. */
final class Diary extends Room
{
    private const KINDS = [
        'posts' => ['post.', 'topic.', 'report.'], 'members' => ['member.'], 'groups' => ['group.', 'rights.'], 'boards' => ['board.', 'section.'], 'resources' => ['thing.', 'things.', 'review.', 'shelf.'], 'gallery' => ['album.', 'picture.', 'remark.', 'gallery.'], 'news' => ['news.', 'home.'], 'settings' => ['settings.', 'setup.', 'town.', 'errors.'], 'door' => ['hall.'],
    ];

    public function all(int $id, array $in): array
    {
        $is = ['1 = 1'];
        $args = [];
        if ($k = self::KINDS[self::text($in, 'kind')] ?? null) { $is[] = '(' . implode(' OR ', array_fill(0, count($k), 'l.action LIKE ?')) . ')'; array_push($args, ...array_map(fn ($p) => "$p%", $k)); }
        if (($in['doors'] ?? '') === '0') $is[] = "l.action NOT LIKE 'hall.%'";
        if ($by = self::num($in, 'by')) { $is[] = 'l.member = ?'; $args[] = $by; }
        if ($about = self::num($in, 'about')) { $is[] = 'l.target = ?'; $args[] = "member $about"; }
        if ($before = self::num($in, 'before')) { $is[] = 'l.id < ?'; $args[] = $before; }
        $n = max(1, min(60, self::num($in, 'n', 40)));
        $rows = $this->db->all('SELECT l.* FROM {staff_log} l WHERE ' . implode(' AND ', $is) . ' ORDER BY l.id DESC LIMIT ' . ($n + 1), $args);
        $more = count($rows) > $n;
        $rows = array_slice($rows, 0, $n);
        $by = $this->app->members->byIds(array_column($rows, 'member'));
        $out = ['list' => array_map(function ($r) use ($by) {
            [$what, $no] = array_pad(explode(' ', $r['target'], 2), 2, '0');
            return ['id' => $r['id'], 'at' => $r['at'], 'action' => $r['action'], 'by' => isset($by[$r['member']]) ? self::brief($by[$r['member']]) : null, 'what' => $what, 'no' => (int) $no, 'details' => (object) (json_decode((string) $r['details'], true) ?: [])];
        }, $rows), 'more' => $more];
        // who there is to choose from, only for the first page
        if (!$before && !$about && ($in['doors'] ?? '') !== '0') $out['people'] = array_map(self::brief(...), $this->db->all('SELECT * FROM {members} WHERE id IN (SELECT DISTINCT member FROM {staff_log}) ORDER BY name_key LIMIT 60'));
        return $out;
    }
}
