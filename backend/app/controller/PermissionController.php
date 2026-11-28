<?php

namespace app\controller;

use app\common\ApiResponse;
use app\exception\BusinessException;
use app\service\PermissionAdminService;
use app\service\PermissionService;
use think\Response;

class PermissionController extends BaseController
{
    public function tree(): Response
    {
        return ApiResponse::success((new PermissionService())->menuTreeForUser($this->userId()));
    }

    public function save(): Response
    {
        return ApiResponse::success((new PermissionAdminService())->save($this->request->post(), $this->userId()));
    }

    public function delete(): Response
    {
        $id = (int) ($this->request->post('id') ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        (new PermissionAdminService())->delete($id, $this->userId());
        return ApiResponse::success();
    }

}
