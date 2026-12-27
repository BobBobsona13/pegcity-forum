<?php
namespace Town\Town;

use Town\Core\{Db, HttpError, Kernel, Limiter};

/**
 * Files on their way in. A file lies at its final place from the first piece on, and the row here only says who holds
 * it. Whoever deletes the row owns what happens to the file, so nothing is ever used twice or thrown away twice.
 */
final class Uploads
{
    public const OPEN = 10;               // unfinished or not shared yet, for each member
    public const KEEP = 86400;

    public function __construct(private Db $db, private Files $files, private Limiter $limiter) {}

    /** What a member has here already: shared, hung up, removed, and announced. */
    public function used(int $member): int
    {
        return (int) $this->db->val('SELECT COALESCE(SUM(i.size), 0) FROM {issues} i JOIN {things} t ON t.id = i.thing WHERE t.member = ?', [$member])
            + array_sum(array_map(fn ($t) => (int) $this->db->val("SELECT COALESCE(SUM(size), 0) FROM {{$t}} WHERE member = ?", [$member]), ['uploads', 'pictures', 'clips']));
    }

    /** In a transaction, for something whose size is known only now. The member is locked, so two at once cannot both take the last room. */
    public function fits(array $me, int $size): void
    {
        if (!$this->db->lock('members', [$me['id']])) throw new HttpError(403, 'Your account no longer exists.');
        $each = $this->files->each();
        $used = $each ? $this->used($me['id']) : 0;
        if ($each && $used + $size > $each) throw new HttpError(422, 'Not enough space. You have ' . Photos::size(max(0, $each - $used)) . ' left and this needs ' . Photos::size($size) . '.');
    }

    /** Is there room on the disk for one more picture? */
    public function space(): void { if (!$this->files->room(16 << 20)) throw new HttpError(422, 'The server is out of space.'); }

    /** Makes room for a file that is about to come. @return array the new row */
    public function begin(array $me, string $name, int $size): array
    {
        $name = Files::tidyName($name);
        if ($p = $this->files->problem($name, $size)) throw new HttpError(422, $p);
        if (!$this->limiter->hit("upload|$me[id]", 60, 3600)) throw new HttpError(429, 'Too many uploads. Try again in an hour.');
        if (!$this->files->room($size)) throw new HttpError(422, 'The server is out of space.');
        Kernel::later($this->tidy(...));
        $file = $this->files->fresh();
        $old = [];
        try {
            $row = $this->db->tx(function ($db) use ($me, $name, $size, $file, &$old) {
                $old = [];
                if (!$db->lock('members', [$me['id']])) throw new HttpError(403, 'Your account no longer exists.');
                // forms that were opened and left make way for the new one
                foreach (array_slice($db->all('SELECT id, file FROM {uploads} WHERE member = ? ORDER BY id DESC', [$me['id']]), self::OPEN - 1) as $u) if ($db->delete('uploads', ['id' => $u['id']])) $old[] = $u['file'];
                $each = $this->files->each();
                $used = $this->used($me['id']);
                if ($each && $used + $size > $each) throw new HttpError(422, 'Not enough space. You have ' . Photos::size(max(0, $each - $used)) . ' left and this file is ' . Photos::size($size) . '.');
                $row = ['token' => bin2hex(random_bytes(20)), 'member' => $me['id'], 'file' => $file, 'name' => $name, 'size' => $size, 'made' => now()];
                return ['id' => $db->insert('uploads', $row), 'came' => 0, 'done' => 0] + $row;
            });
        } catch (\Throwable $e) {
            $this->files->drop($file);
            throw $e;
        }
        $this->files->dropAll($old);
        return $row;
    }

    /** @return array the row of this member, or a stop */
    public function open(array $me, string $token): array
    {
        return $this->db->one('SELECT * FROM {uploads} WHERE token = ? AND member = ?', [$token, $me['id']]) ?? throw new HttpError(404, 'Upload expired. Choose the file again.', 'gone');
    }

    /** A finished one, for a form that comes back. */
    public function finished(array $me, string $token): ?array { return $token === '' ? null : $this->db->one('SELECT * FROM {uploads} WHERE token = ? AND member = ? AND done = 1', [$token, $me['id']]); }

