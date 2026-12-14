<?php

namespace Tests\Feature;

use App\Jobs\ExtractArchiveText;
use App\Jobs\ProcessArchiveExtraction;
use App\Models\ArsipAsli;
use App\Models\User;
use App\Services\Archives\ArchiveTextExtractor;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ArchiveTextExtractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_extracts_text_from_a_pdf_archive(): void
    {
        Storage::fake('local');
        Process::fake();
        $path = 'arsip/uji.pdf';
        Storage::disk('local')->put($path, $this->minimalPdf('Isi PDF digital yang cukup panjang untuk tidak memerlukan OCR'));
        $archive = $this->createArchive('uji.pdf', $path, 'application/pdf');

        $text = app(ArchiveTextExtractor::class)->extract($archive);

        $this->assertStringContainsString('Isi PDF digital yang cukup panjang untuk tidak memerlukan OCR', $text);
        Process::assertNothingRan();
    }

    public function test_it_uses_indonesian_ocr_when_a_pdf_has_no_extractable_text(): void
    {
        Storage::fake('local');
        config([
            'services.archive_ocr.tesseract_binary' => 'C:\\tools\\tesseract.exe',
            'services.archive_ocr.tessdata_dir' => 'C:\\data\\tessdata',
            'services.archive_ocr.pdftoppm_binary' => 'C:\\tools\\pdftoppm.exe',
            'services.archive_ocr.minimum_text_chars' => 30,
        ]);
        Process::fake(function ($process) {
            if (str_contains($process->command[0], 'pdftoppm')) {
                file_put_contents($process->command[5].'-1.png', 'fake image');

                return Process::result();
            }

            return Process::result('SURAT TUGAS hasil OCR bahasa Indonesia');
        });

        $path = 'arsip/hasil-scan.pdf';
        Storage::disk('local')->put($path, $this->minimalPdf(''));
        $archive = $this->createArchive('hasil-scan.pdf', $path, 'application/pdf');

        Queue::fake();
        (new ExtractArchiveText($archive->id))->handle(app(ArchiveTextExtractor::class));

        $this->assertStringContainsString(
            'SURAT TUGAS hasil OCR bahasa Indonesia',
            $archive->fresh()->teks_mentah,
        );
        Queue::assertPushed(ProcessArchiveExtraction::class, fn (ProcessArchiveExtraction $job): bool => $job->usedOcr);
        Process::assertRan(fn ($process): bool => str_contains($process->command[0], 'pdftoppm'));
        Process::assertRan(fn ($process): bool => str_contains($process->command[0], 'tesseract')
            && \in_array('ind', $process->command, true)
            && \in_array('--psm', $process->command, true)
            && \in_array('6', $process->command, true)
            && \in_array('tsv', $process->command, true)
            && \in_array('C:\\data\\tessdata', $process->command, true));
    }

    public function test_ocr_keeps_table_columns_and_page_order_from_tesseract_tsv(): void
    {
        Storage::fake('local');
        config(['services.archive_ocr.minimum_text_chars' => 1000]);
        Process::fake(function ($process) {
            if (str_contains($process->command[0], 'pdftoppm')) {
                file_put_contents($process->command[5].'-1.png', 'fake image');
                file_put_contents($process->command[5].'-2.png', 'fake image');

                return Process::result();
            }

            $page = str_contains($process->command[1], 'page-1.png') ? '1' : '2';
            $top = $page === '1' ? '10' : '30';

            return Process::result(implode("\n", [
                "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext",
                "5\t{$page}\t1\t1\t1\t1\t10\t{$top}\t10\t20\t95\t{$page}",
                "5\t{$page}\t2\t1\t1\t1\t100\t{$top}\t130\t20\t95\tUM/KSDA DKI/2001",
                "5\t{$page}\t3\t1\t1\t1\t300\t{$top}\t80\t20\t95\tKSA 03.02",
                "5\t{$page}\t4\t1\t1\t1\t450\t{$top}\t50\t20\t95\tINDEX",
                "5\t{$page}\t5\t1\t1\t1\t600\t{$top}\t100\t20\t95\tSERIES",
            ]));
        });

        $path = 'arsip/tabel.pdf';
        Storage::disk('local')->put($path, $this->minimalPdf(''));
        $archive = $this->createArchive('tabel.pdf', $path, 'application/pdf');

        $text = app(ArchiveTextExtractor::class)->extract($archive);

        $this->assertStringContainsString("1\tUM/KSDA DKI/2001\tKSA 03.02\tINDEX\tSERIES", $text);
        $this->assertStringContainsString("2\tUM/KSDA DKI/2001\tKSA 03.02\tINDEX\tSERIES", $text);
        $this->assertLessThan(strpos($text, 'Halaman 2'), strpos($text, 'Halaman 1'));
    }

    public function test_it_reports_pdfs_without_extractable_text_instead_of_silently_succeeding(): void
    {
        Storage::fake('local');
        config(['services.archive_ocr.minimum_text_chars' => 1000]);
        Process::fake(function ($process) {
            if (str_contains($process->command[0], 'pdftoppm')) {
                file_put_contents($process->command[5].'-1.png', 'fake image');
            }

            return Process::result();
        });
        $path = 'arsip/kosong.pdf';
        Storage::disk('local')->put($path, $this->minimalPdf(''));
        $archive = $this->createArchive('kosong.pdf', $path, 'application/pdf');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tidak ditemukan teks yang dapat diekstrak');

        app(ArchiveTextExtractor::class)->extract($archive);
    }

    public function test_it_extracts_values_from_xls_and_xlsx_archives(): void
    {
        Storage::fake('local');
        $extractor = app(ArchiveTextExtractor::class);

        foreach ([
            ['data.xls', 'application/vnd.ms-excel', Xls::class],
            [
                'data.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                Xlsx::class,
            ],
        ] as [$name, $mimeType, $writerClass]) {
            $path = 'arsip/'.$name;
            $diskPath = Storage::disk('local')->path($path);
            $directory = dirname($diskPath);

            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }

            $spreadsheet = new Spreadsheet;
            $spreadsheet->getActiveSheet()->fromArray([
                ['Nama', 'Wilayah'],
                ['Siti', 'Bandung'],
            ]);
            (new $writerClass($spreadsheet))->save($diskPath);
            $spreadsheet->disconnectWorksheets();

            $archive = $this->createArchive($name, $path, $mimeType);
            $text = $extractor->extract($archive);

            $this->assertStringContainsString('A1: Nama', $text);
            $this->assertStringContainsString('B2: Bandung', $text);
        }
    }

    public function test_extraction_job_encrypts_text_at_rest_and_keeps_archive_pending_for_ai_review(): void
    {
        Storage::fake('local');
        Queue::fake();
        config(['services.archive_ocr.minimum_text_chars' => 10]);
        Process::fake();
        $path = 'arsip/uji.pdf';
        Storage::disk('local')->put($path, $this->minimalPdf('Teks rahasia arsip'));
        $archive = $this->createArchive('uji.pdf', $path, 'application/pdf');
        $job = new ExtractArchiveText($archive->id);

        $job->handle(app(ArchiveTextExtractor::class));

        $storedText = DB::table('arsip_asli')->where('id', $archive->id)->value('teks_mentah');

        $this->assertIsString($storedText);
        $this->assertStringNotContainsString('Teks rahasia arsip', $storedText);
        $this->assertStringContainsString('Teks rahasia arsip', $archive->fresh()->teks_mentah);
        $this->assertSame('pending', $archive->fresh()->scan_status);
        Queue::assertPushed(ProcessArchiveExtraction::class, function (ProcessArchiveExtraction $job) use ($archive): bool {
            return $job->archiveId === $archive->id
                && $job instanceof ShouldBeEncrypted;
        });
    }

    public function test_terminal_extraction_failure_marks_archive_failed(): void
    {
        $archive = $this->createArchive('uji.pdf', 'arsip/missing.pdf', 'application/pdf');

        Log::spy();
        (new ExtractArchiveText($archive->id))->failed(new \RuntimeException('Berkas tidak ditemukan.'));

        $this->assertSame('failed', $archive->fresh()->scan_status);
    }

    private function createArchive(string $name, string $path, string $mimeType): ArsipAsli
    {
        $user = User::factory()->create();

        return ArsipAsli::create([
            'uploader_id' => $user->id,
            'file_name_original' => $name,
            'file_path' => $path,
            'mime_type' => $mimeType,
            'file_size_kb' => 1,
            'scan_status' => 'pending',
        ]);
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
}
