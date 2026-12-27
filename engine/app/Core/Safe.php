<?php
namespace Town\Core;

/** Keeps a password we need again, such as the one of the mail server. Only readable with the secret from config.php. */
final class Safe
{
    public function __construct(private string $secret) {}

    public static function works(): bool { return function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true); }

    private function key(): string { return hash_hmac('sha256', 'safe', $this->secret, true); }

    public function shut(string $text): string
    {
        if ($text === '') return '';
        $iv = random_bytes(12);
        $x = openssl_encrypt($text, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $x);
    }

    /** '' when it was never kept, or when it was changed or kept under another secret. */
    public function open(string $box): string
    {
        $x = (string) base64_decode($box, true);
        if (strlen($x) < 29 || !self::works()) return '';
        return (string) openssl_decrypt(substr($x, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($x, 0, 12), substr($x, 12, 16));
    }
}
