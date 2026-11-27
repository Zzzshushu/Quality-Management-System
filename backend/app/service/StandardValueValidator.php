<?php

namespace app\service;

use app\exception\BusinessException;

final class StandardValueValidator
{
    public static function decimal(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = trim((string) $value);
        if (!preg_match('/^-?\d{1,14}(?:\.\d{1,4})?$/', $text)) {
            throw new BusinessException(422, $label . '必须是最多 14 位整数、4 位小数的数字');
        }

        return $text;
    }

    public static function assertBounds(?string $lsl, ?string $usl): void
    {
        if ($lsl !== null && $usl !== null && bccomp($lsl, $usl, 4) > 0) {
            throw new BusinessException(422, '规格下限 LSL 不能大于上限 USL');
        }
    }
}
