<?php
namespace Town\Pages;

use Town\Core\{App, Db, HttpError, Kernel, Migrator, Request, Response, Schema, Settings};
use Town\Town\Members;

/** Builds a town once. After that this page only says so. */
final class Install
{
    private Request $r;

    public function __construct(private App $app) { $this->r = $app->req; }

    public function start(): Response { return Response::go('/install'); }

    public function done(): Response { throw new HttpError(404, 'PegCity is already installed.'); }

    public function form(array $bad = [], int $status = 200): Response
    {
        $root = $this->app->root;
        $typed = [];
        foreach ($this->defaults() as $k => $v) $typed[$k] = $this->r->isPost() && $k !== 'db_password' && $k !== 'password' ? $this->r->text($k, 300) : $v;
        // a small file the browser tries to open: if it can, everybody could read this folder
        $probe = 'probe-' . bin2hex(random_bytes(6)) . '.txt';
        foreach (glob("$root/data/probe-*.txt") ?: [] as $old) if (@filemtime($old) < time() - 3600) @unlink($old);
        $wrote = @file_put_contents("$root/data/$probe", 'open') !== false;
        return page('install', ['title' => 'Install', 'plain' => true, 'bad' => $bad, 'typed' => $typed, 'checks' => $this->checks(), 'probe' => $wrote ? $this->r->base . "/data/$probe" : '', 'inside' => "$root/data"], $status);
    }

