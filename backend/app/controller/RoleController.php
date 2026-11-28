<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\RoleService;
use think\Response;

class RoleController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new RoleService())->list($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function detail(): Response
    {
        return ApiResponse::success((new RoleService())->detail($this->id($this->request->get())));
    }

    public function save(): Response
    {
        return ApiResponse::success((new RoleService())->save($this->request->post(), $this->userId()));
    }

    public function delete(): Response
    {
        (new RoleService())->delete($this->id($this->request->post()), $this->userId());
        return ApiResponse::success();
    }

    public function permissions(): Response
    {
        $data = $this->request->post();
        $permissionIds = $data['permission_ids'] ?? [];
        if (!is_array($permissionIds)) {
            throw new BusinessException(422, 'permission_ids 必须为数组');
        }
        return ApiResponse::success((new RoleService())->grantPermissions($this->id($data), $permissionIds, $this->userId()));
    }

    private function id(array $data): int
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        return $id;
    }
}
