<?php

namespace app\controller;

use app\common\ApiResponse;
use app\exception\BusinessException;
use app\service\PermissionAdminService;
use app\service\PermissionService;
use think\facade\Db;
use think\Response;

class PermissionController extends BaseController
{
    public function tree(): Response
    {
        $allowedCodes = array_flip((new PermissionService())->codesForUser($this->userId()));
        $allRows = Db::name('permission')->where('status', 1)->whereNull('deleted_at')->order('sort')->order('id')->select()->toArray();
        $byId = [];
        foreach ($allRows as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $allowedIds = [];
        foreach ($allRows as $row) {
            if (!isset($allowedCodes[$row['perm_code']])) {
                continue;
            }
            $nodeId = (int) $row['id'];
            $guard = [];
            while ($nodeId > 0 && !isset($guard[$nodeId])) {
                $guard[$nodeId] = true;
                $allowedIds[$nodeId] = true;
                $nodeId = isset($byId[$nodeId]) ? (int) $byId[$nodeId]['parent_id'] : 0;
            }
        }
        $rows = array_values(array_filter($allRows, static fn (array $row): bool => isset($allowedIds[(int) $row['id']])));
        return ApiResponse::success($this->buildTree($rows, 0));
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

    private function buildTree(array $rows, int $parentId): array
    {
        $tree = [];
        foreach ($rows as $row) {
            if ((int) $row['parent_id'] !== $parentId) {
                continue;
            }
            $children = $this->buildTree($rows, (int) $row['id']);
            if ($children !== []) {
                $row['children'] = $children;
            }
            $tree[] = $row;
        }
        return $tree;
    }
}