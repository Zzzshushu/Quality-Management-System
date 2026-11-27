<?php

$root = dirname(__DIR__);
$directories = ['app', 'config', 'route'];
$failed = false;

foreach ($directories as $directory) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . DIRECTORY_SEPARATOR . $directory)
    );

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $command = sprintf('"%s" -l "%s"', PHP_BINARY, $file->getPathname());
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            $failed = true;
            echo implode(PHP_EOL, $output), PHP_EOL;
        }
        $output = [];
    }
}

if ($failed) {
    exit(1);
}

echo "PHP syntax check passed.", PHP_EOL;