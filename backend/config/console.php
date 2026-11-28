<?php

return [
    'commands' => [
        'qms:create-admin' => \app\command\CreateAdmin::class,
        'qms:quality-stat:build' => \app\command\BuildQualityStat::class,
    ],
];

