<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\{Db, HttpError, Kernel};
use Town\Town\{Members, Ranks};

/** Accounts. Ranks says who may change whom, in every method that changes something. */
final class People extends Room
{
    private const PAGE = 40;
    private const SORTS = ['new' => 'm.joined DESC, m.id DESC', 'old' => 'm.joined, m.id', 'name' => 'm.name_key', 'posts' => 'm.posts DESC, m.id', 'seen' => 'm.seen DESC, m.id'];

    /* ---------- looking ---------- */

    /** @return array{string,list} a condition for what somebody typed: a number, an address of a connection, a mail address or a name */
    private function by(string $q, bool $names = false): array
    {
        $like = fn (string $s) => strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']);
        if ($names) return ["m.name_key LIKE ? ESCAPE '!'", ['%' . $like(Members::nameKey($q)) . '%']];
        if (preg_match('/^#?(\d{1,10})$/', $q, $n) && $q[0] === '#') return ['m.id = ?', [(int) $n[1]]];
        if (filter_var($q, FILTER_VALIDATE_IP)) return ['m.id IN (SELECT member FROM {sessions} WHERE ip = ?)', [$q]];
        if (str_contains($q, '@')) return ["m.mail_key LIKE ? ESCAPE '!'", ['%' . $like(Members::mailKey($q)) . '%']];
        return ["m.name_key LIKE ? ESCAPE '!'", ['%' . $like(Members::nameKey($q)) . '%']];
    }

