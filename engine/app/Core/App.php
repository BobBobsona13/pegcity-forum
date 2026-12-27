<?php
namespace Town\Core;

use Town\Town\{Alerts, Blocks, Boards, Check, Clips, Files, Finds, Follows, Gallery, Hanging, Letters, Mails, Members, News, Photos, Presence, Prints, Profiles, Ranks, Recount, Sharing, Shots, StaffLog, Things, Tickets, Topics, Uploads, Waits, Writing};

/** Everything one page view needs, made when it is first asked for. */
final class App
{
    public static self $it;
    public static ?int $time = null;
    /** @var list<array{string,string,int}> */
    public array $cookies = [];
    /** The form was fine but its key was too old. */
    public bool $stale = false;
    private array $made = [];
    /** Somebody made up, or null for a guest. false: whoever is really here. */
    private array|null|false $guise = false;

    /** @param array<string,mixed>|null $config null while nothing is installed */
    public function __construct(public readonly string $root, public readonly ?array $config, public readonly Request $req)
    {
        self::$it = $this;
    }

    public function __get(string $n): mixed
    {
        return $this->made[$n] ??= match ($n) {
            'db' => Db::open($this->config['db']),
            'settings' => new Settings($this->db),
            'session' => new Session($this->db, $this->req),
            'rights' => new Rights($this->db),
            'limiter' => new Limiter($this->db),
            'csrf' => new Csrf($this->req, $this->config['secret'] ?? 'not installed', fn () => $this->config ? $this->session->fingerprint() : ''),
            'ranks' => new Ranks($this->db, $this->rights),
            'safe' => new Safe($this->config['secret']),
            'mailer' => $this->mailer(),
            'members' => new Members($this->db),
            'boards' => new Boards($this->db, $this->rights),
            'presence' => new Presence($this->db),
            'tickets' => new Tickets($this->db),
            'log' => new StaffLog($this->db),
            'markup' => new Markup($this->config['address'], function (array $names): array {
                $see = $this->can('members.see');
                return array_map(fn ($m) => [$m['id'], $see ? url(member_path($m)) : '', $m['id'] === ($this->me()['id'] ?? 0)], $this->members->named($names));
            }),
            'photos' => new Photos($this->config['data']),
            'profiles' => new Profiles($this->db, $this->members, $this->boards, $this->rights, $this->photos, $this->log, $this->ranks),
            'follows' => new Follows($this->db, $this->rights, $this->members),
            'alerts' => new Alerts($this->db, $this->boards, $this->rights, $this->markup),
            'mails' => new Mails($this),
            'letters' => new Letters($this->db, $this->rights, $this->members, $this->follows, $this->markup, $this->log, $this->clips),
            'finds' => new Finds($this->db, $this->settings, $this->boards, $this->rights, $this->members, $this->follows, $this->markup, $this->config['data']),
            'topics' => new Topics($this->db, $this->boards, $this->rights, $this->members),
            'writing' => new Writing($this->db, $this->boards, $this->rights, $this->topics, $this->log, $this->markup, $this->follows, $this->alerts, $this->finds, $this->clips, $this->check),
            'news' => new News($this->db, $this->settings, $this->boards, $this->rights, $this->topics, $this->members, $this->clips, $this->markup, $this->writing, $this->alerts, $this->log),
            'blocks' => new Blocks($this),
            'check' => new Check($this->db, $this->rights, $this->settings),
            'waits' => new Waits($this),
            'files' => new Files($this->config['data'], $this->settings),
            'shots' => new Shots($this->db, $this->config['data']),
            'prints' => new Prints($this->config['data']),
            'clips' => new Clips($this->db, $this->prints, $this->files, $this->uploads),
            'gallery' => new Gallery($this->db, $this->rights, $this->members, $this->follows, $this->settings, $this->check),
            'hanging' => new Hanging($this->db, $this->gallery, $this->rights, $this->prints, $this->uploads, $this->log, $this->markup, $this->follows, $this->alerts, $this->finds, $this->check),
            'recount' => new Recount($this),
            'uploads' => new Uploads($this->db, $this->files, $this->limiter),
            'things' => new Things($this->db, $this->rights, $this->members, $this->follows),
            'sharing' => new Sharing($this->db, $this->things, $this->rights, $this->uploads, $this->files, $this->shots, $this->log, $this->markup, $this->follows, $this->alerts, $this->finds, $this->check),
        };
    }

    private function mailer(): Mailer
    {
        $s = $this->settings;
        $smtp = ['host' => $s->get('smtp_host'), 'port' => (int) $s->get('smtp_port'), 'secure' => $s->get('smtp_secure', 'tls'), 'user' => $s->get('smtp_user'), 'password' => $this->safe->open($s->get('smtp_password'))];
        return new Mailer($this->config['mail'] === 'file' ? 'file' : $s->get('mail_how', 'mail'), $s->get('mail_from'), $s->get('name'), $this->config['data'], $smtp, $this->config['address']);
    }

    /** After the mail settings changed. */
    public function forget(string $what): void { unset($this->made[$what]); }

    /** Lets go of the database, because a long download does not need it and others do. */
    public function leave(): void { $this->made = []; }

    public function me(): ?array { return $this->guise === false ? ($this->config ? $this->session->member() : null) : $this->guise; }

    /** From here on this page is drawn for somebody else. Only for the look at a front page that is being arranged. */
    public function pose(?array $as): void { $this->guise = $as; }

    public function can(string $right, ?int $board = null): bool { return $this->rights->can($this->me(), $right, $board); }

    /** Closed for repairs, and this person does not work in the town hall. */
    public function shut(): bool { return $this->config && $this->settings->get('closed') !== '' && !$this->can('admin.enter'); }

    public function night(): bool { return ($this->req->cookie('town_light') ?: ($this->me()['light'] ?? 'day')) === 'night'; }

    /** Seals small values so nobody can forge them, such as who is looking around. */
    public function seal(string $s): string { return hash_hmac('sha256', $s, $this->config['secret']); }
}
