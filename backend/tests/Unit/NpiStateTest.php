<?php

namespace tests\Unit;

use app\service\NpiState;
use PHPUnit\Framework\TestCase;

class NpiStateTest extends TestCase
{
    public function testStagesMoveForwardOneStepAtATime(): void
    {
        self::assertTrue(NpiState::canMoveStage('EV', 'EV'));
        self::assertTrue(NpiState::canMoveStage('EV', 'DV'));
        self::assertTrue(NpiState::canMoveStage('DV', 'PV'));
        self::assertTrue(NpiState::canMoveStage('PV', 'MP'));
        self::assertFalse(NpiState::canMoveStage('EV', 'PV'));
        self::assertFalse(NpiState::canMoveStage('MP', 'PV'));
    }

    public function testNextStageAndFinalStage(): void
    {
        self::assertSame('DV', NpiState::nextStage('EV'));
        self::assertSame('MP', NpiState::nextStage('PV'));
        self::assertNull(NpiState::nextStage('MP'));
        self::assertTrue(NpiState::isFinalStage('MP'));
        self::assertFalse(NpiState::isFinalStage('PV'));
    }
}
