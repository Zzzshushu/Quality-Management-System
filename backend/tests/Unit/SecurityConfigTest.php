<?php

namespace tests\Unit;

use PHPUnit\Framework\TestCase;

class SecurityConfigTest extends TestCase
{
    public function testCorsUsesExplicitOriginsAndRateLimitDefaults(): void
    {
        $origins = config('security.cors.allowed_origins');
        self::assertIsArray($origins);
        self::assertNotEmpty($origins);
        self::assertNotContains('*', $origins);

        self::assertTrue((bool) config('security.rate_limit.enabled'));
        self::assertSame(30, (int) config('security.rate_limit.login_limit'));
        self::assertContains('api/health', config('security.rate_limit.exclude_paths'));
    }

    public function testApplicationLogRetentionMatchesRequirements(): void
    {
        self::assertSame(90, (int) config('log.channels.file.max_files'));
    }
}
