<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\MasterDataService;
use think\Response;

class BaseDataController extends BaseController
{
    public function list(): Response
    {
        $resource = $this->resource();
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total, $tree] = (new MasterDataService())->list($resource, $this->request->get(), $page, $size);
        if ($tree) {
            return ApiResponse::success(['list' => $list, 'total' => $total, 'tree' => true]);
        }
        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function detail(): Response
    {
        return ApiResponse::success((new MasterDataService())->detail($this->resource(), $this->requiredId($this->request->get())));
    }

    public function save(): Response
    {
        return ApiResponse::success((new MasterDataService())->save($this->resource(), $this->request->post(), $this->userId()));
    }

    public function delete(): Response
    {
        (new MasterDataService())->delete($this->resource(), $this->requiredId($this->request->post()), $this->userId());
        return ApiResponse::success();
    }

    private function resource(): string
    {
        $path = trim((string) $this->request->pathinfo(), '/');
        $segment = explode('/', $path)[1] ?? '';
        $map = [
            'supplier' => 'supplier',
            'material' => 'material',
            'product' => 'product',
            'customer' => 'customer',
            'process' => 'process',
            'defectCode' => 'defect',
        ];
        $resource = $map[$segment] ?? '';
        if ($resource === '') {
            throw new BusinessException(4004, '基础数据类型不存在');
        }
        return $resource;
    }

    private function requiredId(array $data): int
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        return $id;
    }
}
