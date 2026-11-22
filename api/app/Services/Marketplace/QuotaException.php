<?php

namespace App\Services\Marketplace;

use RuntimeException;

class QuotaException extends RuntimeException
{
    public function __construct(public string $errorCode, string $message, public int $status = 409, public array $extra = [])
    {
        parent::__construct($message);
    }
}
