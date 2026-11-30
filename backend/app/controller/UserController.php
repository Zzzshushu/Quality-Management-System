<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\UserService;
use think\Response;

class UserController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new UserService())->list($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function detail(): Response
    {
        return ApiResponse::success((new UserService())->detail($this->requiredId()));
    }

    public function save(): Response
    {
        return ApiResponse::success((new UserService())->save($this->request->post(), $this->userId()));
    }

    public function delete(): Response
    {
        (new UserService())->delete($this->requiredId($this->request->post()), $this->userId());
        return ApiResponse::success();
    }

    public function status(): Response
    {
        $data = $this->request->post();
        return ApiResponse::success((new UserService())->status($this->requiredId($data), (int) ($data['status'] ?? -1), $this->userId()));
    }

    public function resetPassword(): Response
    {
        $data = $this->request->post();
        (new UserService())->resetPassword($this->requiredId($data), (string) ($data['new_password'] ?? ''), $this->userId());
        return ApiResponse::success(['reauth_required' => true]);
    }

    public function changePassword(): Response
    {
        $data = $this->request->post();
        (new UserService())->changePassword($this->userId(), (string) ($data['old_password'] ?? ''), (string) ($data['new_password'] ?? ''));
        return ApiResponse::success(['reauth_required' => true]);
    }

    private function requiredId(?array $data = null): int
    {
        $data = $data ?? $this->request->get();
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        return $id;
    }
}
