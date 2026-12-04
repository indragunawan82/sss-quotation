<?php

namespace App\Exceptions;

use RuntimeException;

class EmailDeliveryException extends RuntimeException
{
    public function __construct(string $message, public bool $uncertain = false)
    {
        parent::__construct($message);
    }
}
