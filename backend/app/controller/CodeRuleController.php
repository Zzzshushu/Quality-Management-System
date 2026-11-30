<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\CodeRuleService;
use think\Response;

class CodeRuleController extends BaseController
{
    public function next(): Response
    {
        $ruleCode = trim((string) $this->request->get('rule_code', ''));
        if ($ruleCode === '') {
            throw new BusinessException(422, 'rule_code 不能为空');
        }
        return ApiResponse::success(['rule_code' => $ruleCode, 'code' => (new CodeRuleService())->next($ruleCode)]);
    }

    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new CodeRuleService())->list($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success((new CodeRuleService())->save($this->request->post(), $this->userId()));
    }

    public function delete(): Response
    {
        $id = (int) ($this->request->post('id') ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        (new CodeRuleService())->delete($id, $this->userId());
        return ApiResponse::success();
    }
}
