<?php
namespace Town\Pages;

use Town\Core\{App, Db, HttpError, Kernel, Request, Response};
use Town\Town\{Members, Photos};

final class Account
{
    private Request $r;

    public function __construct(private App $app) { $this->r = $app->req; }

    /* ---------- moving in ---------- */

    public function joinForm(): Response { return $this->app->me() ? Response::go('/account') : $this->joinPage(); }

    private function mustBeOpen(): void
    {
        if ($this->app->settings->get('join') === 'closed') throw new HttpError(403, 'Registration is closed.');
    }

    private function joinPage(array $bad = [], int $status = 200): Response
    {
        $this->mustBeOpen();
        $typed = ['name' => $this->r->text('name', 60), 'mail' => $this->r->text('mail', 200)] + ($this->r->isPost() ? Members::look($this->r->post) : ['house' => random_int(0, 9), 'floors' => random_int(2, 4), 'figure' => Members::FIGURES[random_int(0, 11)]]);
        return page('join', ['title' => 'Join', 'here' => 'join', 'bad' => $bad, 'typed' => $typed, 'near' => $this->app->can('members.see') ? $this->app->members->newest(8) : [], 'clock' => $this->clock()], $status);
    }

    public function join(): Response
    {
        $a = $this->app;
        $name = $this->r->text('name', 60);
        $mail = $this->r->text('mail', 200);
        $pass = $this->r->raw('password');
        if ($a->me()) return Response::go('/');
        $this->mustBeOpen();
        if (!$a->limiter->hit('try|' . $this->r->net(), 40, 3600)) return $this->joinPage(['form' => 'Too many tries. Try again in an hour.'], 429);
        $twin = $a->members->byMail($mail);
        if ($this->isTwin($twin, $name, $pass)) return $this->welcome($twin, true);

        $bad = array_filter([
            'name' => $a->members->nameProblem($name),
            'mail' => Members::mailProblem($mail) ?: ($twin ? 'This email is already registered.' : ''),
            'password' => Members::passwordProblem($pass, $name, $mail),
            'rules' => $this->r->on('rules') ? '' : 'Please accept the rules.',
        ]);
        if ($this->r->raw('website') !== '' || !$this->clockFits()) $bad['form'] = 'Please enter your password and try again.';
        if ($bad) return $this->joinPage($bad, 422);
        if (!$a->limiter->hit('join|' . $this->r->net(), 8, 86400)) return $this->joinPage(['form' => 'Too many new accounts from your connection. Try again tomorrow.'], 429);

        $wait = $a->settings->get('join') === 'mail';
        try {
            $m = $a->members->create(['name' => $name, 'mail' => $mail, 'password' => $pass, 'state' => $wait ? 'waiting' : 'active'] + Members::look($this->r->post));
        } catch (\PDOException $e) {
            if (!Db::duplicate($e)) throw $e;
            $twin = $a->members->byMail($mail);
            if ($this->isTwin($twin, $name, $pass)) return $this->welcome($twin, true);
            return $this->joinPage(['name' => 'This name or email was just taken.'], 422);
        }
        if ($wait) $this->sendConfirm($m, $m['mail']);
        return $this->welcome($m, false);
    }

    /** A double click sends the form twice: the second one finds the account the first one made. */
    private function isTwin(?array $m, string $name, string $pass): bool
    {
        return $m && $m['name_key'] === Members::nameKey($name) && now() - $m['joined'] < 60 && $this->app->members->passwordFits($m, $pass);
    }

    private function welcome(array $m, bool $again): Response
    {
        $this->app->session->start($m, false);
        if (!$again) say($m['state'] === 'waiting' ? "Confirm your email with the link we sent to $m[mail]." : "Welcome, $m[name].");
        return Response::go('/');
    }

    /** People need a moment to fill in a form. The sealed time shows how long they took. */
    private function clock(): string { return now() . '.' . $this->app->seal('clock|' . now()); }

    private function clockFits(): bool
    {
        [$t, $s] = explode('.', $this->r->raw('clock'), 2) + ['', ''];
        return ctype_digit($t) && hash_equals($this->app->seal("clock|$t"), $s) && now() - (int) $t >= 2;
    }

    /** For mails about alerts. Another kind of link, so it does not end one for a new address. */
    private function sendSure(array $m): void
    {
        $a = $this->app;
        $town = $a->settings->get('name');
        $link = full_url('/confirm', ['ticket' => $a->tickets->make('sure', $m['id'], 86400 * 2, $m['mail'])]);
        Kernel::later(fn () => $a->mailer->send($m['mail'], "Email alerts from $town", "Hello $m[name],\n\nOpen this link to turn on email alerts:\n$link\n\nThe link works for two days. If this was not you, ignore this email."));
    }

