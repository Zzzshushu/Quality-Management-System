<?php

namespace app\common;

use think\Request;

final class PageRequest
{
    public static function from(Request $request): array
    {
        $page = max(1, (int) $request->get('page', 1));
        $pageSize = min(100, max(1, (int) $request->get('page_size', 20)));

        return [$page, $pageSize];
    }
}
