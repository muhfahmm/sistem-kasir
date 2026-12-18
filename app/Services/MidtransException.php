<?php

namespace App\Services;

use RuntimeException;
use Throwable;

class MidtransException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $shouldReleaseReservation = true,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
