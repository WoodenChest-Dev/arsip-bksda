<?php

namespace App\Contracts\Ai;

use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\DataTransferObjects\Ai\AiExtractionResult;

interface AiProviderAdapter
{
    public function extract(AiExtractionRequest $request, string $apiKey): AiExtractionResult;
}
