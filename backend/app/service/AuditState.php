<?php

namespace app\service;

final class AuditState
{
    public const PLANNED = 1;
    public const IN_PROGRESS = 2;
    public const COMPLETED = 3;

    public const TYPES = ['内部', '客户', '第三方'];

    public static function canTransition(int $from, int $to): bool
    {
        return match ($from) {
            self::PLANNED => $to === self::IN_PROGRESS,
            self::IN_PROGRESS => $to === self::COMPLETED,
            default => false,
        };
    }
}
