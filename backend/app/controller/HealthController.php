<?php

namespace app\controller;

use app\common\ApiResponse;
use app\service\HealthService;
use think\Response;

class HealthController extends BaseController
{
    public function check(): Response
    {
        $status = (new HealthService())->publicStatus();
        $ready = $status['status'] === 'ok';

        return $ready
            ? ApiResponse::success($status, 'ok')
            : ApiResponse::error(503, 'service degraded', $status);
    }
}
