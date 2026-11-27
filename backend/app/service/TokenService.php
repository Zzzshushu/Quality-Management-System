<?php

namespace app\service;

use app\exception\BusinessException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use think\facade\Cache;

class TokenService
{
    private string $secret;
    private int $ttl;

    public function __construct()
    {
        $this->secret = (string) config('app.jwt_secret');
        $this->ttl = (int) config('app.jwt_ttl', 7200);

        if (strlen($this->secret) < 32) {
            throw new BusinessException(500, 'JWT_SECRET 未配置或长度不足 32 位');
        }
    }

    public function create(int $userId): array
    {
        $now = time();
        $expiresAt = $now + $this->ttl;
        $payload = [
            'iss' => (string) config('app.jwt_issuer', 'qms'),
            'iat' => $now,
            'iat_ms' => (int) round(microtime(true) * 1000),
            'nbf' => $now,
            'exp' => $expiresAt,
            'uid' => $userId,
            'jti' => bin2hex(random_bytes(16)),
        ];

        return [
            'token' => JWT::encode($payload, $this->secret, 'HS256'),
            'expires_in' => $this->ttl,
            'expires_at' => $expiresAt,
            'payload' => $payload,
        ];
    }

    public function decode(string $token): array
    {
        try {
            $payload = (array) JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (ExpiredException) {
            throw new BusinessException(401, 'Token 已过期');
        } catch (\Throwable) {
            throw new BusinessException(401, 'Token 无效');
        }

        $jti = (string) ($payload['jti'] ?? '');
        if ($jti !== '' && Cache::has('jwt:blacklist:' . $jti)) {
            throw new BusinessException(401, 'Token 已失效');
        }

        $userId = (int) ($payload['uid'] ?? 0);
        $revokedAtMs = (int) Cache::get('jwt:user-revoked:' . $userId, 0);
        if ($revokedAtMs > 0 && (int) ($payload['iat_ms'] ?? 0) < $revokedAtMs) {
            throw new BusinessException(401, 'Token 已失效，请重新登录');
        }

        return $payload;
    }

    public function revokeForUser(int $userId): void
    {
        Cache::set('jwt:user-revoked:' . $userId, (int) round(microtime(true) * 1000));
    }

    public function revoke(array $payload): void
    {
        $jti = (string) ($payload['jti'] ?? '');
        $expiresAt = (int) ($payload['exp'] ?? time());
        $ttl = max(1, $expiresAt - time());

        if ($jti !== '') {
            Cache::set('jwt:blacklist:' . $jti, 1, $ttl);
        }
    }
}

