<?php
namespace Town\Core;

use Town\Pages\{Account, Alerts, Care, Depot, Forum, Hall, Hang, Home, Install, Letter, Letters, Mails, Sort, People, Press, Search, Share, Texts, Upload, Waiting, Walls, Write};

final class Kernel
{
    /** @var list<\Closure> small jobs, such as sending a mail, done after the page is out */
    private static array $later = [];

    public static function later(\Closure $job): void { self::$later[] = $job; }

    /** Does the small jobs. Also what tests call, where no page is sent. */
    public static function work(?App $app): void
    {
        while ($job = array_shift(self::$later)) { try { $job(); } catch (\Throwable $e) { self::note($app, $e); } }
    }

    public static function configFile(string $root): string { return getenv('TOWN_CONFIG') ?: "$root/config.php"; }

    public static function serve(string $root): void
    {
        $app = null;
        try {
            $file = self::configFile($root);
            $app = new App($root, is_file($file) ? require $file : null, Request::now());
            $res = self::answer($app);
            $calm = $app->config && !$res->isFile() && $res->status !== 503;      // 503: the tables may not be ready
            if ($calm && $app->finds->behind()) self::later($app->finds->fill(...));
            if ($calm && \Town\Town\News::due($app->db)) self::later($app->news->rise(...));
            if ($calm && $app->mails->due()) self::later($app->mails->run(...));
        } catch (\Throwable $e) {
            $res = self::broken($app, $e);
        }
        if ($res->isFile()) { self::work($app); $app->leave(); }
        if (self::$later && $res->body !== '') $res->with('Content-Length', (string) strlen($res->body));
        $res->send($app?->req->method === 'HEAD');
        if (self::$later) {
            // let go of the visitor first, so the time a mail takes tells nobody anything
            if (function_exists('ignore_user_abort')) ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
            else { while (ob_get_level()) ob_end_flush(); flush(); }
            self::work($app);
        }
    }

    public static function answer(App $app): Response
    {
        try {
            if ($app->config && Update::due($app)) (new Update($app))->run();
            if ($app->config && $p = $app->settings->get('proxies')) $app->req->proxies = explode(' ', $p);
            if ($app->config && $app->req->isPost() && $app->req->path === '/install') return Response::go('/');   // the second half of a double click
            if ($app->req->tooBig()) throw new HttpError(413, 'Too large. The server limit is ' . \Town\Town\Photos::size(Request::bytes('post_max_size')) . '.');
            [$to, $args] = self::routes($app)->find($app->req->method, $app->req->path);
            // these give the text back when something is wrong, so they look at the rest themselves
            $keeps = $app->req->isPost() && in_array($to[0], [Write::class, Letter::class, Texts::class, Share::class, Hang::class, Press::class], true);
            // opened from a mail, without cookies. The key in the address is checked there
            if ($to[0] === Mails::class) return (new Mails($app))->{$to[1]}(...$args);
            $app->stale = $app->req->isPost() && !$app->csrf->good();
            if ($app->stale && (!$keeps || $app->csrf->foreign())) throw new HttpError(403, 'This form has expired. Go back, reload the page and try again.', 'stale');
            if (!$keeps && $app->shut() && !in_array($app->req->path, ['/signin', '/signout', '/forgot', '/reset', '/confirm', '/light', '/ping'], true)) return self::shut($app);
            if ($app->config && !$keeps && !$app->can('town.enter') && !in_array($app->req->path, ['/signin', '/signout', '/join', '/forgot', '/reset', '/confirm', '/confirm/again', '/light', '/rules', '/privacy'], true)) {
                if ($app->me()) throw new HttpError(403, 'You do not have access to this forum.');
                if ($app->req->wantsJson()) throw new HttpError(401, 'You are signed out.', 'signedout');
                return Response::go('/signin', ['to' => $app->req->path]);
            }
            return (new $to[0]($app))->{$to[1]}(...$args);
        } catch (HttpError $e) {
            return self::sorry($app, $e);
        } catch (Pause $e) {
            return self::pause($app->req, $e);
        }
    }

