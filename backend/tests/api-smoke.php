<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$username = getenv('SMOKE_USERNAME');
$password = getenv('SMOKE_PASSWORD');

if (!$username || !$password) {
    fwrite(STDERR, "SMOKE_USERNAME and SMOKE_PASSWORD are required.\n");
    exit(2);
}

function request(string $method, string $url, ?array $json = null, ?string $token = null): array
{
    $headers = ['Accept: application/json'];
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);

    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
    }

    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($body === false || $error !== '') {
        throw new RuntimeException($error ?: 'HTTP request failed');
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException("Invalid JSON response, HTTP $status: $body");
    }

    return [$status, $decoded];
}

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

[, $unauthorized] = request('GET', "$base/api/user/info");
$assert(($unauthorized['code'] ?? null) === 401, 'Unauthenticated request must return 401');

[, $login] = request('POST', "$base/api/login", [
    'username' => $username,
    'password' => $password,
]);
$assert(($login['code'] ?? null) === 0, 'Login failed');
$token = $login['data']['token'] ?? '';

[, $info] = request('GET', "$base/api/user/info", null, $token);
$assert(($info['code'] ?? null) === 0, 'User info failed');
$assert(is_array($info['data']['permissions'] ?? null), 'Permissions are missing');

[, $tree] = request('GET', "$base/api/permission/tree", null, $token);
$assert(($tree['code'] ?? null) === 0, 'Permission tree failed');

[, $dict] = request('GET', "$base/api/dict/item/list?dict_code=inspection_type", null, $token);
$assert(($dict['code'] ?? null) === 0 && count($dict['data']) === 6, 'Dictionary lookup failed');

[, $firstCode] = request('GET', "$base/api/code/next?rule_code=IQC", null, $token);
[, $secondCode] = request('GET', "$base/api/code/next?rule_code=IQC", null, $token);
$assert(($firstCode['code'] ?? null) === 0, 'First code generation failed');
$assert(($secondCode['code'] ?? null) === 0, 'Second code generation failed');

[, $logout] = request('POST', "$base/api/logout", null, $token);
$assert(($logout['code'] ?? null) === 0, 'Logout failed');

[, $revoked] = request('GET', "$base/api/user/info", null, $token);
$assert(($revoked['code'] ?? null) === 401, 'Revoked token must return 401');

echo "API smoke test passed: {$assertions} assertions.\n";
