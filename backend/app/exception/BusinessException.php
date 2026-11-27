<?php

namespace app\exception;

use RuntimeException;

class BusinessException extends RuntimeException
{
    private mixed $data;
    private int $businessCode;

    public function __construct(
        int $businessCode,
        string $message,
        mixed $data = null
    ) {
        parent::__construct($message, $businessCode);
        $this->businessCode = $businessCode;
        $this->data = $data;
    }

    public function getBusinessCode(): int
    {
        return $this->businessCode;
    }

    public function getData(): mixed
    {
        return $this->data;
    }
}

