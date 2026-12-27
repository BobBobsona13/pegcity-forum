<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Markup, Rights};

/**
 * Letters between two or more members, kept together in talks. Who may read one is decided by talk_people and
 * nothing else: no right opens a talk, not even for the founder. The team sees a letter only when somebody in the talk
 * reported it, and then only the copy that was made for the report.
 */
final class Letters
{
    public const LIST = 20;
    public const PAGE = 20;
    public const FOLK = 8;               // how many others can be in a talk

    public function __construct(private Db $db, private Rights $rights, private Members $members, private Follows $follows, private Markup $markup, private StaffLog $log, private Clips $clips) {}

    /** A letter somebody has not seen: not their own, and not from anybody they blocked. x is the letter, p the reader. */
    private const FRESH = 'x.talk = p.talk AND x.id > p.seen AND x.member <> p.member AND x.member NOT IN (SELECT b.other FROM {blocks} b WHERE b.member = p.member)';

    private static function gone(): HttpError { return new HttpError(404, 'Message not found.'); }

    /* ---------- reading ---------- */

    /** The talk, for somebody who is in it. "mine" is the last letter they have seen. */
    public function open(array $me, int $id): array
    {
        $t = $this->db->one('SELECT t.*, p.seen AS mine FROM {talks} t JOIN {talk_people} p ON p.talk = t.id WHERE t.id = ? AND p.member = ? AND p.left_at = 0', [$id, $me['id']]) ?? throw self::gone();
        return $t + ['folk' => $this->folk([$id])[$id]];
    }

    /** One letter with its talk ("in"). */
    public function letter(array $me, int $id): array
    {
        $l = $this->db->one('SELECT * FROM {letters} WHERE id = ?', [$id]) ?? throw self::gone();
        return $l + ['in' => $this->open($me, $l['talk'])];
    }

    /**
     * May this person fetch what hangs on this letter? Whoever is in the talk may, and the team while somebody in it reported this letter.
     */
    public function sees(?array $me, int $letter): bool
    {
        if (!$me) return false;
        if ($this->db->val('SELECT p.id FROM {letters} l JOIN {talk_people} p ON p.talk = l.talk WHERE l.id = ? AND p.member = ? AND p.left_at = 0', [$letter, $me['id']])) return true;
        return $this->rights->can($me, 'member.tools') && $this->db->val('SELECT id FROM {reports} WHERE letter = ? AND closed_at = 0 LIMIT 1', [$letter]);
    }

    /** @return array<int,array<int,array>> for each talk its people by id: the member, with "left" */
    private function folk(array $talks): array
    {
        $rows = $this->db->all('SELECT * FROM {talk_people} WHERE talk IN ' . Db::in($talks) . ' ORDER BY id', $talks);
        $all = $this->members->byIds(array_column($rows, 'member'));
        $out = [];
        foreach ($rows as $r) $out[$r['talk']][$r['member']] = ($all[$r['member']] ?? Topics::nobody($r['name'])) + ['left' => $r['left_at']];
        return $out;
    }

    /** @return list<array> the talks of a member, the liveliest first, each with "folk", "new" and the last letter */
    public function page(array $me, int $n, int $skip = 0): array
    {
        $list = $this->db->all('SELECT t.*, p.seen AS mine, l.body, (SELECT COUNT(*) FROM {letters} x WHERE ' . self::FRESH . ') AS new'
            . ' FROM {talk_people} p JOIN {talks} t ON t.id = p.talk JOIN {letters} l ON l.id = t.last_letter WHERE p.member = ? AND p.left_at = 0 ORDER BY t.last_letter DESC LIMIT ? OFFSET ?', [$me['id'], $n, $skip]);
        $folk = $list ? $this->folk(array_column($list, 'id')) : [];
        foreach ($list as &$t) $t['folk'] = $folk[$t['id']];
        return $list;
    }

    /** @return list<array> the letters of a talk, the oldest first */
    public function letters(int $talk, int $n, int $skip = 0): array { return $this->db->all('SELECT * FROM {letters} WHERE talk = ? ORDER BY id LIMIT ? OFFSET ?', [$talk, $n, $skip]); }

