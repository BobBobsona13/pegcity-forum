<?php
namespace Town\Pages;
defined('TOWN') || exit;

use Town\Core\{App, HttpError};
use Town\Town\{Clips, Files, Photos};

/** A Writer whose texts can have pictures and files on them: posts, news and letters. */
abstract class Poster extends Writer
{
    /** The pictures and files in the form, in their order. @var list<int> */
    protected array $ids;
    /** The board this is for, and the post that is being changed. */
    protected int $board = 0;
    protected int $post = 0;

    public function __construct(App $app)
    {
        parent::__construct($app);
        preg_match_all('/\d{1,10}/', mb_substr($this->r->raw('clips'), 0, 1000), $m);
        $this->ids = array_values(array_filter(array_unique(array_map('intval', $m[0])), fn ($id) => !$this->r->on("x$id")));
    }

    /** May they add something here? */
    protected function adds(): bool { return $this->board && $this->app->can('post.files', $this->board); }

    protected function clips(): ?array
    {
        $may = $this->adds();
        $list = $this->app->clips->held($this->app->me(), $this->ids, $this->post);
        return $may || $list ? ['list' => $list, 'add' => $may] : null;
    }

    protected function extra(): array { return [[], isset($this->r->post['clips']) ? ['clips' => implode(',', $this->ids)] : []]; }

    /** The same form sent twice has the same key, also when files came with it. */
    protected function key(): string
    {
        $n = $this->nonce();
        $f = $this->r->files['files'] ?? [];
        return $n === '' ? '' : $n . '|' . implode(',', $this->ids) . '|' . json_encode([$f['name'] ?? [], $f['size'] ?? []], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Files that come with the form, because there are no scripts. @return string what is wrong with them */
    protected function arrived(array $me): string
    {
        $f = $this->r->files['files'] ?? null;
        $wrong = [];
        if (!is_array($f) || !is_array($f['error'] ?? null)) return '';
        foreach ($f['error'] as $i => $error) {
            if ($error === UPLOAD_ERR_NO_FILE || !is_string($name = $f['name'][$i] ?? null)) continue;
            patient(60);
            $one = ['error' => $error, 'name' => $name, 'tmp_name' => $f['tmp_name'][$i], 'size' => $f['size'][$i]];
            try {
                if (count($this->ids) >= Clips::EACH) throw new HttpError(422, Clips::EACH . ' pictures and files at most.');
                if (!$this->adds()) throw new HttpError(403, 'You cannot add pictures and files here.');
                Upload::clipPace($this->app, $me);
                $this->ids[] = (in_array(Files::ending($name), Clips::PICTURES, true) ? $this->app->clips->picture($me, Photos::sent($one, Clips::MOST), $name) : $this->app->clips->file($me, $this->app->uploads->whole($me, $one)['token']))['id'];
            } catch (HttpError $e) {
                $wrong[] = mb_substr($name, 0, 60) . ': ' . $e->getMessage();
            }
        }
        return implode("\n", $wrong);
    }
}
