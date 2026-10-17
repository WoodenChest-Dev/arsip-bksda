<?php

namespace Tests\Feature;

use App\Filament\Pages\UploadArchive;
use App\Models\ArsipAsli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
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
            ->assertSee('ARSIP-BKSDA')
            ->assertSee('Unggah Arsip')
            ->assertSee('tanpa pemindaian AI')
            ->assertSee('Data sudah rapi dan terstruktur')
            ->assertSee('maksimum 20 MB')
            ->assertSee('sm:flex-row', false);
    }

    public function test_unstructured_pdf_is_saved_privately_for_manual_entry_without_queueing_ai(): void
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
        $this->assertSame('success', $archive->scan_status);
        $this->assertSame(128, $archive->file_size_kb);
        Storage::disk('local')->assertExists($archive->file_path);
        $this->assertStringStartsWith('arsip/', $archive->file_path);
        Queue::assertNothingPushed();

        $this->actingAs($user)
            ->get('/admin/upload-archive')
            ->assertOk()
            ->assertSee('Tambah data manual');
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
        $this->assertSame(['success', 'success'], ArsipAsli::query()->orderBy('id')->pluck('scan_status')->all());
        Queue::assertNothingPushed();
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
        $this->assertSame('success', $archive->scan_status);
        Queue::assertNothingPushed();
    }

    public function test_structured_register_spreadsheet_is_imported_immediately_without_queueing(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        $file = $this->createArchiveRegisterUpload('register.xls');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->set('data.structured_data', true)
            ->call('saveArchive')
            ->assertHasNoErrors();

        $archive = ArsipAsli::query()->sole();

        $this->assertSame('success', $archive->scan_status);
        $this->assertSame($user->id, $archive->uploader_id);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'uploader_id' => $user->id,
            'no_urut' => 1,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
            'indeks' => 'Perencanaan Tahunan',
            'jumlah' => '2',
            'satuan' => 'Berkas',
            'keterangan_nasib_akhir' => 'TETAP',
        ]);
        $this->assertDatabaseCount('data_terpilah', 1);
        Storage::disk('local')->assertExists($archive->file_path);
        Queue::assertNothingPushed();
    }

    public function test_structured_import_rejects_workbooks_without_register_columns(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        $file = $this->createSpreadsheetUpload('data.xls');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->set('data.structured_data', true)
            ->call('saveArchive')
            ->assertHasErrors(['data.file']);

        $this->assertDatabaseCount('arsip_asli', 0);
        $this->assertDatabaseCount('data_terpilah', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('arsip'));
        Queue::assertNothingPushed();
    }

    public function test_structured_import_cannot_be_selected_for_pdf_files(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        $file = UploadedFile::fake()->createWithContent('laporan.pdf', '%PDF-'.str_repeat('x', 128));

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->set('data.structured_data', true)
            ->call('saveArchive')
            ->assertHasErrors(['data.file']);

        $this->assertDatabaseCount('arsip_asli', 0);
        Queue::assertNothingPushed();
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

        $spreadsheet = new Spreadsheet;

        try {
            $spreadsheet->getActiveSheet()->setCellValue('A1', 'Data uji');

            $writer = match (mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
                'xls' => new Xls($spreadsheet),
                'xlsx' => new Xlsx($spreadsheet),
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

    private function createArchiveRegisterUpload(string $filename): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'parido-test-register-');

        if (! \is_string($path)) {
            throw new \RuntimeException('Tidak dapat membuat file register untuk pengujian.');
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['NO URUT', 'NOMOR ARSIP', null, null, 'INDEX', 'JENIS / SERIES ARSIP', 'TK PERKEMBANGAN', 'KURUN WAKTU', 'JUMLAH', null, 'KONDISI', 'BOX', 'KETERANGAN NASIB AKHIR'],
        ], null, 'B3');
        $sheet->fromArray([
            ['1', '0211', null, 'BKSDA DKI/2026', 'Perencanaan Tahunan', 'Laporan', 'Asli', '2021', '2', 'Berkas', 'Baik', 'Box A', 'TETAP'],
        ], null, 'B5');

        try {
            $writer = match (mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
                'xls' => new Xls($spreadsheet),
                'xlsx' => new Xlsx($spreadsheet),
                default => throw new \InvalidArgumentException('Ekstensi register pengujian tidak didukung.'),
            };
            $writer->save($path);
            $contents = file_get_contents($path);

            if (! \is_string($contents)) {
                throw new \RuntimeException('Tidak dapat membaca register hasil pengujian.');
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
