<?php
// PegCity, by Beyondchat Team. Every page starts here.
if (PHP_VERSION_ID < 80100) { http_response_code(500); exit('This server runs PHP ' . PHP_VERSION . '. PegCity needs PHP 8.1 or newer.'); }
foreach (array('mbstring', 'PDO') as $x) if (!extension_loaded($x)) { http_response_code(500); exit("This server has no $x. Enable it in PHP."); }
define('TOWN', '0.1.b7');
require __DIR__ . '/app/boot.php';
Town\Core\Kernel::serve(__DIR__);
