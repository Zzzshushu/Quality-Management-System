<?php

return [
    'default' => 'file',
    'channels' => [
        'file' => [
            'type' => 'File',
            'path' => '',
            'single' => false,
            'apart_level' => [],
            'max_files' => 90,
            'json' => false,
            'processor' => null,
            'close' => false,
            'format' => '[%s][%s] %s',
        ],
    ],
];
