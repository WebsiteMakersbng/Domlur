<?php

namespace App\Services\Marketplace\Billing;

use RuntimeException;

/** A refusal with an API error code and HTTP status, like QuotaException. */
class BillingException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422, public readonly array $extra = [])
    {
        parent::__construct($message);
    }
}
