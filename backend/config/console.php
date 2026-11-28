<?php

return [
    'commands' => [
        'qms:create-admin' => \app\command\CreateAdmin::class,
        'qms:report:export' => \app\command\ExportReport::class,
        'qms:quality-stat:build' => \app\command\BuildQualityStat::class,
        'qms:release:check' => \app\command\ReleaseCheck::class,
        'qms:database:backup' => \app\command\BackupDatabase::class,
        'qms:backup:attachments' => \app\command\BackupAttachments::class,
        'qms:backup:verify' => \app\command\VerifyBackup::class,
        'qms:alert:send' => \app\command\SendAlert::class,
        'qms:alert:check' => \app\command\CheckAlerts::class,
    ],
];

