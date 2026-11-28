<?php

namespace app\service;

final class SupplierQualityState
{
    public const QUALITY_WEIGHT = 0.5;
    public const DELIVER_WEIGHT = 0.3;
    public const SERVICE_WEIGHT = 0.2;

    public const GRADE_A = 'A';
    public const GRADE_B = 'B';
    public const GRADE_C = 'C';
    public const GRADE_D = 'D';

    public const IMPROVE_PENDING_REPLY = 1;
    public const IMPROVE_PENDING_VERIFY = 2;
    public const IMPROVE_CLOSED = 3;

    public const VERIFY_EFFECTIVE = 1;
    public const VERIFY_INVALID = 2;
    public const VERIFY_PENDING = 3;

    public const SOURCE_INCOMING = 'INCOMING';
    public const SOURCE_COMPLAINT = 'COMPLAINT';
    public const SOURCE_ASSESS = 'ASSESS';

    public static function totalScore(float $quality, float $deliver, float $service): float
    {
        return round(
            $quality * self::QUALITY_WEIGHT
            + $deliver * self::DELIVER_WEIGHT
            + $service * self::SERVICE_WEIGHT,
            2
        );
    }

    public static function grade(float $total): string
    {
        if ($total >= 90) {
            return self::GRADE_A;
        }
        if ($total >= 80) {
            return self::GRADE_B;
        }
        if ($total >= 70) {
            return self::GRADE_C;
        }

        return self::GRADE_D;
    }

    public static function isLowGrade(string $grade): bool
    {
        return strtoupper($grade) === self::GRADE_D;
    }

    public static function canReply(int $status): bool
    {
        return $status === self::IMPROVE_PENDING_REPLY;
    }

    public static function canVerify(int $status): bool
    {
        return $status === self::IMPROVE_PENDING_VERIFY;
    }

    public static function verificationCloses(int $verifyResult): bool
    {
        return $verifyResult === self::VERIFY_EFFECTIVE;
    }

    public static function sourceTypeLabel(string $sourceType): string
    {
        return [
            self::SOURCE_INCOMING => '来料不良',
            self::SOURCE_COMPLAINT => '客诉',
            self::SOURCE_ASSESS => '考核',
        ][strtoupper($sourceType)] ?? $sourceType;
    }
}
