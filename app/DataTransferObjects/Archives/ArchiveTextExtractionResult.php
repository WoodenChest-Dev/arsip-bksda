<?php

namespace App\DataTransferObjects\Archives;

final readonly class ArchiveTextExtractionResult
{
    public function __construct(
        public string $text,
        public bool $usedOcr = false,
    ) {}
}
