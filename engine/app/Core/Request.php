<?php
namespace Town\Core;

final class Request
{
    /** @var list<string> addresses, or ranges such as 10.0.0.0/8, that may say who they speak for */
    public array $proxies = [];

    public function __construct(
        public readonly string $method, public readonly string $path, public readonly string $base,
        public readonly array $get = [], public readonly array $post = [], public readonly array $cookies = [], public readonly array $server = [],
        public readonly array $files = [],
    ) {}

    public static function now(): self
    {
        $s = $_SERVER;
        $script = str_replace('\\', '/', $s['SCRIPT_NAME'] ?? '/index.php');
        $base = rtrim(substr($script, 0, (int) strrpos($script, '/')), '/');
        $q = $s['QUERY_STRING'] ?? '';
        $get = $_GET;
        if (str_starts_with($q, '/')) {                                  // no rewriting: index.php?/join&a=1
            $path = rawurldecode(explode('&', $q, 2)[0]);
            unset($get[array_key_first($get)]);
        } else {
            $path = rawurldecode(explode('?', $s['REQUEST_URI'] ?? '/', 2)[0]);
            if ($base !== '' && str_starts_with($path, $base . '/')) $path = substr($path, strlen($base));
            if (str_starts_with($path, '/index.php')) $path = substr($path, 10);
            if (trim($path, '/') === '' && is_string($get['town_at'] ?? null)) $path = $get['town_at'];      // from a form, see asks()
            unset($get['town_at']);
        }
        $path = '/' . trim($path, '/');
        return new self(strtoupper($s['REQUEST_METHOD'] ?? 'GET'), mb_check_encoding($path, 'UTF-8') ? $path : '/?', $base, self::clean($get), self::clean($_POST), self::clean($_COOKIE), $s, $_FILES);
    }

    /** A typed value as text. Arrays, broken text and invisible control characters never get through. */
    public function text(string $name, int $max = 500): string { return trim(mb_substr($this->raw($name), 0, $max)); }

    public function raw(string $name): string { $v = $this->post[$name] ?? $this->get[$name] ?? ''; return is_string($v) ? $v : ''; }

    public function int(string $name, int $default = 0): int { $v = $this->raw($name); return preg_match('/^-?\d{1,15}$/', $v) ? (int) $v : $default; }

    public function on(string $name): bool { return $this->raw($name) !== ''; }

    public function cookie(string $name): string { $v = $this->cookies[$name] ?? ''; return is_string($v) ? $v : ''; }

    public function isPost(): bool { return $this->method === 'POST'; }

    /** Who is at the other end. A forwarded address only counts when a proxy we know says so, and then the last one that is not a proxy itself. */
    public function ip(): string
    {
        $ip = $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
        if (!$this->proxies || !self::within($ip, $this->proxies)) return $ip;
        foreach (array_reverse(explode(',', $this->server['HTTP_X_FORWARDED_FOR'] ?? '')) as $f) {
            $f = trim($f, " \t[]");
            if (!filter_var($f, FILTER_VALIDATE_IP)) break;
            $ip = $f;
            if (!self::within($f, $this->proxies)) break;
        }
        return $ip;
    }

    /** @param list<string> $ranges */
    public static function within(string $ip, array $ranges): bool
    {
        $a = @inet_pton($ip);
        foreach ($a === false ? [] : $ranges as $r) {
            [$net, $bits] = array_pad(explode('/', $r, 2), 2, null);
            $b = @inet_pton($net);
            if ($b === false || strlen($a) !== strlen($b)) continue;
            $bits = $bits === null ? strlen($a) * 8 : max(0, min(strlen($a) * 8, (int) $bits));
            $whole = intdiv($bits, 8);
            if (substr($a, 0, $whole) !== substr($b, 0, $whole)) continue;
            if ($bits % 8 === 0 || (ord($a[$whole]) ^ ord($b[$whole])) >> 8 - $bits % 8 === 0) return true;
        }
        return false;
    }

    /** What a script sent as JSON in one field, cleaned like everything else. */
    public function data(string $name = 'data'): array
    {
        $d = json_decode($this->raw($name), true, 12);
        return is_array($d) ? self::tidy($d) : [];
    }

    private static function tidy(array $a): array
    {
        foreach ($a as $k => $v) $a[$k] = match (true) { is_array($v) => self::tidy($v), is_string($v) => self::clean([$v])[0], default => $v };
        return $a;
    }

    /** An IPv6 home owns a whole /64, so limits count that and not one address. */
    public function net(): string
    {
        $p = @inet_pton($this->ip());
        return $p !== false && strlen($p) === 16 ? bin2hex(substr($p, 0, 8)) : $this->ip();
    }

    public function agent(): string { return mb_substr(preg_replace('/[^\x20-\x7e]/', '', $this->server['HTTP_USER_AGENT'] ?? ''), 0, 190); }

    public function host(): string { $h = strtolower($this->server['HTTP_HOST'] ?? 'localhost'); return preg_match('/^[a-z0-9.\-\[\]:]+$/', $h) ? $h : 'localhost'; }

    public function https(): bool { return !in_array(strtolower($this->server['HTTPS'] ?? ''), ['', 'off'], true) || ($this->server['SERVER_PORT'] ?? '') === '443' || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }

    /** Something was sent, but it was more than the server takes, so PHP threw all of it away. */
    public function tooBig(): bool { return $this->isPost() && !$this->post && !$this->files && (int) ($this->server['CONTENT_LENGTH'] ?? 0) > 0 && self::bytes('post_max_size') > 0 && (int) $this->server['CONTENT_LENGTH'] > self::bytes('post_max_size'); }

    /** A size from the server settings, such as 8M. */
    public static function bytes(string $setting): int
    {
        $v = trim((string) ini_get($setting));
        return (int) $v * match (strtolower(substr($v, -1))) { 'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1 };
    }

    public function wantsJson(): bool { return str_contains($this->server['HTTP_ACCEPT'] ?? '', 'application/json'); }

    private static function clean(array $a): array
    {
        foreach ($a as $k => $v) {
            $a[$k] = is_array($v) ? self::clean($v) : (mb_check_encoding((string) $v, 'UTF-8') ? preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', str_replace("\r\n", "\n", (string) $v)) : '');
        }
        return $a;
    }
}
