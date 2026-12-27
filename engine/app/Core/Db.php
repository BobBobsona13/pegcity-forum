<?php
namespace Town\Core;

use PDO;

/** One small door to the database. {name} in a query becomes the prefixed, quoted table. */
final class Db
{
    public readonly bool $lite;
    private bool $open = false;

    public function __construct(public readonly PDO $pdo, public readonly string $prefix = '')
    {
        $this->lite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    /** @param array{type:string,file?:string,host?:string,port?:int|string,name?:string,user?:string,password?:string,prefix?:string} $c */
    public static function open(array $c): self
    {
        $o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STRINGIFY_FETCHES => false];
        if ($c['type'] === 'sqlite') {
            $pdo = new PDO('sqlite:' . $c['file'], null, null, $o);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $host = $c['host'] ?: 'localhost';
            $dsn = str_starts_with($host, '/') ? "mysql:unix_socket=$host" : "mysql:host=$host" . (empty($c['port']) ? '' : ';port=' . (int) $c['port']);
            $o[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
            $o[PDO::ATTR_TIMEOUT] = 8;
            $pdo = new PDO("$dsn;dbname={$c['name']};charset=utf8mb4", $c['user'] ?? '', $c['password'] ?? '', $o);
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return new self($pdo, $c['prefix'] ?? '');
    }

    public function sql(string $sql): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => "`$this->prefix$m[1]`", $sql);
    }

    public function run(string $sql, array $args = []): \PDOStatement
    {
        $s = $this->pdo->prepare($this->sql($sql));
        foreach (array_values($args) as $i => $v) {
            $s->bindValue($i + 1, is_bool($v) ? (int) $v : $v, match (true) { is_int($v), is_bool($v) => PDO::PARAM_INT, $v === null => PDO::PARAM_NULL, default => PDO::PARAM_STR });
        }
        $s->execute();
        return $s;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $args = []): array { return $this->run($sql, $args)->fetchAll(); }

    public function one(string $sql, array $args = []): ?array { return $this->run($sql, $args)->fetch() ?: null; }

    public function val(string $sql, array $args = []): mixed { $v = $this->run($sql, $args)->fetchColumn(); return $v === false ? null : $v; }

    public function column(string $sql, array $args = []): array { return $this->run($sql, $args)->fetchAll(PDO::FETCH_COLUMN); }

    public function insert(string $table, array $row): int
    {
        $this->run("INSERT INTO {{$table}} (" . self::names($row) . ') VALUES (' . self::marks($row) . ')', $row);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return int how many rows matched */
    public function update(string $table, array $row, array $where): int
    {
        $set = implode(', ', array_map(fn ($k) => self::name($k) . ' = ?', array_keys($row)));
        $is = implode(' AND ', array_map(fn ($k) => self::name($k) . ' = ?', array_keys($where)));
        return $this->run("UPDATE {{$table}} SET $set WHERE $is", [...array_values($row), ...array_values($where)])->rowCount();
    }

    public function delete(string $table, array $where): int
    {
        return $this->run("DELETE FROM {{$table}} WHERE " . implode(' AND ', array_map(fn ($k) => self::name($k) . ' = ?', array_keys($where))), array_values($where))->rowCount();
    }

    /** Insert, or change the row that already has this unique key. */
    public function put(string $table, array $key, array $row): void
    {
        $all = $key + $row;
        $sql = "INSERT INTO {{$table}} (" . self::names($all) . ') VALUES (' . self::marks($all) . ')';
        $new = fn ($k) => $this->lite ? "excluded.$k" : "VALUES($k)";
        $set = implode(', ', array_map(fn ($k) => self::name($k) . ' = ' . $new(self::name($k)), array_keys($row ?: $key)));
        $this->run($sql . ($this->lite ? ' ON CONFLICT (' . self::names($key) . ') DO UPDATE SET ' : ' ON DUPLICATE KEY UPDATE ') . $set, array_values($all));
    }

    /** Insert, or raise the numbers in the row that already has this unique key. They never go down. */
    public function raise(string $table, array $key, array $row): void
    {
        $all = $key + $row;
        $set = implode(', ', array_map(fn ($k) => $this->lite ? "$k = MAX($k, excluded.$k)" : "$k = GREATEST($k, VALUES($k))", array_map(self::name(...), array_keys($row))));
        $this->run("INSERT INTO {{$table}} (" . self::names($all) . ') VALUES (' . self::marks($all) . ')' . ($this->lite ? ' ON CONFLICT (' . self::names($key) . ') DO UPDATE SET ' : ' ON DUPLICATE KEY UPDATE ') . $set, array_values($all));
    }

    /** For the start of a transaction: nobody else can change these rows until it is over. SQLite lets only one in anyway. */
    public function lock(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        sort($ids);
        return array_column($this->all("SELECT * FROM {{$table}} WHERE id IN (" . self::marks($ids) . ') ORDER BY id' . ($this->lite ? '' : ' FOR UPDATE'), $ids), null, 'id');
    }

    /** Question marks for "id IN (...)". */
    public static function in(array $list): string { return '(' . (self::marks($list) ?: 'NULL') . ')'; }

    /** All or nothing. Never create tables in here: MySQL would quietly save what came before. */
    public function tx(callable $work, int $go = 1): mixed
    {
        if ($this->open) return $work($this);
        try {
            return $this->once($work);
        } catch (\PDOException $e) {
            // two people did the same thing at once and MySQL sent one of them back: that one goes again
            $code = $e->errorInfo[1] ?? 0;
            if ($go > ($code === 1205 ? 2 : 8) || !($e->getCode() === '40001' || in_array($code, [1020, 1205, 1213], true))) throw $e;
            usleep(random_int(5000, 40000) * $go);
            return $this->tx($work, $go + 1);
        }
    }

    private function once(callable $work): mixed
    {
        $this->lite ? $this->pdo->exec('BEGIN IMMEDIATE') : $this->pdo->beginTransaction();
        $this->open = true;
        try {
            $r = $work($this);
            $this->lite ? $this->pdo->exec('COMMIT') : $this->pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            try { $this->lite ? $this->pdo->exec('ROLLBACK') : $this->pdo->rollBack(); } catch (\Throwable) {}
            throw $e;
        } finally {
            $this->open = false;
        }
    }

    public static function duplicate(\Throwable $e): bool { return $e instanceof \PDOException && in_array((string) $e->getCode(), ['23000', '19'], true); }

    private static function name(string $k): string
    {
        if (!preg_match('/^\w+$/', $k)) throw new \InvalidArgumentException('Bad column name');
        return "`$k`";
    }

    private static function names(array $row): string { return implode(', ', array_map(self::name(...), array_keys($row))); }

    private static function marks(array $row): string { return implode(', ', array_fill(0, count($row), '?')); }
}
