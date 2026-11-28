<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\NcrState;
use PHPUnit\Framework\TestCase;

class NcrStateTest extends TestCase
{
    public function testMrbCanBeSubmittedOnlyBeforeClosure(): void
    {
        self::assertTrue(NcrState::canSubmitMrb(NcrState::PENDING));
        self::assertTrue(NcrState::canSubmitMrb(NcrState::REVIEWING));
        self::assertFalse(NcrState::canSubmitMrb(NcrState::DISPOSED));
        self::assertFalse(NcrState::canSubmitMrb(NcrState::CLOSED));
    }

    public function testDispositionCanBeExecutedOrClosedFromReviewedStates(): void
    {
        self::assertTrue(NcrState::canDispose(NcrState::REVIEWING));
        self::assertTrue(NcrState::canDispose(NcrState::DISPOSED));
        self::assertFalse(NcrState::canDispose(NcrState::PENDING));
        self::assertFalse(NcrState::canDispose(NcrState::CLOSED));
        self::assertSame(NcrState::DISPOSED, NcrState::disposalStatus(false));
        self::assertSame(NcrState::CLOSED, NcrState::disposalStatus(true));
    }

    public function testOnlyFiveDocumentedDispositionsAreAccepted(): void
    {
        foreach ([1, 2, 3, 4, 5] as $value) {
            NcrState::assertDisposition($value);
            self::assertTrue(true);
        }

        try {
            NcrState::assertDisposition(0);
            self::fail('Invalid disposition should be rejected');
        } catch (BusinessException $exception) {
            self::assertSame(422, $exception->getCode());
        }
    }
}
