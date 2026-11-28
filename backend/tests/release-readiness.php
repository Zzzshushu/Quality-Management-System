<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;

function releaseRequest(
    string $method,
    string $path,
    ?string $origin = null,
    ?array $json = null
): array {
    global $base;
    $responseHeaders = [];
    $headers = ['Accept: application/json'];
    if ($origin !== null) {
        $headers[] = 'Origin: ' . $origin;
    }
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
    }

    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        },
    ]);
    if ($json !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
    }
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($raw === false || $error !== '') {
        throw new RuntimeException($error ?: 'HTTP request failed');
    }

    return [$status, $responseHeaders, json_decode((string) $raw, true)];
}

function releaseOk(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

[$healthStatus, $healthHeaders, $health] = releaseRequest('GET', '/api/health');
releaseOk($healthStatus === 200, 'health endpoint returns HTTP 200');
releaseOk(($health['code'] ?? -1) === 0, 'health endpoint reports ready');
releaseOk(!isset($healthHeaders['x-ratelimit-limit']), 'health endpoint bypasses request rate limit');

$allowedOrigin = 'http://127.0.0.1:5175';
[, $corsHeaders, $unauthorized] = releaseRequest('GET', '/api/user/info', $allowedOrigin);
releaseOk(($unauthorized['code'] ?? -1) === 401, 'CORS probe still enforces authentication');
releaseOk(
    ($corsHeaders['access-control-allow-origin'] ?? '') === $allowedOrigin,
    'allowed origin receives CORS response header'
);

[, $deniedHeaders] = releaseRequest('GET', '/api/user/info', 'https://evil.example');
releaseOk(!isset($deniedHeaders['access-control-allow-origin']), 'unknown origin receives no CORS response header');

[$preflightStatus, $preflightHeaders] = releaseRequest('OPTIONS', '/api/login', $allowedOrigin);
releaseOk($preflightStatus === 204, 'CORS preflight returns HTTP 204');
releaseOk(
    ($preflightHeaders['access-control-allow-origin'] ?? '') === $allowedOrigin,
    'CORS preflight returns the allowed origin'
);

[, $loginHeaders, $login] = releaseRequest('POST', '/api/login', null, [
    'username' => 'admin',
    'password' => 'Admin@123456',
]);
releaseOk(($login['code'] ?? -1) === 0, 'login works with security middleware enabled');
releaseOk(($loginHeaders['x-ratelimit-limit'] ?? '') === '30', 'login uses the dedicated rate-limit bucket');

echo "Release readiness test passed: {$assertions} assertions.\n";
