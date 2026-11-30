<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\LogService;
use think\Response;

class LogController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new LogService())->list($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }
}
