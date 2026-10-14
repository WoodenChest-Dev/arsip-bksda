<?php

namespace App\Services\Ai;

use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\DataTransferObjects\Ai\AiExtractionResult;
use App\Exceptions\Ai\AiProviderPoolExhaustedException;
use App\Exceptions\Ai\AiProviderRequestException;
use App\Models\AiCredential;
use Illuminate\Support\Facades\Log;

class AiProviderPool
{
    public function __construct(
        private readonly AiProviderAdapterRegistry $adapters,
    ) {}

    public function extract(AiExtractionRequest $request): AiExtractionResult
    {
        $credentials = AiCredential::query()
            ->where('status', 'active')
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        if ($credentials->isEmpty()) {
            throw new AiProviderPoolExhaustedException;
        }

        foreach ($credentials as $credential) {
            $adapter = $this->adapters->forProvider($credential->provider_name);

            try {
                return $adapter->extract($request, $credential->api_key);
            } catch (AiProviderRequestException $exception) {
                if (! $exception->indicatesExhaustedCredential()) {
                    throw $exception;
                }

                AiCredential::query()
                    ->whereKey($credential->getKey())
                    ->where('status', 'active')
                    ->update(['status' => 'exhausted']);

                Log::warning('Kredensial AI ditandai habis; mencoba provider berikutnya.', [
                    'credential_id' => $credential->getKey(),
                    'provider_name' => $credential->provider_name,
                    'http_status' => $exception->statusCode,
                ]);
            }
        }

        throw new AiProviderPoolExhaustedException;
    }
}
