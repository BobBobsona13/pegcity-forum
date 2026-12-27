<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\HttpError;
use Town\Town\{Boards, Ranks};

/** The plan of the town: sections are decks, boards are the buildings on them. */
final class Plan extends Room
{
    /** These two wait for the parts of the town they belong to. */
    private const KEPT = ['cabinet', 'camera'];

    public function all(int $id, array $in): array
    {
        $r = $this->app->rights;
        $slots = array_column($this->db->all("SELECT id, slot FROM {groups} WHERE slot IN ('guests', 'members')"), 'id', 'slot');
        $may = fn (string $slot, int $b) => isset($slots[$slot]) && $r->says($slots[$slot], 'board.see', $b) > 0 && $r->says($slots[$slot], 'board.read', $b) > 0;
        $out = [];
        foreach ($this->db->all('SELECT id, name FROM {sections} ORDER BY sort, id') as $s) $out[$s['id']] = $s + ['boards' => []];
        foreach ($this->db->all('SELECT * FROM {boards} ORDER BY sort, id') as $b) {
            $out[$b['section']]['boards'][] = ['id' => $b['id'], 'name' => $b['name'], 'about' => $b['about'], 'label' => $b['label'], 'landmark' => $b['landmark'], 'topics' => $b['topics'], 'posts' => $b['posts'], 'path' => board_path($b),
                'who' => $may('guests', $b['id']) ? 'everybody' : ($may('members', $b['id']) ? 'members' : 'some')];
        }
        return ['sections' => array_values($out), 'news' => (int) $this->app->settings->get('news_board'), 'marks' => array_values(array_diff(array_keys(Boards::landmarks()), self::KEPT)), 'rights' => $this->app->can('admin.groups')];
    }

    /* ---------- boards ---------- */

    private function look(array $in): array
    {
        $b = ['name' => self::line($in, 'name', 120), 'about' => self::line($in, 'about', 400), 'label' => self::line($in, 'label', 40), 'landmark' => self::text($in, 'landmark', 20)];
        $this->check([
            'name' => preg_match('/[\p{L}\p{N}]/u', $b['name']) ? self::long($b['name'], 60) : 'Enter a name.', 'about' => self::long($b['about'], 200), 'label' => self::long($b['label'], 20),
            'landmark' => $b['landmark'] === '' || (isset(Boards::landmarks()[$b['landmark']]) && !in_array($b['landmark'], self::KEPT, true)) ? '' : 'Choose a building.',
        ]);
        return $b;
    }

    private function board(int $id): array { return $this->db->one('SELECT * FROM {boards} WHERE id = ?', [$id]) ?? $this->gone('This board'); }

    private function section(int $id): array { return $this->db->one('SELECT * FROM {sections} WHERE id = ?', [$id]) ?? $this->gone('This section'); }

    /** A building stands in the town only once. Whoever had it gets the one that is free now. */
    private function swap(string $landmark, int $for, string $old): void
    {
        if ($landmark !== '') $this->db->run('UPDATE {boards} SET landmark = ? WHERE landmark = ? AND id <> ?', [$old, $landmark, $for]);
    }

    public function add(int $id, array $in): array
    {
        $s = $this->section(self::num($in, 'section'));
        $b = $this->look($in);
        $who = self::text($in, 'who', 12);
        $new = $this->db->tx(function ($db) use ($s, $b, $who) {
            $new = $db->insert('boards', $b + ['section' => $s['id'], 'sort' => 1 + (int) $db->val('SELECT MAX(sort) FROM {boards} WHERE section = ?', [$s['id']])]);
            $this->swap($b['landmark'], $new, '');
            // "not here", so a group that may do more somewhere else keeps that
            foreach ($db->all('SELECT id, slot FROM {groups}') as $g) {
                if (($who === 'members' && $g['slot'] === 'guests') || ($who === 'team' && $this->app->ranks->ofGroup($g['id']) === Ranks::NONE)) $this->app->rights->set($g['id'], 'board.see', 0, 'board', $new);
            }
            return $new;
        });
        $this->log('board.add', "board $new", ['name' => $b['name'], 'in' => $s['name'], 'for' => in_array($who, ['members', 'team'], true) ? $who : 'everybody']);
        return ['said' => "$b[name] created.", 'id' => $new];
    }

    public function save(int $id, array $in): array
    {
        $old = $this->board($id);
        $b = $this->look($in);
        $this->db->tx(function ($db) use ($id, $old, $b) {
            $this->swap($b['landmark'], $id, $old['landmark']);
            $db->update('boards', $b, ['id' => $id]);
        });
        $news = (int) $this->app->settings->get('news_board');
        if (self::on($in, 'news') !== ($news === $id)) $this->app->settings->set('news_board', self::on($in, 'news') ? (string) $id : '0');
        $this->log('board.save', "board $id", ['name' => $b['name']] + ($old['name'] !== $b['name'] ? ['was' => $old['name']] : []));
        return ['said' => 'Saved.'];
    }