    /** Which letter of its talk this is, counted from 1. */
    public function place(int $talk, int $letter): int { return (int) $this->db->val('SELECT COUNT(*) FROM {letters} WHERE talk = ? AND id <= ?', [$talk, $letter]); }

    /** Talks in which the first letter this member has not seen came in this time. For a mail. @return list<array> */
    public function news(array $me, int $after, int $until, int $n = 12): array
    {
        return $this->db->all('SELECT t.id, t.title, y.name, (SELECT COUNT(*) FROM {letters} x WHERE ' . self::FRESH . ') AS n FROM {talk_people} p JOIN {talks} t ON t.id = p.talk JOIN {letters} y ON y.id = (SELECT MIN(x.id) FROM {letters} x WHERE ' . self::FRESH . ')'
            . ' WHERE p.member = ? AND p.left_at = 0 AND t.last_letter > p.seen AND y.made > ? AND y.made <= ? ORDER BY y.id DESC LIMIT ?', [$me['id'], $after, $until, $n]);
    }

    /** How many talks have something new. */
    public function count(array $me): int
    {
        return (int) $this->db->val('SELECT COUNT(*) FROM {talk_people} p JOIN {talks} t ON t.id = p.talk WHERE p.member = ? AND p.left_at = 0 AND t.last_letter > p.seen AND EXISTS (SELECT 1 FROM {letters} x WHERE ' . self::FRESH . ')', [$me['id']]);
    }

    public function seen(array $me, int $talk, int $letter): void { $this->db->run('UPDATE {talk_people} SET seen = ? WHERE talk = ? AND member = ? AND seen < ?', [$letter, $talk, $me['id'], $letter]); }

    /* ---------- who may write to whom ---------- */

    /** Why this group or account cannot write letters at all, or ''. */
    public function barred(array $me): string
    {
        if ($me['state'] === 'waiting') return 'Confirm your email to send messages.';
        return $this->rights->can($me, 'letter.send') ? '' : 'You cannot send messages.';
    }

    /** Pictures and files on a letter: a right of its own, for those who can write one. */
    public function files(?array $me): bool { return $me && $this->barred($me) === '' && $this->rights->can($me, 'letter.files'); }

    private function hang(array $me, int $letter, array $clips): void
    {
        if (!$clips) return;
        if (!$this->files($me)) throw new HttpError(403, 'You cannot add files to messages. Remove them first.');
        $this->clips->settle($me, $letter, $clips, false, 'letter');
    }

    /** Why a new letter to this person is refused, or ''. Being blocked reads the same as taking no letters. */
    public function refuse(array $me, array $to): string
    {
        if ($to['id'] === $me['id']) return 'You cannot message yourself.';
        if ($this->follows->blocks($me['id'], $to['id'])) return "You blocked $to[name]. Unblock them first.";
        if ($to['state'] === 'active' && $this->rights->can($me, 'member.tools')) return '';
        $no = $to['state'] !== 'active' || $to['letters_from'] === 'none' || $this->follows->blocks($to['id'], $me['id']) || ($to['letters_from'] === 'known' && !$this->follows->has($to, 'member', $me['id']));
        return $no ? "$to[name] does not accept messages." : '';
    }

    /** Why this person cannot write in this talk, or ''. In a talk of two, a block on either side ends it. */
    public function noReply(array $me, array $t): string
    {
        if ($no = $this->barred($me)) return $no;
        $rest = array_values(array_filter($t['folk'], fn ($m) => $m['id'] !== $me['id'] && !$m['left'] && $m['state'] === 'active'));
        if (!$rest) return 'Everyone else has left this conversation.';
        if (count($rest) > 1) return '';
        if ($this->follows->blocks($me['id'], $rest[0]['id'])) return "You blocked {$rest[0]['name']}. Unblock them first.";
        return $this->follows->blocks($rest[0]['id'], $me['id']) && !$this->rights->can($me, 'member.tools') ? "{$rest[0]['name']} does not accept messages." : '';
    }

