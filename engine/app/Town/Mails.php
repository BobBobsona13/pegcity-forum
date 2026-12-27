<?php
namespace Town\Town;

use Town\Core\{App, Db};

/**
 * Mails about what the bell tells, for those who asked for them. There is no queue: what to send is worked out from the alerts nobody has looked at yet.
 * It runs after a page is out. Whoever opened that page has nothing to do with it, so nothing in here may ask who is signed in, only what the member who gets the mail may see.
 */
final class Mails
{
    /** How much time there is between two mails. */
    public const EVERY = ['soon' => 600, 'day' => 86400, 'week' => 604800];
    /** What is meant for one person, and not for everybody who follows something. */
    private const MINE = ['quote', 'name', 'tag', 'answer', 'review', 'shown', 'passed', 'refused'];
    private const WAIT = 600;         // whoever is in town gets the time to look at the bell first
    private const REST = 900;         // after trouble with the mail server
    private const LINES = 12;

    public function __construct(private App $app) {}

    /** Can people ask for mails at all? */
    public function offered(): bool { return $this->app->settings->get('alert_mails') === '1' && $this->app->settings->get('mail_works') === '1'; }

    public function due(): bool { return (int) $this->app->settings->get('alert_mails_due') <= now() && $this->offered() && $this->app->settings->get('closed') === ''; }

    /** Where somebody starts who asks for mails now: nothing old comes. */
    public static function start(): int { return now() - self::WAIT; }

    /** The key in the link that stops the mails. It belongs to one address, so nobody who had it before can use it. */
    public function key(array $m): string { return substr($this->app->seal("mails|$m[id]|$m[mail_key]"), 0, 40); }

    /** Sends the next few. Only once at a time, and at most once a minute. */
    public function run(): void
    {
        $a = $this->app;
        $s = $a->settings;
        $lock = @fopen("{$a->config['data']}/mails.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;
        try {
            $s->forget();
            if (!$this->due()) return;
            $s->set('alert_mails_due', (string) (now() + 60));
            patient(120);
            $hour = max(1, (int) $s->get('alert_mails_hour', '200'));
            $most = min(30, max(5, intdiv($hour, 50)));
            $end = microtime(true) + 20;
            foreach ($this->next($most * 3) as $m) {
                if ($most < 1 || microtime(true) > $end) return;
                // nobody is tried again and again
                if (!$a->limiter->hit("alertmail|$m[id]", 1, self::WAIT)) continue;
                $rest = 0;
                if ($this->one($m, $hour, $rest)) $most--;
                if ($rest) { $s->set('alert_mails_due', (string) (now() + $rest)); return; }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<array> people for whom there may be something. In no order, so one bad address never stands in front of all the others */
    private function next(int $n): array
    {
        $until = now() - self::WAIT;
        $when = $args = [];
        foreach (self::EVERY as $k => $s) { $when[] = '(m.mails = ? AND m.mailed_at <= ?)'; array_push($args, $k, $until - $s); }
        return $this->app->db->all("SELECT m.* FROM {members} m WHERE m.state = 'active' AND m.mail_sure > 0 AND (" . implode(' OR ', $when) . ') AND ('
            . 'EXISTS (SELECT 1 FROM {alerts} a WHERE a.member = m.id AND a.seen_at = 0 AND a.since > m.mailed_at AND a.since <= ? AND (m.mails_for = \'all\' OR a.kind IN ' . Db::in(self::MINE) . ')) OR '
            . 'EXISTS (SELECT 1 FROM {talk_people} p JOIN {letters} x ON x.talk = p.talk WHERE p.member = m.id AND p.left_at = 0 AND x.id > p.seen AND x.member <> p.member AND x.made > m.mailed_at AND x.made <= ?)'
            . ') ORDER BY ' . ($this->app->db->lite ? 'RANDOM()' : 'RAND()') . ' LIMIT ?', [...$args, $until, ...self::MINE, $until, $n]);
    }

    /** One mail to one member. @param int $rest how long to leave the mail server alone after this */
    private function one(array $m, int $hour, int &$rest): bool
    {
        $a = $this->app;
        $until = now() - self::WAIT;
        // marked before the mail goes out, so two servers never send the same one. The mark also stays when there is nothing left to tell
        if ($a->db->update('members', ['mailed_at' => $until], ['id' => $m['id'], 'mailed_at' => $m['mailed_at'], 'mails' => $m['mails'], 'mail_key' => $m['mail_key']]) !== 1) return false;
        if (!$a->rights->can($m, 'town.enter')) return false;
        $talks = $a->letters->news($m, $m['mailed_at'], $until);
        [$list, $n] = $a->alerts->news($m, $m['mailed_at'], $until, $m['mails_for'] === 'me' ? self::MINE : [], self::LINES);
        $n += count($talks);
        if (!$n) return false;
        $back = fn () => $a->db->update('members', ['mailed_at' => $m['mailed_at']], ['id' => $m['id'], 'mailed_at' => $until]);
        if (!$a->limiter->hit('alertmails', $hour, 3600)) { $back(); $rest = self::WAIT; return false; }
        [$subject, $text, $stop] = $this->write($m, $talks, $list, $n);
        if ($a->mailer->send($m['mail'], $subject, $text, ['List-Unsubscribe' => "<$stop>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'])) {
            $a->settings->set('alert_mails_ok', (string) now());
            if ($a->settings->get('alert_mails_why') !== '') $a->settings->set('alert_mails_why', '');
            return true;
        }
        $back();
        $fault = $a->mailer->fault;
        // an address only counts as wrong when the same server took another mail lately. A server that takes nothing says the same words
        if ($fault === 'address' && (int) $a->settings->get('alert_mails_ok') > now() - 86400) $a->db->update('members', ['mail_sure' => 0], ['id' => $m['id'], 'mail_key' => $m['mail_key']]);
        elseif ($fault !== 'later') { $a->settings->set('alert_mails_why', mb_substr($a->mailer->why, 0, 250)); $rest = self::REST; }
        return false;
    }

    /** Titles and names only, never what somebody wrote. @return array{string,string,string} subject, text, and the address that stops the mails */
    private function write(array $m, array $talks, array $list, int $n): array
    {
        $town = $this->app->settings->get('name');
        $say = [];
        foreach ($talks as $t) $say[] = [$t['n'] > 1 ? many($t['n'], 'new message', 'new messages') . " in \"$t[title]\"" : "New message from $t[name]: \"$t[title]\"", "/letters/$t[id]"];
        foreach ($list as $a) $say[] = [html_entity_decode(strip_tags(Alerts::says($a)), ENT_QUOTES | ENT_HTML5, 'UTF-8'), Alerts::leads($a)];
        $say = array_slice($say, 0, self::LINES);
        $stop = full_url("/mails/stop/$m[id]/" . $this->key($m));
        $text = "Hello $m[name],\n\nNew on $town:\n\n" . implode("\n\n", array_map(fn ($s) => $s[0] . "\n" . full_url($s[1]), $say));
        if ($n > count($say)) $text .= "\n\nAnd " . many($n - count($say), 'more alert', 'more alerts') . ":\n" . full_url('/alerts');
        $text .= "\n\n\nChange these emails:\n" . full_url('/account/choices') . "\n\nUnsubscribe:\n$stop";
        return [$n === 1 ? $say[0][0] : many($n, 'new alert', 'new alerts') . " on $town", $text, $stop];
    }
}
