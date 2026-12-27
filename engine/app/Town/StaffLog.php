<?php
namespace Town\Town;

use Town\Core\Db;

final class StaffLog
{
    public function __construct(private Db $db) {}

    /** @return int the number of the entry */
    public function add(int $member, string $action, string $target = '', array $details = []): int
    {
        return $this->db->insert('staff_log', ['member' => $member, 'action' => $action, 'target' => mb_substr($target, 0, 80), 'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'at' => now()]);
    }
}
