<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\DictAdminService;
use think\facade\Db;
use think\Response;

class DictController extends BaseController
{
    public function items(): Response
    {
        $dictCode = trim((string) $this->request->get('dict_code', ''));
        if ($dictCode === '') {
            throw new BusinessException(422, 'dict_code 不能为空');
        }
        $type = Db::name('dict_type')->where('dict_code', $dictCode)->where('status', 1)->whereNull('deleted_at')->find();
        if (!$type) {
            throw new BusinessException(4004, '字典不存在');
        }
        $items = Db::name('dict_item')->where('dict_code', $dictCode)->where('status', 1)->whereNull('deleted_at')->order('sort')->field('item_value,item_label,sort')->select()->toArray();
        return ApiResponse::success($items);
    }

    public function types(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new DictAdminService())->types($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function typeSave(): Response
    {
        return ApiResponse::success((new DictAdminService())->saveType($this->request->post(), $this->userId()));
    }

    public function typeDelete(): Response
    {
        (new DictAdminService())->deleteType($this->requiredId($this->request->post()), $this->userId());
        return ApiResponse::success();
    }

    public function manageItems(): Response
    {
        $code = trim((string) $this->request->get('dict_code', ''));
        return ApiResponse::success((new DictAdminService())->items($code));
    }

    public function itemSave(): Response
    {
        return ApiResponse::success((new DictAdminService())->saveItem($this->request->post(), $this->userId()));
    }

    public function itemDelete(): Response
    {
        (new DictAdminService())->deleteItem($this->requiredId($this->request->post()), $this->userId());
        return ApiResponse::success();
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