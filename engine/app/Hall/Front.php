<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\{HttpError, Rights};
use Town\Town\{Blocks, Boards, Things};

/** Arranging the front page. Nothing changes for visitors until somebody saves. */
final class Front extends Room
{
    /** How many arrangements before the one that is up can be brought back. */
    private const KEEP = 10;

    public function all(int $id, array $in): array
    {
        $a = $this->app;
        $names = array_map(fn ($m) => $m['name'], Boards::landmarks());
        $things = [];
        foreach (array_keys($names) as $k) $things[] = ['id' => "b-$k", 'name' => $names[$k]];
        foreach (Things::OBJECTS as $k => $n) $things[] = ['id' => "s-$k", 'name' => $n];
        return [
            'plan' => $a->blocks->plan(), 'headline' => $a->settings->get('headline'), 'things' => $things,
            'kinds' => array_map(fn ($k) => ['name' => $k[0], 'widths' => $k[1], 'most' => $k[2], 'set' => (object) $k[3]], Blocks::KINDS), 'bare' => Blocks::BARE, 'max' => Blocks::MOST,
            'sections' => $this->db->all('SELECT id, name FROM {sections} ORDER BY sort, id'), 'boards' => $this->db->all('SELECT b.id, b.name, b.section FROM {boards} b JOIN {sections} s ON s.id = b.section ORDER BY s.sort, s.id, b.sort, b.id'),
            'shelves' => $this->db->all('SELECT id, name FROM {shelves} ORDER BY sort, id'), 'marks' => array_column($this->db->all("SELECT landmark FROM {boards} WHERE landmark <> '' ORDER BY sort, id"), 'landmark'),
        ] + $this->shelf();
    }

    /** The page that is up, and those before it. */
    private function shelf(): array
    {
        $up = (int) $this->db->val("SELECT value FROM {settings} WHERE name = 'home'");
        $rows = $this->db->all('SELECT id, member, name, made, plan FROM {homes} WHERE trial = 0 AND id <> ? ORDER BY id DESC LIMIT ' . self::KEEP, [$up]);
        $now = $up ? $this->db->one('SELECT name, made FROM {homes} WHERE id = ?', [$up]) : null;
        return ['up' => $up, 'since' => $now, 'earlier' => array_map(fn ($r) => ['id' => $r['id'], 'name' => $r['name'], 'made' => $r['made'], 'n' => count(json_decode($r['plan'], true) ?: [])], $rows)];
    }

    /** An earlier page, to look at it and save it again. 0 is the one the town started with. */
    public function one(int $id, array $in): array
    {
        if ($id && !$this->db->val('SELECT id FROM {homes} WHERE id = ? AND trial = 0', [$id])) $this->gone('That page');
        return ['plan' => $id ? $this->app->blocks->plan($id) : Blocks::first()];
    }

    /** The page this person is trying out. Only they see it, and only in the town hall. */
    public function try(int $id, array $in): array
    {
        $bad = [];
        $plan = $this->read($in, $bad);
        $row = ['name' => $this->me['name'], 'made' => now(), 'plan' => $plan];
        $mine = ['trial' => 1, 'member' => $this->me['id']];
        // one for each person, also when two previews are asked for at once
        $this->db->tx(function ($db) use ($row, $mine) {
            $db->lock('members', [$mine['member']]);
            $has = $db->val('SELECT id FROM {homes} WHERE trial = 1 AND member = ? ORDER BY id DESC LIMIT 1', [$mine['member']]);
            $has ? $db->update('homes', $row, ['id' => $has]) : $db->insert('homes', $row + $mine);
        });
        return ['bad' => (object) $bad];
    }

    public function save(int $id, array $in): array
    {
        $bad = [];
        $plan = $this->read($in, $bad);
        if (!json_decode($plan, true)) $bad['plan'] = 'Add at least one block.';
        $this->check($bad);
        $was = self::num($in, 'was', -1);
        $new = $this->db->tx(function ($db) use ($plan, $was) {
            $new = $db->insert('homes', ['member' => $this->me['id'], 'name' => $this->me['name'], 'made' => now(), 'trial' => 0, 'plan' => $plan]);
            // the second of two people finds another number here than the one they started from
            if (!$db->run("UPDATE {settings} SET value = ? WHERE name = 'home' AND value = ?", [(string) $new, (string) $was])->rowCount()) $this->changed('The front page was changed by someone else. Reload first.');
            $old = $db->column('SELECT id FROM {homes} WHERE trial = 0 ORDER BY id DESC LIMIT 50 OFFSET ' . (self::KEEP + 1));
            if ($old) $db->run('DELETE FROM {homes} WHERE id IN ' . \Town\Core\Db::in($old), $old);
            $this->log('home.save', "home $new", ['n' => count(json_decode($plan, true))]);
            return $new;
        });
        $this->app->settings->forget();
        return ['said' => 'Front page published.', 'plan' => $this->app->blocks->plan($new)] + $this->shelf();
    }

    /** @param array<string,string> $bad what somebody has to look at again @return string the plan as it is kept */
    private function read(array $in, array &$bad = []): string
    {
        $list = $in['plan'] ?? null;
        if (!is_array($list)) throw new HttpError(422, 'Nothing to save.', 'wrong');
        if (count($list) > Blocks::MOST) $bad['plan'] = Blocks::MOST . ' blocks at most.';
        return json_encode(Blocks::clean($list, $bad), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** A made-up member of the group everybody starts in, for looking at the page with other eyes. */
    public static function stranger(array $me, Rights $rights, \Town\Core\Db $db): array
    {
        $who = ['id' => -1, 'name' => 'Member', 'state' => 'active', 'founder' => 0, 'mail' => '', 'light' => $me['light'] ?? 'day'] + $me;
        $rights->pretend(-1, array_map('intval', $db->column("SELECT id FROM {groups} WHERE slot = 'members'")));
        return $who;
    }
}
