<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\InspectionStandardService;
use think\Response;

class StandardController extends BaseController
{
    public function items(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new InspectionStandardService())
            ->inspectionItems($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function samplingPlans(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new InspectionStandardService())
            ->samplingPlans($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new InspectionStandardService())
            ->standards($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function detail(): Response
    {
        $id = $this->requiredId($this->request->get());
        return ApiResponse::success((new InspectionStandardService())->detail($id));
    }

    public function save(): Response
    {
        $data = (new InspectionStandardService())->save($this->request->post(), $this->userId());
        return ApiResponse::success($data);
    }

    public function publish(): Response
    {
        $data = (new InspectionStandardService())->publish($this->request->post(), $this->userId());
        return ApiResponse::success($data);
    }

    private function requiredId(array $data): int
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }

        return $id;
    }
}
