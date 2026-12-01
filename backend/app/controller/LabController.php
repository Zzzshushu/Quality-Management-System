<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\LabSampleService;
use app\service\LabTaskService;
use think\Response;

class LabController extends BaseController
{
    public function sampleList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new LabSampleService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function sampleAdmit(): Response
    {
        return ApiResponse::success(
            (new LabSampleService())->admit($this->request->post(), $this->userId())
        );
    }

    public function sampleCreate(): Response
    {
        return ApiResponse::success((new LabSampleService())->create($this->request->post(), $this->userId()));
    }

    public function taskList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new LabTaskService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function taskFinish(): Response
    {
        return ApiResponse::success(
            (new LabTaskService())->finish($this->request->post(), $this->userId())
        );
    }

    public function taskCreate(): Response
    {
        return ApiResponse::success((new LabTaskService())->create($this->request->post(), $this->userId()));
    }
}
