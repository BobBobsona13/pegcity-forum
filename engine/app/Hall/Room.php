<?php
namespace Town\Hall;

use Town\Core\{App, Db, HttpError};

/** What every room of the town hall has. Methods get the number from the address and the data that was sent. */
abstract class Room
{
    protected Db $db;

    public function __construct(protected App $app, protected array $me) { $this->db = $app->db; }

    /** Stop when there is a reason to. */
    protected function unless(string $no): void { if ($no !== '') throw new HttpError(403, $no, 'forbidden'); }

    /** @param array<string,string> $bad what is wrong, by field */
    protected function check(array $bad): void
    {
        $bad = array_filter($bad);
        if ($bad) throw new HttpError(422, reset($bad), 'wrong', $bad);
    }

    protected function gone(string $what): never { throw new HttpError(404, "$what no longer exists.", 'gone'); }

    protected function changed(string $why): never { throw new HttpError(409, $why, 'conflict'); }

    protected function log(string $action, string $target = '', array $details = []): int { return $this->app->log->add($this->me['id'], $action, $target, $details); }

    protected static function text(array $in, string $k, int $max = 500): string { return is_string($in[$k] ?? null) ? trim(mb_substr($in[$k], 0, $max)) : ''; }

    /** One line, with single spaces. */
    protected static function line(array $in, string $k, int $max = 500): string { return trim(preg_replace('/\s+/u', ' ', self::text($in, $k, $max))); }

    protected static function num(array $in, string $k, int $else = 0): int { $v = $in[$k] ?? null; return is_int($v) ? $v : (is_string($v) && preg_match('/^-?\d{1,15}$/', $v) ? (int) $v : $else); }

    protected static function on(array $in, string $k): bool { return ($in[$k] ?? false) === true || ($in[$k] ?? '') === '1'; }

    /** @return list<int> */
    protected static function ids(array $in, string $k): array { return array_values(array_unique(array_filter(array_map(fn ($v) => is_int($v) ? $v : (is_string($v) && ctype_digit($v) ? (int) $v : 0), is_array($in[$k] ?? null) ? $in[$k] : []), fn ($n) => $n > 0))); }

    protected static function long(string $s, int $max): string { return mb_strlen($s) > $max ? "$max characters at most. This has " . mb_strlen($s) . '.' : ''; }

    /** The short form of a member, for lists. */
    protected static function brief(array $m): array { return ['id' => $m['id'], 'name' => $m['name'], 'face' => face_src($m), 'state' => $m['state'], 'founder' => (bool) $m['founder']]; }
}
