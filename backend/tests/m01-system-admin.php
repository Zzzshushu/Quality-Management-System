<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$n = 0;
function api2(string $m, string $p, ?array $b = null, ?string $t = null): array
{
    global $base;
    $h = ['Accept: application/json'];
    $c = curl_init($base . $p);
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m,CURLOPT_RETURNTRANSFER => true,CURLOPT_CONNECTTIMEOUT => 5,CURLOPT_TIMEOUT => 30]);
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
        throw new RuntimeException('json ' . $r);
    }return $d;
}
function ok2($v, $m)
{
    global $n;
    $n++;
    if (!$v) {
        throw new RuntimeException($m);
    }echo "PASS {$m}\n";
}
$s = (string)time();
$dictCode = 'auto_' . $s;
$ruleCode = 'AUTO_' . $s;
$permissionCode = 'test:temp:' . $s;
$dictTypeId = $dictItemId = $ruleId = $permissionId = null;
try {
    $login = api2('POST', '/api/login', ['username' => 'admin','password' => 'Admin@123456']);
    ok2(($login['code'] ?? -1) === 0, 'admin login');
    $t = $login['data']['token'];
    $type = api2('POST', '/api/dict/type/save', ['dict_code' => $dictCode,'dict_name' => '自动化字典','status' => 1], $t);
    ok2(($type['code'] ?? -1) === 0, 'create dictionary type');
    $dictTypeId = $type['data']['id'];
    $item = api2('POST', '/api/dict/item/save', ['dict_code' => $dictCode,'item_value' => 'A','item_label' => '选项 A','sort' => 1,'status' => 1], $t);
    ok2(($item['code'] ?? -1) === 0, 'create dictionary item');
    $dictItemId = $item['data']['id'];
    $items = api2('GET', '/api/dict/item/manageList?dict_code=' . $dictCode, null, $t);
    ok2(($items['code'] ?? -1) === 0 && count($items['data']) === 1, 'list dictionary items');
    $itemUpdate = api2('POST', '/api/dict/item/save', ['id' => $dictItemId,'dict_code' => $dictCode,'item_value' => 'A','item_label' => '选项 A 更新','sort' => 2,'status' => 1], $t);
    ok2(($itemUpdate['code'] ?? -1) === 0 && $itemUpdate['data']['item_label'] === '选项 A 更新', 'update dictionary item');
    $rule = api2('POST', '/api/codeRule/save', ['rule_code' => $ruleCode,'prefix' => 'AT','date_pattern' => 'Ymd','seq_len' => 3,'reset_type' => 1,'remark' => '自动化规则'], $t);
    ok2(($rule['code'] ?? -1) === 0, 'create code rule');
    $ruleId = $rule['data']['id'];
    $c1 = api2('GET', '/api/code/next?rule_code=' . $ruleCode, null, $t);
    $c2 = api2('GET', '/api/code/next?rule_code=' . $ruleCode, null, $t);
    ok2(($c1['code'] ?? -1) === 0 && ($c2['code'] ?? -1) === 0 && substr($c2['data']['code'], -3) === '002', 'generate sequential codes');
    $ruleList = api2('GET', '/api/codeRule/list?keyword=' . $ruleCode, null, $t);
    ok2(($ruleList['code'] ?? -1) === 0 && $ruleList['data']['total'] === 1, 'list code rules');
    $tree = api2('GET', '/api/permission/tree', null, $t);
    ok2(($tree['code'] ?? -1) === 0 && count($tree['data']) >= 13 && str_contains((string)json_encode($tree['data'], JSON_UNESCAPED_UNICODE), '报表导出'), 'permission tree');
    $systemRoot = $tree['data'][0];
    $permission = api2('POST', '/api/permission/save', ['parent_id' => $systemRoot['id'],'perm_type' => 2,'perm_name' => '临时权限','perm_code' => $permissionCode,'status' => 1], $t);
    ok2(($permission['code'] ?? -1) === 0, 'create permission node');
    $permissionId = $permission['data']['id'];
    $logs = api2('GET', '/api/log/list?page=1&page_size=5', null, $t);
    ok2(($logs['code'] ?? -1) === 0 && $logs['data']['total'] > 0, 'operation logs list');
    $files = api2('GET', '/api/file/list?page=1&page_size=5', null, $t);
    ok2(($files['code'] ?? -1) === 0, 'file list');
    $del = api2('POST', '/api/permission/delete', ['id' => $permissionId], $t);
    ok2(($del['code'] ?? -1) === 0, 'delete permission node');
    $permissionId = null;
    $del = api2('POST', '/api/codeRule/delete', ['id' => $ruleId], $t);
    ok2(($del['code'] ?? -1) === 0, 'delete code rule');
    $ruleId = null;
    $del = api2('POST', '/api/dict/item/delete', ['id' => $dictItemId], $t);
    ok2(($del['code'] ?? -1) === 0, 'delete dictionary item');
    $dictItemId = null;
    $del = api2('POST', '/api/dict/type/delete', ['id' => $dictTypeId], $t);
    ok2(($del['code'] ?? -1) === 0, 'delete dictionary type');
    $dictTypeId = null;
    echo "M01 admin workflow passed: {$n} assertions.\n";
} finally {
    if (isset($t)) {
        foreach ([['permission',$permissionId],['codeRule',$ruleId],['dict/item',$dictItemId],['dict/type',$dictTypeId]] as [$r,$id]) {
            if ($id) {
                try {
                    api2('POST', '/api/' . $r . '/delete', ['id' => $id], $t);
                } catch (Throwable $e) {
                }
            }
        }
    }
}