    /** Turns "wren, okto" into members. @return array{0:list<array>,1:string} who it is, and what is wrong */
    public function people(array $me, string $to): array
    {
        $names = array_values(array_unique(array_filter(array_map(Members::nameKey(...), explode(',', $to)), fn ($n) => $n !== '')));
        if (!$names) return [[], 'Enter a recipient.'];
        if (count($names) > self::FOLK) return [[], self::FOLK . ' recipients at most. This has ' . count($names) . '.'];
        $all = array_column($this->db->all("SELECT * FROM {members} WHERE state = 'active' AND name_key IN " . Db::in($names), $names), null, 'name_key');
        foreach ($names as $n) {
            if (!isset($all[$n])) return [[], "No member named \"$n\". Separate names with commas."];
            if ($no = $this->refuse($me, $all[$n])) return [[], $no];
        }
        return [array_map(fn ($n) => $all[$n], $names), ''];
    }

    public static function titleProblem(string $title): string
    {
        $n = mb_strlen($title);
        return $n > Writing::TITLE ? Writing::TITLE . " characters at most. This has $n." : (trim($title) === '' ? 'Enter a title.' : '');
    }

    /* ---------- writing ---------- */

    /** Runs the change. A form that was sent twice makes one letter. @return int its id */
    private function single(?string $once, callable $change): int
    {
        try { return $this->db->tx($change); } catch (\PDOException $e) {
            $id = $once !== null && Db::duplicate($e) ? (int) $this->db->val('SELECT id FROM {letters} WHERE once = ?', [$once]) : 0;
            return $id ?: throw $e;
        }
    }

    /** @param list<array> $to from people(), which has checked them */
    public function start(array $me, array $to, string $title, string $body, string $nonce = '', array $clips = []): int
    {
        if ($no = $this->barred($me)) throw new HttpError(403, $no);
        foreach ($to as $m) if ($no = $this->refuse($me, $m)) throw new HttpError(403, $no);
        $once = Writing::once($me, $nonce, 'talk ' . implode(',', array_column($to, 'id')) . " $title", $body);
        return $this->single($once, function ($db) use ($me, $to, $title, $body, $once, $clips) {
            $t = $db->insert('talks', ['title' => $title, 'member' => $me['id'], 'made' => now(), 'letters' => 1, 'last_at' => now(), 'last_member' => $me['id'], 'last_name' => $me['name']]);
            $l = $db->insert('letters', ['talk' => $t, 'member' => $me['id'], 'name' => $me['name'], 'body' => $body, 'made' => now(), 'once' => $once]);
            $db->update('talks', ['last_letter' => $l], ['id' => $t]);
            $this->hang($me, $l, $clips);
            foreach ([$me, ...$to] as $m) $db->insert('talk_people', ['talk' => $t, 'member' => $m['id'], 'name' => $m['name'], 'seen' => $m['id'] === $me['id'] ? $l : 0]);
            return $l;
        });
    }

    public function write(array $me, int $talk, string $body, string $nonce = '', array $clips = []): int
    {
        $once = Writing::once($me, $nonce, "letter $talk", $body);
        return $this->single($once, function ($db) use ($me, $talk, $body, $once, $clips) {
            $db->lock('talks', [$talk]);
            $t = $this->open($me, $talk);
            if ($no = $this->noReply($me, $t)) throw new HttpError(403, $no);
            $l = $db->insert('letters', ['talk' => $talk, 'member' => $me['id'], 'name' => $me['name'], 'body' => $body, 'made' => now(), 'once' => $once]);
            $db->update('talks', ['letters' => $t['letters'] + 1, 'last_letter' => $l, 'last_at' => now(), 'last_member' => $me['id'], 'last_name' => $me['name']], ['id' => $talk]);
            $this->hang($me, $l, $clips);
            return $l;      // not marked as seen: something may have arrived while this was typed
        });
    }

    /** The others keep their letters. When nobody is left, the talk is thrown away. */
    public function leave(array $me, int $talk): void
    {
        $loose = $this->db->tx(function ($db) use ($me, $talk) {
            $db->lock('talks', [$talk]);
            $this->open($me, $talk);
            $db->update('talk_people', ['left_at' => now()], ['talk' => $talk, 'member' => $me['id']]);
            return $this->end($talk);
        });
        $this->clear($loose);
    }

    /** Talks in which nobody is left, after an account went. */
    public function sweep(): void
    {
        foreach ($this->db->column('SELECT t.id FROM {talks} t WHERE NOT EXISTS (SELECT 1 FROM {talk_people} p WHERE p.talk = t.id AND p.left_at = 0)') as $talk) {
            $this->clear($this->db->tx(function ($db) use ($talk) { $db->lock('talks', [$talk]); return $this->end((int) $talk); }));
        }
    }

