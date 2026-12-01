<?php

namespace app\controller;

use app\common\ApiResponse;
use app\service\HealthService;
use think\Response;
use think\facade\Db;

class HealthController extends BaseController
{
    public function check(): Response
    {
        $status = (new HealthService())->publicStatus();
        $ready = $status['status'] === 'ok';
        $nonce = (string) $this->request->header('x-qms-qa-nonce', '');
        $qaKey = (string) env('QMS_QA_KEY', '');
        $database = (string) env('DB_NAME', '');
        if ($ready && $qaKey !== '' && preg_match('/^qms_test(?:_[a-z0-9]+)?$/D', $database)
            && preg_match('/^[a-f0-9]{32}$/D', $nonce)) {
            $identity = Db::query("SELECT CONCAT(@@server_uuid, ':', DATABASE()) AS identity")[0]['identity'];
            $status['qa_proof'] = hash_hmac('sha256', $nonce . ':' . $identity, $qaKey);
        }

        return $ready
            ? ApiResponse::success($status, 'ok')
            : ApiResponse::error(503, 'service degraded', $status);
    }
}
