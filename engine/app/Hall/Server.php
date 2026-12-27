<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\{App, Kernel, Parcel, Request};
use Town\Town\{Photos, Recount};

/** How the server is doing, and what went wrong on it. */
final class Server extends Room
{
    private const READ = 400000;

    public function all(int $id, array $in): array
    {
        $db = $this->db;
        $size = (int) ($db->lite ? $db->val('SELECT page_count * page_size FROM pragma_page_count(), pragma_page_size()')
            : $db->val('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?', [addcslashes($db->prefix, '_%') . '%']));
        $data = $this->app->config['data'];
        $need = ['gd' => 'Pictures', 'fileinfo' => 'File checks', 'openssl' => 'Encrypted email', 'intl' => 'Non-Latin names', 'mbstring' => 'Unicode text'];
        $free = function_exists('disk_free_space') ? @disk_free_space($data) : false;
        return [
            'version' => TOWN, 'php' => PHP_VERSION, 'database' => ($db->lite ? 'SQLite ' : (stripos((string) $db->val('SELECT VERSION()'), 'maria') !== false ? 'MariaDB ' : 'MySQL ')) . preg_replace('/^([\d.]+).*$/', '$1', (string) $db->val($db->lite ? 'SELECT sqlite_version()' : 'SELECT VERSION()')),
            'size' => $size, 'free' => $free === false ? null : (int) $free, 'upload' => Photos::limit(), 'memory' => Request::bytes('memory_limit'), 'address' => $this->app->config['address'], 'https' => $this->app->req->https(), 'time' => now(),
            'parts' => array_map(fn ($k, $v) => ['name' => $k, 'for' => $v, 'on' => extension_loaded($k)], array_keys($need), $need),
            'files' => $this->files(), 'updated' => (int) $this->app->settings->get('updated'),
            'inside' => str_starts_with(strtolower(strtr($data, '\\', '/') . '/'), strtolower(strtr((string) realpath($this->app->root), '\\', '/') . '/')),
            'errors' => array_slice(self::errors($this->app), 0, 50),
        ];
    }

    /** Are the files still what came in the package? null: this town runs from the source. */
    private function files(): ?array
    {
        $p = new Parcel($this->app->root);
        if (!$p->known()) return null;
        $x = $p->look();
        return ['all' => $p->count(), 'list' => array_slice([...array_map(fn ($n) => ['missing', $n], $x['missing']), ...array_map(fn ($n) => ['changed', $n], array_keys($x['changed'])), ...array_map(fn ($n) => ['strange', $n], $p->strangers())], 0, 200)];
    }

    public static function fresh(App $app): int { return count(array_filter(self::errors($app), fn ($e) => $e['at'] > now() - 604800)); }

    /** @return list<array> the newest first, from the end of the file */
    private static function errors(App $app): array
    {
        $f = Kernel::logFile($app);
        if (!is_file($f)) return [];
        $h = fopen($f, 'r');
        $n = filesize($f);
        if ($n > self::READ) fseek($h, $n - self::READ);
        $text = (string) stream_get_contents($h);
        fclose($h);
        $out = [];
        foreach (preg_split('/^(?=\[\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\] [0-9A-F]{6} )/m', $text) as $e) {
            if (!preg_match('/^\[([^\]]+)\] ([0-9A-F]{6}) (\S*) (\S*): (.*?)(?:\n(.*))?$/s', trim($e), $m)) continue;
            $out[] = ['id' => $m[2], 'at' => strtotime("$m[1] UTC"), 'where' => trim("$m[3] $m[4]"), 'what' => mb_substr($m[5], 0, 600), 'trace' => mb_substr($m[6] ?? '', 0, 4000)];
        }
        return array_reverse($out);
    }

    /** One step of counting everything anew. The panel comes back with where it was until there is nothing left. */
    public function count(int $id, array $in): array
    {
        $part = self::text($in, 'part', 20);
        if ($part !== '' && !isset(Recount::PARTS[$part])) $this->gone('This step');
        patient(60);
        if ($part === '') $this->log('town.count');
        return $this->app->recount->run($part, max(0, self::num($in, 'after')), 1.0) + ($part === '' ? ['all' => $this->app->recount->all()] : []);
    }

    public function clear(int $id, array $in): array
    {
        $f = Kernel::logFile($this->app);
        if (is_file($f)) @unlink($f);
        $this->log('errors.clear');
        return ['said' => 'Error log cleared.'];
    }
}
