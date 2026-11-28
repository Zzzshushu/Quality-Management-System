<?php

namespace app\service;

final class LabSampleState
{
    public const PENDING = 1;
    public const TESTING = 2;
    public const COMPLETED = 3;
    public const ADMITTED = 4;

    public const TYPE_ADMISSION = 1;
    public const TYPE_TESTING = 2;

    public static function canAdmit(int $status, int $sampleType): bool
    {
        return $status === self::COMPLETED && $sampleType === self::TYPE_ADMISSION;
    }

    public static function statusAfterAllTasksDone(int $currentStatus): int
    {
        return $currentStatus === self::ADMITTED ? self::ADMITTED : self::COMPLETED;
    }
}
