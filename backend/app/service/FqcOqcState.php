<?php

namespace app\service;

final class FqcOqcState
{
    public static function canJudge(int $status): bool
    {
        return in_array($status, [1, 2], true);
    }

    public static function requiresNcr(int $result): bool
    {
        return $result === 2;
    }

    public static function createsOqc(int $fqcResult): bool
    {
        return $fqcResult === 1;
    }

    public static function fqcAllowsOqc(int $fqcStatus, int $fqcResult): bool
    {
        return $fqcStatus === 3 && $fqcResult === 1;
    }

    public static function isReleased(string $type, int $result): bool
    {
        return strtoupper($type) === 'OQC' && $result === 1;
    }
}
