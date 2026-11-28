<?php

$root = dirname(__DIR__);
$phpcs = $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phpcs';
$config = $root . DIRECTORY_SEPARATOR . 'phpcs.xml';

if (!is_file($phpcs)) {
    fwrite(STDERR, 'phpcs is not installed. Run composer install first.' . PHP_EOL);
    exit(2);
}

passthru(PHP_BINARY . ' ' . escapeshellarg($phpcs) . ' --standard=' . escapeshellarg($config), $exitCode);
exit($exitCode);
