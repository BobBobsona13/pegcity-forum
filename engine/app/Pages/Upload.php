<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};
use Town\Town\{Clips, Files, Photos, Shots};

/** What the script talks to while a file goes up. It always answers with JSON. */
final class Upload
{
    public function __construct(private App $app) {}

    private function me(string $right = '', string $no = ''): array
    {
        $me = $this->app->me() ?? throw new HttpError(401, 'You are signed out. Sign in in another tab and try again.', 'signedout');
        // big files are for the resources, for posts and for letters
        if (match ($right) { '' => !$this->app->things->targets($me) && !$this->clips($me), 'things.share' => !$this->app->things->targets($me), default => !$this->app->can($right) }) throw new HttpError(403, $no ?: 'You cannot upload files.');
        return $me;
    }

    private static function as(array $u): array { return ['token' => $u['token'], 'name' => $u['name'], 'size' => $u['size'], 'came' => $u['came'], 'done' => (bool) $u['done'], 'piece' => Files::piece()]; }

    public function begin(): Response { return Response::json(self::as($this->app->uploads->begin($this->me(), $this->app->req->text('name', 300), $this->app->req->int('size')))); }

    public function piece(string $name): Response
    {
        $f = $this->app->req->files['piece'] ?? null;
        $me = $this->me();
        // a server in front, or PHP, may take less at once than we thought. The script then tries smaller pieces
        if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new HttpError(413, 'Upload failed.', 'smaller');
        return Response::json(self::as($this->app->uploads->piece($me, $name, $f['tmp_name'], $this->app->req->int('at', -1))));
    }

    public function drop(string $name): Response
    {
        $this->app->uploads->drop($this->me(), $name);
        return Response::json(['ok' => true]);
    }

    /** A picture for a form that is still open. */
    public function shot(): Response
    {
        $a = $this->app;
        $me = $this->me('things.share', 'You cannot add resources.');
        if (!$a->limiter->hit("shot|$me[id]", 80, 3600)) throw new HttpError(429, 'Too many pictures. Try again in an hour.');
        $p = $a->sharing->addShot($me, 0, Photos::sent($a->req->files['shot'] ?? null, Shots::MOST));
        return Response::json(['name' => $p['name'], 'src' => url("/shot/$p[name]/small")]);
    }

    /* ---------- the gallery ---------- */

    /** Whoever sends more than this in one hour has to wait. */
    public static function pace(App $a, array $me): void { if (!$a->can('gallery.tools') && !$a->limiter->hit("hang|$me[id]", 300, 3600)) throw new HttpError(429, 'Too many pictures. Try again in an hour.'); }

    private static function print(array $p): Response { return Response::json(['id' => $p['id'], 'src' => print_src($p, 'small'), 'link' => $p['link'], 'w' => $p['w'], 'h' => $p['h'], 'still' => $p['still'] ?? false]); }

    /** A picture for an album whose form is still open. */
    public function picture(): Response
    {
        $a = $this->app;
        $me = $this->me('gallery.hang', 'You cannot add pictures.');
        self::pace($a, $me);
        return self::print($a->hanging->take($me, Photos::sent($a->req->files['picture'] ?? null, $a->gallery->most())));
    }

    /** The same for an address. The script has looked at the picture, we never do. */
    public function link(): Response
    {
        $a = $this->app;
        $me = $this->me('gallery.hang', 'You cannot add pictures.');
        self::pace($a, $me);
        return self::print($a->hanging->link($me, $a->req->text('link', 600), $a->req->int('w'), $a->req->int('h')));
    }

    public function dropPicture(int $id): Response
    {
        $this->app->hanging->dropLoose($this->me('gallery.hang'), $id);
        return Response::json(['ok' => true]);
    }

    /* ---------- posts and letters ---------- */

    private function clips(array $me): bool { return $this->app->boards->readableBy($me, 'post.files') || $this->app->letters->files($me); }

    private function writes(): array
    {
        $me = $this->app->me() ?? throw new HttpError(401, 'You are signed out. Sign in in another tab and try again.', 'signedout');
        if (!$this->clips($me)) throw new HttpError(403, 'You cannot add pictures and files.');
        return $me;
    }

    public static function clipPace(App $a, array $me): void { if (!$a->limiter->hit("clip|$me[id]", 120, 3600)) throw new HttpError(429, 'Too many files. Try again in an hour.'); }

    public static function clipped(array $c): array { return ['id' => $c['id'], 'pic' => (bool) $c['pic'], 'name' => $c['file_name'], 'weight' => Photos::size($c['size']) . (($c['moves'] ?? 0) ? ', moving' : ''), 'src' => $c['pic'] ? print_src($c, 'small') : '', 'still' => $c['still'] ?? false]; }

    /** A picture for a post that is still being written. */
    public function clip(): Response
    {
        $a = $this->app;
        self::clipPace($a, $me = $this->writes());
        return Response::json(self::clipped($a->clips->picture($me, Photos::sent($a->req->files['picture'] ?? null, Clips::MOST), $a->req->text('name', 300) ?: 'picture.webp')));
    }

    /** A file that came up in pieces is whole. From now on it belongs to the post that is being written. */
    public function file(): Response
    {
        self::clipPace($this->app, $me = $this->writes());
        return Response::json(self::clipped($this->app->clips->file($me, $this->app->req->text('token', 80))));
    }

    public function dropClip(int $id): Response
    {
        $this->app->clips->drop($this->writes(), $id);
        return Response::json(['ok' => true]);
    }
}