    private static function routes(App $app): Router
    {
        $r = new Router;
        $r->add('GET', '/ping', [Home::class, 'ping']);
        if (!$app->config) {
            if ($app->req->path !== '/ping' && $app->req->path !== '/install') return $r->add('GET', preg_quote($app->req->path, '#'), [Install::class, 'start']);
            return $r->add('GET', '/install', [Install::class, 'form'])->add('POST', '/install', [Install::class, 'build']);
        }
        return $r
            ->add('GET', '/', [Home::class, 'front'])->add('GET', '/trial', [Home::class, 'trial'])
            ->add('GET', '/boards', [Home::class, 'boards'])
            ->add('GET', '/news(?:/(?<page>\d{1,6}))?', [Home::class, 'news'])->add('GET', '/news/waiting', [Home::class, 'waiting'])->add('GET', '/news/feed', [Home::class, 'feed'])
            ->add('GET', '/news/new', [Press::class, 'newForm'])->add('POST', '/news/new', [Press::class, 'make'])
            ->add('GET', '/news/{id}/edit', [Press::class, 'editForm'])->add('POST', '/news/{id}/edit', [Press::class, 'edit'])->add('POST', '/news/{id}/drop', [Home::class, 'dropStory'])
            ->add('GET', '/news/topic/{id}', [Press::class, 'topicForm'])->add('POST', '/news/topic/{id}', [Press::class, 'topic'])->add('POST', '/news/topic/{id}/out', [Home::class, 'outOfNews'])
            ->add('GET', '/install', [Install::class, 'done'])
            ->add('POST', '/light', [Home::class, 'light'])
            ->add('GET', '/rules', [Home::class, 'rules'])
            ->add('GET', '/privacy', [Home::class, 'privacy'])
            ->add('GET', '/join', [Account::class, 'joinForm'])->add('POST', '/join', [Account::class, 'join'])
            ->add('GET', '/signin', [Account::class, 'signInForm'])->add('POST', '/signin', [Account::class, 'signIn'])
            ->add('POST', '/signout', [Account::class, 'signOut'])
            ->add('GET', '/forgot', [Account::class, 'forgotForm'])->add('POST', '/forgot', [Account::class, 'forgot'])
            ->add('GET', '/reset', [Account::class, 'resetForm'])->add('POST', '/reset', [Account::class, 'reset'])
            ->add('GET', '/mails/stop/{id}/{key}', [Mails::class, 'form'])->add('POST', '/mails/stop/{id}/{key}', [Mails::class, 'stop'])
            ->add('GET', '/confirm', [Account::class, 'confirmForm'])->add('POST', '/confirm', [Account::class, 'confirm'])
            ->add('POST', '/confirm/again', [Account::class, 'confirmAgain'])
            ->add('GET', '/board/{id}(?:-[^/]*)?(?:/(?<page>\d{1,6}))?', [Forum::class, 'board'])
            ->add('GET', '/board/{id}/new', [Write::class, 'topicForm'])->add('POST', '/board/{id}/new', [Write::class, 'topic'])
            ->add('GET', '/topic/{id}(?:-[^/]*)?(?:/(?<page>\d{1,6}))?', [Forum::class, 'topic'])
            ->add('GET', '/topic/{id}/unread', [Forum::class, 'unread'])
            ->add('GET', '/topic/{id}/reply', [Write::class, 'replyForm'])->add('POST', '/topic/{id}/reply', [Write::class, 'reply'])
            ->add('POST', '/topic/{id}/tools', [Care::class, 'tools'])
            ->add('GET', '/topic/{id}/split', [Sort::class, 'splitForm'])->add('POST', '/topic/{id}/split', [Sort::class, 'split'])->add('GET', '/topic/{id}/merge', [Sort::class, 'mergeForm'])->add('POST', '/topic/{id}/merge', [Sort::class, 'merge'])
            ->add('GET', '/clip/{id}', [Forum::class, 'file'])->add('GET', '/clip/{name}(?:/(?<size>small|middle|moving))?', [Forum::class, 'clip'])
            ->add('GET', '/post/{id}', [Forum::class, 'post'])
            ->add('GET', '/post/{id}/quote', [Write::class, 'quote'])
            ->add('GET', '/post/{id}/edit', [Write::class, 'editForm'])->add('POST', '/post/{id}/edit', [Write::class, 'edit'])
            ->add('POST', '/post/{id}/like', [Care::class, 'like'])
            ->add('POST', '/post/{id}/remove', [Care::class, 'remove'])->add('POST', '/post/{id}/restore', [Care::class, 'restore'])
            ->add('GET', '/post/{id}/report', [Care::class, 'reportForm'])->add('POST', '/post/{id}/report', [Care::class, 'report'])
            ->add('GET', '/new(?:/(?<page>\d{1,6}))?', [Forum::class, 'fresh'])
            ->add('POST', '/read', [Forum::class, 'read'])
            ->add('GET', '/reports', [Care::class, 'reports'])->add('POST', '/reports/{id}', [Care::class, 'close'])->add('POST', '/reports/letter/{id}', [Letters::class, 'close'])
            ->add('POST', '/reports/wait/{id}/up', [Waiting::class, 'up'])->add('POST', '/reports/wait/{id}/no', [Waiting::class, 'no'])
            ->add('GET', '/waiting', [Waiting::class, 'mine'])->add('POST', '/waiting/{id}/back', [Waiting::class, 'back'])
            ->add('POST', '/topic/{id}/follow', [People::class, 'followTopic'])->add('POST', '/board/{id}/follow', [People::class, 'followBoard'])
            ->add('GET', '/members(?:/(?<page>\d{1,6}))?', [People::class, 'all'])
            ->add('GET', '/member/{id}(?:-[^/]*)?(?:/(?<tab>topics|posts|resources|pictures)(?:/(?<page>\d{1,6}))?)?', [People::class, 'profile'])
            ->add('POST', '/member/{id}/follow', [People::class, 'follow'])->add('POST', '/member/{id}/block', [People::class, 'block'])->add('POST', '/member/{id}/clear', [People::class, 'clear'])
            ->add('GET', '/names', [People::class, 'names'])->add('GET', '/photo/{name}', [People::class, 'photo'])
            ->add('GET', '/search(?:/(?<page>\d{1,4}))?', [Search::class, 'page'])
            ->add('GET', '/resources(?:/(?<page>\d{1,6}))?', [Depot::class, 'all'])
            ->add('GET', '/shelf/{id}(?:-[^/]*)?(?:/(?<page>\d{1,6}))?', [Depot::class, 'shelf'])
            ->add('GET', '/resource/new', [Share::class, 'newForm'])->add('POST', '/resource/new', [Share::class, 'share'])
            ->add('GET', '/resource/{id}(?:-[^/]*)?(?:/reviews/(?<page>\d{1,6}))?', [Depot::class, 'one'])
            ->add('GET', '/resource/{id}/get(?:/(?<issue>\d{1,10}))?', [Depot::class, 'get'])
            ->add('GET', '/resource/{id}/edit', [Share::class, 'editForm'])->add('POST', '/resource/{id}/edit', [Share::class, 'edit'])
            ->add('GET', '/resource/{id}/version', [Share::class, 'issueForm'])->add('POST', '/resource/{id}/version', [Share::class, 'issue'])
            ->add('POST', '/resource/{id}/version/(?<issue>\d{1,10})/remove', [Depot::class, 'dropIssue'])
            ->add('GET', '/resource/{id}/rate', [Share::class, 'rateForm'])->add('POST', '/resource/{id}/rate', [Share::class, 'rate'])->add('POST', '/resource/{id}/unrate', [Depot::class, 'unrate'])
            ->add('POST', '/resource/{id}/shot', [Depot::class, 'addShot'])
            ->add('POST', '/resource/{id}/follow', [Depot::class, 'follow'])->add('POST', '/resource/{id}/tools', [Depot::class, 'tools'])
            ->add('GET', '/resource/{id}/report', [Depot::class, 'reportForm'])->add('POST', '/resource/{id}/report', [Depot::class, 'report'])
            ->add('GET', '/review/{id}', [Depot::class, 'review'])->add('POST', '/review/{id}/answer', [Share::class, 'answer'])
            ->add('POST', '/review/{id}/remove', [Depot::class, 'hideReview'])->add('POST', '/review/{id}/restore', [Depot::class, 'showReview'])
            ->add('GET', '/review/{id}/report', [Depot::class, 'reviewReportForm'])->add('POST', '/review/{id}/report', [Depot::class, 'reviewReport'])
            ->add('GET', '/shot/{name}(?:/(?<size>small))?', [Depot::class, 'shot'])->add('POST', '/shot/{name}/remove', [Depot::class, 'dropShot'])->add('POST', '/shot/{name}/first', [Depot::class, 'firstShot'])
            ->add('GET', '/gallery(?:/(?<page>\d{1,6}))?', [Walls::class, 'all'])->add('GET', '/gallery/pictures(?:/(?<page>\d{1,6}))?', [Walls::class, 'pictures'])
            ->add('GET', '/album/new', [Hang::class, 'newForm'])->add('POST', '/album/new', [Hang::class, 'make'])
            ->add('GET', '/album/{id}(?:-[^/]*)?(?:/(?<page>\d{1,6}))?', [Walls::class, 'album'])
            ->add('GET', '/album/{id}/add', [Hang::class, 'addForm'])->add('POST', '/album/{id}/add', [Hang::class, 'add'])
            ->add('GET', '/album/{id}/move', [Walls::class, 'moveForm'])->add('POST', '/album/{id}/move', [Walls::class, 'move'])
            ->add('GET', '/album/{id}/edit', [Hang::class, 'editForm'])->add('POST', '/album/{id}/edit', [Hang::class, 'edit'])
            ->add('POST', '/album/{id}/follow', [Walls::class, 'followAlbum'])->add('POST', '/album/{id}/tools', [Walls::class, 'albumTools'])
            ->add('GET', '/album/{id}/report', [Walls::class, 'reportAlbum'])->add('POST', '/album/{id}/report', [Walls::class, 'tellAlbum'])
            ->add('GET', '/picture/{id}(?:/(?<page>\d{1,6}))?', [Walls::class, 'picture'])
            ->add('GET', '/picture/{id}/edit', [Hang::class, 'nameForm'])->add('POST', '/picture/{id}/edit', [Hang::class, 'name'])
            ->add('GET', '/picture/{id}/talk', [Hang::class, 'talkForm'])->add('POST', '/picture/{id}/talk', [Hang::class, 'talk'])
            ->add('POST', '/picture/{id}/like', [Walls::class, 'like'])->add('POST', '/picture/{id}/follow', [Walls::class, 'followPicture'])->add('POST', '/picture/{id}/tools', [Walls::class, 'pictureTools'])
            ->add('GET', '/picture/{id}/report', [Walls::class, 'reportPicture'])->add('POST', '/picture/{id}/report', [Walls::class, 'tellPicture'])
            ->add('GET', '/comment/{id}', [Walls::class, 'remark'])->add('GET', '/comment/{id}/edit', [Hang::class, 'remarkForm'])->add('POST', '/comment/{id}/edit', [Hang::class, 'remark'])
            ->add('POST', '/comment/{id}/remove', [Walls::class, 'hideRemark'])->add('POST', '/comment/{id}/restore', [Walls::class, 'showRemark'])
            ->add('GET', '/comment/{id}/report', [Walls::class, 'reportRemark'])->add('POST', '/comment/{id}/report', [Walls::class, 'tellRemark'])
            ->add('GET', '/hung/{name}(?:/(?<size>small|middle|moving))?', [Walls::class, 'print'])
            ->add('POST', '/reports/(?<what>album|picture|comment)/{id}', [Walls::class, 'close'])
            ->add('POST', '/upload', [Upload::class, 'begin'])->add('POST', '/upload/shot', [Upload::class, 'shot'])
            ->add('POST', '/upload/picture', [Upload::class, 'picture'])->add('POST', '/upload/link', [Upload::class, 'link'])->add('POST', '/upload/picture/{id}/drop', [Upload::class, 'dropPicture'])
            ->add('POST', '/upload/clip', [Upload::class, 'clip'])->add('POST', '/upload/file', [Upload::class, 'file'])->add('POST', '/upload/clip/{id}/drop', [Upload::class, 'dropClip'])
            ->add('POST', '/upload/{name}', [Upload::class, 'piece'])->add('POST', '/upload/{name}/drop', [Upload::class, 'drop'])
            ->add('POST', '/reports/resource/{id}(?:/(?<rating>\d{1,10}))?', [Depot::class, 'close'])
            ->add('GET', '/letters(?:/page/(?<page>\d{1,6}))?', [Letters::class, 'all'])->add('GET', '/letters/names', [Letters::class, 'names'])
            ->add('GET', '/letters/new', [Letter::class, 'newForm'])->add('POST', '/letters/new', [Letter::class, 'start'])
            ->add('GET', '/letters/{id}(?:/(?<page>\d{1,6}))?', [Letters::class, 'talk'])->add('POST', '/letters/{id}/leave', [Letters::class, 'leave'])
            ->add('GET', '/letters/{id}/reply', [Letter::class, 'replyForm'])->add('POST', '/letters/{id}/reply', [Letter::class, 'reply'])
            ->add('GET', '/letter/{id}', [Letters::class, 'one'])->add('GET', '/letter/{id}/quote', [Letters::class, 'quote'])
            ->add('GET', '/letter/{id}/report', [Letters::class, 'reportForm'])->add('POST', '/letter/{id}/report', [Letters::class, 'report'])
            ->add('GET', '/alerts(?:/(?<page>\d{1,6}))?', [Alerts::class, 'show'])
            ->add('GET', '/account(?:/(?<tab>choices|safety))?', [Account::class, 'show'])
            ->add('POST', '/account/photo', [Account::class, 'photo'])->add('POST', '/account/choices', [Account::class, 'choices'])
            ->add('POST', '/account/profile', [Texts::class, 'profile'])
            ->add('POST', '/account/look', [Account::class, 'look'])
            ->add('POST', '/account/mail', [Account::class, 'mail'])
            ->add('POST', '/account/password', [Account::class, 'password'])
            ->add('POST', '/account/devices', [Account::class, 'devices'])
            ->add('GET', '/hall', [Hall::class, 'show'])->add('POST', '/hall/open', [Hall::class, 'open'])->add('POST', '/hall/shut', [Hall::class, 'shut'])
            ->add('GET|POST', '/hall/api/{name}(?:/{id})?(?:/(?<do>[a-z]+))?', [Hall::class, 'api']);
    }

