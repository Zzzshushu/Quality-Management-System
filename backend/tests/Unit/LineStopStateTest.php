<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\LineStopState;
use PHPUnit\Framework\TestCase;

class LineStopStateTest extends TestCase
{
    public function testOnlyApprovedActiveStopCanResume(): void
    {
        self::assertTrue(LineStopState::canResume(['approve_status' => 2, 'status' => 1]));
        self::assertFalse(LineStopState::canResume(['approve_status' => 1, 'status' => 1]));
        self::assertFalse(LineStopState::canResume(['approve_status' => 2, 'status' => 2]));
    }

    public function testDurationRoundsUpToWholeMinutes(): void
    {
        self::assertSame(1, LineStopState::durationMinutes(
            '2026-11-28 10:00:00',
            '2026-11-28 10:00:01'
        ));
        self::assertSame(61, LineStopState::durationMinutes(
            '2026-11-28 10:00:00',
            '2026-11-28 11:00:01'
        ));
    }

    public function testApprovalDecisionUpdatesState(): void
    {
        self::assertSame(['approve_status' => 2], LineStopState::approvalUpdates(
            2,
            '2026-11-28 10:00:00',
            '2026-11-28 10:10:00'
        ));
        $rejected = LineStopState::approvalUpdates(3, '2026-11-28 10:00:00', '2026-11-28 10:10:00');
        self::assertSame(3, $rejected['approve_status']);
        self::assertSame(2, $rejected['status']);
        self::assertSame(10, $rejected['duration_min']);
    }

    public function testResumeTimeCannotPrecedeStopTime(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        LineStopState::durationMinutes('2026-11-28 10:10:00', '2026-11-28 10:00:00');
    }
}