    /** The whole plan at once. When it is not about the same boards any more, nothing happens. */
    public function order(int $id, array $in): array
    {
        $want = is_array($in['sections'] ?? null) ? array_values(array_filter($in['sections'], 'is_array')) : [];
        $this->db->tx(function ($db) use ($want) {
            $sections = array_map('intval', $db->column('SELECT id FROM {sections} ORDER BY id'));
            $boards = array_map('intval', $db->column('SELECT id FROM {boards} ORDER BY id'));
            $s = array_map(fn ($x) => self::num($x, 'id'), $want);
            $b = array_merge([], ...array_map(fn ($x) => array_map('intval', array_filter(is_array($x['boards'] ?? null) ? $x['boards'] : [], 'is_scalar')), $want));
            foreach ([[$s, $sections], [$b, $boards]] as [$x, $y]) { sort($x); if ($x !== $y) $this->changed('The boards were changed by someone else. Reload first.'); }
            $db->lock('boards', $boards);
            foreach ($want as $i => $x) {
                $db->update('sections', ['sort' => $i], ['id' => self::num($x, 'id')]);
                foreach (array_values($x['boards']) as $j => $n) $db->update('boards', ['section' => self::num($x, 'id'), 'sort' => $j], ['id' => (int) $n]);
            }
        });
        $this->app->rights->forget();
        $this->log('board.order');
        return ['said' => 'Saved.'];
    }

    /** Topics move to another board first. Nothing anybody wrote is thrown away. */
    public function remove(int $id, array $in): array
    {
        $b = $this->board($id);
        $to = self::num($in, 'to');
        $n = (int) $this->db->val('SELECT COUNT(*) FROM {topics} WHERE board = ?', [$id]);
        $new = $to && $to !== $id ? $this->db->one('SELECT * FROM {boards} WHERE id = ?', [$to]) : null;
        if ($n && !$new) $this->check(['to' => 'Choose a board for its topics.']);
        $after = $this->db->tx(function ($db) use ($id, $to, $new) {
            if ($new) $db->update('topics', ['board' => $to], ['board' => $id]);
            $have = $db->lock('boards', [$id, $to]);
            if ($new && !isset($have[$to])) $this->changed('The other board no longer exists.');
            // a topic somebody started while we waited for the lock
            if ($new) { $db->update('topics', ['board' => $to], ['board' => $id]); $this->app->boards->recount($to); }
            elseif ($db->val('SELECT id FROM {topics} WHERE board = ? LIMIT 1', [$id])) $this->changed('This board has topics now. Choose a board for them.');
            $db->delete('group_rights', ['scope' => 'board', 'target' => $id]);
            $db->delete('follows', ['kind' => 'board', 'target' => $id]);
            $db->delete('board_reads', ['board' => $id]);
            $db->update('presence', ['board' => 0, 'topic' => 0], ['board' => $id]);
            $db->delete('boards', ['id' => $id]);
            return $this->app->waits->rehome($id, $new ? $to : 0);
        });
        $after();
        if ((int) $this->app->settings->get('news_board') === $id) $this->app->settings->set('news_board', '0');
        $this->log('board.remove', "board $id", ['name' => $b['name'], 'topics' => $n] + ($new ? ['to' => $new['name']] : []));
        return ['said' => "$b[name] deleted." . ($n ? ' Topics moved to ' . $new['name'] . '.' : '')];
    }

    /* ---------- sections ---------- */

    private function title(array $in): string
    {
        $n = self::line($in, 'name', 120);
        $this->check(['name' => preg_match('/[\p{L}\p{N}]/u', $n) ? self::long($n, 60) : 'Enter a name.']);
        return $n;
    }

    public function addSection(int $id, array $in): array
    {
        $n = $this->title($in);
        $new = $this->db->insert('sections', ['name' => $n, 'sort' => 1 + (int) $this->db->val('SELECT MAX(sort) FROM {sections}')]);
        $this->log('section.add', "section $new", ['name' => $n]);
        return ['said' => "$n created.", 'id' => $new];
    }

    public function saveSection(int $id, array $in): array
    {
        $old = $this->section($id)['name'];
        $n = $this->title($in);
        $this->db->update('sections', ['name' => $n], ['id' => $id]);
        if ($n !== $old) $this->log('section.save', "section $id", ['name' => $n, 'was' => $old]);
        return ['said' => 'Saved.'];
    }

    public function removeSection(int $id, array $in): array
    {
        $s = $this->section($id);
        $this->db->tx(function ($db) use ($id) {
            $db->lock('sections', [$id]);
            if ($db->val('SELECT id FROM {boards} WHERE section = ? LIMIT 1', [$id])) $this->check(['form' => 'Move its boards first.']);
            $db->delete('group_rights', ['scope' => 'section', 'target' => $id]);
            $db->delete('sections', ['id' => $id]);
        });
        $this->log('section.remove', "section $id", ['name' => $s['name']]);
        return ['said' => "$s[name] deleted."];
    }
}