    private function sendConfirm(array $m, string $to): void
    {
        $town = $this->app->settings->get('name');
        $link = full_url('/confirm', ['ticket' => $this->app->tickets->make('mail', $m['id'], 86400 * 2, $to)]);
        Kernel::later(fn () => $this->app->mailer->send($to, "Confirm your email for $town", "Hello $m[name],\n\nOpen this link to confirm your email:\n$link\n\nThe link works for two days. If this was not you, ignore this email."));
    }

    /* ---------- in and out ---------- */

    public function signInForm(): Response
    {
        if ($this->app->me()) return Response::go(own_path($this->r->raw('to')));
        return page('signin', ['title' => 'Sign in', 'here' => 'signin', 'bad' => [], 'who' => '', 'to' => own_path($this->r->raw('to'))]);
    }

    public function signIn(): Response
    {
        $a = $this->app;
        $who = $this->r->text('who', 200);
        $to = own_path($this->r->raw('to'));
        $again = fn (string $why, int $status) => page('signin', ['title' => 'Sign in', 'here' => 'signin', 'bad' => ['form' => $why], 'who' => $who, 'to' => $to], $status);
        $key = str_contains($who, '@') ? Members::mailKey($who) : Members::nameKey($who);
        // counted per connection, per connection and name, and per name, so nobody can lock a member out from afar
        if (!$a->limiter->hit('in|' . $this->r->net(), 40, 900) || !$a->limiter->hit('in|' . $this->r->net() . "|$key", 8, 900) || !$a->limiter->hit("in||$key", 100, 3600)) return $again('Too many tries. Wait 15 minutes or reset your password.', 429);
        $m = $a->members->wake($a->members->byNameOrMail($who));
        if (!$a->members->passwordFits($m, $this->r->raw('password'))) return $again('Wrong username or password.', 422);
        if ($m['state'] === 'banned') return $again('You are banned' . ($m['closed_until'] ? ' until ' . date('j F Y, H:i', $m['closed_until']) . ' UTC' : '') . '.' . ($m['closed_why'] !== '' ? " Reason: $m[closed_why]" : ''), 403);
        $a->limiter->clear('in|' . $this->r->net() . "|$key");
        $a->session->start($m, $this->r->on('keep'));
        return Response::go($to);
    }

    public function signOut(): Response
    {
        if ($me = $this->app->me()) $this->app->presence->leave($me['id']);
        $this->app->session->end();
        return Response::go('/');
    }

    /* ---------- forgotten password ---------- */

    public function forgotForm(): Response { return page('forgot', ['title' => 'Forgot password', 'bad' => [], 'sent' => false]); }

    /** The answer is the same whether or not the address is known. */
    public function forgot(): Response
    {
        $a = $this->app;
        $mail = $this->r->text('mail', 200);
        if ($p = Members::mailProblem($mail)) return page('forgot', ['title' => 'Forgot password', 'bad' => ['mail' => $p], 'sent' => false, 'mail' => $mail], 422);
        if (!$a->limiter->hit('forgot|' . $this->r->net(), 10, 3600)) throw new HttpError(429, 'Too many emails. Try again in an hour.');
        if ($a->limiter->hit('forgot||' . Members::mailKey($mail), 3, 3600)) {
            Kernel::later(function () use ($a, $mail) {
                $m = $a->members->wake($a->members->byMail($mail));
                if (!$m || $m['state'] === 'banned') return;
                $link = full_url('/reset', ['ticket' => $a->tickets->make('password', $m['id'], 3600)]);
                $a->mailer->send($m['mail'], 'New password for ' . $a->settings->get('name'), "Hello $m[name],\n\nOpen this link to choose a new password:\n$link\n\nThe link works once, for one hour. If this was not you, ignore this email.");
            });
        }
        return page('forgot', ['title' => 'Check your email', 'bad' => [], 'sent' => true]);
    }

    public function resetForm(array $bad = [], int $status = 200): Response
    {
        $t = $this->app->tickets->look('password', $this->r->raw('ticket'));
        if (!$t) throw new HttpError(404, 'This link has expired. Request a new one.');
        return page('reset', ['title' => 'New password', 'bad' => $bad, 'ticket' => $this->r->raw('ticket')], $status)->with('Referrer-Policy', 'no-referrer');
    }

