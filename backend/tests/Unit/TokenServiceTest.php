<?php

namespace tests\Unit;

use app\exception\BusinessException;
use app\service\TokenService;
use PHPUnit\Framework\TestCase;

class TokenServiceTest extends TestCase
{
    public function testCreatesAndDecodesToken(): void
    {
        $service = new TokenService();
        $issued = $service->create(7);
        $payload = $service->decode($issued['token']);

        self::assertSame(7, (int) $payload['uid']);
        self::assertArrayHasKey('jti', $payload);
        self::assertArrayHasKey('iat_ms', $payload);
        self::assertGreaterThan(time(), (int) $payload['exp']);
    }

    public function testRevokedTokenCannotBeDecodedAgain(): void
    {
        $service = new TokenService();
        $issued = $service->create(8);
        $payload = $service->decode($issued['token']);

        $service->revoke($payload);

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(401);
        $service->decode($issued['token']);
    }
}
