<?php

namespace app\controller;

use app\common\ApiResponse;
use app\exception\BusinessException;
use app\service\DeptService;
use think\Response;

class DeptController extends BaseController
{
    public function tree(): Response
    {
        return ApiResponse::success((new DeptService())->tree());
    }

    public function save(): Response
    {
        return ApiResponse::success((new DeptService())->save($this->request->post(), $this->userId()));
    }

    public function delete(): Response
    {
        $id = (int) ($this->request->post('id') ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        (new DeptService())->delete($id, $this->userId());
        return ApiResponse::success();
    }
}
