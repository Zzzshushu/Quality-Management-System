<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;

function api(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    $raw = curl_exec($curl);
    $error = curl_error($curl);
    curl_close($curl);
    if ($raw === false || $error !== '') {
        throw new RuntimeException($error ?: 'HTTP failed');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid JSON: ' . $raw);
    }
    return $decoded;
}

function ok(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS {$message}\n";
}

function flatten(array $nodes): array
{
    $result = [];
    foreach ($nodes as $node) {
        $result[] = $node;
        if (!empty($node['children'])) {
            $result = array_merge($result, flatten($node['children']));
        }
    }
    return $result;
}

$suffix = (string) time();
$deptId = $roleId = $userId = $supplierId = null;
try {
    $admin = api('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok(($admin['code'] ?? -1) === 0, 'admin login');
    $adminToken = $admin['data']['token'];

    $dept = api('POST', '/api/dept/save', [
        'dept_code' => 'AT' . $suffix, 'dept_name' => 'Automation Dept ' . $suffix,
        'parent_id' => 0, 'status' => 1, 'sort' => 999,
    ], $adminToken);
    ok(($dept['code'] ?? -1) === 0, 'create test department');
    $deptId = (int) $dept['data']['id'];

    $role = api('POST', '/api/role/save', [
        'role_code' => 'auto_' . $suffix, 'role_name' => 'Automation Role ' . $suffix,
        'data_scope' => 4, 'status' => 1, 'sort' => 999,
    ], $adminToken);
    ok(($role['code'] ?? -1) === 0, 'create test role');
    $roleId = (int) $role['data']['id'];

    $tree = api('GET', '/api/permission/tree', null, $adminToken);
    $flat = flatten($tree['data']);
    $codes = ['system:user:list', 'base:supplier:list', 'base:supplier:save', 'base:supplier:detail', 'base:supplier:delete'];
    $permissionIds = [];
    foreach ($flat as $node) {
        if (in_array($node['perm_code'], $codes, true)) {
            $permissionIds[] = (int) $node['id'];
        }
    }
    ok(count($permissionIds) === count($codes), 'resolve M01/M02 permission ids');

    $grant = api('POST', '/api/role/permission', ['id' => $roleId, 'permission_ids' => $permissionIds], $adminToken);
    ok(($grant['code'] ?? -1) === 0 && count($grant['data']['permission_ids']) === count($permissionIds), 'grant role permissions');

    $grantAgain = api('POST', '/api/role/permission', ['id' => $roleId, 'permission_ids' => $permissionIds], $adminToken);
    ok(($grantAgain['code'] ?? -1) === 0, 'grant role permissions idempotently');

    $user = api('POST', '/api/user/save', [
        'username' => 'auto_' . $suffix, 'password' => 'TestUserA123',
        'real_name' => 'Automation User ' . $suffix, 'dept_id' => $deptId,
        'role_ids' => [$roleId], 'status' => 1,
    ], $adminToken);
    ok(($user['code'] ?? -1) === 0, 'create test user');
    $userId = (int) $user['data']['id'];

    $userUpdated = api('POST', '/api/user/save', [
        'id' => $userId, 'username' => 'auto_' . $suffix, 'real_name' => 'Automation User Updated ' . $suffix,
        'dept_id' => $deptId, 'role_ids' => [$roleId], 'status' => 1,
    ], $adminToken);
    ok(($userUpdated['code'] ?? -1) === 0, 'update user and resync roles');

    $limited = api('POST', '/api/login', ['username' => 'auto_' . $suffix, 'password' => 'TestUserA123']);
    ok(($limited['code'] ?? -1) === 0, 'limited user login');
    $limitedToken = $limited['data']['token'];
    $limitedProfile = $limited['data']['user'];
    $limitedMenuCodes = array_column(flatten($limitedProfile['menus'] ?? []), 'perm_code');
    ok(in_array('system:user:list', $limitedMenuCodes, true), 'login profile returns authorized user menu');
    ok(in_array('base:supplier:list', $limitedMenuCodes, true), 'login profile returns authorized supplier menu');
    ok(!in_array('system:perm:list', $limitedProfile['permissions'] ?? [], true), 'limited user has no permission-admin access');

    $profile = api('GET', '/api/user/info', null, $limitedToken);
    ok(($profile['code'] ?? -1) === 0 && count(flatten($profile['data']['menus'] ?? [])) >= 2, 'profile returns authorized menus');

    $roleUpdate = [
        'id' => $roleId, 'role_code' => $role['data']['role_code'], 'role_name' => $role['data']['role_name'],
        'data_scope' => 4, 'sort' => 999,
    ];
    $disabled = api('POST', '/api/role/save', $roleUpdate + ['status' => 0], $adminToken);
    ok(($disabled['code'] ?? -1) === 0, 'disable assigned role');
    $oldSession = api('GET', '/api/supplier/list', null, $limitedToken);
    ok(($oldSession['code'] ?? -1) === 403, 'disabled role loses permissions in existing session');
    $reactivated = api('POST', '/api/role/save', $roleUpdate + ['status' => 1], $adminToken);
    ok(($reactivated['code'] ?? -1) === 0, 'reactivate assigned role');

    $permissionTreeDenied = api('GET', '/api/permission/tree', null, $limitedToken);
    ok(($permissionTreeDenied['code'] ?? -1) === 403, 'permission administration tree remains protected');

    $users = api('GET', '/api/user/list?page=1&page_size=20', null, $limitedToken);
    ok(($users['code'] ?? -1) === 0 && (int) $users['data']['total'] === 1 && $users['data']['list'][0]['id'] === $userId, 'self data scope');

    $denied = api('GET', '/api/role/list', null, $limitedToken);
    ok(($denied['code'] ?? -1) === 403, 'unauthorized role list returns 403');

    $supplier = api('POST', '/api/supplier/save', [
        'supplier_code' => 'AUTO' . $suffix, 'supplier_name' => 'Automation Supplier ' . $suffix,
        'category' => 'RAW', 'grade' => 'B', 'status' => 1,
    ], $limitedToken);
    ok(($supplier['code'] ?? -1) === 0, 'create supplier');
    $supplierId = (int) $supplier['data']['id'];

    $detail = api('GET', '/api/supplier/detail?id=' . $supplierId, null, $limitedToken);
    ok(($detail['code'] ?? -1) === 0 && $detail['data']['supplier_code'] === 'AUTO' . $suffix, 'supplier detail');

    $change = api('POST', '/api/user/changePassword', [
        'old_password' => 'TestUserA123', 'new_password' => 'TestUserB456',
    ], $limitedToken);
    ok(($change['code'] ?? -1) === 0, 'change password');

    $revoked = api('GET', '/api/user/info', null, $limitedToken);
    ok(($revoked['code'] ?? -1) === 401, 'old token rejected after password change');

    $newLogin = api('POST', '/api/login', ['username' => 'auto_' . $suffix, 'password' => 'TestUserB456']);
    ok(($newLogin['code'] ?? -1) === 0, 'login with new password');
    $newToken = $newLogin['data']['token'];

    $reset = api('POST', '/api/user/resetPassword', ['id' => $userId, 'new_password' => 'TestUserC789'], $adminToken);
    ok(($reset['code'] ?? -1) === 0, 'admin reset password');

    $resetRevoked = api('GET', '/api/user/info', null, $newToken);
    ok(($resetRevoked['code'] ?? -1) === 401, 'old token rejected after password reset');

    $finalLogin = api('POST', '/api/login', ['username' => 'auto_' . $suffix, 'password' => 'TestUserC789']);
    ok(($finalLogin['code'] ?? -1) === 0, 'login with reset password');

    $deleteSupplier = api('POST', '/api/supplier/delete', ['id' => $supplierId], $adminToken);
    ok(($deleteSupplier['code'] ?? -1) === 0, 'delete supplier');
    $supplierId = null;

    $deleteUser = api('POST', '/api/user/delete', ['id' => $userId], $adminToken);
    ok(($deleteUser['code'] ?? -1) === 0, 'delete user');
    $userId = null;

    $deleteRole = api('POST', '/api/role/delete', ['id' => $roleId], $adminToken);
    ok(($deleteRole['code'] ?? -1) === 0, 'delete role');
    $roleId = null;

    $deleteDept = api('POST', '/api/dept/delete', ['id' => $deptId], $adminToken);
    ok(($deleteDept['code'] ?? -1) === 0, 'delete department');
    $deptId = null;

    echo "M01/M02 workflow passed: {$assertions} assertions.\n";
} finally {
    try {
        if ($adminToken ?? null) {
            if ($supplierId) {
                api('POST', '/api/supplier/delete', ['id' => $supplierId], $adminToken);
            }
            if ($userId) {
                api('POST', '/api/user/delete', ['id' => $userId], $adminToken);
            }
            if ($roleId) {
                api('POST', '/api/role/delete', ['id' => $roleId], $adminToken);
            }
            if ($deptId) {
                api('POST', '/api/dept/delete', ['id' => $deptId], $adminToken);
            }
        }
    } catch (Throwable $ignored) {
    }
}