    /**
     * One piece of a file. $at says where it belongs, so a piece that comes twice changes nothing and one that is
     * missing is asked for again. @return array the row, "came" says where to go on
     */
    public function piece(array $me, string $token, string $from, int $at): array
    {
        $u = $this->open($me, $token);
        return $u['done'] ? $u : $this->files->hold($u['file'], function () use ($me, $token, $from, $at) {
            $u = $this->open($me, $token);                                  // somebody else may have been faster
            $n = (int) filesize($from);
            if (!$u['done'] && $n > 0 && $at >= 0 && $at <= $u['came'] && $at + $n > $u['came']) {
                if ($at + $n > $u['size']) throw new HttpError(422, 'Upload failed. Choose the file again.');
                $f = @fopen($this->files->path($u['file']), 'r+b') ?: throw new \RuntimeException('An upload cannot be opened.');
                $in = fopen($from, 'rb');
                $ok = $in && !fseek($f, $at) && stream_copy_to_stream($in, $f) === $n && fflush($f);
                if ($in) fclose($in);
                fclose($f);
                if (!$ok) throw new HttpError(422, 'The server is out of space.');
                $this->db->update('uploads', ['came' => $u['came'] = $at + $n], ['id' => $u['id']]);
            }
            return $u['came'] === $u['size'] && !$u['done'] ? $this->finish($u) : $u;
        });
    }

    /** A whole file from a form without scripts. @param mixed $file one entry of $_FILES */
    public function whole(array $me, mixed $file): array
    {
        $why = is_array($file) && is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE;
        if ($why !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new HttpError(422, match ($why) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'This file is too large. Without JavaScript the maximum is ' . Photos::size(Files::once()) . '.',
            UPLOAD_ERR_PARTIAL => 'Upload incomplete. Please try again.',
            UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK => 'Choose a file first.',
            default => 'Upload failed.',
        });
        $u = $this->begin($me, is_string($file['name'] ?? null) ? $file['name'] : '', (int) filesize($file['tmp_name']));
        if (!move_uploaded_file($file['tmp_name'], $this->files->path($u['file']))) { $this->end($u); throw new \RuntimeException('An upload cannot be stored.'); }
        $this->db->update('uploads', ['came' => $u['size']], ['id' => $u['id']]);
        return $this->finish(['came' => $u['size']] + $u);
    }

    /** Everything is here. Now it is looked at, and only then can it be shared. */
    private function finish(array $u): array
    {
        $path = $this->files->path($u['file']);
        clearstatcache(true, $path);
        $bad = (int) @filesize($path) !== $u['size'] ? 'Upload incomplete. Choose the file again.' : $this->files->look($path, $u['name']);
        if ($bad !== '') { $this->end($u); throw new HttpError(422, $bad, 'bad'); }
        $in = Files::ending($u['name']) === 'zip' ? $this->files->inside($path) : null;
        $new = ['hash' => (string) hash_file('sha256', $path), 'inside' => $in ? json_encode($in, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : null, 'done' => 1];
        $this->db->update('uploads', $new, ['id' => $u['id']]);
        return $new + $u;
    }

    /** Takes the row away, and the file with it. */
    private function end(array $u): void { if ($this->db->delete('uploads', ['id' => $u['id']])) $this->files->drop($u['file']); }

    public function drop(array $me, string $token): void { $this->end($this->open($me, $token)); }

    /** In the transaction that shares it: from now on the file belongs to that version. */
    public function take(array $me, string $token): array
    {
        $u = $this->finished($me, $token);
        if (!$u || !$this->db->delete('uploads', ['id' => $u['id']])) throw new HttpError(422, 'This file is gone. Choose it again.', 'gone');
        return $u;
    }

    /** Uploads nobody finished or shared. */
    public function tidy(): void { foreach ($this->db->all('SELECT id, file FROM {uploads} WHERE made < ? LIMIT 100', [now() - self::KEEP]) as $u) $this->end($u); }

    public function leave(int $member): void { foreach ($this->db->all('SELECT id, file FROM {uploads} WHERE member = ?', [$member]) as $u) $this->end($u); }
}
