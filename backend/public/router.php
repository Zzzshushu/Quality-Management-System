<?php

$documentRoot = $_SERVER['DOCUMENT_ROOT'];
$staticPath = realpath($documentRoot . $_SERVER['SCRIPT_NAME']);
$storage = realpath($documentRoot . DIRECTORY_SEPARATOR . 'storage');
if ($staticPath !== false && $storage !== false
    && str_starts_with($staticPath, $storage . DIRECTORY_SEPARATOR)
) {
    http_response_code(404);
    return true;
}
if ($staticPath !== false && is_file($staticPath)) {
    return false;
}

$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';
require __DIR__ . '/index.php';
