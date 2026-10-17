<?php

namespace App\Jobs;

use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Services\Ai\AiProviderPool;
use App\Services\Archives\ArchiveRegisterImporter;
use App\Services\Archives\ArchiveRegisterSpreadsheetReader;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessArchiveExtraction implements ShouldBeEncrypted, ShouldQueue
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
        $this->onQueue('ai-processing');
    }

    public function handle(
        AiProviderPool $providerPool,
        ArchiveRegisterSpreadsheetReader $spreadsheetReader,
        ArchiveRegisterImporter $spreadsheetImporter,
    ): void {
        $archive = ArsipAsli::query()->findOrFail($this->archiveId);
        $spreadsheetRecords = $spreadsheetReader->read($archive);

        if ($spreadsheetRecords !== null) {
            $spreadsheetImporter->import($archive, $spreadsheetRecords);

            return;
        }

        $examples = DataTerpilah::query()
            ->whereNotNull('raw_json')
            ->orderByDesc('id')
            ->limit(3)
            ->get([
                'raw_json',
                'no_urut',
                'nomor_arsip',
                'kode_arsip',
                'indeks',
                'jenis_series_arsip',
                'tingkat_perkembangan',
                'kurun_waktu',
                'jumlah',
                'satuan',
                'kondisi',
                'box',
                'keterangan_nasib_akhir',
            ])
            ->map(static fn (DataTerpilah $record): array => [
                'hasil_ai' => $record->raw_json,
                'hasil_review' => [
                    'no_urut' => $record->no_urut === null ? null : (string) $record->no_urut,
                    'nomor_arsip' => $record->nomor_arsip,
                    'kode_arsip' => $record->kode_arsip,
                    'indeks' => $record->indeks,
                    'jenis_series_arsip' => $record->jenis_series_arsip,
                    'tingkat_perkembangan' => $record->tingkat_perkembangan,
                    'kurun_waktu' => $record->kurun_waktu,
                    'jumlah' => $record->jumlah,
                    'satuan' => $record->satuan,
                    'kondisi' => $record->kondisi,
                    'box' => $record->box,
                    'keterangan_nasib_akhir' => $record->keterangan_nasib_akhir,
                ],
            ])
            ->all();

        $result = $providerPool->extract(new AiExtractionRequest((string) $archive->teks_mentah, $examples));

        $archive->update([
            'hasil_pemindaian' => $result->records,
            'scan_status' => 'success',
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        ArsipAsli::query()
            ->whereKey($this->archiveId)
            ->update(['scan_status' => 'failed']);

        Log::error('Pemindaian arsip gagal setelah seluruh percobaan queue habis.', [
            'arsip_id' => $this->archiveId,
            'exception_type' => $exception === null ? null : $exception::class,
        ]);
    }
}
