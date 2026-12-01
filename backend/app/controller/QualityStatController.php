<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\QualityStatService;
use app\service\PermissionService;
use think\Response;

class QualityStatController extends BaseController
{
    public function yield(): Response
    {
        return ApiResponse::success((new QualityStatService())->yieldStatistics($this->request->get()));
    }

    public function defect(): Response
    {
        return ApiResponse::success((new QualityStatService())->defectStatistics($this->request->get()));
    }

    public function trend(): Response
    {
        return ApiResponse::success((new QualityStatService())->trend($this->request->get()));
    }

    public function dashboard(): Response
    {
        $canListKpis = in_array('stat:kpi:list', (new PermissionService())->codesForUser($this->userId()), true);
        return ApiResponse::success((new QualityStatService())->dashboard($this->request->get(), $canListKpis));
    }

    public function kpis(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total, $meta] = (new QualityStatService())->kpis($this->request->get(), $page, $size);
        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $size,
            'pagination' => [
                'total_pages' => $size > 0 ? (int) ceil($total / $size) : 0,
                'has_next' => $page < ($size > 0 ? (int) ceil($total / $size) : 0),
            ],
            'meta' => $meta,
        ];

        return ApiResponse::success($data);
    }
}
