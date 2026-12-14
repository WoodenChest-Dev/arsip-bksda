<?php

namespace Tests\Feature;

use App\Filament\Pages\UploadArchive;
use App\Jobs\ExtractArchiveText;
use App\Jobs\ImportArchiveRegister;
use App\Models\ArsipAsli;
use App\Models\User;
use App\Services\Archives\ArchiveRegisterImporter;
use App\Services\Archives\ArchiveRegisterSpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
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
            ->assertSee('Data sudah rapi dan terstruktur')
            ->assertSee('PDF, XLS, atau XLSX')
            ->assertSee('Maks. 20 MB')
            ->assertSee('Panduan penggunaan')
            ->assertSee('acceptedFileTypes: null')
            ->assertDontSee('accept=".pdf,.xls,.xlsx"', false)
            ->assertSee('sm:flex-row', false)
            ->assertSee(Vite::asset('resources/css/app.css'), false);
    }

    public function test_unstructured_pdf_is_saved_privately_and_queued_for_local_extraction(): void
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
        Queue::assertPushed(ExtractArchiveText::class, fn (ExtractArchiveText $job): bool => $job->archiveId === $archive->id);

        $this->actingAs($user)
            ->get('/admin/upload-archive')
            ->assertOk()
            ->assertSee('Sedang diproses')
            ->assertSee('Tunggu pemindaian selesai')
            ->assertDontSee('Tambah data manual');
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

    public function test_structured_register_spreadsheet_is_queued_and_imported_by_the_worker(): void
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

        $this->assertSame('pending', $archive->scan_status);
        $this->assertSame($user->id, $archive->uploader_id);
        Queue::assertPushed(
            ImportArchiveRegister::class,
            fn (ImportArchiveRegister $job): bool => $job->archiveId === $archive->id
                && $job->queue === 'file-extraction',
        );
        $this->assertDatabaseCount('data_terpilah', 0);

        (new ImportArchiveRegister($archive->id))->handle(
            app(ArchiveRegisterSpreadsheetReader::class),
            app(ArchiveRegisterImporter::class),
        );

        $this->assertSame('success', $archive->fresh()->scan_status);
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
        $this->assertDatabaseMissing('data_terpilah', [
            'file_id' => $archive->id,
            'nomor_arsip' => '0212',
        ]);
        Storage::disk('local')->assertExists($archive->file_path);
    }

    public function test_bksda_register_import_skips_template_rows_and_keeps_incomplete_archive_metadata(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->travelTo(now()->setDate(2026, 11, 30));
        $user = User::factory()->create();
        $file = $this->createBksdaArchiveRegisterUpload('register.xlsx');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->set('data.structured_data', true)
            ->call('saveArchive')
            ->assertHasNoErrors();

        $archive = ArsipAsli::query()->sole();

        $this->assertSame('pending', $archive->scan_status);
        Queue::assertPushed(
            ImportArchiveRegister::class,
            fn (ImportArchiveRegister $job): bool => $job->archiveId === $archive->id,
        );

        (new ImportArchiveRegister($archive->id))->handle(
            app(ArchiveRegisterSpreadsheetReader::class),
            app(ArchiveRegisterImporter::class),
        );

        $this->assertSame('success', $archive->fresh()->scan_status);
        $this->assertDatabaseCount('data_terpilah', 2);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'nomor_berkas' => '00001/KSDA DKI/26',
            'tahun' => 2019,
            'unit_kerja' => 'BKSDA Jakarta',
            'kode_klasifikasi' => 'OTL. 2.5',
            'judul_arsip' => 'Surat Tugas',
            'isi_ringkas' => 'Untuk kegiatan monitoring',
            'tanggal_arsip' => 'Desember 2019',
            'tingkat_perkembangan' => 'Copy',
            'jumlah_fisik' => '1 Lembar',
            'no_boks' => 'BOKS 1',
            'sumber_ekstraksi' => 'Excel Import',
            'is_lengkap' => true,
        ]);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'nomor_berkas' => '00002/KSDA DKI/26',
            'tahun' => 2020,
            'kode_klasifikasi' => 'OTL. 2.5',
            'jumlah_fisik' => '2 Lembar',
            'no_boks' => 'BOKS 2',
            'isi_ringkas' => null,
            'is_lengkap' => false,
            'status_arsip' => 'aktif',
        ]);
    }

    public function test_v4_register_import_maps_merged_archive_number_and_archive_fields_to_their_columns(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        $file = $this->createV4ArchiveRegisterUpload('register-v4.xlsx');

        Livewire::actingAs($user)
            ->test(UploadArchive::class)
            ->set('data.file', $file)
            ->set('data.structured_data', true)
            ->call('saveArchive')
            ->assertHasNoErrors();

        $archive = ArsipAsli::query()->sole();

        (new ImportArchiveRegister($archive->id))->handle(
            app(ArchiveRegisterSpreadsheetReader::class),
            app(ArchiveRegisterImporter::class),
        );

        $this->assertSame('success', $archive->fresh()->scan_status);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'no_urut' => 1,
            'nomor_berkas' => '02111',
            'nomor_arsip' => 'UM/KSDA DKI/2001',
            'kode_klasifikasi' => 'KSA 03.02',
            'indeks' => 'Rencana Kerja Tahunan CV. FALCON',
            'jenis_series_arsip' => 'Rencana kerja tahunan untuk arsip contoh tahun 2001',
            'uraian_informasi' => 'Rencana kerja tahunan untuk arsip contoh tahun 2001',
            'tingkat_perkembangan' => 'Asli',
            'kurun_waktu' => '2001',
            'jumlah' => '1',
            'satuan' => 'Jilid',
            'kondisi' => 'Baik',
            'box' => 'Box 203/Ruang Arsip BKSDA Jakarta',
            'keterangan_nasib_akhir' => 'MUSNAH',
            'sumber_ekstraksi' => 'Excel Import',
        ]);
        $this->assertDatabaseCount('data_terpilah', 1);
    }

    public function test_queued_structured_import_marks_unsupported_registers_failed(): void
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
            ->assertHasNoErrors();

        $archive = ArsipAsli::query()->sole();
        $this->assertSame('pending', $archive->scan_status);
        Queue::assertPushed(
            ImportArchiveRegister::class,
            fn (ImportArchiveRegister $job): bool => $job->archiveId === $archive->id,
        );

        (new ImportArchiveRegister($archive->id))->handle(
            app(ArchiveRegisterSpreadsheetReader::class),
            app(ArchiveRegisterImporter::class),
        );

        $this->assertSame('failed', $archive->fresh()->scan_status);
        $this->assertDatabaseCount('data_terpilah', 0);
        Storage::disk('local')->assertExists($archive->file_path);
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
            ['2', '0212', null, 'BKSDA DKI/2026', 'Perencanaan Bulanan', 'Laporan', 'Asli', '2021', '1', 'Berkas', 'Baik', 'Box B', null],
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

    private function createBksdaArchiveRegisterUpload(string $filename): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'parido-test-bksda-register-');

        if (! \is_string($path)) {
            throw new \RuntimeException('Tidak dapat membuat file register BKSDA untuk pengujian.');
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            [
                'NO. URUT',
                'NO.',
                'TAHUN',
                'UNIT KERJA',
                'KODE KLASIFIKASI',
                'INDEKS',
                'ISI RINGKAS',
                'TGL',
                'TK. PERKEMBANGAN',
                'KEADAAN',
                'JUMLAH',
                'NO. BOKS',
                'TEMPAT SIMPAN',
            ],
            [99, null, null, 'BKSDA JAKARTA', null, null, null, null, null, 'Baik', null, null, 'Ruang Arsip BKSDA Jakarta'],
            [2, '00002/KSDA DKI/26', 2020, 'BKSDA JAKARTA', 'OTL 2,5', null, null, null, 'copy', 'Baik', '2 Lembar', 'BOKS 2', 'Ruang Arsip BKSDA Jakarta'],
            [1, '00001/KSDA DKI/26', 2019, 'BKSDA JAKARTA', 'OTL 2,5', 'Surat Tugas', 'Untuk kegiatan monitoring', 'Desember 2019', 'copy', 'Baik', '1 Lembar', 'BOKS 1', 'Ruang Arsip BKSDA Jakarta'],
        ], null, 'A4');

        try {
            $writer = match (mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
                'xls' => new Xls($spreadsheet),
                'xlsx' => new Xlsx($spreadsheet),
                default => throw new \InvalidArgumentException('Ekstensi register BKSDA pengujian tidak didukung.'),
            };
            $writer->save($path);
            $contents = file_get_contents($path);

            if (! \is_string($contents)) {
                throw new \RuntimeException('Tidak dapat membaca register BKSDA hasil pengujian.');
            }
        } finally {
            $spreadsheet->disconnectWorksheets();

            if (is_file($path)) {
                unlink($path);
            }
        }

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }

    private function createV4ArchiveRegisterUpload(string $filename): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'parido-test-v4-register-');

        if (! \is_string($path)) {
            throw new \RuntimeException('Tidak dapat membuat file register v4 untuk pengujian.');
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Usul Musnah ');
        $sheet->setCellValue('B3', 'NO URUT');
        $sheet->setCellValue('C3', 'NOMOR ARSIP');
        $sheet->mergeCells('C3:E3');
        $sheet->setCellValue('F3', 'KODE KLASIFIKASI');
        $sheet->setCellValue('G3', 'INDEX');
        $sheet->setCellValue('H3', 'JENIS / SERIES ARSIP');
        $sheet->setCellValue('I3', 'TK. PERKEMBANGAN');
        $sheet->setCellValue('J3', 'KURUN WAKTU');
        $sheet->setCellValue('K3', 'JUMLAH');
        $sheet->mergeCells('K3:L3');
        $sheet->setCellValue('M3', 'KONDISI');
        $sheet->setCellValue('N3', 'BOX');
        $sheet->setCellValue('O3', 'KETERANGAN NASIB AKHIR');
        $sheet->fromArray([
            [1, 2, null, null, 3, 4, 5, 6, 7, 8, null, 9, 10, 11],
        ], null, 'B4');
        $sheet->fromArray([
            [1, '02111', null, 'UM/KSDA DKI/2001', 'KSA 03.02', 'Rencana Kerja Tahunan CV. FALCON', 'Rencana kerja tahunan untuk arsip contoh tahun 2001', 'Asli', '2001', '1', 'Jilid', 'Baik', 'Box 203/Ruang Arsip BKSDA Jakarta', 'MUSNAH'],
        ], null, 'B5');

        try {
            (new Xlsx($spreadsheet))->save($path);
            $contents = file_get_contents($path);

            if (! \is_string($contents)) {
                throw new \RuntimeException('Tidak dapat membaca register v4 hasil pengujian.');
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
