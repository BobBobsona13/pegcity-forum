<?php
namespace Town\Pages;

use Town\Core\{App, HttpError, Response};

/**
 * The link at the end of every mail about alerts. Mail programs open it without cookies and without our form, so the Kernel lets everything for this class through.
 * The key in the address is the only proof. That is why nothing else may live here.
 */
final class Mails
{
    public function __construct(private App $app) {}

    private function who(int $id, string $key): array
    {
        $m = $this->app->members->byId($id);
        if (!$m || !hash_equals($this->app->mails->key($m), $key)) throw new HttpError(404, 'This link has expired. You can turn off email alerts under Account, Preferences.');
        return $m;
    }

    /** Opening the link changes nothing yet. Mail scanners open links too. */
    public function form(int $id, string $key): Response
    {
        $m = $this->who($id, $key);
        return page('mails', ['title' => 'Email alerts', 'to' => "/mails/stop/$id/$key", 'm' => $m, 'on' => $m['mails'] !== 'none'])->with('Referrer-Policy', 'no-referrer');
    }

    public function stop(int $id, string $key): Response
    {
        $m = $this->who($id, $key);
        $this->app->db->update('members', ['mails' => 'none'], ['id' => $id]);
        return page('mails', ['title' => 'Email alerts', 'to' => '', 'm' => $m, 'on' => false])->with('Referrer-Policy', 'no-referrer');
    }
}
