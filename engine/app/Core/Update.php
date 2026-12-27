<?php
namespace Town\Core;

/**
 * New files were put over the old ones. The first visitor builds what is missing, everybody else waits at the door.
 * Nothing is built while files are still on their way, and a town whose update failed says so and tries again later.
 */
final class Update
{
    /** Files that are not like in the package may still be on their way. After this long they were changed on purpose. */
    private const SETTLED = 600;
    /** A failed update is tried again after this many seconds. */
    private const AGAIN = 60;
    /** How long somebody waits at the door before being sent to the page that says so. */
    private const PATIENCE = 5;
    /** Copies of an SQLite file that stay. */
    private const COPIES = 2;

    public function __construct(private App $app) {}

    public static function due(App $app): bool
    {
        return $app->settings->get('version') !== TOWN || (int) $app->settings->get('schema') !== Migrator::LATEST;
    }

    public function run(): void
    {
        $this->ready();
        $lock = @fopen($this->file('upgrade.lock'), 'c') ?: throw new \RuntimeException('The data folder is not writable.');
        try {
            for ($until = microtime(true) + self::PATIENCE; !flock($lock, LOCK_EX | LOCK_NB); usleep(100000)) if (microtime(true) > $until) throw new Pause('Updating. This takes a moment.', 10);
            $this->app->settings->forget();
            if (self::due($this->app)) $this->build();           // somebody else may have done it while we waited
            flock($lock, LOCK_UN);
        } finally {
            fclose($lock);
        }
    }

    /** Is everything here? Stops when it is not. */
    private function ready(): void
    {
        $app = $this->app;
        // the server may still remember the old files
        if (function_exists('opcache_reset')) @opcache_reset();
        if (!preg_match('/ LATEST = (\d+)/', (string) @file_get_contents(__DIR__ . '/Migrator.php'), $m) || (int) $m[1] !== Migrator::LATEST) throw new Pause('Update in progress. Some files are still missing.', 5);
        if ((int) $app->settings->get('schema') > Migrator::LATEST) throw new Pause('The files on the server are older than the database. Upload the newest version.', 60);
        if ((new Migrator($app->db, $app->root . '/app/migrations'))->latest() < Migrator::LATEST) throw new Pause('Update in progress. Some files are still missing.', 20);
        $note = $this->note();
        $parcel = new Parcel($app->root);
        if ($parcel->known()) {
            if ($parcel->version() !== TOWN) throw new Pause('Update in progress. Some files are still missing.', 20);
            $x = $parcel->look();
            if ($x['missing']) throw new Pause('Update in progress. ' . self::name($x['missing']) . ' missing.', 20);
            if ($x['changed']) {
                $mark = hash('sha256', TOWN . json_encode($x['changed']));
                if (($note['mark'] ?? '') !== $mark) $this->write($note = ['mark' => $mark, 'since' => now()] + $note);
                if (now() - $note['since'] < self::SETTLED) throw new Pause('Update in progress. ' . self::name(array_keys($x['changed'])) . ' different from the package. If you changed that yourself, wait a few minutes.', 30);
            }
        }
        if (now() - ($note['failed'] ?? 0) < self::AGAIN) throw new Pause('The update failed and is retried every minute. Error log number: ' . ($note['id'] ?? '') . '.', self::AGAIN);
    }

    private static function name(array $files): string
    {
        $n = count($files) - 1;
        return reset($files) . ($n ? ' and ' . many($n, 'other file are', 'other files are') : ' is');
    }

    private function build(): void
    {
        $app = $this->app;
        if (function_exists('ignore_user_abort')) ignore_user_abort(true);      // whoever started it may close the page
        patient(300);
        $was = $app->settings->get('version');
        $from = (int) $app->settings->get('schema');
        try {
            if ($from !== Migrator::LATEST) {
                if ($app->db->lite) $this->copy($was);
                (new Migrator($app->db, $app->root . '/app/migrations'))->run();
            }
            $app->db->tx(function () use ($app, $was, $from) {
                $app->settings->set('version', TOWN);
                $app->settings->set('updated', (string) now());
                $app->log->add(0, 'town.updated', '', ['now' => TOWN, 'was' => $was] + ($from !== Migrator::LATEST ? ['tables' => "$from > " . Migrator::LATEST] : []));
            });
            @unlink($this->file('update.json'));
        } catch (\Throwable $e) {
            $this->write(['failed' => now(), 'id' => $id = Kernel::note($app, $e)] + $this->note());
            throw new Pause("The update failed and is retried every minute. Error log number: $id.", self::AGAIN);
        } finally {
            $app->settings->forget();
        }
    }

    /** A town in one file is easy to copy, so it is. */
    private function copy(string $was): void
    {
        $dir = $this->app->config['data'];
        $to = "$dir/before-" . TOWN . '-' . gmdate('Ymd-His', now()) . '.sqlite';
        if (is_file($to)) return;
        $this->app->db->run('VACUUM INTO ?', [$to]);
        $all = glob("$dir/before-*.sqlite") ?: [];
        usort($all, fn ($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
        foreach (array_slice($all, self::COPIES) as $old) @unlink($old);
    }

    private function file(string $name): string { return $this->app->config['data'] . "/$name"; }

    private function note(): array
    {
        $n = json_decode((string) @file_get_contents($this->file('update.json')), true);
        return is_array($n) ? $n : [];
    }

    private function write(array $note): void { @file_put_contents($this->file('update.json'), json_encode($note), LOCK_EX); }
}
