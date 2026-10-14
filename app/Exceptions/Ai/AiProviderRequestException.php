<?php

namespace App\Exceptions\Ai;

use RuntimeException;

class AiProviderRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
    ) {
        parent::__construct($message);
    }

    public function indicatesExhaustedCredential(): bool
    {
        return \in_array($this->statusCode, [403, 429], true);
    }
}
