<?php

namespace app\controller;

use app\common\ApiResponse;
use app\exception\BusinessException;
use app\service\ReportExportService;
use think\Response;

class ReportController extends BaseController
{
    public function export(): Response
    {
        $service = new ReportExportService();
        $action = strtolower(trim((string) $this->request->post('action', 'create')));
        if ($action === 'status') {
            return ApiResponse::success($service->getStatus(
                (int) $this->request->post('task_id', 0),
                $this->userId()
            ));
        }
        if ($action !== 'create') {
            throw new BusinessException(422, 'action 只能为 create 或 status');
        }

        return ApiResponse::success($service->create($this->request->post(), $this->userId()));
    }
}
