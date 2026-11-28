<?php

return [
    'commands' => [
        'qms:create-admin' => \app\command\CreateAdmin::class,
        'qms:report:export' => \app\command\ExportReport::class,
        'qms:quality-stat:build' => \app\command\BuildQualityStat::class,
    ],
];

