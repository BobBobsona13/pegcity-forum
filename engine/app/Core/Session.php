<?php
namespace Town\Core;

/** Signed-in people only. The cookie holds a random key, the database only its fingerprint. */
final class Session
{
    public const COOKIE = 'town_key';
    public const SHORT = 86400;            // until tomorrow
    public const LONG = 86400 * 60;        // "keep me signed in"

    private ?array $row = null;
    private bool $loaded = false;

    public function __construct(private Db $db, private Request $req) {}

    /** The session row with the member in it, or null. */
    private function row(): ?array
    {
        if ($this->loaded) return $this->row;
        $this->loaded = true;
        $key = $this->req->cookie(self::COOKIE);
        if (!preg_match('/^[a-f0-9]{64}$/', $key)) return null;
        $s = $this->db->one('SELECT * FROM {sessions} WHERE token = ? AND until > ?', [hash('sha256', $key), now()]);
        $m = $s ? $this->db->one('SELECT * FROM {members} WHERE id = ?', [$s['member']]) : null;
        if (!$m || $m['state'] === 'banned') return null;
        if (now() - $s['seen'] > 60) {
            // the time left starts again with every visit
            $until = now() + $s['until'] - $s['seen'];
            $this->db->update('sessions', ['seen' => now(), 'until' => $until], ['id' => $s['id']]);
            if ($s['until'] - $s['seen'] > self::SHORT && intdiv(now(), 86400) !== intdiv($s['seen'], 86400)) cookie(self::COOKIE, $key, $until);
            $this->db->update('members', ['seen' => now()], ['id' => $m['id']]);
        }
        return $this->row = $s + ['who' => $m];
    }

    public function member(): ?array { return $this->row()['who'] ?? null; }

    public function id(): int { return $this->row()['id'] ?? 0; }

    /** A new key every time, so a key planted before signing in is worth nothing. */
    public function start(array $member, bool $keep): void
    {
        $this->end();
        $this->db->run('DELETE FROM {sessions} WHERE until < ?', [now()]);
        $key = bin2hex(random_bytes(32));
        $this->db->insert('sessions', ['token' => hash('sha256', $key), 'member' => $member['id'], 'made' => now(), 'seen' => now(), 'until' => now() + ($keep ? self::LONG : self::SHORT), 'ip' => $this->req->ip(), 'agent' => $this->req->agent()]);
        $this->db->update('members', ['seen' => now()], ['id' => $member['id']]);
        cookie(self::COOKIE, $key, $keep ? now() + self::LONG : 0);
        $this->use($key);
    }

    public function end(): void
    {
        if ($id = $this->id()) $this->db->delete('sessions', ['id' => $id]);
        if ($this->req->cookie(self::COOKIE) !== '') cookie(self::COOKIE, '', 1);
        $this->row = null;
    }

    /** Sign out every device, or every other device. */
    public function endAll(int $member, bool $keepThis): void
    {
        $this->db->run('DELETE FROM {sessions} WHERE member = ? AND id <> ?', [$member, $keepThis ? $this->id() : 0]);
    }

    /* ---------- the town hall asks for the password once more ---------- */

    public const HALL = 1800;

    public function hall(): int { return max(0, ($this->row()['hall'] ?? 0) - now()); }

    /** Open for half an hour from now, or shut. */
    public function setHall(bool $open): void
    {
        if (!$id = $this->id()) return;
        $this->row['hall'] = $open ? now() + self::HALL : 0;
        $this->db->update('sessions', ['hall' => $this->row['hall']], ['id' => $id]);
    }

    public function fingerprint(): string { return $this->row()['token'] ?? ''; }

    private function use(string $key): void
    {
        $this->row = $this->db->one('SELECT * FROM {sessions} WHERE token = ?', [hash('sha256', $key)]);
        $this->row['who'] = $this->db->one('SELECT * FROM {members} WHERE id = ?', [$this->row['member']]);
        $this->loaded = true;
    }
}