    private static function sorry(App $app, HttpError $e): Response
    {
        if ($app->req->wantsJson()) return Response::json(['error' => $e->getMessage()] + ($e->what !== '' ? ['code' => $e->what] : []) + ($e->fields ? ['fields' => $e->fields] : []), $e->status);
        $title = match ($e->status) { 404 => 'Page not found', 403 => 'Access denied', 429 => 'Too many requests', default => 'Something went wrong' };
        return page('error', ['title' => $title, 'text' => $e->getMessage(), 'plain' => !$app->config], $e->status);
    }

    /** The team closed the town for repairs. */
    private static function shut(App $app): Response
    {
        $why = $app->settings->get('closed');
        $res = $app->req->wantsJson() ? Response::json(['error' => "The forum is closed. $why", 'code' => 'shut'], 503) : page('closed', ['title' => 'Forum closed', 'text' => $why, 'plain' => true], 503);
        return $res->with('Retry-After', '600');
    }

    /** An update is on its way. No database and no templates here, because both may be half old and half new. */
    private static function pause(Request $r, Pause $e): Response
    {
        if ($r->wantsJson()) return Response::json(['error' => $e->getMessage(), 'code' => 'pause'], 503)->with('Retry-After', (string) $e->again);
        $typed = $r->isPost() ? $r->raw('body') : '';
        return self::bare($r, 'Back soon', '<p>' . e($e->getMessage()) . '</p>' . ($typed === '' ? '' : '<p>Copy your text to keep it.</p><textarea readonly rows="8">' . e($typed) . '</textarea>'), 503, $r->isPost() ? 0 : $e->again)->with('Retry-After', (string) $e->again);
    }

