<?php
namespace Town\Pages;

use Town\Core\{App, Response};

/**
 * The texts of a profile. The Kernel lets forms for this class through with an old key, so that nothing typed is lost.
 * That is why it checks everything itself, and why nothing else may live here.
 */
final class Texts
{
    public function __construct(private App $app) {}

    public function profile(): Response
    {
        $a = $this->app;
        $r = $a->req;
        $line = fn (string $n) => trim(preg_replace('/\s+/u', ' ', $r->text($n, 400)));
        $new = ['motto' => $line('motto'), 'place' => $line('place'), 'site' => $line('site'), 'about' => \Town\Town\Writing::tidy($r->text('about', 20000))];
        // somebody without this field on the page does not empty it
        $signs = isset($r->post['sign']) && $a->can('sign.use');
        if (isset($r->post['sign'])) $new['sign'] = \Town\Town\Writing::tidy($r->text('sign', 4000));
        $all = trim($new['about'] . "\n\n" . ($new['sign'] ?? ''));
        if (!$me = $a->me()) return page('kept', ['title' => 'Your text is still here', 'why' => 'You are signed out. Copy your text and sign in again.', 'body' => $all, 'to' => '', 'subject' => '', 'action' => '', 'once' => '', 'mark' => '', 'extra' => [[], []]], 403);
        $again = fn (array $bad, int $status) => (new Account($a))->show('', $bad, $status, $new);
        if ($a->shut()) return page('kept', ['title' => 'Your text is still here', 'why' => 'The forum is closed. Copy your text and try again later.', 'body' => $all, 'to' => '', 'subject' => '', 'action' => '', 'once' => '', 'mark' => '', 'extra' => [[], []]], 503);
        if ($a->stale || !$a->can('town.enter')) return $again(['profile' => $a->stale ? 'This page has expired. Please save again.' : 'You do not have access to this forum.'], 403);
        if (!$signs) unset($new['sign']);
        elseif ($a->markup->blank($new['sign'])) $new['sign'] = '';
        if ($bad = $a->profiles->problems($new, $a->markup)) return $again($bad, 422);
        if ($new['site'] !== '') $new['site'] = $a->markup->address($new['site']);
        $a->db->update('members', $new, ['id' => $me['id']]);
        say('Profile saved.');
        return Response::go('/account#about');
    }
}
