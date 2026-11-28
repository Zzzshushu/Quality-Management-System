<?php

namespace tests\Unit;

use app\service\EquipmentState;
use PHPUnit\Framework\TestCase;

class EquipmentStateTest extends TestCase
{
    public function testCalibrationRecalculatesNextDate(): void
    {
        self::assertSame('2026-01-31', EquipmentState::nextCalibrateDate('2026-01-01', 30));
        self::assertSame('2026-03-02', EquipmentState::nextCalibrateDate('2026-01-31', 30));
    }

    public function testDueStatusSupportsOverdueSoonNormalAndDisabled(): void
    {
        $today = new \DateTimeImmutable('today');
        self::assertSame('OVERDUE', EquipmentState::dueStatus($today->modify('-1 day')->format('Y-m-d'), EquipmentState::NORMAL));
        self::assertSame('DUE_SOON', EquipmentState::dueStatus($today->modify('+10 days')->format('Y-m-d'), EquipmentState::NORMAL));
        self::assertSame('NORMAL', EquipmentState::dueStatus($today->modify('+60 days')->format('Y-m-d'), EquipmentState::NORMAL));
        self::assertSame('DISABLED', EquipmentState::dueStatus($today->modify('+10 days')->format('Y-m-d'), EquipmentState::DISABLED));
        self::assertFalse(EquipmentState::canCalibrate(EquipmentState::DISABLED));
        self::assertTrue(EquipmentState::canCalibrate(EquipmentState::DUE));
    }
}
