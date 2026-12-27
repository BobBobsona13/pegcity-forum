<?php
namespace Town\Core;

/** Counts tries. hit() says whether this one is still allowed. */
final class Limiter
{
    public function __construct(private Db $db) {}

    public function hit(string $key, int $max, int $seconds): bool
    {
        $key = hash('sha256', $key);
        if (random_int(1, 100) === 1) $this->db->run('DELETE FROM {limits} WHERE until < ?', [now()]);
        return $this->db->tx(function ($db) use ($key, $max, $seconds) {
            // counted by the database in one step, so nobody slips through at the same moment
            $t = now();
            $db->run('INSERT INTO {limits} (name, hits, until) VALUES (?, 1, ?) ' . ($db->lite ? 'ON CONFLICT (name) DO UPDATE SET' : 'ON DUPLICATE KEY UPDATE')
                . ' hits = CASE WHEN {limits}.until <= ? THEN 1 ELSE {limits}.hits + 1 END, until = CASE WHEN {limits}.until <= ? THEN ? ELSE {limits}.until END', [$key, $t + $seconds, $t, $t, $t + $seconds]);
            return $db->val('SELECT hits FROM {limits} WHERE name = ?', [$key]) <= $max;
        });
    }

    public function clear(string $key): void { $this->db->delete('limits', ['name' => hash('sha256', $key)]); }
}
