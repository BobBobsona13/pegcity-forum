<?php
namespace Town\Hall;
defined('TOWN') || exit;

use Town\Core\{HttpError, Request, Safe};
use Town\Town\Members;

/** The settings. Whoever gets the mails of the town could get into every account, so mail and proxies are for the founder. */
final class Options extends Room
{
    private const PLAIN = ['name', 'headline', 'join', 'rules', 'privacy', 'closed', 'alert_mails', 'alert_mails_hour', 'check_first'];
    private const FOUNDER = ['mail_from', 'mail_how', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'proxies'];

    public function all(int $id, array $in): array
    {
        $s = $this->app->settings;
        $r = $this->app->req;
        $v = [];
        foreach ([...self::PLAIN, ...self::FOUNDER] as $k) $v[$k] = $s->get($k, ['mail_how' => 'mail', 'smtp_secure' => 'tls', 'smtp_port' => '465', 'alert_mails_hour' => '200', 'check_first' => '0'][$k] ?? '');
        $v['proxies'] = strtr($v['proxies'], ' ', "\n");
        $direct = $r->server['REMOTE_ADDR'] ?? '';
        return [
            'values' => $v, 'founder' => (bool) $this->me['founder'], 'smtp_password' => $s->get('smtp_password') !== '', 'safe' => Safe::works(), 'mail_works' => $s->get('mail_works') === '1', 'mails_why' => $s->get('alert_mails_why'), 'file' => ($this->app->config['mail'] ?? '') === 'file', 'setup' => $s->get('setup') === 'done',
            'address' => $this->app->config['address'], 'my_mail' => $this->me['mail'], 'you' => $r->ip(), 'direct' => $direct, 'forwarded' => ($r->server['HTTP_X_FORWARDED_FOR'] ?? '') !== '' && !Request::within($direct, $r->proxies) ? $direct : '',
        ];
    }

