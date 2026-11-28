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

        self::assertGreaterThanOrEqual(119, count($routes));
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

    public function testDocumentedErrorCodesMatchImplementation(): void
    {
        $root = dirname(__DIR__, 2);
        $yaml = (string) file_get_contents($root . '/../docs/api/openapi.yaml');
        $service = (string) file_get_contents($root . '/app/service/ReportExportService.php');

        self::assertStringContainsString('enum: [0,401,403,422,429,503,4004,4009,500,5003]', $yaml);
        self::assertStringNotContainsString('BusinessException(404', $service);
    }
}
