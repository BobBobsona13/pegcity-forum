<?php
defined('TOWN') || exit;
spl_autoload_register(function (string $c) {
    if (str_starts_with($c, 'Town\\') && is_file($f = __DIR__ . '/' . strtr(substr($c, 5), '\\', '/') . '.php')) require $f;
});
require __DIR__ . '/helpers.php';
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');      // keeps passwords out of the error log
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (!(error_reporting() & $no)) return false;
    if ($no & (E_DEPRECATED | E_USER_DEPRECATED)) return true;
    throw new ErrorException($msg, 0, $no, $file, $line);
});
