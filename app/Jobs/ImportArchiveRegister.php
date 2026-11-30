<?php

namespace App\Jobs;

use App\Models\ArsipAsli;
use App\Services\Archives\ArchiveRegisterImporter;
use App\Services\Archives\ArchiveRegisterSpreadsheetReader;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportArchiveRegister implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $archiveId,
    ) {
        $this->onQueue('file-extraction');
    }

    public function handle(
        ArchiveRegisterSpreadsheetReader $reader,
        ArchiveRegisterImporter $importer,
    ): void {
        $archive = ArsipAsli::query()->findOrFail($this->archiveId);
        $records = $reader->read($archive);

        if ($records === null || $records === []) {
            $archive->update(['scan_status' => 'failed']);

            Log::warning('Impor register arsip gagal karena format tidak didukung atau tidak berisi data.', [
                'arsip_id' => $archive->id,
                'reason' => $records === null ? 'unsupported_register_format' : 'empty_register',
            ]);

            return;
        }

        $importer->import($archive, $records);
    }

    public function failed(?Throwable $exception): void
    {
        ArsipAsli::query()
            ->whereKey($this->archiveId)
            ->update(['scan_status' => 'failed']);

        Log::error('Impor register arsip gagal setelah seluruh percobaan queue habis.', [
            'arsip_id' => $this->archiveId,
            'exception_type' => $exception === null ? null : $exception::class,
        ]);
    }
}
