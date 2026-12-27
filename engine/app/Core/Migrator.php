<?php
namespace Town\Core;

/** Runs app/migrations/NNN_name.php in order. Each returns [tables => fn(Schema), rows => fn(Db)]. */
final class Migrator
{
    /** The number of the newest file. Checked on every visit, so it is written here instead of looked up. */
    public const LATEST = 10;

    public function __construct(private Db $db, private string $dir) {}

    /** @return array<int,string> */
    public function files(): array
    {
        $r = [];
        foreach (glob($this->dir . '/*.php') as $f) $r[(int) basename($f)] = $f;
        ksort($r);
        return $r;
    }

    public function latest(): int { return array_key_last($this->files()) ?? 0; }

    public function current(): int
    {
        return in_array('settings', (new Schema($this->db))->tables(), true) ? (int) $this->db->val("SELECT value FROM {settings} WHERE name = 'schema'") : 0;
    }

    public function run(): int
    {
        patient(300);                                // a slow host must not stop halfway
        $at = $this->current();
        foreach ($this->files() as $n => $f) {
            if ($n <= $at) continue;
            $m = require $f;
            $m['tables'](new Schema($this->db));     // outside the transaction, and safe to repeat
            $this->db->tx(function ($db) use ($m, $n) {
                if (isset($m['rows'])) $m['rows']($db);
                $db->put('settings', ['name' => 'schema'], ['value' => (string) $n]);
            });
            $at = $n;
        }
        return $at;
    }
}
