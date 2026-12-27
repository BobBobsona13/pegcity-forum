<?php
namespace Town\Pages;

use Town\Core\{App, Request, Response};
use Town\Town\Writing;

/**
 * What posts and letters share: whatever goes wrong, what somebody typed comes back to them.
 * The Kernel lets forms for these classes through with an old key, so every action that takes a form has to look at
 * stopped() and at $app->stale itself, and only actions that take a text may live in them.
 */
abstract class Writer
{
    protected const STALE = 'This page has expired. Please send it again.';

    protected Request $r;
    protected string $body;

    public function __construct(protected App $app) { $this->r = $app->req; $this->body = Writing::tidy($this->r->raw('body')); }

    /** Tells the script that the draft it kept is not needed any more. */
    protected function sent(string $draft): void { cookie('town_sent', $draft, now() + 600, false); }

    protected function title(): string { return trim(preg_replace('/\s+/u', ' ', $this->r->text('subject', 400))); }

    protected function to(): string { return trim(preg_replace('/\s+/u', ' ', $this->r->text('to', 400))); }

    protected function nonce(): string { $n = $this->r->raw('once'); return preg_match('/^[a-f0-9]{16}$/', $n) ? $n : ''; }

    protected function previews(): bool { return $this->r->raw('do') === 'preview'; }

    /** For pages that only open a form: nothing was typed yet, so the door is fine. */
    protected function me(string $what): array|Response
    {
        $me = $this->app->me();
        if (!$me) { say("Sign in to $what."); return Response::go('/signin', ['to' => $this->r->path]); }
        return $me;
    }

    protected function why(array $me, string $else): string { return $me['state'] === 'waiting' ? 'Confirm your email first.' : $else; }

    protected function stopped(?array $me): ?Response
    {
        if (!$me) return $this->kept($this->app->shut() ? 'The forum is closed. Copy your text to keep it.' : 'You are signed out. Sign in in another tab, then send again.', 403, true);
        if ($this->app->shut()) return $this->kept('The forum is closed. Copy your text, or send it again later.', 503, true);
        if (!$this->app->can('town.enter')) return $this->kept('You do not have access to this forum. Copy your text to keep it.', 403);
        return null;
    }

    /** What hangs on the text in this form. Only posts have that. @return ?array what the box needs to show it, or null */
    protected function clips(): ?array { return null; }

    /** Fields besides the title and the text: those to show, with their labels, and those to carry along. @return array{array<string,array{string,string}>,array<string,string|int>} */
    protected function extra(): array { return [[], []]; }

    /** Says nothing about the place it was meant for, because this person may not be allowed to know. */
    protected function kept(string $why, int $status, bool $again = false): Response
    {
        if ($this->r->wantsJson()) return Response::json(['error' => $why], $status);
        return page('kept', ['title' => 'Your text is still here', 'why' => $why, 'body' => $this->body, 'subject' => $this->r->on('subject') ? $this->title() : '', 'to' => $this->to(), 'action' => $again ? $this->r->path : '', 'once' => $this->nonce(), 'mark' => $this->r->text('mark', 20), 'extra' => $this->extra()], $status);
    }

    /** It arrived, and the team looks at it now. */
    protected function queued(string $draft): Response { $this->sent($draft); say('Sent. Waiting for approval.'); return Response::go('/waiting'); }

    protected function form(array $with, string $wrong, int $status, array $bad): Response
    {
        $see = $this->previews() && $status === 200 && !$bad;
        $clips = $this->clips();
        $html = $see ? told($this->body, $clips['list'] ?? []) : '';
        if ($this->r->wantsJson() && $this->r->isPost()) return $see ? Response::json(['html' => $html]) : Response::json(['error' => $wrong ?: implode(' ', $bad)], $status);
        return page($with['view'] ?? 'write', $with + ['here' => 'boards', 'me' => $this->app->me(), 'body' => $this->body, 'wrong' => $wrong, 'bad' => $bad, 'once' => $this->nonce(), 'preview' => $see ? $html : null, 'clips' => $clips], $status);
    }
}
