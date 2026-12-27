<?php
namespace Town\Town;

use Town\Core\{Db, Markup, Rights, Settings};

/**
 * Search. Every post has a row with its words made plain: small letters, no accents, one space between words. The
 * title stands with the first post. A row says nothing about who may read it, so every question goes through the
 * posts, the topics and the boards of the person who asks.
 */
final class Finds
{
    public const PAGE = 20;
    public const LONGEST = 120;          // characters in a question
    public const MOST = 8;               // words in a question
    private const BATCH = 200;
    private const WORD = 60;             // the word index of MySQL leaves out words over 84 characters
    private const SIGNS = '\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}';   // written without spaces
    // MySQL has no index entry for these, so asking the index for "wh..." would miss every "what"
    private const SKIPPED = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    public function __construct(private Db $db, private Settings $settings, private Boards $boards, private Rights $rights, private Members $members, private Follows $follows, private Markup $markup, private string $data) {}

    /* ---------- words ---------- */

    /** "Café, wren's Tür!" becomes " cafe wrens tur ". Signs of languages without spaces each count as a word. */
    public static function fold(string $text): string
    {
        if (preg_match('/[^\x00-\x7f]/', $text)) {
            if (class_exists(\Normalizer::class)) $text = \Normalizer::normalize(preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text), \Normalizer::FORM_C) ?: $text;
            $text = preg_replace(['/[\p{Me}\x{fe00}-\x{fe0f}\x{2019}\x{02bc}]+/u', '/[' . self::SIGNS . ']/u'], ['', ' $0 '], mb_strtolower($text, 'UTF-8'));
        } else $text = strtolower($text);
        $text = trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', str_replace("'", '', $text)));
        return $text === '' ? '' : ' ' . preg_replace('/(\S{' . self::WORD . '})\S+/u', '$1', $text) . ' ';
    }

    /** What to look for. Words in quotes, or tied together like half-done, have to stand next to each other. @return list<string> */
    public static function needles(string $ask): array
    {
        preg_match_all('/["\x{201c}\x{201d}\x{201e}]([^"\x{201c}\x{201d}\x{201e}]+)["\x{201c}\x{201d}\x{201e}]|[^\s"\x{201c}\x{201d}\x{201e}]+/u', $ask, $m, PREG_SET_ORDER);
        $all = array_map(fn ($x) => trim(self::fold($x[1] ?? $x[0])), $m);
        return array_values(array_unique(array_filter($all, fn ($n) => $n !== '')));
    }

    /* ---------- keeping the rows ---------- */

    /** In the same transaction as the change to the post. $title: only for the first post of a topic. */
    public function keep(int $post, string $title, string $body): void
    {
        $this->db->put('finds', ['post' => $post], ['title' => self::fold($title), 'body' => self::fold($this->markup->terms($body))]);
    }

    /** The same for a shared thing: its name, its one line and its text. */
    public function keepThing(int $thing, string $title, string $body): void
    {
        $this->db->put('thing_finds', ['thing' => $thing], ['title' => self::fold($title), 'body' => self::fold($this->markup->terms($body))]);
    }

    /** The same for an album: its name, and as text what stands under it and under its pictures. */
    public function keepAlbum(int $album, string $title, string $body): void
    {
        $this->db->put('album_finds', ['album' => $album], ['title' => self::fold($title), 'body' => self::fold($body)]);
    }

    public function rename(int $post, string $title): void { $this->db->update('finds', ['title' => self::fold($title)], ['post' => $post]); }

    /** Are there posts from before the search that still have no row? */
    public function behind(): bool { return (int) $this->settings->get('finds_at') < (int) $this->settings->get('finds_to'); }

    /** Adds the next few old posts. Runs after a page is out, and only once at a time. */
    public function fill(): void
    {
        $lock = @fopen("$this->data/finds.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;
        try {
            $this->settings->forget();
            if (!$this->behind()) return;
            $rows = $this->db->all('SELECT id, topic FROM {posts} WHERE id > ? AND id <= ? ORDER BY id LIMIT ' . self::BATCH, [(int) $this->settings->get('finds_at'), $to = (int) $this->settings->get('finds_to')]);
            if ($rows) $this->db->tx(function ($db) use ($rows) {
                // the same order as in Writing. The locked rows are the newest, so a change made just now is not undone
                $topics = $db->lock('topics', array_column($rows, 'topic'));
                foreach ($db->lock('posts', array_column($rows, 'id')) as $id => $p) {
                    // it may have gone to another topic just now
                    $t = $topics[$p['topic']] ?? $db->one('SELECT title, first_post FROM {topics} WHERE id = ?', [$p['topic']]);
                    $this->keep($id, $t && $t['first_post'] === $id ? $t['title'] : '', $p['body']);
                }
            });
            $this->settings->set('finds_at', (string) (count($rows) < self::BATCH ? $to : end($rows)['id']));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /* ---------- asking ---------- */

    /** The words of the question MySQL has in its index. Every one that is found this way is still compared below. */
    private function indexed(array $needles): string
    {
        if ($this->db->lite) return '';
        $v = $this->db->one('SELECT @@innodb_ft_min_token_size AS least, @@innodb_ft_server_stopword_table AS a, @@innodb_ft_user_stopword_table AS b');
        if ($v['a'] || $v['b']) return '';     // a list of its own: nobody knows what is missing from the index
        $out = [];
        foreach (explode(' ', implode(' ', $needles)) as $w) {
            if (mb_strlen($w) < max(3, (int) $v['least']) || !preg_match('/^[\p{Latin}\p{Greek}\p{Cyrillic}0-9]+$/u', $w)) continue;
            foreach (self::SKIPPED as $s) if (str_starts_with($s, $w)) continue 2;
            $out[] = "+$w*";
        }
        return implode(' ', array_unique($out));
    }

    /**
     * The newest posts that have every word, each word as the start of one.
     * @param array{needles:list<string>,titles:bool,member:?int,boards:?list<int>} $q
     * @return list<array> posts, with "title", "board" and "by"
     */
    public function posts(?array $me, array $q, int $n, int $skip = 0): array
    {
        $boards = array_keys($this->boards->readableBy($me));
        if ($q['boards'] !== null) $boards = array_values(array_intersect($boards, $q['boards']));
        if (!$boards) return [];
        $where = ['p.hidden = 0', 't.hidden = 0', 't.board IN ' . Db::in($boards)];
        $args = $boards;
        if ($q['member'] !== null) { $where[] = 'p.member = ?'; $args[] = $q['member']; }
        elseif ($not = array_keys($this->follows->blocked($me))) { $where[] = 'p.member NOT IN ' . Db::in($not); array_push($args, ...$not); }
        if ($q['titles']) $where[] = "f.title <> ''";
        $this->words($q, $where, $args);
        $list = $this->db->all('SELECT p.id, p.topic, p.member, p.name, p.body, p.made, t.title, t.board, t.first_post FROM {finds} f JOIN {posts} p ON p.id = f.post JOIN {topics} t ON t.id = p.topic WHERE ' . implode(' AND ', $where) . ' ORDER BY p.made DESC, p.id DESC LIMIT ? OFFSET ?', [...$args, $n, $skip]);
        $by = $this->members->byIds(array_column($list, 'member'));
        foreach ($list as &$p) $p['by'] = $by[$p['member']] ?? Topics::nobody($p['name']);
        return $list;
    }

    /** Every word has to be there, as the start of one. */
    private function words(array $q, array &$where, array &$args): void
    {
        if ($words = $this->indexed($q['needles'])) { $where[] = 'MATCH(' . ($q['titles'] ? 'f.title' : 'f.title, f.body') . ') AGAINST (? IN BOOLEAN MODE)'; $args[] = $words; }
        foreach ($q['needles'] as $w) {
            $where[] = $q['titles'] ? 'f.title LIKE ?' : '(f.title LIKE ? OR f.body LIKE ?)';
            array_push($args, ...array_fill(0, $q['titles'] ? 1 : 2, "% $w%"));
        }
    }

    /**
     * The numbers of shared things that have every word, the ones with the words in their name first.
     * @param array{needles:list<string>,titles:bool,member:?int,shelf:int} $q
     * @return list<int>
     */
    public function things(?array $me, array $q, int $n, int $skip = 0): array
    {
        if (!$open = $this->rights->shelves($me)) return [];
        $where = ['t.hidden = 0', 't.shelf IN ' . Db::in($open)];
        $args = $open;
        if ($q['shelf']) { $where[] = 't.shelf = ?'; $args[] = $q['shelf']; }
        if ($q['member'] !== null) { $where[] = 't.member = ?'; $args[] = $q['member']; }
        elseif ($not = array_keys($this->follows->blocked($me))) { $where[] = 't.member NOT IN ' . Db::in($not); array_push($args, ...$not); }
        $this->words($q, $where, $args);
        $first = $q['needles'] ? implode(' AND ', array_fill(0, count($q['needles']), 'f.title LIKE ?')) : '1 = 1';
        return array_map('intval', $this->db->column('SELECT t.id FROM {thing_finds} f JOIN {things} t ON t.id = f.thing WHERE ' . implode(' AND ', $where) . " ORDER BY CASE WHEN $first THEN 0 ELSE 1 END, t.score DESC, t.id DESC LIMIT ? OFFSET ?", [...$args, ...array_map(fn ($w) => "% $w%", $q['needles']), $n, $skip]));
    }

    /* ---------- showing ---------- */

    /** Where the words stand in a text. @return list<array{0:int,1:int}> start and length in bytes */
    /** @return list<int> albums that fit. A word is found in the album and in everything that hangs in it. */
    public function albums(?array $me, array $q, int $n, int $skip = 0): array
    {
        if (!$this->rights->can($me, 'gallery.see')) return [];
        $where = ['a.hidden = 0', 'a.n > 0', Gallery::seen($me)];
        $args = [];
        if ($q['member'] !== null) { $where[] = 'a.member = ?'; $args[] = $q['member']; }
        elseif ($not = array_keys($this->follows->blocked($me))) { $where[] = 'a.member NOT IN ' . Db::in($not); array_push($args, ...$not); }
        $this->words($q, $where, $args);
        $first = $q['needles'] ? implode(' AND ', array_fill(0, count($q['needles']), 'f.title LIKE ?')) : '1 = 1';
        return array_map('intval', $this->db->column('SELECT a.id FROM {album_finds} f JOIN {albums} a ON a.id = f.album WHERE ' . implode(' AND ', $where) . " ORDER BY CASE WHEN $first THEN 0 ELSE 1 END, a.likes DESC, a.id DESC LIMIT ? OFFSET ?", [...$args, ...array_map(fn ($w) => "% $w%", $q['needles']), $n, $skip]));
    }

    private static function spots(string $text, array $needles): array
    {
        $s = self::SIGNS;
        preg_match_all("/[$s]\\p{M}*|(?:(?![$s])[\\p{L}\\p{M}\\p{N}'\\x{2019}])+/u", $text, $m, PREG_OFFSET_CAPTURE);
        $words = array_map(fn ($w) => trim(self::fold($w[0])), $m[0]);
        $out = [];
        foreach ($needles as $n) {
            $parts = explode(' ', $n);
            $last = count($parts) - 1;
            foreach ($words as $i => $w) {
                if (!str_starts_with($w, $parts[0]) || ($last && $w !== $parts[0])) continue;
                for ($k = 1; $k <= $last; $k++) if (!isset($words[$i + $k]) || ($k < $last ? $words[$i + $k] !== $parts[$k] : !str_starts_with($words[$i + $k], $parts[$k]))) continue 2;
                $end = $m[0][$i + $last];
                $out[$m[0][$i][1]] = max($out[$m[0][$i][1]] ?? 0, $end[1] + strlen($end[0]) - $m[0][$i][1]);
            }
        }
        ksort($out);
        return array_map(null, array_keys($out), array_values($out));
    }

    /** The text as HTML with the words marked. */
    public static function marked(string $text, array $needles): string
    {
        $html = ''; $at = 0;
        foreach (self::spots($text, $needles) as [$from, $len]) {
            if ($from < $at) continue;
            $html .= e(substr($text, $at, $from - $at)) . '<mark>' . e(substr($text, $from, $len)) . '</mark>';
            $at = $from + $len;
        }
        return $html . e(substr($text, $at));
    }

    /** The part of a post where the words are. Never something that is hidden until pressed. */
    public function excerpt(string $body, array $needles, int $max = 260): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $this->markup->told($body)));
        $from = mb_strlen(substr($text, 0, self::spots($text, $needles)[0][0] ?? 0));
        $from = $from < 90 ? 0 : $from - 70;
        if ($from && ($gap = mb_strpos($text, ' ', $from)) !== false && $gap < $from + 40) $from = $gap + 1;
        $cut = mb_substr($text, $from, $max);
        $more = mb_strlen($text) > $from + $max;
        if ($more && ($gap = mb_strrpos($cut, ' ')) > $max / 2) $cut = mb_substr($cut, 0, $gap);
        return ($from ? '… ' : '') . self::marked($cut, $needles) . ($more ? ' …' : '');
    }
}
