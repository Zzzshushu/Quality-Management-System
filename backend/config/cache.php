<?php

return [
    'default' => env('CACHE_DRIVER', 'file'),
    'stores' => [
        'file' => [
            'type' => 'File',
            'path' => '',
            'prefix' => 'qms_',
            'expire' => 0,
            'tag_prefix' => 'tag_',
        ],
    ],
];

