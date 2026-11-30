<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;

function api(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method,CURLOPT_RETURNTRANSFER => true,CURLOPT_CONNECTTIMEOUT => 5,CURLOPT_TIMEOUT => 30]);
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
function ok(bool $ok, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$ok) {
        throw new RuntimeException($message);
    }echo "PASS {$message}\n";
}

$suffix = (string)time();
$created = [];
try {
    $login = api('POST', '/api/login', ['username' => 'admin','password' => 'Admin@123456']);
    ok(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];

    $supplier = api('POST', '/api/supplier/save', ['supplier_code' => 'S' . $suffix,'supplier_name' => 'Supplier ' . $suffix,'grade' => 'A','status' => 1], $token);
    ok(($supplier['code'] ?? -1) === 0, 'supplier create');
    $created['supplier'] = $supplier['data']['id'];

    $customer = api('POST', '/api/customer/save', ['customer_code' => 'C' . $suffix,'customer_name' => 'Customer ' . $suffix,'level' => 'A','status' => 1], $token);
    ok(($customer['code'] ?? -1) === 0, 'customer create');
    $created['customer'] = $customer['data']['id'];

    $material = api('POST', '/api/material/save', ['material_code' => 'M' . $suffix,'material_name' => 'Material ' . $suffix,'spec' => '10mm','unit' => 'pcs','key_flag' => 1,'supplier_id' => $created['supplier'],'risk_level' => 2,'status' => 1], $token);
    ok(($material['code'] ?? -1) === 0, 'material create with supplier');
    $created['material'] = $material['data']['id'];

    $materialDefault = api('POST', '/api/material/save', ['material_code' => 'MD' . $suffix,'material_name' => 'Material Default ' . $suffix,'supplier_id' => '','risk_level' => '','status' => 1], $token);
    ok(($materialDefault['code'] ?? -1) === 0 && (int)$materialDefault['data']['risk_level'] === 1, 'material empty risk level defaults to 1');
    $created['material_default'] = $materialDefault['data']['id'];

    $product = api('POST', '/api/product/save', ['product_code' => 'P' . $suffix,'product_name' => 'Product ' . $suffix,'model' => 'M-1','unit' => 'pcs','customer_id' => $created['customer'],'status' => 1], $token);
    ok(($product['code'] ?? -1) === 0, 'product create with customer');
    $created['product'] = $product['data']['id'];

    $process = api('POST', '/api/process/save', ['process_code' => 'PR' . $suffix,'process_name' => 'Process ' . $suffix,'workshop' => 'A','seq' => 10,'special_flag' => 1,'status' => 1], $token);
    ok(($process['code'] ?? -1) === 0, 'process create');
    $created['process'] = $process['data']['id'];

    $root = api('POST', '/api/defectCode/save', ['defect_code' => 'D' . $suffix,'defect_name' => 'Defect Root ' . $suffix,'category' => 'process','parent_id' => 0,'status' => 1], $token);
    ok(($root['code'] ?? -1) === 0 && (int)$root['data']['level'] === 1, 'defect root create');
    $created['defect_root'] = $root['data']['id'];

    $child = api('POST', '/api/defectCode/save', ['defect_code' => 'D' . $suffix . 'A','defect_name' => 'Defect Child ' . $suffix,'category' => 'process','parent_id' => $created['defect_root'],'status' => 1], $token);
    ok(($child['code'] ?? -1) === 0 && (int)$child['data']['level'] === 2, 'defect child level');
    $created['defect_child'] = $child['data']['id'];

    $materialDetail = api('GET', '/api/material/detail?id=' . $created['material'], null, $token);
    ok(($materialDetail['code'] ?? -1) === 0 && $materialDetail['data']['supplier_name'] === 'Supplier ' . $suffix, 'material relation name');
    $productDetail = api('GET', '/api/product/detail?id=' . $created['product'], null, $token);
    ok(($productDetail['code'] ?? -1) === 0 && $productDetail['data']['customer_name'] === 'Customer ' . $suffix, 'product relation name');

    $defectTree = api('GET', '/api/defectCode/list?tree=1', null, $token);
    ok(($defectTree['code'] ?? -1) === 0 && count($defectTree['data']['list']) >= 1, 'defect tree list');

    $duplicate = api('POST', '/api/product/save', ['product_code' => 'P' . $suffix,'product_name' => 'Duplicate','status' => 1], $token);
    ok(($duplicate['code'] ?? -1) === 422, 'duplicate code rejected');

    $updated = api('POST', '/api/process/save', ['id' => $created['process'],'process_code' => 'PR' . $suffix,'process_name' => 'Process Updated ' . $suffix,'workshop' => 'B','seq' => 20,'special_flag' => 0,'status' => 0], $token);
    ok(($updated['code'] ?? -1) === 0 && (int)$updated['data']['status'] === 0 && $updated['data']['process_name'] === 'Process Updated ' . $suffix, 'process update');

    foreach (['defect_child' => 'defectCode','defect_root' => 'defectCode','process' => 'process','product' => 'product','material_default' => 'material','material' => 'material','customer' => 'customer','supplier' => 'supplier'] as $key => $resource) {
        if (!empty($created[$key])) {
            $r = api('POST', '/api/' . $resource . '/delete', ['id' => $created[$key]], $token);
            ok(($r['code'] ?? -1) === 0, 'delete ' . $key);
            $created[$key] = null;
        }
    }
    echo "M02 master data workflow passed: {$assertions} assertions.\n";
} finally {
    if (!empty($token)) {
        foreach (['defect_child' => 'defectCode','defect_root' => 'defectCode','process' => 'process','product' => 'product','material_default' => 'material','material' => 'material','customer' => 'customer','supplier' => 'supplier'] as $key => $resource) {
            if (!empty($created[$key])) {
                try {
                    api('POST', '/api/' . $resource . '/delete', ['id' => $created[$key]], $token);
                } catch (Throwable $ignored) {
                }
            }
        }
    }
}