    /** Throws a talk away when nobody is left in it. It is locked. @return list<int> its letters that had something on them */
    private function end(int $talk): array
    {
        if ($this->db->val('SELECT COUNT(*) FROM {talk_people} WHERE talk = ? AND left_at = 0', [$talk])) return [];
        $ids = $this->db->column('SELECT DISTINCT c.letter FROM {clips} c JOIN {letters} l ON l.id = c.letter WHERE l.talk = ?', [$talk]);
        foreach (['letters' => 'talk', 'talk_people' => 'talk', 'talks' => 'id'] as $table => $by) $this->db->delete($table, [$by => $talk]);
        return array_map('intval', $ids);
    }

    /** What hung on letters that are gone goes too, unless the team still has to look at it. Called when the talk ends and when the report is closed, each time after the change went through, so whichever comes last sees both. */
    private function clear(array $letters): void
    {
        foreach ($letters as $id) {
            if ($this->db->val('SELECT id FROM {letters} WHERE id = ?', [$id]) || $this->db->val('SELECT id FROM {reports} WHERE letter = ? AND closed_at = 0 LIMIT 1', [$id])) continue;
            $this->clips->burn($this->db->tx(fn () => $this->clips->strip($id, 'letter')));
        }
    }

    /* ---------- reports. The copy stays as it was, also when the talk is gone ---------- */

    public function report(array $me, int $letter, string $why): void
    {
        $l = $this->letter($me, $letter);
        if ($l['member'] === $me['id']) throw new HttpError(403, 'You cannot report your own message.');
        $copy = json_encode(['member' => $l['member'], 'name' => $l['name'], 'body' => $l['body'], 'made' => $l['made'], 'folk' => count($l['in']['folk'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->db->tx(function ($db) use ($me, $letter, $why, $copy) {
            $db->lock('letters', [$letter]);
            if ($id = $db->val('SELECT id FROM {reports} WHERE letter = ? AND member = ? AND closed_at = 0', [$letter, $me['id']])) $db->update('reports', ['why' => $why], ['id' => $id]);
            else $db->insert('reports', ['post' => 0, 'letter' => $letter, 'copy' => $copy, 'member' => $me['id'], 'why' => $why, 'made' => now()]);
        });
    }

    private function care(?array $me): void { if (!$this->rights->can($me, 'member.tools')) throw new HttpError(403, 'You cannot handle reported messages.'); }

    /** @return list<array> the reported letters, the oldest first, each with everything "said" about it */
    public function reports(?array $me): array
    {
        $this->care($me);
        $out = [];
        foreach ($this->db->all('SELECT r.*, m.name AS reporter FROM {reports} r LEFT JOIN {members} m ON m.id = r.member WHERE r.closed_at = 0 AND r.letter > 0 ORDER BY r.id LIMIT 200') as $r) {
            $out[$r['letter']] ??= ['letter' => $r['letter'], 'said' => []] + (json_decode((string) $r['copy'], true) ?: []);
            $out[$r['letter']]['said'][] = [$r['reporter'] ?? 'Former member', $r['why'], $r['made']];
        }
        $by = $this->members->byIds(array_column($out, 'member'));
        $clips = $this->clips->of(array_keys($out), 'letter');
        foreach ($out as &$l) $l += ['by' => $by[$l['member']] ?? Topics::nobody($l['name']), 'clips' => $clips[$l['letter']] ?? []];
        return array_values($out);
    }

    public function openReports(?array $me): int { return $this->rights->can($me, 'member.tools') ? (int) $this->db->val('SELECT COUNT(DISTINCT letter) FROM {reports} WHERE closed_at = 0 AND letter > 0') : 0; }

    public function close(array $me, int $letter): void
    {
        $this->care($me);
        $n = $this->db->run('UPDATE {reports} SET closed_at = ?, closed_by = ? WHERE closed_at = 0 AND letter = ? AND letter > 0', [now(), $me['id'], $letter])->rowCount();
        if (!$n) throw new HttpError(404, 'There is no open report.');
        $this->log->add($me['id'], 'report.close', "letter $letter");
        $this->clear([$letter]);
    }
}
