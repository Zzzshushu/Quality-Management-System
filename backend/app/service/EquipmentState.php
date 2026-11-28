<?php

namespace app\service;

use DateTimeImmutable;

final class EquipmentState
{
    public const NORMAL = 1;
    public const DUE = 2;
    public const DISABLED = 3;
    public const DUE_SOON_DAYS = 30;

    public static function canCalibrate(int $status): bool
    {
        return $status !== self::DISABLED;
    }

    public static function nextCalibrateDate(string $calibrateDate, int $cycleDays): string
    {
        return (new DateTimeImmutable($calibrateDate))->modify('+' . $cycleDays . ' days')->format('Y-m-d');
    }

    public static function dueStatus(?string $nextDate, int $status): string
    {
        if ($status === self::DISABLED) {
            return 'DISABLED';
        }
        if ($nextDate === null || $nextDate === '') {
            return 'UNSCHEDULED';
        }
        $days = (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($nextDate))->format('%r%a');
        if ($days < 0) {
            return 'OVERDUE';
        }

        return $days <= self::DUE_SOON_DAYS ? 'DUE_SOON' : 'NORMAL';
    }
}
