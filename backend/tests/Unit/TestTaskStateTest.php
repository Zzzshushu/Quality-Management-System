<?php

namespace tests\Unit;

use app\service\TestTaskState;
use PHPUnit\Framework\TestCase;

class TestTaskStateTest extends TestCase
{
    public function testOnlyPendingOrTestingTaskCanBeFinished(): void
    {
        self::assertTrue(TestTaskState::canFinish(TestTaskState::PENDING));
        self::assertTrue(TestTaskState::canFinish(TestTaskState::TESTING));
        self::assertFalse(TestTaskState::canFinish(TestTaskState::FINISHED));
    }
}
