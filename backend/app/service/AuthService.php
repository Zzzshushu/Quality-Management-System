<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\User;
use think\facade\Db;

class AuthService
{
    public function login(string $username, string $password, string $ip): array
    {
        $user = User::where('username', $username)->find();

        if (!$user || (int) $user->status !== 1) {
            throw new BusinessException(422, '账号或密码错误');
        }

        if (!password_verify($password, (string) $user->password)) {
            throw new BusinessException(422, '账号或密码错误');
        }

        $updates = [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip,
        ];

        if (password_needs_rehash((string) $user->password, PASSWORD_BCRYPT)) {
            $updates['password'] = password_hash($password, PASSWORD_BCRYPT);
        }

        Db::name('user')->where('id', (int) $user->id)->update($updates);

        $token = (new TokenService())->create((int) $user->id);
        $profile = $this->profile((int) $user->id);

        return [
            'token' => $token['token'],
            'expires_in' => $token['expires_in'],
            'user' => $profile,
        ];
    }

    public function profile(int $userId): array
    {
        $user = User::where('id', $userId)->find();
        if (!$user) {
            throw new BusinessException(4004, '用户不存在');
        }

        $roleIds = Db::name('user_role')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->column('role_id');

        $roles = $roleIds === []
            ? []
            : Db::name('role')
                ->whereIn('id', $roleIds)
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->order('sort')
                ->field('id,role_code,role_name,data_scope')
                ->select()
                ->toArray();

        $permissionService = new PermissionService();
        return [
            'id' => (int) $user->id,
            'username' => (string) $user->username,
            'real_name' => (string) $user->real_name,
            'dept_id' => $user->dept_id === null ? null : (int) $user->dept_id,
            'avatar' => $user->avatar,
            'roles' => $roles,
            'permissions' => $permissionService->codesForUser($userId),
            'menus' => $permissionService->menuTreeForUser($userId),
        ];
    }
}