    /** @return list<array{bool,string,string,bool}> fine, what, what to do about it, needed */
    private function checks(): array
    {
        $dir = dirname(Kernel::configFile($this->app->root));
        return [
            [true, 'PHP ' . PHP_VERSION, '', true],
            [extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'), 'Database driver', 'Enable pdo_mysql.', true],
            [extension_loaded('mbstring'), 'Unicode text', 'Enable mbstring.', true],
            [is_writable($dir), 'Folder is writable', "Make $dir writable during the install.", true],
            [extension_loaded('gd') && extension_loaded('fileinfo'), 'Pictures and uploads', 'Enable gd and fileinfo.', false],
            [class_exists(\Normalizer::class), 'Non-Latin names and search', 'Enable intl.', false],
        ];
    }

    private function defaults(): array
    {
        $doc = realpath($this->r->server['DOCUMENT_ROOT'] ?? '') ?: $this->app->root;
        $above = dirname($doc);
        for ($n = 1, $home = "$above/pegcity-data"; $n < 20 && @is_dir($home) && self::used($home); ) $home = "$above/pegcity-data-" . ++$n;
        $host = preg_replace('/:\d+$|^www\./', '', $this->r->host());
        return [
            'type' => extension_loaded('pdo_mysql') ? 'mysql' : 'sqlite', 'db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'db_password' => '', 'prefix' => 'town_',
            'data' => strtr($above !== $doc && @is_writable($above) ? $home : $this->app->root . '/data', '\\', '/'),
            'town' => 'Beyondchat', 'headline' => 'A forum for people who make games',
            'address' => ($this->r->https() ? 'https' : 'http') . '://' . $this->r->host() . $this->r->base,
            'mail_from' => filter_var("noreply@$host", FILTER_VALIDATE_EMAIL) ? "noreply@$host" : 'noreply@example.com',
            'name' => '', 'mail' => '', 'password' => '', 'house' => '3', 'floors' => '3', 'figure' => 'juniper', 'pretty' => '', 'exposed' => '',
        ];
    }

    public function build(): Response
    {
        $r = $this->r;
        $config = Kernel::configFile($this->app->root);
        $lock = @fopen(dirname($config) . '/install.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new HttpError(500, dirname($config) . ' is not writable.');
        clearstatcache();
        if (is_file($config)) return Response::go('/');                       // the second half of a double click
        try {
            return $this->reallyBuild($r, $config);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            if (is_file($config)) @unlink(dirname($config) . '/install.lock');
        }
    }

    private function reallyBuild(Request $r, string $config): Response
    {
        $bad = [];
        foreach ($this->checks() as [$fine, , $do, $needed]) if ($needed && !$fine) $bad['form'] = $do;
        $data = rtrim(strtr($r->text('data', 300), '\\', '/'), '/');
        $address = rtrim($r->text('address', 200), '/');
        $founder = ['name' => $r->text('name', 60), 'mail' => $r->text('mail', 200), 'password' => $r->raw('password'), 'founder' => true] + Members::look($r->post);
        $bad += array_filter([
            'town' => $r->text('town') === '' || mb_strlen($r->text('town')) > 40 ? 'Enter a name, 40 characters at most.' : '',
            'headline' => mb_strlen($r->text('headline')) > 90 ? '90 characters at most.' : '',
            'address' => preg_match('#^https?://[^\s/?\#]+(/[^\s?\#]*)?$#i', $address) && filter_var($address, FILTER_VALIDATE_URL) ? '' : 'Enter the full address, such as https://example.com/forum',
            'mail_from' => Members::mailProblem($r->text('mail_from')),
            'name' => Members::nameShape($founder['name']),
            'mail' => Members::mailProblem($founder['mail']),
            'password' => Members::passwordProblem($founder['password'], $founder['name'], $founder['mail']),
            'prefix' => preg_match('/^[a-z][a-z0-9_]{0,15}$/', $r->text('prefix')) ? '' : 'Lowercase letters, numbers and _, starting with a letter.',
            'data' => $this->dataProblem($data),
        ]);
        if ($bad) return $this->form($bad, 422);

        $c = ['type' => $r->text('type') === 'sqlite' ? 'sqlite' : 'mysql', 'prefix' => $r->text('prefix')];
        if ($c['type'] === 'sqlite') $c['file'] = "$data/town-" . bin2hex(random_bytes(6)) . '.sqlite';
        else {
            [$host, $port] = array_pad(str_starts_with($r->text('db_host'), '/') ? [$r->text('db_host')] : explode(':', $r->text('db_host'), 2), 2, '');
            $c += ['host' => $host, 'port' => (int) $port, 'name' => $r->text('db_name'), 'user' => $r->text('db_user'), 'password' => $r->raw('db_password')];
        }
        try {
            $db = Db::open($c);
        } catch (\PDOException $e) {
            $why = match ((int) ($e->errorInfo[1] ?? $e->getCode())) { 1045, 1698 => 'Wrong database username or password.', 1049 => 'This database does not exist.', 1044 => 'This user has no access to that database.', 2002, 2005, 2006 => 'No database server found at this host.', default => 'Could not connect to the database.' };
            return $this->form(['db' => $why], 422);
        }

        $ground = self::ground($db);
        if ($ground === 'used') return $this->form(['prefix' => 'This prefix is already used. Choose another one.'], 422);
        if ($ground === 'half') self::clear($db);
        try {
            (new Migrator($db, $this->app->root . '/app/migrations'))->run();
            $secret = bin2hex(random_bytes(32));
            $db->tx(function ($db) use ($r, $founder) {
                $m = (new Members($db))->create($founder, 'admins');
                $s = new Settings($db);
                foreach (['name' => $r->text('town'), 'headline' => $r->text('headline'), 'mail_from' => $r->text('mail_from'), 'join' => 'open', 'rules' => self::RULES, 'privacy' => self::PRIVACY, 'version' => TOWN, 'built' => (string) now()] as $k => $v) $s->set($k, $v);
                $db->insert('staff_log', ['member' => $m['id'], 'action' => 'town.built', 'target' => TOWN, 'details' => '{}', 'at' => now()]);
            });
            $all = ['db' => $c, 'data' => $data, 'secret' => $secret, 'address' => $address, 'pretty' => $r->text('pretty') === '1', 'mail' => 'mail'];
            // a name that ends in .php, so nobody could read it even if it stayed there
            $tmp = dirname($config) . '/config-' . bin2hex(random_bytes(6)) . '.php';
            if (@file_put_contents($tmp, "<?php\n// Made by the installer. Keep this file private.\nreturn " . var_export($all, true) . ";\n") === false || !@rename($tmp, $config)) throw new \RuntimeException('config.php could not be written');
            @chmod($config, 0640);
            if (!is_dir("$data/logs")) @mkdir("$data/logs", 0770, true);          // so the next town sees that this folder is taken
        } catch (\Throwable $e) {
            if (isset($tmp) && is_file($tmp)) @unlink($tmp);
            self::clear($db);
            if (isset($c['file'])) { unset($db); gc_collect_cycles(); foreach (['', '-wal', '-shm'] as $x) @unlink($c['file'] . $x); }
            Kernel::note($this->app, $e);
            return $this->form(['db' => 'Installation failed: ' . mb_substr($e->getMessage(), 0, 200)], 500);
        }
        foreach (glob($this->app->root . '/data/probe-*.txt') ?: [] as $old) @unlink($old);

        $app = new App($this->app->root, $all, $this->app->req);              // the same page view, now with a town
        $app->session->start($app->members->byNameOrMail($founder['mail']), true);
        say('Forum installed. Welcome, ' . $founder['name'] . '.');
        return Response::go('/');
    }

    /** free: nothing here with our prefix. half: an attempt of ours that did not finish. used: somebody needs this. */
    public static function ground(Db $db): string
    {
        $schema = new Schema($db);
        $have = $schema->tables();
        if (!$have) return 'free';
        $ours = in_array('settings', $have, true) && $schema->columns('settings') === ['name', 'value'];
        return $ours && !$db->val("SELECT value FROM {settings} WHERE name = 'built'") ? 'half' : 'used';
    }

    /** Takes away only tables we make ourselves. */
    public static function clear(Db $db): void
    {
        $schema = new Schema($db);
        foreach (array_intersect($schema->tables(), self::OURS) as $t) $schema->drop($t);
    }

    private function dataProblem(string $data): string
    {
        if ($data === '' || !preg_match('#^(/|[A-Za-z]:/)#', $data) || str_contains($data, '..')) return 'Enter the full path.';
        $root = strtr(realpath($this->app->root), '\\', '/');
        $inside = str_starts_with(strtolower("$data/"), strtolower("$root/"));
        if ($inside && $data !== "$root/data") return "Use $root/data, or a folder outside $root.";
        if ($inside && $this->r->text('exposed') === '1') return 'This folder is public. Choose one outside the web root, or block /data on your server.';
        if (is_dir($data) && self::used($data)) return 'This folder is not empty. Choose another one.';
        if (!is_dir($data) && !@mkdir($data, 0770, true)) return 'This folder could not be created.';
        if (!is_writable($data)) return 'This folder is not writable.';
        if (!is_file("$data/.htaccess")) @file_put_contents("$data/.htaccess", "Require all denied\n");
        return '';
    }

    /** Is there anything in this folder that we or the host did not just put there? */
    private static function used(string $dir): bool
    {
        foreach (@scandir($dir) ?: [] as $f) if ($f[0] !== '.' && !preg_match('/^probe-\w+\.txt$|^(error_log|index\.html?|cgi-bin)$/', $f)) return true;
        return false;
    }

    private const OURS = ['settings', 'members', 'groups', 'member_groups', 'group_rights', 'sections', 'boards', 'sessions', 'tickets', 'limits', 'presence', 'staff_log', 'topics', 'posts', 'likes', 'topic_reads', 'board_reads', 'reports', 'follows', 'blocks', 'alerts', 'talks', 'talk_people', 'letters', 'finds', 'shelves', 'things', 'issues', 'shots', 'ratings', 'gets', 'uploads', 'thing_finds', 'albums', 'pictures', 'picture_likes', 'remarks', 'album_finds', 'clips', 'stories', 'homes', 'detours', 'waits', 'album_people'];

    private const RULES = "Be kind and respectful.\n\nOnly share what you have the right to share, and give credit.\n\nNo spam, no ads, nothing illegal.\n\nReport problems instead of arguing.";

    private const PRIVACY = "We store your username, email and password. Passwords are hashed. Only admins can see your email. We use it for your account, and for alerts if you turn them on.\n\nWhile you are signed in we store your IP address and browser, so you can see and sign out your devices. Admins can see this too.\n\nYour profile, avatar and posts are visible to everyone who can view the forum. Messages are only visible to the people in the conversation. If someone reports a message, staff get a copy of it with its files.\n\nWe remember what you download while signed in, so you can review it and see new versions. Others only see the number of downloads.\n\nWe use cookies to keep you signed in, protect forms and remember light or dark mode. No ads, no tracking.";
}