    private static function bare(?Request $r, string $title, string $html, int $status, int $again = 0): Response
    {
        return new Response('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' . ($again ? "<meta http-equiv=\"refresh\" content=\"$again\">" : '') . "<title>$title</title>"
            . '<style>@font-face{font-family:Gabarito;src:url(' . e($r?->base) . '/assets/fonts/gabarito.woff2) format("woff2");font-weight:400 900}body{margin:0;font:19px/1.5 Gabarito,system-ui,sans-serif;background:#5fbfae;color:#0b3b3c;display:grid;place-content:center;justify-items:center;min-height:100vh;text-align:center;box-sizing:border-box;padding:24px}main{max-width:560px}img{width:220px;height:auto}h1{font-size:44px;line-height:1.05;margin:12px 0 0;font-weight:800}p{margin:14px 0 0;overflow-wrap:anywhere}textarea{box-sizing:border-box;width:100%;margin-top:14px;padding:12px;border:0;border-radius:8px;font:inherit;font-size:17px}</style>'
            . '<main><img src="' . e($r?->base) . '/assets/img/b-lifebuoy.webp" width="640" height="640" alt=""><h1>' . $title . "</h1>$html</main>", $status);
    }

    /** Something is wrong in the code or on the server. The visitor gets a calm page, the details go to the log. */
    private static function broken(?App $app, \Throwable $e): Response
    {
        $id = self::note($app, $e);
        while (ob_get_level()) ob_end_clean();
        if ($app?->req->wantsJson()) return Response::json(['error' => "Server error. See error log, number $id.", 'code' => 'broken'], 500);
        return self::bare($app?->req, 'Server error', '<p>Please try again soon.</p><p>Error log number: ' . $id . '</p>', 500);
    }

    public static function logFile(App $app): string { return $app->config['data'] . '/logs/errors-' . substr(hash('sha256', 'log' . $app->config['secret']), 0, 12) . '.log'; }

    public static function note(?App $app, \Throwable $e): string
    {
        $id = strtoupper(bin2hex(random_bytes(3)));
        $line = sprintf("[%s] %s %s %s: %s in %s:%d\n%s\n\n", gmdate('Y-m-d H:i:s'), $id, $app?->req->method, $app?->req->path, $e::class . ' ' . $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
        $f = $app?->config ? self::logFile($app) : '';
        if ($f === '' || (!is_dir(dirname($f)) && !@mkdir(dirname($f), 0770, true)) || @file_put_contents($f, $line, FILE_APPEND | LOCK_EX) === false) error_log($line);
        return $id;
    }
}
