<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\AuthContext;
use app\exception\BusinessException;
use app\service\AuthService;
use app\service\TokenService;
use app\validate\LoginValidate;
use think\Response;

class AuthController extends BaseController
{
    public function login(): Response
    {
        $data = $this->request->post();
        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        $validator = new LoginValidate();
        if (!$validator->check(['username' => $username, 'password' => $password])) {
            throw new BusinessException(422, (string) $validator->getError());
        }

        $result = (new AuthService())->login(
            $username,
            $password,
            (string) $this->request->ip()
        );

        return ApiResponse::success($result);
    }

    public function logout(): Response
    {
        $payload = AuthContext::tokenPayload();
        if ($payload) {
            (new TokenService())->revoke($payload);
        }

        return ApiResponse::success();
    }

    public function info(): Response
    {
        return ApiResponse::success((new AuthService())->profile($this->userId()));
    }
}