    public function reset(): Response
    {
        $a = $this->app;
        $t = $a->tickets->look('password', $this->r->raw('ticket'));
        $m = $t ? $a->members->wake($a->members->byId($t['member'])) : null;
        if ($m && ($p = Members::passwordProblem($this->r->raw('password'), $m['name'], $m['mail']))) return $this->resetForm(['password' => $p], 422);
        if (!$m || $m['state'] === 'banned' || !$a->tickets->take('password', $this->r->raw('ticket'))) return $this->resetForm();
        $a->members->setPassword($m['id'], $this->r->raw('password'));
        $a->db->update('members', ['mail_sure' => now()], ['id' => $m['id']]);      // the link went to this address
        $a->tickets->end($m['id'], 'mail', 'password');
        if ($m['state'] === 'waiting') $a->db->update('members', ['state' => 'active'], ['id' => $m['id']]);   // the link proved the address
        $a->session->endAll($m['id'], false);
        $a->session->start($a->members->byId($m['id']), false);
        say('Password changed. Other devices were signed out.');
        return Response::go('/');
    }

    /* ---------- confirming a mail address ---------- */

    /** Opening the link shows a button. Mail scanners open links too, and they must not use the ticket up. */
    public function confirmForm(): Response
    {
        $k = $this->r->raw('ticket');
        $t = $this->app->tickets->look('mail', $k) ?? $this->app->tickets->look('sure', $k) ?? $this->app->tickets->look('mailtest', $k);
        if (!$t) throw new HttpError(404, 'This link has expired. Request a new one in your account.');
        return page('confirm', ['title' => 'Confirm your email', 'ticket' => $k])->with('Referrer-Policy', 'no-referrer');
    }

    public function confirm(): Response
    {
        $a = $this->app;
        $k = $this->r->raw('ticket');
        // proves the address the link went to, if that is still theirs
        $sure = fn (array $t) => $a->db->update('members', ['mail_sure' => now()], ['id' => $t['member'], 'mail_key' => Members::mailKey($t['data'])]);
        if ($t = $a->tickets->take('mailtest', $k)) {
            $a->settings->set('mail_works', '1');
            $sure($t);
            say('Email works.');
            return Response::go('/');
        }
        if ($t = $a->tickets->take('sure', $k)) {
            say($sure($t) ? 'Email confirmed. Email alerts are on.' : 'This link belongs to an old email address.');
            return Response::go($a->me() ? '/account/choices' : '/');
        }
        $t = $a->tickets->take('mail', $k);
        if (!$t) return $this->confirmForm();
        $other = $a->members->byMail($t['data']);
        if ($other && $other['id'] !== $t['member']) throw new HttpError(409, 'This email is already used by another account.');
        $m = $a->members->byId($t['member']);
        $a->db->update('members', ['mail' => $t['data'], 'mail_key' => Members::mailKey($t['data']), 'mail_sure' => now()] + ($m['state'] === 'waiting' ? ['state' => 'active'] : []), ['id' => $m['id']]);
        $a->tickets->end($m['id'], 'password');
        say('Email confirmed.');
        return Response::go($a->me() ? '/' : '/signin');
    }

    public function confirmAgain(): Response
    {
        $me = $this->must();
        if ($me['state'] === 'waiting' && $this->app->limiter->hit("again|$me[id]", 4, 3600)) $this->sendConfirm($me, $me['mail']);
        say("Link sent to $me[mail].");
        return Response::go('/');
    }

    /* ---------- your account ---------- */

    private function must(): array { return $this->app->me() ?? throw new HttpError(403, 'Sign in first.'); }

    /** $typed: what somebody sent, shown again in place of what is stored. */
    public function show(string $tab = '', array $bad = [], int $status = 200, array $typed = []): Response
    {
        $a = $this->app;
        $me = $a->me();
        if (!$me) return Response::go('/signin', ['to' => $this->r->isPost() ? '/account' : $this->r->path]);
        return page('account', ['title' => 'Account', 'here' => 'account', 'tab' => $tab, 'me' => $typed + $me, 'stored' => $me, 'bad' => $bad] + match ($tab) {
            'safety' => ['this_one' => $a->session->id(), 'devices' => $a->db->all('SELECT * FROM {sessions} WHERE member = ? AND until > ? ORDER BY seen DESC, id DESC LIMIT 30', [$me['id'], now()])],
            'choices' => ['blocked' => $a->members->byIds($a->follows->blocked($me)), 'mails' => $a->mails->offered()],
            default => ['photos' => Photos::works() && $a->can('photo.use'), 'signs' => $a->can('sign.use')],
        }, $status);
    }

    public function photo(): Response
    {
        $me = $this->must();
        if ($this->r->raw('do') === 'remove') { $this->app->profiles->swap($me['id'], ''); say('Avatar removed.'); return Response::go('/account'); }
        if (!$this->app->limiter->hit("photo|$me[id]", 20, 3600)) throw new HttpError(429, 'Too many uploads. Try again in an hour.');
        try { $this->app->profiles->photo($me, $this->r->files['photo'] ?? null); } catch (HttpError $e) {
            return $this->r->wantsJson() ? Response::json(['error' => $e->getMessage()], $e->status) : $this->show('', ['photo' => $e->getMessage()], $e->status);
        }
        say('Avatar saved.');
        return $this->r->wantsJson() ? Response::json(['ok' => true]) : Response::go('/account');
    }

