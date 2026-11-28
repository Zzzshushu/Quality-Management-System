<?php

namespace app\service;

use think\facade\Db;
use Throwable;

class HealthService
{
    private const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'gd', 'bcmath', 'zip'];

    public function publicStatus(): array
    {
        $database = $this->checkDatabase();
        return [
            'status' => $database['ok'] ? 'ok' : 'degraded',
            'checks' => ['database' => $database['status']],
            'time' => date(DATE_ATOM),
        ];
    }

    public function inspect(): array
    {
        $checks = [
            $this->checkPhp(),
            $this->checkExtensions(),
            $this->checkDatabase(),
            $this->checkStorage(),
            $this->checkSecurity(),
        ];
        $healthy = true;
        foreach ($checks as $check) {
            $healthy = $healthy && $check['ok'];
        }

        return [
            'status' => $healthy ? 'ok' : 'fail',
            'checks' => $checks,
        ];
    }

    private function checkPhp(): array
    {
        $ok = PHP_VERSION_ID >= 80000;
        return $this->result(
            'php',
            $ok,
            $ok ? 'PHP ' . PHP_VERSION : 'PHP 8.0 or newer is required'
        );
    }

    private function checkExtensions(): array
    {
        $missing = array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            static fn (string $extension): bool => !extension_loaded($extension)
        ));
        return $this->result(
            'extensions',
            $missing === [],
            $missing === [] ? 'required extensions are loaded' : 'missing: ' . implode(', ', $missing)
        );
    }

    private function checkDatabase(): array
    {
        try {
            Db::query('SELECT 1');
            $tables = (int) $this->firstScalar(Db::query(
                'SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE()'
            ));
            $foreignKeys = (int) $this->firstScalar(Db::query(
                "SELECT COUNT(*) AS total FROM information_schema.table_constraints "
                . "WHERE constraint_schema = DATABASE() AND constraint_type = 'FOREIGN KEY'"
            ));
            $expectedTables = $this->expectedTableCount();
            $ok = $tables > 0 && $foreignKeys === 0
                && ($expectedTables === null || $tables === $expectedTables);

            return $this->result(
                'database',
                $ok,
                $ok
                    ? sprintf('connected; %d tables; no physical foreign keys', $tables)
                    : sprintf(
                        'schema mismatch; %d tables (expected %s); %d physical foreign keys',
                        $tables,
                        $expectedTables ?? 'at least 1',
                        $foreignKeys
                    ),
                [
                    'tables' => $tables,
                    'expected_tables' => $expectedTables,
                    'foreign_keys' => $foreignKeys,
                ]
            );
        } catch (Throwable $exception) {
            return $this->result('database', false, 'database unavailable: ' . $exception->getMessage());
        }
    }

    private function checkStorage(): array
    {
        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
        $directories = [
            $root . 'runtime',
            $root . 'public' . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'files',
            $root . 'storage' . DIRECTORY_SEPARATOR . 'report-exports',
        ];
        $failures = [];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                $failures[] = $directory . ' (missing)';
                continue;
            }
            $probe = $directory . DIRECTORY_SEPARATOR . '.qms-health-' . bin2hex(random_bytes(4));
            if (file_put_contents($probe, 'ok') === false) {
                $failures[] = $directory . ' (not writable)';
                continue;
            }
            @unlink($probe);
        }

        return $this->result(
            'storage',
            $failures === [],
            $failures === [] ? 'runtime and attachment directories are writable' : implode('; ', $failures)
        );
    }

    private function checkSecurity(): array
    {
        $issues = [];
        if (strlen((string) config('app.jwt_secret')) < 32) {
            $issues[] = 'JWT_SECRET must contain at least 32 characters';
        }
        if ((bool) config('app.app_debug')) {
            $issues[] = 'APP_DEBUG must be false';
        }
        $origins = (array) config('security.cors.allowed_origins', []);
        if ($origins === [] || in_array('*', $origins, true)) {
            $issues[] = 'CORS_ALLOWED_ORIGINS must be an explicit allowlist';
        }
        if (!(bool) config('security.rate_limit.enabled', true)) {
            $issues[] = 'RATE_LIMIT_ENABLED must be true';
        }

        return $this->result(
            'security',
            $issues === [],
            $issues === [] ? 'production security defaults are enabled' : implode('; ', $issues)
        );
    }

    private function expectedTableCount(): ?int
    {
        $schema = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'qms_schema.sql';
        if (!is_file($schema)) {
            return null;
        }
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?/i', (string) file_get_contents($schema), $matches);
        return count($matches[0]) ?: null;
    }

    private function firstScalar(array $rows): mixed
    {
        $first = $rows[0] ?? [];
        return is_array($first) ? ($first['total'] ?? 0) : 0;
    }

    private function result(string $name, bool $ok, string $message, array $details = []): array
    {
        return array_merge([
            'name' => $name,
            'ok' => $ok,
            'status' => $ok ? 'ok' : 'fail',
            'message' => $message,
        ], $details);
    }
}
