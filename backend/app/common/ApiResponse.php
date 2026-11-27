<?php

namespace app\common;

use think\Response;

final class ApiResponse
{
    public static function success(mixed $data = null, string $message = 'success'): Response
    {
        return self::payload(0, $message, $data);
    }

    public static function error(int $code, string $message, mixed $data = null): Response
    {
        return self::payload($code, $message, $data);
    }

    public static function pagination(
        array $list,
        int $total,
        int $page,
        int $pageSize
    ): Response {
        $totalPages = $pageSize > 0 ? (int) ceil($total / $pageSize) : 0;

        return self::success([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'pagination' => [
                'total_pages' => $totalPages,
                'has_next' => $page < $totalPages,
            ],
        ]);
    }

    private static function payload(int $code, string $message, mixed $data): Response
    {
        return json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'timestamp' => time(),
        ], 200);
    }
}

