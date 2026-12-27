<?php
namespace Town\Core;

/** Proves a form came from our own page. Needs no database, so the installer and Join can use it too. */
final class Csrf
{
    private const COOKIE = 'town_form';
    private ?string $seed = null;

    /** @param \Closure():string $who the fingerprint of the signed-in session, or '' */
    public function __construct(private Request $req, private string $secret, private \Closure $who) {}

    public function token(): string
    {
        if ($this->seed === null) {
            $c = $this->req->cookie(self::COOKIE);
            $this->seed = preg_match('/^[a-f0-9]{32}$/', $c) ? $c : bin2hex(random_bytes(16));
            if ($this->seed !== $c) cookie(self::COOKIE, $this->seed, 0);
        }
        return hash_hmac('sha256', $this->seed . '|' . ($this->who)(), $this->secret);
    }

    public function field(): string { return '<input type="hidden" name="form_key" value="' . $this->token() . '">'; }

    /** Sent by a page of another site. */
    public function foreign(): bool
    {
        $s = $this->req->server;
        if (($s['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') return true;
        $from = $s['HTTP_ORIGIN'] ?? '';
        if ($from === '') return false;
        $p = parse_url($from);
        return strtolower(($p['host'] ?? '') . (isset($p['port']) ? ":$p[port]" : '')) !== preg_replace('/:(80|443)$/', '', $this->req->host());
    }

    public function good(): bool
    {
        if ($this->foreign()) return false;
        $s = $this->req->server;
        $sent = $this->req->raw('form_key') ?: ($s['HTTP_X_FORM_KEY'] ?? '');
        return $this->req->cookie(self::COOKIE) !== '' && hash_equals($this->token(), $sent);
    }
}
