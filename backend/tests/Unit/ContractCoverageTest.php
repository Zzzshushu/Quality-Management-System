<?php

namespace tests\Unit;

use PHPUnit\Framework\TestCase;

class ContractCoverageTest extends TestCase
{
    public function testEveryRouteHasOpenApiPath(): void
    {
        $root = dirname(__DIR__, 2);
        $routeText = (string) file_get_contents($root . '/route/app.php');
        $yaml = (string) file_get_contents($root . '/../docs/api/openapi.yaml');
        preg_match_all("/Route::(?:get|post)\\('([^']+)'/", $routeText, $matches);
        $routes = $matches[1];

        self::assertGreaterThanOrEqual(117, count($routes));
        foreach ($routes as $route) {
            self::assertStringContainsString('/api/' . $route . ':', $yaml, 'Missing OpenAPI path: ' . $route);
        }
    }

    public function testWriteRoutesDeclarePermissionOrLoginOnlyAccess(): void
    {
        $root = dirname(__DIR__, 2);
        $routeText = (string) file_get_contents($root . '/route/app.php');
        self::assertStringContainsString("PermissionMiddleware::class, 'system:user:save'", $routeText);
        self::assertStringContainsString("PermissionMiddleware::class, 'base:supplier:save'", $routeText);
        self::assertStringContainsString("PermissionMiddleware::class, 'report:export'", $routeText);
    }
}