    /** Only what changed is sent. */
    public function save(int $id, array $in): array
    {
        $s = $this->app->settings;
        $new = array_intersect_key($in, array_flip([...self::PLAIN, ...self::FOUNDER, 'smtp_password']));
        if (!$new && !self::on($in, 'setup')) $this->check(['form' => 'Nothing to save.']);
        if (!$this->me['founder'] && array_intersect_key($new, array_flip([...self::FOUNDER, 'smtp_password']))) $this->unless('Only the founder can change email and proxy settings.');
        foreach ($new as $k => $v) if (is_int($v)) $new[$k] = (string) $v;
        foreach ($new as $k => $v) $new[$k] = in_array($k, ['rules', 'privacy', 'closed', 'proxies'], true) ? self::text($new, $k, 20000) : ($k === 'smtp_password' ? (is_string($v) ? mb_substr($v, 0, 200) : '') : self::line($new, $k, 300));
        $now = fn (string $k) => $new[$k] ?? $s->get($k);
        $bad = [];
        if (isset($new['name'])) $bad['name'] = $new['name'] === '' ? 'Enter a name.' : self::long($new['name'], 40);
        if (isset($new['headline'])) $bad['headline'] = self::long($new['headline'], 90);
        if (isset($new['join'])) $bad['join'] = !in_array($new['join'], ['open', 'mail', 'closed'], true) ? 'Choose an option.' : ($new['join'] === 'mail' && $s->get('mail_works') !== '1' ? 'Test email first.' : '');
        if (isset($new['closed'])) $bad['closed'] = self::long($new['closed'], 400);
        foreach (['rules', 'privacy'] as $k) if (isset($new[$k])) $bad[$k] = self::long($new[$k], 15000);
        if (isset($new['alert_mails']) && !in_array($new['alert_mails'], ['0', '1'], true)) $bad['alert_mails'] = 'Choose an option.';
        if (isset($new['alert_mails_hour'])) $bad['alert_mails_hour'] = preg_match('/^\d{1,5}$/D', $new['alert_mails_hour']) && (int) $new['alert_mails_hour'] >= 10 && (int) $new['alert_mails_hour'] <= 20000 ? '' : 'Enter a number from 10 to 20000.';
        if (isset($new['check_first'])) $bad['check_first'] = preg_match('/^\d{1,3}$/D', $new['check_first']) && (int) $new['check_first'] <= 100 ? '' : 'Enter a number from 0 to 100.';
        if (isset($new['mail_from'])) $bad['mail_from'] = Members::mailProblem($new['mail_from']);
        if (isset($new['proxies'])) {
            $list = preg_split('/[\s,]+/', $new['proxies'], -1, PREG_SPLIT_NO_EMPTY);
            foreach ($list as $p) if (!preg_match('#^([0-9a-f.:]+)(?:/(\d{1,3}))?$#i', $p, $m) || !filter_var($m[1], FILTER_VALIDATE_IP) || (isset($m[2]) && ((int) $m[2] > (str_contains($p, ':') ? 128 : 32) || (int) $m[2] < 1))) $bad['proxies'] = mb_substr($p, 0, 60) . ' is not valid. One per line, such as 10.0.0.5 or 10.0.0.0/24.';
            $new['proxies'] = implode(' ', array_slice(array_unique($list), 0, 60));
        }
        $mail = array_intersect_key($new, array_flip(['mail_from', 'mail_how', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_password']));
        if ($mail) {
            if (!in_array($now('mail_how') ?: 'mail', ['mail', 'smtp'], true)) $bad['mail_how'] = 'Choose an option.';
            if ($now('mail_how') === 'smtp') {
                if (!preg_match('/^(?=.{1,190}$)[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$/i', $now('smtp_host'))) $bad['smtp_host'] = 'Enter the mail server, such as smtp.example.com';
                if (!in_array((int) ($now('smtp_port') ?: 465), [25, 465, 587, 2525], true)) $bad['smtp_port'] = 'Use 465, 587, 2525 or 25.';
                if (!in_array($now('smtp_secure') ?: 'tls', ['tls', 'starttls', 'none'], true)) $bad['smtp_secure'] = 'Choose an option.';
                if ($now('smtp_secure') === 'none' && $now('smtp_user') !== '') $bad['smtp_secure'] = 'Encryption is required to sign in.';
                if (($now('smtp_secure') !== 'none') && !Safe::works()) $bad['mail_how'] = 'openssl is missing on this server.';
            }
        }
        $this->check($bad);
        // an old password must not go to a new server
        if (isset($new['smtp_host']) && $new['smtp_host'] !== $s->get('smtp_host') && !isset($new['smtp_password'])) $new['smtp_password'] = '';
        $log = [];
        $this->db->tx(function () use ($new, $s, $mail, &$log) {
            foreach ($new as $k => $v) {
                if ($k === 'smtp_password') $v = $this->app->safe->shut($v);
                if ($v === $s->get($k)) continue;
                $log[$k] = in_array($k, ['rules', 'privacy', 'smtp_password'], true) ? 'changed' : mb_substr($s->get($k), 0, 100) . ' > ' . mb_substr($v, 0, 100);
                $s->set($k, $v);
            }
            if (array_intersect_key($log, $mail + ['smtp_password' => 1])) {
                $s->set('mail_works', '0');
                $s->set('alert_mails_why', '');
                $s->set('alert_mails_due', '0');
                $this->db->delete('tickets', ['kind' => 'mailtest']);   // a link from the old way of sending proves nothing about the new one
                if ($s->get('join') === 'mail') { $s->set('join', 'open'); $log['join'] = 'mail > open'; }
            }
        });
        if (self::on($in, 'setup')) $s->set('setup', 'done');
        $this->app->forget('mailer');
        if ($log) $this->log('settings.save', '', $log);
        return ['said' => isset($log['join']) && $mail ? 'Saved. Test email again. Until then new members are not asked to confirm.' : 'Saved.'] + $this->all(0, []);
    }

    /** A test mail to yourself. It is sent now and not later, so a mistake can be shown. */
    public function mail(int $id, array $in): array
    {
        $a = $this->app;
        if (!$a->limiter->hit('testmail|' . $this->me['id'], 10, 3600)) throw new HttpError(429, 'Too many test emails. Try again in an hour.');
        $link = full_url('/confirm', ['ticket' => $a->tickets->make('mailtest', $this->me['id'], 86400, $this->me['mail'])]);
        $sent = $a->mailer->send($this->me['mail'], 'Test email from ' . $a->settings->get('name'), "Open this link to finish the test:\n$link");
        $this->log('settings.mail', '', ['sent' => $sent ? 'yes' : 'no'] + ($sent ? [] : ['why' => $a->mailer->why]));
        if (!$sent) $this->check(['mail' => $a->mailer->why]);
        return ['said' => 'Test email sent to ' . $this->me['mail'] . '. Open the link in it.'];
    }
}
