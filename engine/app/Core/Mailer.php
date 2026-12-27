<?php
namespace Town\Core;

/** Short plain-text mails. How: "mail" uses the server's own mail, "smtp" a mail account, "file" writes them to the data folder. */
final class Mailer
{
    /** What went wrong with the last mail, for the person who set it up. */
    public string $why = '';
    /** Whose fault that was: "address" of the receiver, "server", or "later" when only this mail has to wait. */
    public string $fault = '';

    /** @param array{host?:string,port?:int,secure?:string,user?:string,password?:string} $smtp */
    public function __construct(private string $how, private string $from, private string $name, private string $folder, private array $smtp = [], private string $address = '') {}

    /** @param array<string,string> $more other lines for the head of the mail */
    public function send(string $to, string $subject, string $text, array $more = []): bool
    {
        $line = fn (string $s) => trim(preg_replace('/[\r\n\0]+/', ' ', $s));
        [$to, $from, $subject] = [$line($to), $line($this->from), $line($subject)];
        $more = array_map($line, $more);
        $this->why = $this->fault = '';
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) { $this->why = 'Invalid email address.'; $this->fault = filter_var($from, FILTER_VALIDATE_EMAIL) ? 'address' : 'server'; return false; }
        $this->fault = 'server';
        $word = fn (string $s) => preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
        if ($this->how === 'file') {
            @mkdir("$this->folder/mail", 0770, true);
            return file_put_contents("$this->folder/mail/" . sprintf('%.6f', microtime(true)) . '.txt', "To: $to\nSubject: $subject\n" . implode('', array_map(fn ($k) => "$k: $more[$k]\n", array_keys($more))) . "\n$text\n") !== false;
        }
        $head = ['From' => '"' . $word(str_replace(['"', '\\'], '', $line($this->name))) . "\" <$from>", 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=utf-8', 'Content-Transfer-Encoding' => 'base64', 'Auto-Submitted' => 'auto-generated'] + $more;
        $body = chunk_split(base64_encode($text));
        if (!function_exists($this->how === 'smtp' ? 'stream_socket_client' : 'mail')) { $this->why = $this->how === 'smtp' ? 'This host blocks PHP from connecting to mail servers.' : 'PHP mail is disabled on this host. Use SMTP instead.'; return false; }
        if ($this->how !== 'smtp') return @mail($to, $word($subject), $body, $head) ?: !($this->why = 'The server rejected the email. Use SMTP, or ask your host about PHP mail.');
        $host = parse_url($this->address, PHP_URL_HOST) ?: 'localhost';
        $head = ['Date' => gmdate('D, d M Y H:i:s') . ' +0000', 'To' => "<$to>", 'Subject' => $word($subject), 'Message-ID' => '<' . bin2hex(random_bytes(12)) . "@$host>"] + $head;
        $all = '';
        foreach ($head as $k => $v) $all .= "$k: $v\r\n";
        try {
            $this->talk($host, $from, $to, "$all\r\n$body");
            return true;
        } catch (\RuntimeException $e) {
            $this->why = $e->getMessage();
            return false;
        }
    }

    private function talk(string $me, string $from, string $to, string $mail): void
    {
        $s = $this->smtp;
        $secure = $s['secure'] ?? 'tls';
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $s['host'], 'SNI_enabled' => true]]);
        $c = @stream_socket_client(($secure === 'tls' ? 'tls://' : 'tcp://') . "$s[host]:$s[port]", $no, $err, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$c) throw new \RuntimeException('The mail server ' . ($secure === 'tls' && !$no ? 'has no valid certificate.' : 'does not respond at this address and port.'));
        stream_set_timeout($c, 10);
        $hear = function (array $want, string $no) use ($c): string {
            $all = '';
            do {
                $l = fgets($c, 1024);
                if ($l === false) throw new \RuntimeException('The mail server stopped responding.');
                $all .= $l;
            } while (isset($l[3]) && $l[3] === '-' && strlen($all) < 20000);
            if (!in_array((int) substr($l, 0, 3), $want, true)) throw new \RuntimeException("$no Response: " . mb_substr(trim(preg_replace('/[^\x20-\x7e]+/', ' ', $l)), 0, 160), (int) substr($l, 0, 3));
            return $all;
        };
        $say = function (string $line, array $want, string $no) use ($c, $hear): string { @fwrite($c, "$line\r\n"); return $hear($want, $no); };
        try {
            $hear([220], 'The mail server refused the connection.');
            $can = $say("EHLO $me", [250], 'The mail server refused the connection.');
            if ($secure === 'starttls') {
                $say('STARTTLS', [220], 'The mail server does not support STARTTLS. Try TLS.');
                if (!@stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new \RuntimeException('The mail server has no valid certificate.');
                $can = $say("EHLO $me", [250], 'The mail server refused the connection.');
            }
            if (($s['user'] ?? '') !== '') {
                if ($secure === 'none') throw new \RuntimeException('Encryption is required to sign in.');
                $bad = 'Wrong username or password.';
                if (preg_match('/^250.AUTH[ =].*\bPLAIN\b/mi', $can)) $say('AUTH PLAIN ' . base64_encode("\0$s[user]\0$s[password]"), [235], $bad);
                else { $say('AUTH LOGIN', [334], $bad); $say(base64_encode($s['user']), [334], $bad); $say(base64_encode($s['password']), [235], $bad); }
            }
            $say("MAIL FROM:<$from>", [250], 'The mail server rejected the sender address.');
            try { $say("RCPT TO:<$to>", [250, 251], 'The mail server rejected the recipient.'); } catch (\RuntimeException $e) {
                if ($e->getCode()) $this->fault = $e->getCode() >= 500 ? 'address' : 'later';
                throw $e;
            }
            $this->fault = 'later';
            $say('DATA', [354], 'The mail server rejected the email.');
            $say(preg_replace('/^\./m', '..', rtrim($mail)) . "\r\n.", [250], 'The mail server rejected the email.');
            @fwrite($c, "QUIT\r\n");
        } finally {
            fclose($c);
        }
    }
}
