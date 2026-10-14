<?php

namespace App\Exceptions\Ai;

use RuntimeException;

class AiProviderAdapterNotRegisteredException extends RuntimeException
{
    public static function forProvider(string $providerName): self
    {
        return new self("Adapter AI untuk provider [{$providerName}] belum didaftarkan.");
    }
}
