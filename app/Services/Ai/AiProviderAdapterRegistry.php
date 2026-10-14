<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProviderAdapter;
use App\Exceptions\Ai\AiProviderAdapterNotRegisteredException;

class AiProviderAdapterRegistry
{
    /**
     * @var array<string, AiProviderAdapter>
     */
    private array $adapters = [];

    public function register(string $providerName, AiProviderAdapter $adapter): void
    {
        $this->adapters[$this->normalizeProviderName($providerName)] = $adapter;
    }

    public function forProvider(string $providerName): AiProviderAdapter
    {
        $adapter = $this->adapters[$this->normalizeProviderName($providerName)] ?? null;

        if ($adapter === null) {
            throw AiProviderAdapterNotRegisteredException::forProvider($providerName);
        }

        return $adapter;
    }

    private function normalizeProviderName(string $providerName): string
    {
        return mb_strtolower(trim($providerName));
    }
}
