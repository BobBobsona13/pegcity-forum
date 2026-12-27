<?php
namespace Town\Core;

final class Response
{
    public array $headers = ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store'];
    /** A file that is sent instead of the body, and which part of it. */
    private string $file = '';
    private int $from = 0;
    private int $count = 0;

    public function __construct(public string $body = '', public int $status = 200) {}

    public static function go(string $path, array $query = [], int $status = 303): self
    {
        $r = new self('', $status);
        $r->headers['Location'] = url($path, $query);
        return $r;
    }

    /** To another site. Only for an address that Markup::address() has looked at. */
    public static function away(string $address): self
    {
        $r = new self('', 303);
        $r->headers['Location'] = preg_replace_callback('/[^\x21-\x7e]/', fn ($m) => rawurlencode($m[0]), $address);
        $r->headers['Referrer-Policy'] = 'no-referrer';
        return $r;
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $r = new self(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $status);
        $r->headers['Content-Type'] = 'application/json; charset=utf-8';
        return $r;
    }

    /**
     * Something a member has sent, as a download and never as a page. It goes out bit by bit, and a download that
     * broke off can go on where it was: the browser asks for the rest, and says which file it had.
     */
    public static function file(string $path, string $name, string $hash, string $range = '', string $if = ''): self
    {
        $size = (int) filesize($path);
        $mark = '"' . substr($hash, 0, 32) . '"';
        $r = new self;
        $r->file = $path;
        $r->count = $size;
        $plain = preg_replace('/[^A-Za-z0-9 ._()+-]/', '_', $name);
        $r->headers = [
            'Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-cache, no-transform', 'ETag' => $mark, 'Accept-Ranges' => 'bytes',
            'Content-Disposition' => "attachment; filename=\"$plain\"; filename*=UTF-8''" . rawurlencode($name), 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];
        // one part only. Anything else that is asked for gets the whole file, which is always right
        if (($if === '' || $if === $mark) && preg_match('/^bytes=(\d{0,18})-(\d{0,18})$/', $range, $m) && $m[1] . $m[2] !== '') {
            [$from, $to] = $m[1] === '' ? [max(0, $size - (int) $m[2]), $size - 1] : [(int) $m[1], $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1)];
            if ($m[1] !== '' && $m[2] !== '' && (int) $m[2] < $from) [$from, $to] = [0, $size - 1];
            elseif ($from >= $size || ($m[1] === '' && (int) $m[2] === 0)) {
                $r->status = 416;
                $r->file = '';
                $r->headers['Content-Range'] = "bytes */$size";
                return $r;
            } else {
                $r->status = 206;
                $r->headers['Content-Range'] = "bytes $from-$to/$size";
            }
            $r->from = $from;
            $r->count = $to - $from + 1;
        }
        $r->headers['Content-Length'] = (string) $r->count;
        return $r;
    }

    /** A picture that stands in a page, bit by bit. */
    public static function picture(string $path, string $type): self
    {
        $r = new self;
        $r->file = $path;
        $r->count = (int) filesize($path);
        return $r->with('Content-Type', $type)->with('Content-Length', (string) $r->count);
    }

    public function isFile(): bool { return $this->file !== ''; }

    public function with(string $name, string $value): self { $this->headers[$name] = $value; return $this; }

    public function send(bool $head = false): void
    {
        if (isset($this->headers['Content-Length'])) @ini_set('zlib.output_compression', '0');      // the length was already said
        // a host that shows its own warnings may have started the page already. Better a page with a warning than none
        if (!headers_sent()) $this->head();
        if ($head) return;
        $this->file === '' ? print $this->body : $this->stream();
    }

    private function head(): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        $all = $this->headers + [
            // styles sit on elements for the map labels; scripts only ever come from our own files
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'X-Frame-Options' => 'SAMEORIGIN',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
        // said in both ways: web servers with rules about how long to keep things only leave alone what has a date
        $keep = preg_match('/max-age=(\d+)/', $all['Cache-Control'] ?? '', $m) ? now() + (int) $m[1] : 0;
        foreach ($all + ['Expires' => gmdate('D, d M Y H:i:s', $keep) . ' GMT'] as $k => $v) header("$k: $v");
    }

    private function stream(): void
    {
        while (ob_get_level()) ob_end_clean();
        patient(0);
        if (!($f = @fopen($this->file, 'rb')) || fseek($f, $this->from)) return;
        for ($left = $this->count; $left > 0 && !connection_aborted(); $left -= strlen($s)) {
            $s = fread($f, min(1 << 16, $left));
            if ($s === false || $s === '') break;
            echo $s;
            flush();
        }
        fclose($f);
    }
}
