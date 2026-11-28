<?php

namespace tests\Unit;

use app\service\AlertService;
use PHPUnit\Framework\TestCase;

class AlertServiceTest extends TestCase
{
    public function testUnconfiguredWebhookDoesNotPretendToSend(): void
    {
        $result = (new AlertService())->send('test', 'message', '');
        self::assertFalse($result['sent']);
        self::assertStringContainsString('not configured', $result['reason']);
    }

    public function testThresholdsTriggerAlerts(): void
    {
        $result = (new AlertService())->checkThresholds([
            'error_rate' => 2.5,
            'disk_usage' => 85,
            'slow_queries' => 2,
            'health_failures' => 2,
            'fpm_queue' => 1,
        ], '');

        self::assertTrue($result['triggered']);
        self::assertCount(5, $result['alerts']);
        self::assertFalse($result['sent']);
    }

    public function testHealthyMetricsDoNotTrigger(): void
    {
        $result = (new AlertService())->checkThresholds([
            'error_rate' => 0,
            'disk_usage' => 50,
            'slow_queries' => 0,
            'health_failures' => 0,
            'fpm_queue' => 0,
        ], '');

        self::assertFalse($result['triggered']);
        self::assertSame([], $result['alerts']);
    }
}
