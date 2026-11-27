<?php

namespace app\exception;

use app\common\ApiResponse;
use think\db\exception\DbException;
use think\exception\Handle;
use think\exception\ValidateException;
use think\Response;
use Throwable;

class ExceptionHandle extends Handle
{
    public function render($request, Throwable $exception): Response
    {
        if ($exception instanceof BusinessException) {
            return ApiResponse::error(
                $exception->getBusinessCode(),
                $exception->getMessage(),
                $exception->getData()
            );
        }

        if ($exception instanceof ValidateException) {
            return ApiResponse::error(422, $exception->getMessage());
        }

        if ($exception instanceof DbException) {
            return ApiResponse::error(5003, '数据库异常，请稍后重试');
        }

        if (config('app.app_debug')) {
            return ApiResponse::error(500, $exception->getMessage(), [
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }

        return ApiResponse::error(500, '服务器内部错误');
    }
}

