<?php

namespace App\Jobs;

use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Services\Ai\AiProviderPool;
use App\Services\Archives\ArchiveRegisterImporter;
use App\Services\Archives\ArchiveRegisterSpreadsheetReader;
use App\Services\Archives\PdfScanEngineService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessArchiveExtraction implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public bool $usedOcr = false;

    public bool $forceAi = false;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $archiveId,
        bool $usedOcr = false,
        bool $forceAi = false,
    ) {
        $this->usedOcr = $usedOcr;
        $this->forceAi = $forceAi;
        $this->onQueue('ai-processing');
    }

    public function handle(
        AiProviderPool $providerPool,
        ArchiveRegisterSpreadsheetReader $spreadsheetReader,
        ArchiveRegisterImporter $spreadsheetImporter,
        PdfScanEngineService $pdfScanEngine,
    ): void {
        $archive = ArsipAsli::query()->findOrFail($this->archiveId);

        if (! $this->forceAi) {
            $spreadsheetRecords = $spreadsheetReader->read($archive);

            if ($spreadsheetRecords !== null) {
                $spreadsheetImporter->import($archive, $spreadsheetRecords);

                return;
            }

            if (mb_strtolower(pathinfo($archive->file_name_original, PATHINFO_EXTENSION)) === 'pdf') {
                $localRecord = $pdfScanEngine->parseText(
                    (string) $archive->teks_mentah,
                    $pdfScanEngine->countPages($archive),
                    $this->usedOcr ? 'Tesseract OCR' : 'Regex Lokal',
                    $this->usedOcr,
                );

                if ($localRecord['kode_arsip'] !== null && $localRecord['isi_ringkas'] !== null) {
                    $archive->update([
                        'hasil_pemindaian' => [$localRecord],
                        'scan_status' => 'success',
                    ]);

                    return;
                }
            }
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
        $records = array_map(fn (array $record): array => [
            ...$record,
            'sumber_ekstraksi' => 'AI Fallback',
            'butuh_verifikasi' => $this->usedOcr || (bool) ($record['butuh_verifikasi'] ?? false),
        ], $result->records);

        $archive->update([
            'hasil_pemindaian' => $records,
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
