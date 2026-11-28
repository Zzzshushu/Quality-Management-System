<?php

namespace app\service;

final class EightDState
{
    public const IN_PROGRESS = 1;
    public const REVIEWING = 2;
    public const CLOSED = 3;

    public static function canSave(int $status): bool
    {
        return in_array($status, [self::IN_PROGRESS, self::REVIEWING], true);
    }

    public static function canSubmit(int $current, int $target): bool
    {
        return ($current === self::IN_PROGRESS && $target === self::REVIEWING)
            || ($current === self::REVIEWING && $target === self::CLOSED);
    }

    public static function requiredFields(int $target, array $row): array
    {
        $fields = $target === self::CLOSED
            ? ['d1_team', 'd2_problem', 'd3_containment', 'd4_root_cause', 'd5_corrective', 'd6_implement', 'd7_prevent', 'd8_close']
            : ['d1_team', 'd2_problem', 'd3_containment', 'd4_root_cause', 'd5_corrective', 'd6_implement', 'd7_prevent'];
        $missing = [];
        foreach ($fields as $field) {
            if (trim((string) ($row[$field] ?? '')) === '') {
                $missing[] = strtoupper(substr($field, 0, 2));
            }
        }

        return $missing;
    }
}
