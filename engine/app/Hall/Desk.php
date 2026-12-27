<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Town\Boards;

/** What lies on the desk when you come in. */
final class Desk extends Room
{
    public const JOBS = ['admin.members', 'admin.groups', 'admin.boards', 'admin.home', 'admin.things', 'admin.gallery', 'admin.settings', 'admin.log'];

    /** What the panel needs before it can draw anything. Nothing in here is secret to somebody who may open the hall. */
    public function boot(int $id, array $in): array
    {
        $a = $this->app;
        $marks = [];
        foreach (Boards::landmarks() as $k => $m) $marks[$k] = $m['name'];
        return [
            'me' => self::brief($this->me), 'can' => array_combine(self::JOBS, array_map(fn ($r) => $a->can($r), self::JOBS)), 'reports' => $a->can('member.tools') || $a->can('things.tools') || $a->can('gallery.tools') || $a->boards->readableBy($this->me, 'post.tools'),
            'town' => $a->settings->get('name'), 'version' => TOWN, 'night' => $a->night(), 'base' => $a->req->base, 'pretty' => (bool) ($a->config['pretty'] ?? false), 'key' => $a->csrf->token(),
            'v' => base_convert((string) @filemtime($a->root . '/assets/hall/hall.js'), 10, 36), 'marks' => $marks, 'open' => $a->session->hall(),
        ];
    }

    public function overview(int $id, array $in): array
    {
        $a = $this->app;
        $me = $this->me;
        $zone = max(-840, min(840, self::num($in, 'zone'))) * 60;               // minutes, as the browser says it, so a day is a day where the reader lives
        $day = intdiv(now() - $zone, 86400);
        $days = array_fill($day - 29, 30, ['posts' => 0, 'joined' => 0]);
        foreach (['posts' => 'SELECT made AS at FROM {posts} WHERE hidden = 0 AND made >= ?', 'joined' => 'SELECT joined AS at FROM {members} WHERE joined >= ?'] as $k => $q) {
            $div = $this->db->lite ? '(x.at - ?) / 86400' : '(x.at - ?) DIV 86400';
            foreach ($this->db->all("SELECT $div AS d, COUNT(*) AS n FROM ($q) x GROUP BY d", [$zone, ($day - 29) * 86400 + $zone]) as $r) if (isset($days[$r['d']])) $days[$r['d']][$k] = (int) $r['n'];
        }
        $keeper = array_keys($a->boards->readableBy($me, 'post.tools'));
        $can = fn (string $r) => $a->can($r);
        $wait = [
            'reports' => ($keeper ? $a->topics->openReports($keeper) : 0) + $a->letters->openReports($me) + $a->things->openReports($me) + $a->gallery->openReports($me),
            'looks' => $a->waits->count($me),
            'waiting' => $can('admin.members') ? (int) $this->db->val("SELECT COUNT(*) FROM {members} WHERE state = 'waiting'") : 0,
            'errors' => $can('admin.settings') ? Server::fresh($a) : 0,
            'mail' => $can('admin.settings') && $a->settings->get('mail_works') !== '1',
            'join' => $can('admin.settings') && $a->settings->get('setup') !== 'done',
        ];
        $n = $this->db->one("SELECT COUNT(*) AS members, SUM(CASE WHEN joined > ? THEN 1 ELSE 0 END) AS fresh FROM {members} WHERE state = 'active'", [now() - 604800]);
        $all = $this->db->one('SELECT COUNT(*) AS boards, COALESCE(SUM(topics), 0) AS topics, COALESCE(SUM(posts), 0) AS posts FROM {boards}');
        return [
            'wait' => $wait, 'join' => $a->settings->get('join'), 'closed' => $a->settings->get('closed') !== '', 'here' => $a->presence->count(),
            'days' => array_map(fn ($d, $v) => ['day' => $d * 86400, 'date' => gmdate('Y-m-d', $d * 86400)] + $v, array_keys($days), $days),
            'count' => ['members' => (int) $n['members'], 'fresh' => (int) $n['fresh']] + array_map('intval', $all) + ['things' => (int) $this->db->val('SELECT SUM(n) FROM {shelves}'), 'pictures' => (int) $this->db->val('SELECT COALESCE(SUM(n), 0) FROM {albums} WHERE hidden = 0')],
            'team' => array_map(fn ($m) => ['figure' => $m['figure']] + self::brief($m), $this->team()), 'newest' => $can('admin.members') ? array_map(fn ($m) => ['joined' => $m['joined']] + self::brief($m), $a->members->newest(5)) : [],
            'log' => $can('admin.log') ? (new Diary($a, $me))->all(0, ['n' => 6, 'doors' => '0'])['list'] : [],
        ];
    }

    /** Who stands in front of the town hall: people whose groups can open it, the founder first. */
    private function team(): array
    {
        return $this->db->all("SELECT m.* FROM {members} m WHERE m.state = 'active' AND (m.founder = 1 OR m.id IN (SELECT mg.member FROM {member_groups} mg JOIN {group_rights} r ON r.grp = mg.grp WHERE r.value > 0 AND r.name IN ('admin.enter', 'post.tools', 'things.tools', 'gallery.tools'))) ORDER BY m.founder DESC, m.seen DESC LIMIT 5");
    }

    /** The box at the top: people, boards, shared things and albums by name. The screens and settings the panel knows itself. */
    public function jump(int $id, array $in): array
    {
        $q = self::line($in, 'q', 60);
        if (mb_strlen($q) < 2) return ['members' => [], 'boards' => [], 'things' => [], 'albums' => []];
        $boards = $this->app->can('admin.boards') ? $this->db->all('SELECT b.id, b.name, b.landmark, s.name AS section FROM {boards} b JOIN {sections} s ON s.id = b.section ORDER BY b.name') : [];
        return [
            'members' => $this->app->can('admin.members') || $this->app->can('admin.groups') ? array_map(self::brief(...), (new People($this->app, $this->me))->find($q, 6)) : [],
            'boards' => array_slice(array_values(array_filter($boards, fn ($b) => mb_stripos($b['name'], $q) !== false)), 0, 5),
            'things' => $this->app->can('admin.things') ? (new Store($this->app, $this->me))->find($q, 5) : [],
            'albums' => $this->app->can('admin.gallery') ? (new Frames($this->app, $this->me))->find($q, 5) : [],
        ];
    }
}
