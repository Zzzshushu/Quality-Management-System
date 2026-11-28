<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class UserService
{
    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('user')->alias('u')
            ->leftJoin('dept d', 'd.id = u.dept_id AND d.deleted_at IS NULL')
            ->whereNull('u.deleted_at');

        (new DataScopeService())->apply($query, 'u.dept_id', 'u.id', 'u.id');

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('u.username', '%' . $keyword . '%')
                    ->whereLike('u.real_name', '%' . $keyword . '%', 'OR')
                    ->whereLike('u.phone', '%' . $keyword . '%', 'OR');
            });
        }
        if (isset($filters['dept_id']) && $filters['dept_id'] !== '') {
            $query->where('u.dept_id', (int) $filters['dept_id']);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('u.status', (int) $filters['status']);
        }

        $total = (clone $query)->count();
        $list = $query
            ->field('u.id,u.username,u.real_name,u.dept_id,d.dept_name,u.phone,u.email,u.avatar,u.status,u.last_login_at,u.last_login_ip,u.created_at,u.updated_at')
            ->order('u.id', 'desc')
            ->page($page, $pageSize)
            ->select()
            ->toArray();

        $this->attachRoles($list);
        return [$list, $total];
    }

    public function detail(int $id): array
    {
        $user = Db::name('user')->alias('u')
            ->leftJoin('dept d', 'd.id = u.dept_id AND d.deleted_at IS NULL')
            ->where('u.id', $id)
            ->whereNull('u.deleted_at')
            ->field('u.id,u.username,u.real_name,u.dept_id,d.dept_name,u.phone,u.email,u.avatar,u.status,u.last_login_at,u.last_login_ip,u.created_at,u.updated_at')
            ->find();

        if (!$user) {
            throw new BusinessException(4004, '用户不存在');
        }

        if (!(new DataScopeService())->canAccessDept($user['dept_id'] === null ? null : (int) $user['dept_id'], $id)) {
            throw new BusinessException(403, '无权限');
        }

        $rows = [$user];
        $this->attachRoles($rows);
        return $rows[0];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $username = trim((string) ($data['username'] ?? ''));
        $realName = trim((string) ($data['real_name'] ?? ''));

        if (!preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $username)) {
            throw new BusinessException(422, '登录账号需为 3-64 位字母、数字或 _.@-');
        }
        if ($realName === '' || mb_strlen($realName) > 64) {
            throw new BusinessException(422, '姓名不能为空且不能超过 64 位');
        }

        $deptId = !empty($data['dept_id']) ? (int) $data['dept_id'] : null;
        if ($deptId !== null && !Db::name('dept')->where('id', $deptId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '部门不存在');
        }

        $phone = trim((string) ($data['phone'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9+\-\s]{5,20}$/', $phone)) {
            throw new BusinessException(422, '手机号格式不正确');
        }
        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BusinessException(422, '邮箱格式不正确');
        }

        $duplicate = Db::name('user')->where('username', $username)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '登录账号已存在');
        }

        if ($id > 0 && !Db::name('user')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '用户不存在');
        }

        $roleIds = $this->normalizeIds($data['role_ids'] ?? []);
        $this->assertRoles($roleIds);
        $status = isset($data['status']) ? ((int) $data['status'] === 1 ? 1 : 0) : 1;

        return Db::transaction(function () use ($id, $operatorId, $username, $realName, $deptId, $phone, $email, $data, $status, $roleIds): array {
            $fields = [
                'username' => $username,
                'real_name' => $realName,
                'dept_id' => $deptId,
                'phone' => $phone === '' ? null : $phone,
                'email' => $email === '' ? null : $email,
                'avatar' => trim((string) ($data['avatar'] ?? '')) ?: null,
                'status' => $status,
                'updated_by' => $operatorId,
            ];

            if ($id > 0) {
                Db::name('user')->where('id', $id)->whereNull('deleted_at')->update($fields);
            } else {
                $password = (string) ($data['password'] ?? '');
                PasswordPolicy::assert($password);
                $fields['password'] = password_hash($password, PASSWORD_BCRYPT);
                $fields['created_by'] = $operatorId;
                $id = (int) Db::name('user')->insertGetId($fields);
            }

            if (array_key_exists('role_ids', $data)) {
                $this->syncRoles($id, $roleIds, $operatorId);
            }

            return $this->detail($id);
        });
    }

    public function delete(int $id, int $operatorId): void
    {
        if ($id === $operatorId) {
            throw new BusinessException(4009, '不能删除当前登录账号');
        }
        if (!Db::name('user')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '用户不存在');
        }

        Db::transaction(function () use ($id, $operatorId): void {
            $now = date('Y-m-d H:i:s');
            Db::name('user')->where('id', $id)->update([
                'status' => 0,
                'deleted_at' => $now,
                'updated_by' => $operatorId,
            ]);
            Db::name('user_role')->where('user_id', $id)->whereNull('deleted_at')->update([
                'deleted_at' => $now,
                'updated_by' => $operatorId,
            ]);
            (new TokenService())->revokeForUser($id);
        });
    }

    public function status(int $id, int $status, int $operatorId): array
    {
        if ($id === $operatorId && $status !== 1) {
            throw new BusinessException(4009, '不能停用当前登录账号');
        }
        if (!in_array($status, [0, 1], true)) {
            throw new BusinessException(422, '状态值不正确');
        }
        if (!Db::name('user')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '用户不存在');
        }

        Db::name('user')->where('id', $id)->update([
            'status' => $status,
            'updated_by' => $operatorId,
        ]);
        if ($status === 0) {
            (new TokenService())->revokeForUser($id);
        }

        return $this->detail($id);
    }

    public function resetPassword(int $id, string $password, int $operatorId): void
    {
        PasswordPolicy::assert($password);
        if (!Db::name('user')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '用户不存在');
        }

        Db::name('user')->where('id', $id)->update([
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'updated_by' => $operatorId,
        ]);
        (new TokenService())->revokeForUser($id);
    }

    public function changePassword(int $userId, string $oldPassword, string $newPassword): void
    {
        $user = Db::name('user')->where('id', $userId)->whereNull('deleted_at')->find();
        if (!$user || !password_verify($oldPassword, (string) $user['password'])) {
            throw new BusinessException(422, '原密码不正确');
        }
        PasswordPolicy::assert($newPassword);
        if ($oldPassword === $newPassword) {
            throw new BusinessException(422, '新密码不能与原密码相同');
        }

        Db::name('user')->where('id', $userId)->update([
            'password' => password_hash($newPassword, PASSWORD_BCRYPT),
            'updated_by' => $userId,
        ]);
        (new TokenService())->revokeForUser($userId);
    }

    private function attachRoles(array &$users): void
    {
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $users);
        if ($ids === []) {
            return;
        }
        $relations = Db::name('user_role')->alias('ur')
            ->join('role r', 'r.id = ur.role_id AND r.deleted_at IS NULL')
            ->whereIn('ur.user_id', $ids)
            ->whereNull('ur.deleted_at')
            ->field('ur.user_id,r.id,r.role_code,r.role_name,r.data_scope')
            ->order('r.sort')
            ->select()
            ->toArray();
        $map = [];
        foreach ($relations as $relation) {
            $map[(int) $relation['user_id']][] = $relation;
        }
        foreach ($users as &$user) {
            $user['roles'] = $map[(int) $user['id']] ?? [];
            $user['role_ids'] = array_map(static fn (array $role): int => (int) $role['id'], $user['roles']);
        }
    }

    private function syncRoles(int $userId, array $roleIds, int $operatorId): void
    {
        $now = date('Y-m-d H:i:s');
        $desired = array_flip($roleIds);
        $existing = Db::name('user_role')->where('user_id', $userId)->select()->toArray();
        $known = [];
        foreach ($existing as $row) {
            $roleId = (int) $row['role_id'];
            $known[$roleId] = true;
            if (isset($desired[$roleId])) {
                Db::name('user_role')->where('id', (int) $row['id'])->update([
                    'deleted_at' => null,
                    'updated_by' => $operatorId,
                ]);
            } elseif ($row['deleted_at'] === null) {
                Db::name('user_role')->where('id', (int) $row['id'])->update([
                    'deleted_at' => $now,
                    'updated_by' => $operatorId,
                ]);
            }
        }
        foreach ($roleIds as $roleId) {
            if (!isset($known[$roleId])) {
                Db::name('user_role')->insert([
                    'user_id' => $userId,
                    'role_id' => $roleId,
                    'created_by' => $operatorId,
                    'updated_by' => $operatorId,
                ]);
            }
        }
    }

    private function assertRoles(array $roleIds): void
    {
        if ($roleIds === []) {
            return;
        }
        $count = Db::name('role')->whereIn('id', $roleIds)->where('status', 1)->whereNull('deleted_at')->count();
        if ($count !== count($roleIds)) {
            throw new BusinessException(422, '包含不存在或已停用的角色');
        }
    }

    private function normalizeIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }
}
