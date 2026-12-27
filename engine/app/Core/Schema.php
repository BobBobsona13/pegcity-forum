<?php
namespace Town\Core;

/**
 * Tables, written once for MySQL and SQLite.
 * Types: id, int, bool, str:N, key:N and words (compared byte by byte), text, long. "?" after a type allows nothing, "=x" sets a default.
 */
final class Schema
{
    public function __construct(private Db $db) {}

    /** Safe to run again: a table that exists is left alone. $words: columns MySQL keeps a word index for. */
    public function table(string $name, array $columns, array $unique = [], array $index = [], array $words = []): void
    {
        $lines = [];
        foreach ($columns as $k => $t) $lines[] = "`$k` " . $this->type($t);
        if (!$this->db->lite) {
            foreach ($unique as $u) $lines[] = 'UNIQUE KEY `u_' . strtr($u, [',' => '_', ' ' => '']) . '` (' . $this->cols($u) . ')';
            foreach ($index as $x) $lines[] = 'KEY `i_' . strtr($x, [',' => '_', ' ' => '']) . '` (' . $this->cols($x) . ')';
            foreach ($words as $w) $lines[] = 'FULLTEXT KEY `w_' . strtr($w, [',' => '_', ' ' => '']) . '` (' . $this->cols($w) . ')';
        }
        $this->db->run("CREATE TABLE IF NOT EXISTS {{$name}} (\n" . implode(",\n", $lines) . "\n)" . ($this->db->lite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'));
        if ($this->db->lite) {
            foreach (['UNIQUE ' => $unique, '' => $index] as $kind => $list) {
                foreach ($list as $x) $this->db->run("CREATE {$kind}INDEX IF NOT EXISTS `{$this->db->prefix}{$name}_" . strtr($x, [',' => '_', ' ' => '']) . "` ON {{$name}} (" . $this->cols($x) . ')');
            }
        }
    }

    public function column(string $table, string $name, string $type): void
    {
        if (!in_array($name, $this->columns($table), true)) $this->db->run("ALTER TABLE {{$table}} ADD COLUMN `$name` " . $this->type($type));
    }

    /** For a table that is already there. Safe to run again. */
    public function index(string $table, string $columns): void
    {
        $x = strtr($columns, [',' => '_', ' ' => '']);
        if ($this->db->lite) { $this->db->run("CREATE INDEX IF NOT EXISTS `{$this->db->prefix}{$table}_$x` ON {{$table}} (" . $this->cols($columns) . ')'); return; }
        if (!in_array("i_$x", array_column($this->db->all("SHOW INDEX FROM {{$table}}"), 'Key_name'), true)) $this->db->run("ALTER TABLE {{$table}} ADD KEY `i_$x` (" . $this->cols($columns) . ')');
    }

    /** @return list<string> */
    public function columns(string $table): array
    {
        return array_column($this->db->all($this->db->lite ? "PRAGMA table_info({{$table}})" : "SHOW COLUMNS FROM {{$table}}"), $this->db->lite ? 'name' : 'Field');
    }

    /** @return list<string> the tables here that start with our prefix, without it */
    public function tables(): array
    {
        $all = $this->db->column($this->db->lite ? "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite%'" : 'SHOW TABLES');
        $p = $this->db->prefix;
        return array_values(array_map(fn ($t) => substr($t, strlen($p)), array_filter($all, fn ($t) => str_starts_with($t, $p))));
    }

    public function drop(string $name): void { $this->db->run("DROP TABLE IF EXISTS {{$name}}"); }

    private function cols(string $list): string { return implode(', ', array_map(fn ($c) => '`' . trim($c) . '`', explode(',', $list))); }

    private function type(string $t): string
    {
        $lite = $this->db->lite;
        if ($t === 'id') return $lite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
        [$t, $default] = array_pad(explode('=', $t, 2), 2, null);
        $null = str_ends_with($t, '?');
        [$kind, $n] = array_pad(explode(':', rtrim($t, '?')), 2, null);
        $n = (int) $n;
        $sql = match ($kind) {
            'int' => $lite ? 'INTEGER' : 'BIGINT',
            'bool' => $lite ? 'INTEGER' : 'TINYINT(1)',
            'str' => $lite ? 'TEXT' : "VARCHAR($n)",
            'key' => $lite ? 'TEXT' : "VARCHAR($n) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin",
            'text' => $lite ? 'TEXT' : 'TEXT',
            'long' => $lite ? 'TEXT' : 'MEDIUMTEXT',
            'words' => $lite ? 'TEXT' : 'MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin',
        };
        return $sql . ($null ? ' NULL' : ' NOT NULL') . ($default === null ? '' : ' DEFAULT ' . (in_array($kind, ['int', 'bool'], true) ? (int) $default : $this->db->pdo->quote($default)));
    }
}
