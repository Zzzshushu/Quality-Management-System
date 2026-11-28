<?php

return [
    'commands' => [
        'qms:create-admin' => \app\command\CreateAdmin::class,
        'qms:report:export' => \app\command\ExportReport::class,
        'qms:quality-stat:build' => \app\command\BuildQualityStat::class,
        'qms:release:check' => \app\command\ReleaseCheck::class,
        'qms:database:backup' => \app\command\BackupDatabase::class,
    ],
];

