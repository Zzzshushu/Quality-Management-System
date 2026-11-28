<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\PasswordPolicy;
use PHPUnit\Framework\TestCase;

class PasswordPolicyTest extends TestCase
{
    public function testAcceptsStrongPassword(): void
    {
        PasswordPolicy::assert('StrongPass123');
        self::assertTrue(true);
    }

    public function testRejectsShortPassword(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        PasswordPolicy::assert('A1short');
    }

    public function testRequiresLetterAndDigit(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(422);
        PasswordPolicy::assert('OnlyLettersHere');
    }
}
