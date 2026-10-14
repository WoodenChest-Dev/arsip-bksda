<?php

namespace Tests\Feature;

use App\Filament\Pages\UploadArchive;
use App\Models\ArsipAsli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Tests\TestCase;

class UploadArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_the_archive_upload_page(): void
    {
        $this->get('/admin/upload-archive')
            ->assertRedirect('/admin/login');
    }

    public function test_authenticated_users_can_open_the_archive_upload_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/upload-archive')
            ->assertOk()
            ->assertSee('Unggah Arsip')
            ->assertSee('provider AI eksternal yang aktif (Gemini)')
            ->assertSee('maksimum 20 MB');
    }

    public function test_valid_pdf_is_saved_privately_with_pending_scan_status(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent(
            'laporan.pdf',
            '%PDF-'.str_repeat('x', 128 * 1024 - 5),
        );

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->call('saveArchive')
            ->assertHasNoErrors();

        $archive = ArsipAsli::query()->sole();

        $this->assertSame($user->id, $archive->uploader_id);
        $this->assertSame('laporan.pdf', $archive->file_name_original);
        $this->assertSame('application/pdf', $archive->mime_type);
        $this->assertSame('pending', $archive->scan_status);
        $this->assertSame(128, $archive->file_size_kb);
        Storage::disk('local')->assertExists($archive->file_path);
        $this->assertStringStartsWith('arsip/', $archive->file_path);
        Queue::assertPushedOn('file-extraction', \App\Jobs\ExtractArchiveText::class);
    }

    public function test_legacy_and_modern_excel_files_are_accepted(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();

        $files = [
            $this->createSpreadsheetUpload('data.xls'),
            $this->createSpreadsheetUpload('data.xlsx'),
        ];

        foreach ($files as $file) {
            Livewire::actingAs($user)
                ->test(UploadArchive::class)
                ->set('data.file', $file)
                ->call('saveArchive')
                ->assertHasNoErrors();
        }

        $this->assertSame(2, ArsipAsli::query()->count());
        $this->assertSame(
            ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            ArsipAsli::query()->orderBy('id')->pluck('mime_type')->all(),
        );
    }

    public function test_valid_xls_workbook_is_accepted_without_relying_on_the_detected_mime_type(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        $file = $this->createSpreadsheetUpload('laporan-lama.xls');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->call('saveArchive')
            ->assertHasNoErrors();

        $archive = ArsipAsli::query()->sole();

        $this->assertSame('application/vnd.ms-excel', $archive->mime_type);
        Storage::disk('local')->assertExists($archive->file_path);
        Queue::assertPushedOn('file-extraction', \App\Jobs\ExtractArchiveText::class);
    }

    public function test_upload_rejects_unsupported_or_mismatched_file_types(): void
    {
        $user = User::factory()->create();

        foreach ([
            UploadedFile::fake()->create('catatan.txt', 12, 'text/plain'),
            UploadedFile::fake()->create('muatan.exe', 12, 'application/pdf'),
        ] as $file) {
            Livewire::actingAs($user)
                ->test(UploadArchive::class)
                ->set('data.file', $file)
                ->call('saveArchive')
                ->assertHasErrors(['data.file']);
        }

        $this->assertSame(0, ArsipAsli::query()->count());
    }

    public function test_upload_rejects_files_larger_than_20_megabytes(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('terlalu-besar.pdf', 20481, 'application/pdf');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->call('saveArchive')
            ->assertHasErrors(['data.file']);

        $this->assertSame(0, ArsipAsli::query()->count());
    }

    public function test_livewire_temporary_upload_limit_matches_the_20_mb_archive_limit(): void
    {
        $this->assertSame(['required', 'file', 'max:20480'], FileUploadConfiguration::rules());
    }

    public function test_invalid_spreadsheet_contents_are_rejected_even_when_the_extension_is_allowed(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('palsu.xls', 'bukan workbook Excel');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->call('saveArchive')
            ->assertHasErrors(['data.file']);

        $this->assertDatabaseCount('arsip_asli', 0);
    }

    private function createSpreadsheetUpload(string $filename): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'parido-test-spreadsheet-');

        if (! \is_string($path)) {
            throw new \RuntimeException('Tidak dapat membuat file spreadsheet untuk pengujian.');
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;

        try {
            $spreadsheet->getActiveSheet()->setCellValue('A1', 'Data uji');

            $writer = match (mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
                'xls' => new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet),
                'xlsx' => new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet),
                default => throw new \InvalidArgumentException('Ekstensi spreadsheet pengujian tidak didukung.'),
            };
            $writer->save($path);
            $contents = file_get_contents($path);

            if (! \is_string($contents)) {
                throw new \RuntimeException('Tidak dapat membaca spreadsheet hasil pengujian.');
            }
        } finally {
            $spreadsheet->disconnectWorksheets();

            if (is_file($path)) {
                unlink($path);
            }
        }

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }
}
