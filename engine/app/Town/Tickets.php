<?php
namespace Town\Town;

use Town\Core\Db;

/** Links that work once: confirm a mail address, set a new password. Only a fingerprint is kept. */
final class Tickets
{
    public function __construct(private Db $db) {}

    public function make(string $kind, int $member, int $seconds, string $data = ''): string
    {
        $t = bin2hex(random_bytes(24));
        $this->db->delete('tickets', ['kind' => $kind, 'member' => $member]);
        $this->db->run('DELETE FROM {tickets} WHERE until < ?', [now()]);
        $this->db->insert('tickets', ['kind' => $kind, 'token' => hash('sha256', $t), 'member' => $member, 'data' => $data, 'until' => now() + $seconds]);
        return $t;
    }

    /** Ends open links, so an old one cannot undo what the owner of the account just did. */
    public function end(int $member, string ...$kinds): void
    {
        foreach ($kinds as $k) $this->db->delete('tickets', ['kind' => $k, 'member' => $member]);
    }

    public function look(string $kind, string $token): ?array
    {
        return $this->db->one('SELECT * FROM {tickets} WHERE token = ? AND kind = ? AND until > ?', [hash('sha256', $token), $kind, now()]);
    }

    /** Takes the ticket. Of two clicks at the same moment only one gets it. */
    public function take(string $kind, string $token): ?array
    {
        $t = $this->look($kind, $token);
        return $t && $this->db->delete('tickets', ['id' => $t['id']]) === 1 ? $t : null;
    }
}