    public function choices(): Response
    {
        $a = $this->app;
        $me = $this->must();
        $from = $this->r->text('letters_from', 8);
        $on = $this->r->text('mails', 8);
        $set = [];
        // only when the page had the question
        if ($on !== '' && $a->mails->offered()) {
            $set = ['mails' => isset(\Town\Town\Mails::EVERY[$on]) ? $on : 'none', 'mails_for' => $this->r->text('mails_for', 8) === 'me' ? 'me' : 'all'];
            if ($me['mails'] === 'none' && $set['mails'] !== 'none') $set['mailed_at'] = \Town\Town\Mails::start();
        }
        $a->db->update('members', $set + ['show_seen' => (int) $this->r->on('show_seen'), 'show_signs' => (int) $this->r->on('show_signs'), 'auto_follow' => (int) $this->r->on('auto_follow'), 'letters_from' => in_array($from, ['all', 'known', 'none'], true) ? $from : 'all'], ['id' => $me['id']]);
        // mails only go to an address somebody has opened a link from
        if (($set['mails'] ?? 'none') !== 'none' && !$me['mail_sure'] && ($me['mails'] === 'none' || $this->r->raw('do') === 'link')) {
            if ($a->limiter->hit("sure|$me[id]", 4, 3600)) { $this->sendSure($me); say("Saved. Confirm your email with the link we sent to $me[mail]."); }
            else say('Saved. Check your email for the link, or request another in an hour.');
        } else say('Saved.');
        return Response::go('/account/choices');
    }

    public function look(): Response
    {
        $me = $this->must();
        $this->app->db->update('members', Members::look($this->r->post), ['id' => $me['id']]);
        say('Saved.');
        return Response::go('/account');
    }

    public function mail(): Response
    {
        $a = $this->app;
        $me = $this->must();
        $mail = $this->r->text('mail', 200);
        $twin = $a->members->byMail($mail);
        $bad = array_filter([
            'mail' => Members::mailProblem($mail) ?: ($twin && $twin['id'] !== $me['id'] ? 'This email is already used by another account.' : ''),
            'mail_password' => $this->rightPassword($me, 'mail_password'),
        ]);
        if ($bad) return $this->show('safety', $bad, 422, ['mail' => $mail]);
        if (Members::mailKey($mail) === $me['mail_key']) return Response::go('/account/safety');
        if ($a->settings->get('mail_works') === '1') {
            $this->sendConfirm($me, $mail);
            $old = $me['mail'];
            Kernel::later(fn () => $a->mailer->send($old, 'Email change requested', "Hello $me[name],\n\nA new email address was requested for your account. If this was not you, change your password now."));
            say("Confirm the change with the link we sent to $mail.");
        } else {
            $a->db->update('members', ['mail' => $mail, 'mail_key' => Members::mailKey($mail), 'mail_sure' => 0], ['id' => $me['id']]);
            $a->tickets->end($me['id'], 'password');
            say('Email changed.');
        }
        return Response::go('/account/safety');
    }

    public function password(): Response
    {
        $a = $this->app;
        $me = $this->must();
        $bad = array_filter(['old' => $this->rightPassword($me, 'old'), 'password' => Members::passwordProblem($this->r->raw('password'), $me['name'], $me['mail'])]);
        if ($bad) return $this->show('safety', $bad, 422);
        $a->members->setPassword($me['id'], $this->r->raw('password'));
        $a->tickets->end($me['id'], ...($me['state'] === 'waiting' ? ['password'] : ['mail', 'password']));   // waiting members still need their first link
        $a->session->endAll($me['id'], true);
        if ($a->settings->get('mail_works') === '1') Kernel::later(fn () => $a->mailer->send($me['mail'], 'Your password was changed', "Hello $me[name],\n\nYour password was changed. If this was not you, reset it on the sign in page."));
        say('Password changed. Other devices were signed out.');
        return Response::go('/account/safety');
    }

    public function devices(): Response
    {
        $a = $this->app;
        $me = $this->must();
        if ($id = $this->r->int('device')) $a->db->delete('sessions', ['id' => $id, 'member' => $me['id']]);
        else $a->session->endAll($me['id'], true);
        say($id ? 'Device signed out.' : 'Other devices signed out.');
        return Response::go('/account/safety#devices');
    }

    private function rightPassword(array $me, string $field): string
    {
        if (!$this->app->limiter->hit("own|$me[id]", 12, 900)) return 'Too many tries. Wait 15 minutes.';
        return $this->app->members->passwordFits($me, $this->r->raw($field)) ? '' : 'Wrong password.';
    }
}
