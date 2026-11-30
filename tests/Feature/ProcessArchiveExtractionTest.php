<?php

namespace Tests\Feature;

use App\Contracts\Ai\AiProviderAdapter;
use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\DataTransferObjects\Ai\AiExtractionResult;
use App\Exceptions\Ai\AiProviderPoolExhaustedException;
use App\Jobs\ProcessArchiveExtraction;
use App\Models\AiCredential;
use App\Models\ArsipAsli;
use App\Models\User;
use App\Services\Ai\AiProviderAdapterRegistry;
use App\Services\Ai\AiProviderPool;
use App\Services\Archives\ArchiveRegisterImporter;
use App\Services\Archives\ArchiveRegisterSpreadsheetReader;
use App\Services\Archives\PdfScanEngineService;
use Closure;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class ProcessArchiveExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_it_dispatches_encrypted_extraction_jobs_to_the_ai_queue(): void
    {
        config(['queue.default' => 'database']);
        $job = new ProcessArchiveExtraction(12);

        $this->assertInstanceOf(ShouldBeEncrypted::class, $job);

        dispatch($job);

        $this->assertDatabaseHas('antrean_pekerjaan', ['queue' => 'ai-processing']);

        $payload = DB::table('antrean_pekerjaan')->value('payload');

        $this->assertIsString($payload);
        $this->assertStringNotContainsString('Teks rahasia hasil ekstraksi', $payload);
    }

    public function test_it_saves_ai_output_as_a_preview_without_committing_archive_rows(): void
    {
        $archive = $this->createArchive();
        $archive->update(['teks_mentah' => 'Isi dokumen']);
        $credential = $this->createCredential();
        $registry = new AiProviderAdapterRegistry;
        $registry->register('Provider Uji', new FakeArchiveExtractionAdapter(
            fn (AiExtractionRequest $request, string $apiKey): AiExtractionResult => new AiExtractionResult([
                [
                    'no_urut' => '1',
                    'nomor_arsip' => '0211',
                    'kode_arsip' => 'BKSDA DKI/2026',
                    'indeks' => 'Laporan',
                    'jenis_series_arsip' => 'Laporan',
                    'tingkat_perkembangan' => 'Asli',
                    'kurun_waktu' => '2021',
                    'jumlah' => '1',
                    'satuan' => 'Berkas',
                    'kondisi' => 'Baik',
                    'box' => 'Box A',
                    'keterangan_nasib_akhir' => 'MUSNAH',
                    'raw_json' => ['teks' => $request->text],
                ],
            ]),
        ));

        (new ProcessArchiveExtraction($archive->id))
            ->handle(
                new AiProviderPool($registry),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        $archive->refresh();

        $this->assertSame('success', $archive->scan_status);
        $this->assertSame('0211', $archive->hasil_pemindaian[0]['nomor_arsip']);
        $this->assertSame('BKSDA DKI/2026', $archive->hasil_pemindaian[0]['kode_arsip']);
        $this->assertSame('1', $archive->hasil_pemindaian[0]['jumlah']);
        $this->assertSame('Berkas', $archive->hasil_pemindaian[0]['satuan']);
        $this->assertSame('AI Fallback', $archive->hasil_pemindaian[0]['sumber_ekstraksi']);
        $this->assertSame('Isi dokumen', $archive->hasil_pemindaian[0]['raw_json']['teks']);
        $this->assertSame('active', $credential->fresh()->status);
        $this->assertDatabaseCount('data_terpilah', 0);
    }

    public function test_manual_ai_reprocessing_skips_local_rules_and_marks_its_source(): void
    {
        $archive = $this->createArchive();
        $archive->update([
            'teks_mentah' => implode("\n", [
                'SURAT TUGAS',
                'S. 1009/K.13/SKW-II/12/2019',
                '',
                'Untuk : Melaksanakan patroli kawasan konservasi',
            ]),
        ]);
        $this->createCredential();
        $registry = new AiProviderAdapterRegistry;
        $registry->register('Provider Uji', new FakeArchiveExtractionAdapter(
            fn (AiExtractionRequest $request, string $apiKey): AiExtractionResult => new AiExtractionResult([
                [
                    'no_urut' => '1',
                    'nomor_arsip' => 'manual-ai',
                    'kode_arsip' => 'KLHK/AI',
                    'indeks' => 'Hasil AI manual',
                    'jenis_series_arsip' => 'Surat',
                    'tingkat_perkembangan' => 'Asli',
                    'kurun_waktu' => '2019',
                    'jumlah' => '1',
                    'satuan' => 'Lembar',
                    'kondisi' => 'Baik',
                    'box' => null,
                    'keterangan_nasib_akhir' => null,
                    'raw_json' => ['teks' => $request->text],
                ],
            ]),
        ));

        (new ProcessArchiveExtraction($archive->id, false, true))
            ->handle(
                new AiProviderPool($registry),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        $record = $archive->fresh()->hasil_pemindaian[0];

        $this->assertSame('manual-ai', $record['nomor_arsip']);
        $this->assertSame('AI Fallback', $record['sumber_ekstraksi']);
        $this->assertSame('success', $archive->fresh()->scan_status);
    }

    public function test_it_imports_archive_register_spreadsheets_locally_without_calling_ai(): void
    {
        Storage::fake('local');
        Storage::disk('local')->makeDirectory('arsip');
        $path = Storage::disk('local')->path('arsip/register.xls');
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['NO URUT', 'NOMOR ARSIP', null, null, 'INDEX', 'JENIS / SERIES ARSIP', 'TK PERKEMBANGAN', 'KURUN WAKTU', 'JUMLAH', null, 'KONDISI', 'BOX', 'KETERANGAN NASIB AKHIR'],
        ], null, 'B3');
        $sheet->fromArray([
            ['1', '2', null, null, '4', '5', '6', '7', '8', null, '9', '10', '11'],
            ['1', '0211', null, 'BKSDA DKI/2026', 'Perencanaan Tahunan', 'Laporan', 'Asli', '2021', '1', 'Berkas', 'Baik', 'Box A', 'MUSNAH'],
            ['2', '0212', null, 'BKSDA DKI/2026', 'Perencanaan Bulanan', 'Laporan', 'Salinan', '2020', '2', 'Jilid', 'Baik', 'Box B', 'TETAP'],
        ], null, 'B4');
        (new Xls($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $archive = $this->createArchive();
        $archive->update([
            'file_name_original' => 'register.xls',
            'file_path' => 'arsip/register.xls',
        ]);

        (new ProcessArchiveExtraction($archive->id))
            ->handle(
                app(AiProviderPool::class),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        $archive->refresh();

        $this->assertSame('success', $archive->scan_status);
        $this->assertDatabaseCount('data_terpilah', 2);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'no_urut' => 1,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
            'indeks' => 'Perencanaan Tahunan',
            'jumlah' => '1',
            'satuan' => 'Berkas',
            'kondisi' => 'Baik',
            'keterangan_nasib_akhir' => 'MUSNAH',
        ]);
    }

    public function test_it_processes_encrypted_archive_text_through_the_registered_gemini_adapter(): void
    {
        $archive = $this->createArchive();
        $archive->update(['teks_mentah' => 'Isi dokumen tersimpan terenkripsi']);
        $this->createCredential('Gemini', 'gemini-test-key', 1);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => '{"records":[{"no_urut":"1","nomor_arsip":"0211","kode_arsip":"BKSDA DKI/2026","indeks":"Laporan","jenis_series_arsip":"Laporan","tingkat_perkembangan":"Asli","kurun_waktu":"2021","jumlah":"1","satuan":"Berkas","kondisi":"Baik","box":"Box A","keterangan_nasib_akhir":"MUSNAH"}]}',
                        ]],
                    ],
                ]],
            ]),
        ]);

        (new ProcessArchiveExtraction($archive->id))
            ->handle(
                app(AiProviderPool::class),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        $archive->refresh();

        $this->assertSame('success', $archive->scan_status);
        $this->assertSame('0211', $archive->hasil_pemindaian[0]['nomor_arsip']);
        $this->assertSame('BKSDA DKI/2026', $archive->hasil_pemindaian[0]['kode_arsip']);
        $this->assertDatabaseCount('data_terpilah', 0);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'gemini-test-key')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'Isi dokumen tersimpan terenkripsi'));
    }

    public function test_it_sends_only_the_three_latest_reviewed_examples_to_gemini(): void
    {
        $archive = $this->createArchive();
        $archive->update(['teks_mentah' => 'Dokumen baru']);
        $this->createCredential('Gemini', 'gemini-test-key', 1);

        for ($index = 1; $index <= 4; $index++) {
            $exampleArchive = $this->createArchive($archive->uploader);
            $exampleArchive->dataTerpilah()->create([
                'uploader_id' => $archive->uploader_id,
                'nomor_arsip' => '021'.$index,
                'kode_arsip' => 'BKSDA DKI/'.$index,
                'indeks' => 'Hasil review '.$index,
                'raw_json' => ['indeks' => 'Hasil AI '.$index],
            ]);
        }

        $manualArchive = $this->createArchive($archive->uploader);
        $manualArchive->dataTerpilah()->create([
            'uploader_id' => $archive->uploader_id,
            'nomor_arsip' => 'manual',
            'raw_json' => null,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => '{"records":[]}']],
                    ],
                ]],
            ]),
        ]);

        (new ProcessArchiveExtraction($archive->id))
            ->handle(
                app(AiProviderPool::class),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        Http::assertSent(function (Request $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, 'Hasil AI 4')
                && str_contains($prompt, 'Hasil review 4')
                && str_contains($prompt, 'Hasil AI 3')
                && str_contains($prompt, 'Hasil review 3')
                && str_contains($prompt, 'Hasil AI 2')
                && str_contains($prompt, 'Hasil review 2')
                && ! str_contains($prompt, 'Hasil AI 1')
                && ! str_contains($prompt, 'manual');
        });
    }

    public function test_it_uses_local_rules_for_standard_pdfs_without_calling_ai(): void
    {
        $archive = $this->createArchive();
        $archive->update([
            'teks_mentah' => implode("\n", [
                'BALAI KONSERVASI SUMBER DAYA ALAM JAKARTA',
                'SURAT TUGAS',
                'S. 1009/K.13/SKW-II/12/2019',
                '',
                'Untuk : Melaksanakan patroli kawasan konservasi',
                '',
                'Ditetapkan di Jakarta',
                '12 Desember 2019',
                'Kepala Balai',
            ]),
        ]);

        (new ProcessArchiveExtraction($archive->id))
            ->handle(
                app(AiProviderPool::class),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        $archive->refresh();
        $record = $archive->hasil_pemindaian[0];

        $this->assertSame('success', $archive->scan_status);
        $this->assertSame('S. 1009/K.13/SKW-II/12/2019', $record['nomor_berkas']);
        $this->assertSame('SURAT TUGAS', $record['judul_arsip']);
        $this->assertSame(
            'Melaksanakan patroli kawasan konservasi bernomor S. 1009/K.13/SKW-II/12/2019',
            $record['isi_ringkas'],
        );
        $this->assertSame('12 Desember 2019', $record['tanggal_arsip']);
        $this->assertSame('1 Lembar', $record['jumlah_fisik']);
        $this->assertSame('Regex Lokal', $record['sumber_ekstraksi']);
        $this->assertFalse($record['butuh_verifikasi']);
        $this->assertDatabaseCount('data_terpilah', 0);
    }

    public function test_it_marks_locally_parsed_ocr_results_for_manual_verification(): void
    {
        $archive = $this->createArchive();
        $archive->update([
            'teks_mentah' => implode("\n", [
                'SURAT TUGAS',
                'S. 1009/K.13/SKW-II/12/2019',
                '',
                'Untuk : Melaksanakan patroli kawasan konservasi',
            ]),
        ]);

        (new ProcessArchiveExtraction($archive->id, true))
            ->handle(
                app(AiProviderPool::class),
                app(ArchiveRegisterSpreadsheetReader::class),
                app(ArchiveRegisterImporter::class),
                app(PdfScanEngineService::class),
            );

        $record = $archive->fresh()->hasil_pemindaian[0];

        $this->assertSame('Tesseract OCR', $record['sumber_ekstraksi']);
        $this->assertSame('Tesseract OCR', $record['raw_json']['sumber_ekstraksi']);
        $this->assertTrue($record['butuh_verifikasi']);
    }

    public function test_terminal_failure_marks_the_archive_as_failed(): void
    {
        $archive = $this->createArchive();

        (new ProcessArchiveExtraction($archive->id))
            ->failed(new AiProviderPoolExhaustedException);

        $this->assertSame('failed', $archive->fresh()->scan_status);
    }

    private function createArchive(?User $uploader = null): ArsipAsli
    {
        $uploader ??= User::factory()->create();

        $archive = ArsipAsli::create([
            'uploader_id' => $uploader->id,
            'file_name_original' => 'arsip.pdf',
            'file_path' => 'arsip/pending.pdf',
            'mime_type' => 'application/pdf',
            'file_size_kb' => 10,
            'scan_status' => 'pending',
        ]);

        $path = 'arsip/'.$archive->id.'.pdf';
        $archive->update(['file_path' => $path]);
        Storage::disk('local')->put($path, $this->minimalPdf('Contoh arsip PDF'));

        return $archive;
    }

    private function minimalPdf(string $text): string
    {
        $escapedText = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 72 720 Td ({$escapedText}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] '
                .'/Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";

        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf
            ."trailer\n<< /Size 6 /Root 1 0 R >>\n"
            ."startxref\n{$xrefOffset}\n%%EOF";
    }

    private function createCredential(
        string $providerName = 'Provider Uji',
        string $apiKey = 'key-uji',
        int $priority = 1,
    ): AiCredential {
        return AiCredential::create([
            'provider_name' => $providerName,
            'api_key' => $apiKey,
            'priority' => $priority,
        ]);
    }
}

final class FakeArchiveExtractionAdapter implements AiProviderAdapter
{
    /**
     * @param  Closure(AiExtractionRequest, string): AiExtractionResult  $callback
     */
    public function __construct(
        private readonly Closure $callback,
    ) {}

    public function extract(AiExtractionRequest $request, string $apiKey): AiExtractionResult
    {
        return ($this->callback)($request, $apiKey);
    }
}
