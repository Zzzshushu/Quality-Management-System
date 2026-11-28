<?php

namespace tests\Unit;

use app\common\AuditSanitizer;
use PHPUnit\Framework\TestCase;

class AuditSanitizerTest extends TestCase
{
    public function testNestedCredentialsAndBinaryContentAreRedacted(): void
    {
        $result = AuditSanitizer::sanitize([
            'username' => 'admin',
            'password' => 'plain-text',
            'profile' => [
                'new_password' => 'another-secret',
                'display_name' => 'Admin',
            ],
            'attachment' => [
                'file_name' => 'report.pdf',
                'file_content' => 'binary-data',
            ],
            'meta' => (object) ['token' => 'secret-token'],
            'security' => [
                'password_confirmation' => 'repeat-secret',
                'client_secret' => 'client-secret',
                'base64' => 'encoded-payload',
            ],
        ]);

        self::assertSame('admin', $result['username']);
        self::assertSame('[REDACTED]', $result['password']);
        self::assertSame('[REDACTED]', $result['profile']['new_password']);
        self::assertSame('Admin', $result['profile']['display_name']);
        self::assertSame('report.pdf', $result['attachment']['file_name']);
        self::assertSame('[REDACTED]', $result['attachment']['file_content']);
        self::assertSame('[REDACTED]', $result['meta']);
        self::assertSame('[REDACTED]', $result['security']['password_confirmation']);
        self::assertSame('[REDACTED]', $result['security']['client_secret']);
        self::assertSame('[REDACTED]', $result['security']['base64']);
    }
}
