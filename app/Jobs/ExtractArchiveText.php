<?php

namespace App\Jobs;

use App\Models\ArsipAsli;
use App\Services\Archives\ArchiveTextExtractor;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExtractArchiveText implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $archiveId,
    ) {
        $this->onQueue('file-extraction');
    }

    public function handle(ArchiveTextExtractor $extractor): void
    {
        $archive = ArsipAsli::query()->findOrFail($this->archiveId);
        $extraction = $extractor->extractForProcessing($archive);

        $archive->update([
            'teks_mentah' => $extraction->text,
        ]);

        ProcessArchiveExtraction::dispatch($archive->id, $extraction->usedOcr);
    }

    public function failed(?Throwable $exception): void
    {
        ArsipAsli::query()
            ->whereKey($this->archiveId)
            ->update(['scan_status' => 'failed']);

        Log::error('Ekstraksi teks arsip gagal setelah seluruh percobaan queue habis.', [
            'arsip_id' => $this->archiveId,
            'exception_type' => $exception === null ? null : $exception::class,
        ]);
    }
}
