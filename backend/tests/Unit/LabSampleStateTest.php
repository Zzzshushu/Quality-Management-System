<?php

namespace tests\Unit;

use app\service\LabSampleState;
use PHPUnit\Framework\TestCase;

class LabSampleStateTest extends TestCase
{
    public function testOnlyCompletedAdmissionSampleCanBeAdmitted(): void
    {
        self::assertTrue(LabSampleState::canAdmit(LabSampleState::COMPLETED, LabSampleState::TYPE_ADMISSION));
        self::assertFalse(LabSampleState::canAdmit(LabSampleState::TESTING, LabSampleState::TYPE_ADMISSION));
        self::assertFalse(LabSampleState::canAdmit(LabSampleState::COMPLETED, LabSampleState::TYPE_TESTING));
        self::assertFalse(LabSampleState::canAdmit(LabSampleState::ADMITTED, LabSampleState::TYPE_ADMISSION));
    }

    public function testAllTasksFinishedCompletesSampleWithoutDowngradingAdmission(): void
    {
        self::assertSame(LabSampleState::COMPLETED, LabSampleState::statusAfterAllTasksDone(LabSampleState::PENDING));
        self::assertSame(LabSampleState::COMPLETED, LabSampleState::statusAfterAllTasksDone(LabSampleState::TESTING));
        self::assertSame(LabSampleState::ADMITTED, LabSampleState::statusAfterAllTasksDone(LabSampleState::ADMITTED));
    }
}
