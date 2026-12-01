<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$n = 0;
function api3($m, $p, $b = null, $t = null)
{
    global $base;
    $h = ['Accept: application/json'];
    $c = curl_init($base . $p);
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m,CURLOPT_RETURNTRANSFER => true,CURLOPT_TIMEOUT => 30]);
    if ($t) {
        $h[] = 'Authorization: Bearer ' . $t;
    }if ($b !== null) {
        $h[] = 'Content-Type: application/json';
        curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($b, JSON_UNESCAPED_UNICODE));
    }curl_setopt($c, CURLOPT_HTTPHEADER, $h);
    $r = curl_exec($c);
    $e = curl_error($c);
    curl_close($c);
    if ($r === false || $e !== '') {
        throw new RuntimeException($e ?: 'http');
    }$d = json_decode($r, true);
    if (!is_array($d)) {
        throw new RuntimeException($r);
    }return $d;
}
function ok3($v, $m)
{
    global $n;
    $n++;
    if (!$v) {
        throw new RuntimeException($m);
    }echo "PASS {$m}\n";
}
function flatten3($nodes)
{
    $o = [];
    foreach ($nodes as $x) {
        $o[] = $x;
        if (!empty($x['children'])) {
            $o = array_merge($o, flatten3($x['children']));
        }
    }return $o;
}
$s = (string)time();
$ids = [];
$token = null;
try {
    $l = api3('POST', '/api/login', ['username' => 'admin','password' => 'Admin@123456']);
    if (($l['code'] ?? -1) !== 0) {
        var_export($l);
        throw new RuntimeException('admin login failed');
    }$token = $l['data']['token'];
    $parent = api3('POST', '/api/dept/save', ['dept_code' => 'DP' . $s,'dept_name' => 'Scope Parent ' . $s,'parent_id' => 0,'status' => 1], $token);
    $ids['parent'] = $parent['data']['id'];
    $child = api3('POST', '/api/dept/save', ['dept_code' => 'DC' . $s,'dept_name' => 'Scope Child ' . $s,'parent_id' => $ids['parent'],'status' => 1], $token);
    $ids['child'] = $child['data']['id'];
    $tree = api3('GET', '/api/permission/tree', null, $token);
    $perm = null;
    foreach (flatten3($tree['data']) as $x) {
        if ($x['perm_code'] === 'system:user:list') {
            $perm = $x['id'];
        }
    }
    $role = api3('POST', '/api/role/save', ['role_code' => 'scope_' . $s,'role_name' => 'Scope Role ' . $s,'data_scope' => 3,'status' => 1], $token);
    $ids['role'] = $role['data']['id'];
    api3('POST', '/api/role/permission', ['id' => $ids['role'],'permission_ids' => [$perm]], $token);
    $pu = api3('POST', '/api/user/save', ['username' => 'parent_' . $s,'password' => 'DeptScopeA123','real_name' => 'Parent User','dept_id' => $ids['parent'],'role_ids' => [$ids['role']],'status' => 1], $token);
    $ids['parent_user'] = $pu['data']['id'];
    $cu = api3('POST', '/api/user/save', ['username' => 'child_' . $s,'password' => 'DeptScopeA123','real_name' => 'Child User','dept_id' => $ids['child'],'role_ids' => [],'status' => 1], $token);
    $ids['child_user'] = $cu['data']['id'];
    $login = api3('POST', '/api/login', ['username' => 'parent_' . $s,'password' => 'DeptScopeA123']);
    $ut = $login['data']['token'];
    $list = api3('GET', '/api/user/list?page=1&page_size=20', null, $ut);
    ok3(($list['code'] ?? -1) === 0 && (int)$list['data']['total'] === 2, 'department and child data scope');
    api3('POST', '/api/role/save', ['id' => $ids['role'],'role_code' => 'scope_' . $s,'role_name' => 'Scope Role ' . $s,'data_scope' => 2,'status' => 1], $token);
    $list2 = api3('GET', '/api/user/list?page=1&page_size=20', null, $ut);
    ok3(($list2['code'] ?? -1) === 0 && (int)$list2['data']['total'] === 1, 'department-only data scope');
    echo "Data scope workflow passed: {$n} assertions.\n";
} finally {
    if ($token) {
        foreach (['child_user' => 'user','parent_user' => 'user','role' => 'role','child' => 'dept','parent' => 'dept'] as $k => $r) {
            if (!empty($ids[$k])) {
                api3('POST', '/api/' . $r . '/delete', ['id' => $ids[$k]], $token);
            }
        }
    }
}