    /** The best matches first: names that start with it. Mail, IP address and number only help those who look after accounts. */
    public function find(string $q, int $n): array
    {
        [$is, $args] = $this->by($q, !$this->app->can('admin.members'));
        return $this->db->all("SELECT m.* FROM {members} m WHERE $is ORDER BY CASE WHEN m.name_key LIKE ? ESCAPE '!' THEN 0 ELSE 1 END, m.name_key LIMIT $n", [...$args, strtr(Members::nameKey($q), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%']);
    }

    public function all(int $id, array $in): array
    {
        $is = ['1 = 1'];
        $args = [];
        if (($q = self::line($in, 'find', 100)) !== '') { [$i, $x] = $this->by($q); $is[] = $i; array_push($args, ...$x); }
        $states = ['active' => 'active', 'waiting' => 'waiting', 'closed' => 'banned'];
        if ($s = $states[self::text($in, 'state')] ?? '') { $is[] = 'm.state = ?'; $args[] = $s; }
        if ($g = self::num($in, 'group')) { $is[] = 'm.id IN (SELECT member FROM {member_groups} WHERE grp = ?)'; $args[] = $g; }
        $where = implode(' AND ', $is);
        $n = (int) $this->db->val("SELECT COUNT(*) FROM {members} m WHERE $where", $args);
        $pages = max(1, (int) ceil($n / self::PAGE));
        $page = max(1, min($pages, self::num($in, 'page', 1)));
        $list = $this->db->all("SELECT m.* FROM {members} m WHERE $where ORDER BY " . (self::SORTS[self::text($in, 'sort')] ?? self::SORTS['new']) . ' LIMIT ? OFFSET ?', [...$args, self::PAGE, ($page - 1) * self::PAGE]);
        $in = [];
        foreach ($list ? $this->db->all('SELECT member, grp, main FROM {member_groups} WHERE member IN ' . Db::in($list) . ' ORDER BY main DESC, grp', array_column($list, 'id')) : [] as $r) $in[$r['member']][] = $r['grp'];
        return [
            'n' => $n, 'page' => $page, 'pages' => $pages, 'groups' => $this->groupList(),
            'counts' => array_map('intval', $this->db->one("SELECT COUNT(*) AS everybody, COALESCE(SUM(CASE WHEN state = 'active' THEN 1 ELSE 0 END), 0) AS active, COALESCE(SUM(CASE WHEN state = 'waiting' THEN 1 ELSE 0 END), 0) AS waiting, COALESCE(SUM(CASE WHEN state = 'banned' THEN 1 ELSE 0 END), 0) AS closed FROM {members}")),
            'list' => array_map(fn ($m) => self::brief($m) + ['mail' => $m['mail'], 'joined' => $m['joined'], 'seen' => $m['seen'], 'posts' => $m['posts'], 'until' => $m['closed_until'], 'groups' => $in[$m['id']] ?? [], 'no' => $this->app->ranks->noChange($this->me, $m)], $list),
        ];
    }

    /** Groups somebody can be in, with the reason when this person may not give them away. */
    private function groupList(): array
    {
        return array_map(fn ($g) => ['id' => $g['id'], 'name' => $g['name'], 'colour' => $g['colour'], 'slot' => $g['slot'], 'staff' => (bool) $g['staff'], 'no' => $this->app->ranks->noGive($this->me, $g['id'])], $this->db->all("SELECT * FROM {groups} WHERE slot <> 'guests' ORDER BY sort, id"));
    }

    public function one(int $id, array $in): array
    {
        $m = $this->app->members->byId($id) ?? $this->gone('This account');
        $devices = $this->db->all('SELECT id, made, seen, until, ip, agent FROM {sessions} WHERE member = ? AND until > ? ORDER BY seen DESC LIMIT 20', [$id, now()]);
        $ips = array_values(array_unique(array_filter(array_column($devices, 'ip'))));
        $near = $ips ? $this->db->all('SELECT DISTINCT m.* FROM {sessions} s JOIN {members} m ON m.id = s.member WHERE s.member <> ? AND s.ip IN ' . Db::in($ips) . ' ORDER BY m.name_key LIMIT 12', [$id, ...$ips]) : [];
        $sweeps = $this->db->all("SELECT l.id, l.at FROM {staff_log} l WHERE l.target = ? AND l.action = 'member.sweep' AND (EXISTS (SELECT 1 FROM {topics} t WHERE t.batch = l.id) OR EXISTS (SELECT 1 FROM {posts} p WHERE p.batch = l.id) OR EXISTS (SELECT 1 FROM {things} x WHERE x.batch = l.id) OR EXISTS (SELECT 1 FROM {ratings} v WHERE v.batch = l.id) OR EXISTS (SELECT 1 FROM {albums} g WHERE g.batch = l.id) OR EXISTS (SELECT 1 FROM {remarks} k WHERE k.batch = l.id)) ORDER BY l.id DESC", ["member $id"]);
        return [
            'member' => self::brief($m) + ['mail' => $m['mail'], 'joined' => $m['joined'], 'seen' => $m['seen'], 'posts' => $m['posts'], 'house' => $m['house'], 'floors' => $m['floors'], 'figure' => $m['figure'], 'photo' => $m['photo'] !== '',
                'motto' => $m['motto'], 'place' => $m['place'], 'site' => $m['site'], 'sign' => $m['sign'], 'about' => mb_substr((string) $m['about'], 0, 400), 'until' => $m['closed_until'], 'why' => $m['closed_why'], 'path' => $m['state'] === 'active' ? member_path($m) : ''],
            'in' => array_map('intval', $this->db->column('SELECT grp FROM {member_groups} WHERE member = ? ORDER BY main DESC, grp', [$id])), 'main' => (int) $this->db->val('SELECT grp FROM {member_groups} WHERE member = ? AND main = 1', [$id]),
            'groups' => $this->groupList(), 'no' => $this->app->ranks->noChange($this->me, $m), 'mail_works' => $this->app->settings->get('mail_works') === '1', 'hand' => (bool) $this->me['founder'] && $m['state'] === 'active' && $id !== $this->me['id'], 'care' => $this->app->can('member.tools'),
            'devices' => array_map(fn ($d) => ['id' => $d['id'], 'name' => device($d['agent'])[0], 'phone' => device($d['agent'])[1], 'ip' => $d['ip'], 'seen' => $d['seen']], $devices), 'near' => array_map(self::brief(...), $near),
            'left' => $this->app->writing->sweepLeft($id), 'shares' => $this->app->sharing->sweepLeft($id), 'hangs' => $this->app->hanging->sweepLeft($id), 'waits' => $this->app->waits->sweepLeft($id), 'sweeps' => $sweeps, 'log' => $this->app->can('admin.log') ? (new Diary($this->app, $this->me))->all(0, ['about' => $id, 'n' => 20])['list'] : [],
        ];
    }

    /* ---------- changing ---------- */

    /** The member, when this person may change them. */
    private function mine(int $id): array
    {
        $m = $this->app->members->byId($id) ?? $this->gone('This account');
        $this->unless($this->app->ranks->noChange($this->me, $m));
        return $m;
    }

    public function save(int $id, array $in): array
    {
        $m = $this->mine($id);
        $a = $this->app;
        $name = Members::tidyName(self::text($in, 'name', 60));
        $mail = self::text($in, 'mail', 200);
        $new = Members::mailKey($mail) !== $m['mail_key'];
        $twin = $new ? $a->members->byMail($mail) : null;
        $this->check(['name' => $name === $m['name'] ? '' : $a->members->nameProblem($name, $id), 'mail' => $mail === $m['mail'] ? '' : (Members::mailProblem($mail) ?: ($twin ? "Already used by $twin[name]." : ''))]);
        try {
            if ($name !== $m['name']) { $a->members->rename($id, $name); $this->log('member.name', "member $id", ['name' => $name, 'was' => $m['name']]); }
            if ($mail !== $m['mail']) {
                $this->db->update('members', ['mail' => $mail, 'mail_key' => Members::mailKey($mail)] + ($new ? ['mail_sure' => 0] : []), ['id' => $id]);
                $a->tickets->end($id, 'mail', 'password');
                $this->log('member.mail', "member $id", ['name' => $name, 'was' => $m['mail'], 'now' => $mail]);
                if ($new && $a->settings->get('mail_works') === '1') Kernel::later(fn () => $a->mailer->send($m['mail'], 'Your email address was changed', "Hello $name,\n\nStaff changed the email address of your account. If you did not ask for this, contact us."));
            }
        } catch (\PDOException $e) {
            if (!Db::duplicate($e)) throw $e;
            $this->check(['name' => 'This name or email was just taken.']);
        }
        return ['said' => 'Saved.'];
    }

    public function groups(int $id, array $in): array
    {
        $m = $this->mine($id);
        $want = self::ids($in, 'groups');
        $main = self::num($in, 'main');
        $all = array_column($this->groupList(), null, 'id');
        if (!$want || array_diff($want, array_keys($all))) $this->check(['groups' => 'Choose at least one group.']);
        if (!in_array($main, $want, true)) $main = $want[0];
        $have = array_map('intval', $this->db->column('SELECT grp FROM {member_groups} WHERE member = ?', [$id]));
        $plus = array_diff($want, $have);
        $minus = array_diff($have, $want);
        foreach ([...$plus, ...$minus] as $g) $this->unless($all[$g]['no'] ?? '');
        $this->db->tx(function ($db) use ($id, $want, $main) {
            $db->lock('members', [$id]);
            $db->delete('member_groups', ['member' => $id]);
            foreach ($want as $g) $db->insert('member_groups', ['member' => $id, 'grp' => $g, 'main' => (int) ($g === $main)]);
        });
        $names = fn (array $ids) => array_values(array_map(fn ($g) => $all[$g]['name'] ?? "group $g", $ids));
        if ($plus || $minus) $this->log('member.groups', "member $id", array_filter(['name' => $m['name'], 'into' => $names($plus), 'out of' => $names($minus)]));
        return ['said' => 'Saved.'];
    }

    /** @return array{int,string} for how many days, and why */
    private function closing(array $in): array
    {
        $days = self::num($in, 'days');
        $why = self::line($in, 'why', 400);
        $this->check(['why' => self::long($why, 200), 'days' => $days < 0 || $days > 3650 ? '1 to 3650 days, or permanent.' : '']);
        return [$days, $why];
    }

    public function close(int $id, array $in): array
    {
        $m = $this->mine($id);
        [$days, $why] = $this->closing($in);
        $this->app->members->close($id, $days ? now() + $days * 86400 : 0, $why);
        $this->log('member.close', "member $id", ['name' => $m['name'], 'days' => $days, 'why' => $why]);
        return ['said' => "$m[name] was banned."];
    }

    public function open(int $id, array $in): array
    {
        $m = $this->mine($id);
        $this->app->members->reopen($id);
        $this->log('member.open', "member $id", ['name' => $m['name']]);
        return ['said' => "$m[name] was unbanned."];
    }

    /** One step. The panel comes back with the same batch until nothing is left. */
    public function sweep(int $id, array $in): array
    {
        $m = $this->mine($id);
        $batch = self::num($in, 'batch');
        if ($batch && !$this->ours($batch, $id)) $this->gone('This step');
        $batch = $batch ?: $this->log('member.sweep', "member $id", ['name' => $m['name'], 'topics' => $this->app->writing->sweepLeft($id), 'things' => $this->app->sharing->sweepLeft($id), 'pictures' => $this->app->hanging->sweepLeft($id)]);
        $why = 'Everything by this member was removed';
        $this->app->writing->sweep($this->me, $id, $batch, $why);
        $this->app->sharing->sweep($this->me, $id, $batch, $why);
        $this->app->hanging->sweep($this->me, $id, $batch, $why);
        $this->app->waits->sweep($id, $why, $this->me['id']);
        return ['batch' => $batch, 'left' => $this->app->writing->sweepLeft($id) + $this->app->sharing->sweepLeft($id) + $this->app->hanging->sweepLeft($id)];
    }

    /** One step back. */
    public function bring(int $id, array $in): array
    {
        $m = $this->mine($id);
        $batch = self::num($in, 'batch');
        if (!$this->ours($batch, $id)) $this->gone('This step');
        $this->app->writing->unsweep($this->me, $batch);
        $this->app->sharing->unsweep($this->me, $batch);
        $this->app->hanging->unsweep($this->me, $batch);
        $left = $this->app->writing->unsweepLeft($batch) + $this->app->sharing->unsweepLeft($batch) + $this->app->hanging->unsweepLeft($batch);
        if (!$left) $this->log('member.bring', "member $id", ['name' => $m['name']]);
        return ['batch' => $batch, 'left' => $left];
    }

    private function ours(int $batch, int $id): bool { return (bool) $this->db->val("SELECT id FROM {staff_log} WHERE id = ? AND action = 'member.sweep' AND target = ?", [$batch, "member $id"]); }

    public function keys(int $id, array $in): array
    {
        $m = $this->mine($id);
        if ($m['state'] !== 'waiting') $this->changed("$m[name] is already confirmed.");
        $this->db->update('members', ['state' => 'active'], ['id' => $id, 'state' => 'waiting']);
        $this->app->tickets->end($id, 'mail');
        $this->log('member.keys', "member $id", ['name' => $m['name']]);
        return ['said' => "$m[name] confirmed."];
    }

    /** The link goes to the member and is not shown here. */
    public function link(int $id, array $in): array
    {
        $m = $this->mine($id);
        if ($m['state'] === 'banned') $this->check(['form' => 'This member is banned. Unban first.']);
        if (!$this->app->limiter->hit("link|$id", 5, 3600)) throw new HttpError(429, 'Too many links. Try again in an hour.');
        $this->send($m, 'New password for ', 'Use this link to choose a new password');
        $this->log('member.link', "member $id", ['name' => $m['name']]);
        return ['said' => "Link sent to $m[mail]."];
    }

    private function send(array $m, string $title, string $line): void
    {
        $a = $this->app;
        if ($a->settings->get('mail_works') !== '1') $this->check(['form' => 'Test email in the settings first.']);
        $link = full_url('/reset', ['ticket' => $a->tickets->make('password', $m['id'], 86400 * 2)]);
        $town = $a->settings->get('name');
        Kernel::later(fn () => $a->mailer->send($m['mail'], $title . $town, "Hello $m[name],\n\n$line:\n$link\n\nThe link works once, for two days."));
    }

    public function devices(int $id, array $in): array
    {
        $m = $this->mine($id);
        $this->app->session->endAll($id, false);
        $this->log('member.signout', "member $id", ['name' => $m['name']]);
        return ['said' => "$m[name] was signed out on all devices."];
    }

    public function clear(int $id, array $in): array
    {
        $m = $this->mine($id);
        $what = self::text($in, 'what', 10);
        $this->check(['form' => in_array($what, ['photo', 'texts'], true) ? '' : 'Choose what to remove.']);
        return ['said' => $this->app->profiles->clear($this->me, $m, $what)];
    }

    /** What can be done with many at once: what it is called here, and how each one is done alone. */
    private const MANY = ['in', 'out', 'close', 'open', 'keys', 'devices'];
    private const MOST = 100;

    /** Goes through them one by one, with the same questions as for one alone. Whoever is left out is named, with the reason. */
    public function many(int $id, array $in): array
    {
        $do = self::text($in, 'do', 10);
        $ids = self::ids($in, 'ids');
        $g = self::num($in, 'group');
        $this->check(['do' => in_array($do, self::MANY, true) ? '' : 'Choose an action.', 'ids' => !$ids ? 'Select members first.' : (count($ids) > self::MOST ? 'At most ' . self::MOST . ' at once.' : ''), 'group' => in_array($do, ['in', 'out'], true) && !$this->db->val("SELECT id FROM {groups} WHERE id = ? AND slot <> 'guests'", [$g]) ? 'Choose a group.' : '']);
        if ($do === 'close') $this->closing($in);
        patient(120);
        $done = 0;
        $not = [];
        $who = $this->app->members->byIds($ids);
        foreach ($ids as $m) {
            try {
                match ($do) { 'in', 'out' => $this->shift($m, $g, $do === 'in'), 'open' => ($who[$m]['state'] ?? 'banned') === 'banned' ? $this->open($m, []) : $this->changed('Not banned.'), default => $this->$do($m, $in) };
                $done++;
            } catch (HttpError $e) {
                $not[] = ['id' => $m, 'name' => $who[$m]['name'] ?? "Number $m", 'why' => $e->getMessage()];
            }
        }
        return ['done' => $done, 'not' => $not] + ($done ? ['said' => 'Done for ' . many($done, 'member', 'members') . '.'] : []);
    }

    /** Into one group or out of it. The others stay as they are. */
    private function shift(int $id, int $group, bool $into): void
    {
        $have = array_map('intval', $this->db->column('SELECT grp FROM {member_groups} WHERE member = ? ORDER BY main DESC, grp', [$id]));
        if (in_array($group, $have, true) === $into) $this->changed($into ? 'Already in this group.' : 'Not in this group.');
        $want = $into ? [...$have, $group] : array_values(array_diff($have, [$group]));
        // nobody is left without a group
        if (!$want) $want = [(int) $this->db->val("SELECT id FROM {groups} WHERE slot = 'members'")];
        if ($want === $have) $this->changed('Has no other group.');
        $this->groups($id, ['groups' => $want, 'main' => $want[0]]);
    }

    /** Hands the town to somebody else. There is one founder before and one after. */
    public function founder(int $id, array $in): array
    {
        $a = $this->app;
        if (!$this->me['founder']) $this->unless('Only the founder can do this.');
        $m = $a->members->byId($id) ?? $this->gone('This account');
        if ($id === $this->me['id']) $this->unless('You are already the founder.');
        if (!$a->limiter->hit("hall|{$this->me['id']}", 8, 900)) throw new HttpError(429, 'Too many tries. Wait 15 minutes.');
        $fits = $a->members->passwordFits($a->members->byId($this->me['id']), is_string($in['password'] ?? null) ? $in['password'] : '');
        if (!$fits) $this->log('hall.refused');
        $this->check(['password' => $fits ? '' : 'Wrong password.', 'name' => Members::nameKey(self::text($in, 'name', 60)) === $m['name_key'] ? '' : "Enter $m[name] to confirm.", 'form' => $m['state'] === 'active' ? '' : 'This member is banned or not confirmed.']);
        $this->db->tx(function ($db) use ($id, $m) {
            $two = $db->lock('members', [$this->me['id'], $id]);
            if (!($two[$this->me['id']]['founder'] ?? 0)) $this->changed('Ownership was already transferred.');
            if (($two[$id]['state'] ?? '') !== 'active') $this->changed('This member was just banned.');
            $db->update('members', ['founder' => 0], ['id' => $this->me['id']]);
            $db->update('members', ['founder' => 1], ['id' => $id]);
            // both can open the town hall afterwards, whatever groups they were in
            $admins = (int) $db->val("SELECT id FROM {groups} WHERE slot = 'admins'");
            foreach ([$this->me['id'], $id] as $who) $db->run('INSERT ' . ($db->lite ? 'OR IGNORE ' : 'IGNORE ') . 'INTO {member_groups} (member, grp, main) VALUES (?, ?, 0)', [$who, $admins]);
            $db->run('UPDATE {member_groups} SET main = CASE WHEN grp = ? THEN 1 ELSE 0 END WHERE member = ?', [$admins, $id]);
            $this->log('town.founder', "member $id", ['name' => $m['name']]);
        });
        if ($a->settings->get('mail_works') === '1') {
            $town = $a->settings->get('name');
            $old = $this->me;
            Kernel::later(function () use ($a, $m, $old, $town) {
                $a->mailer->send($m['mail'], "You are now the founder of $town", "Hello $m[name],\n\n$old[name] made you the founder of $town.\n\nAdmin panel:\n" . full_url('/hall'));
                $a->mailer->send($old['mail'], "New founder of $town", "Hello $old[name],\n\n$m[name] is now the founder of $town. You are still an admin.\n\nIf this was not you, contact $m[name] and change your password.");
            });
        }
        return ['said' => "$m[name] is now the founder."];
    }

    /** For good. The name has to be typed, so nobody does this by accident. */
    public function erase(int $id, array $in): array
    {
        $m = $this->mine($id);
        $this->check(['name' => Members::nameKey(self::text($in, 'name', 60)) === $m['name_key'] ? '' : "Enter $m[name] to confirm."]);
        if (!self::on($in, 'keep')) $this->unname($id);
        $this->app->waits->sweep($id, null);
        $this->app->uploads->leave($id);
        $this->app->shots->leave($id);
        $this->app->hanging->leave($id);
        $this->app->clips->leave($id);
        $photo = $this->app->members->erase($id, self::on($in, 'keep') ? $m['name'] : 'Former member');
        if ($photo !== '') $this->app->photos->drop($photo);
        $this->app->letters->sweep();
        // the log keeps what the team did, not what it knew about the person
        $this->db->update('staff_log', ['details' => json_encode(self::on($in, 'keep') ? ['name' => $m['name']] : [], JSON_UNESCAPED_UNICODE)], ['target' => "member $id"]);
        $this->log('member.erase', "member $id", ['name' => self::on($in, 'keep') ? $m['name'] : "number $id", 'posts' => $m['posts']]);
        return ['said' => 'Account deleted.'];
    }

    /** The log also says whose posts, things, reviews, pictures and comments were removed. */
    private function unname(int $id): void
    {
        foreach (array_chunk($this->db->all("SELECT id, target, details FROM {staff_log} WHERE action IN ('post.remove', 'post.restore')"), 200) as $some) {
            $posts = array_map(fn ($l) => (int) substr($l['target'], 5), $some);
            $theirs = array_flip($this->db->column('SELECT id FROM {posts} WHERE member = ? AND id IN ' . Db::in($posts), [$id, ...$posts]));
            foreach ($some as $i => $l) if (isset($theirs[$posts[$i]])) $this->db->update('staff_log', ['details' => json_encode(['by' => 'Former member'] + (json_decode($l['details'], true) ?: []), JSON_UNESCAPED_UNICODE)], ['id' => $l['id']]);
        }
        foreach ($this->db->all("SELECT id, details FROM {staff_log} WHERE action IN ('thing.remove', 'thing.restore', 'thing.burn', 'review.remove', 'review.restore', 'album.remove', 'album.restore', 'album.burn', 'picture.move', 'picture.remove', 'picture.restore', 'picture.burn', 'remark.remove', 'remark.restore', 'remark.edit', 'wait.through', 'wait.refuse')") as $l) {
            $d = json_decode((string) $l['details'], true) ?: [];
            if (($d['of'] ?? 0) === $id) $this->db->update('staff_log', ['details' => json_encode(['by' => 'Former member'] + $d, JSON_UNESCAPED_UNICODE)], ['id' => $l['id']]);
        }
    }

    /** They choose their own password with the link in the mail. */
    public function add(int $id, array $in): array
    {
        $a = $this->app;
        $name = self::text($in, 'name', 60);
        $mail = self::text($in, 'mail', 200);
        $group = self::num($in, 'group') ?: (int) $this->db->val("SELECT id FROM {groups} WHERE slot = 'members'");
        $all = array_column($this->groupList(), null, 'id');
        $this->check(['name' => $a->members->nameProblem($name), 'mail' => Members::mailProblem($mail) ?: ($a->members->byMail($mail) ? 'This email is already registered.' : ''), 'group' => isset($all[$group]) ? '' : 'Choose a group.',
            'form' => $a->settings->get('mail_works') === '1' ? '' : 'Test email in the settings first.']);
        $this->unless($all[$group]['no']);
        try {
            $m = $a->members->create(['name' => $name, 'mail' => $mail, 'password' => bin2hex(random_bytes(20)), 'house' => random_int(0, Members::HOUSES - 1), 'floors' => random_int(2, 4), 'figure' => Members::FIGURES[array_rand(Members::FIGURES)]]);
        } catch (\PDOException $e) {
            if (!Db::duplicate($e)) throw $e;
            $this->check(['name' => 'This name or email was just taken.']);
        }
        $this->db->update('member_groups', ['grp' => $group], ['member' => $m['id']]);
        $this->send($m, 'Your account at ', 'An account was created for you. Open this link to choose a password');
        $this->log('member.add', "member $m[id]", ['name' => $m['name'], 'group' => $all[$group]['name']]);
        return ['said' => "$m[name] added. Link sent.", 'id' => $m['id']];
    }
}
