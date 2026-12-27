<?php
namespace Town\Core;

/**
 * What came in the package. app/files.json has a mark for every file, so the town knows when a file is missing or is not
 * what it was. A town that runs from the source has no such list.
 */
final class Parcel
{
    public const LIST = 'app/files.json';
    private const TEXT = ['php', 'css', 'js', 'json', 'txt', 'svg', 'md'];

    /** @var array{version:string,files:array<string,string>}|null */
    private ?array $list = null;

    public function __construct(private string $root)
    {
        if (!is_file($f = "$root/" . self::LIST)) return;
        $l = json_decode((string) @file_get_contents($f), true);
        // only half of it is here: like a list of no version at all
        $this->list = is_array($l) && is_string($l['version'] ?? null) && is_array($l['files'] ?? null) ? $l : ['version' => '', 'files' => []];
    }

    public function known(): bool { return $this->list !== null; }

    public function version(): string { return $this->list['version'] ?? ''; }

    public function count(): int { return count($this->list['files'] ?? []); }

    /** Line ends do not count: some programs change them on the way to the server. */
    public static function mark(string $file): string
    {
        $s = (string) @file_get_contents($file);
        return substr(hash('sha256', in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::TEXT, true) ? str_replace("\r", '', $s) : $s), 0, 20);
    }

    /** @return array{missing:list<string>,changed:array<string,string>} changed: with the mark it has now */
    public function look(): array
    {
        $r = ['missing' => [], 'changed' => []];
        foreach ($this->list['files'] ?? [] as $name => $mark) {
            if (!is_file($f = "$this->root/$name")) $r['missing'][] = $name;
            elseif (($now = self::mark($f)) !== $mark) $r['changed'][$name] = $now;
        }
        return $r;
    }

    /** Files between ours that did not come with the package: left over from an older one, or put there by somebody. @return list<string> */
    public function strangers(): array
    {
        if (!$this->list) return [];
        $r = [];
        foreach (scandir($this->root) ?: [] as $n) if (preg_match('/\.(php\d?|phtml|phar)$/i', $n) && $n !== 'config.php' && !isset($this->list['files'][$n])) $r[] = $n;
        foreach (['app', 'assets'] as $d) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$this->root/$d", \FilesystemIterator::SKIP_DOTS)) as $f) {
                $n = strtr(substr($f->getPathname(), strlen($this->root) + 1), '\\', '/');
                if (!isset($this->list['files'][$n]) && $n !== self::LIST && $n !== 'app/.htaccess') $r[] = $n;
            }
        }
        sort($r);
        return $r;
    }
}
