<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\StandardValueValidator;
use PHPUnit\Framework\TestCase;

class StandardValueValidatorTest extends TestCase
{
    public function testAcceptsDecimalWithinSchemaPrecision(): void
    {
        self::assertSame('-12345678901234.1234', StandardValueValidator::decimal('-12345678901234.1234', 'LSL'));
        self::assertNull(StandardValueValidator::decimal('', 'USL'));
    }

    public function testRejectsExcessDecimalPlaces(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        StandardValueValidator::decimal('1.23456', 'Target');
    }

    public function testAcceptsOrderedBounds(): void
    {
        StandardValueValidator::assertBounds('9.5000', '10.5000');
        self::assertTrue(true);
    }

    public function testRejectsLowerLimitAboveUpperLimit(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        StandardValueValidator::assertBounds('10.5000', '10.0000');
    }
}
