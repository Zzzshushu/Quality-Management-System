<?php

namespace app\controller;

use app\service\HealthService;
use think\Response;

class HealthController extends BaseController
{
    public function check(): Response
    {
        $status = (new HealthService())->publicStatus();
        return json([
            'code' => $status['status'] === 'ok' ? 0 : 503,
            'message' => $status['status'] === 'ok' ? 'ok' : 'service degraded',
            'data' => $status,
            'timestamp' => time(),
        ], $status['status'] === 'ok' ? 200 : 503);
    }
}
