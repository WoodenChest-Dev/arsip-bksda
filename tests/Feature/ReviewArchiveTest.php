<?php

namespace Tests\Feature;

use App\Filament\Pages\ReviewArchive;
use App\Filament\Pages\UploadArchive;
use App\Jobs\ProcessArchiveExtraction;
use App\Models\ArsipAsli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_open_the_archive_review_page(): void
    {
        $archive = $this->createArchive();

        $this->get('/admin/review-archive/'.$archive->id)
            ->assertRedirect('/admin/login');
    }

    public function test_only_the_archive_uploader_can_open_its_review_page(): void
    {
        $archive = $this->createArchive();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->get('/admin/review-archive/'.$archive->id)
            ->assertForbidden();
    }

    public function test_owner_can_review_ai_results_and_submit_edited_and_manual_rows(): void
    {
        $archive = $this->createArchive([
            [
                'no_urut' => '1',
                'nomor_arsip' => '0211',
                'kode_arsip' => 'BKSDA DKI/2026',
                'jumlah' => '1',
                'satuan' => 'Berkas',
                'raw_json' => ['nomor_arsip' => '0211'],
            ],
        ]);

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->assertSet('data.records', static function (array $records): bool {
                return count($records) === 1
                    && array_values($records)[0]['nomor_arsip'] === '0211';
            })
            ->set('data.records', [
                [
                    'no_urut' => '2',
                    'nomor_arsip' => '  0212  ',
                    'kode_arsip' => ' BKSDA DKI/2026 ',
                    'jumlah' => '1',
                    'satuan' => ' Berkas ',
                    'jenis_series_arsip' => '  Laporan  ',
                    'tahun' => 2026,
                    'unit_kerja' => 'BKSDA Jakarta',
                    'judul_arsip' => ' Judul Arsip BKSDA ',
                    'isi_ringkas' => ' Ringkasan arsip ',
                    'tanggal_arsip' => '02 Juli 2026',
                    'jumlah_fisik' => '1 Lembar',
                    'no_boks' => 'BOKS 3',
                    'tempat_simpan' => 'Ruang Arsip BKSDA Jakarta',
                    'sumber_ekstraksi' => 'AI Fallback',
                    'raw_json' => ['sumber' => 'AI'],
                ],
                [
                    'nomor_arsip' => '0213',
                    'kode_arsip' => 'BKSDA DKI/2026',
                    'jumlah' => '2',
                    'satuan' => 'Jilid',
                    'raw_json' => null,
                ],
            ])
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(UploadArchive::getUrl());

        $this->assertDatabaseCount('data_terpilah', 2);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'uploader_id' => $archive->uploader_id,
            'no_urut' => 2,
            'nomor_arsip' => '0212',
            'kode_arsip' => 'BKSDA DKI/2026',
            'nomor_berkas' => '0212',
            'tahun' => 2026,
            'kode_klasifikasi' => 'BKSDA DKI/2026',
            'judul_arsip' => 'Judul Arsip BKSDA',
            'isi_ringkas' => 'Ringkasan arsip',
            'tanggal_arsip' => '02 Juli 2026',
            'jumlah_fisik' => '1 Lembar',
            'no_boks' => 'BOKS 3',
            'tempat_simpan' => 'Ruang Arsip BKSDA Jakarta',
            'is_lengkap' => true,
            'jumlah' => '1',
            'satuan' => 'Berkas',
            'jenis_series_arsip' => 'Laporan',
            'sumber_ekstraksi' => 'AI Fallback',
        ]);
        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'nomor_arsip' => '0213',
            'kode_arsip' => 'BKSDA DKI/2026',
            'jumlah' => '2',
            'satuan' => 'Jilid',
        ]);
        $this->assertNull($archive->fresh()->hasil_pemindaian);
    }

    public function test_review_submission_calculates_retention_status_from_the_archive_year(): void
    {
        Carbon::setTestNow('2026-11-30');

        try {
            $archive = $this->createArchive();

            Livewire::actingAs($archive->uploader)
                ->test(ReviewArchive::class, ['archive' => $archive->id])
                ->set('data.records', [[
                    'tahun' => 2016,
                    'nomor_berkas' => '00001/KSDA DKI/16',
                    'kode_klasifikasi' => 'OTL. 2.5',
                    'judul_arsip' => 'Surat Tugas',
                    'isi_ringkas' => 'Kegiatan pengawasan',
                ]])
                ->call('submit')
                ->assertHasNoErrors();

            $this->assertDatabaseHas('data_terpilah', [
                'file_id' => $archive->id,
                'tahun' => 2016,
                'status_arsip' => 'usul_musnah',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_review_page_displays_a_split_screen_preview_for_the_archive_owner(): void
    {
        $archive = $this->createArchive();

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->assertSee('Lihat Dokumen Asli')
            ->assertSee('Dokumen Asli')
            ->assertSee('lg:grid-cols-2', false)
            ->assertSee(route('archives.preview', ['archive' => $archive]), false);
    }

    public function test_pdf_preview_requires_the_archive_owner_and_serves_it_inline(): void
    {
        Storage::fake('local');
        $archive = $this->createArchive();
        Storage::disk('local')->put($archive->file_path, '%PDF-1.7 preview');
        $url = route('archives.preview', ['archive' => $archive]);

        $this->get($url)->assertUnauthorized();

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->get($url)
            ->assertForbidden();

        $response = $this->actingAs($archive->uploader)->get($url);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(
            Storage::disk('local')->path($archive->file_path),
            $response->baseResponse->getFile()->getPathname(),
        );
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_review_highlights_and_saves_records_that_need_physical_verification(): void
    {
        $archive = $this->createArchive([
            [
                'no_urut' => '1',
                'nomor_arsip' => '0211',
                'kode_arsip' => 'BKSDA DKI/2026',
                'sumber_ekstraksi' => 'Tesseract OCR',
                'butuh_verifikasi' => true,
            ],
        ]);

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->assertSee('Perlu Cek Fisik')
            ->assertSee('border-amber-500 ring-1 ring-amber-500', false)
            ->set('data.records', [
                [
                    'no_urut' => '1',
                    'nomor_arsip' => '0211',
                    'kode_arsip' => 'BKSDA DKI/2026',
                    'sumber_ekstraksi' => 'Tesseract OCR',
                    'butuh_verifikasi' => true,
                ],
            ])
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(UploadArchive::getUrl());

        $this->assertDatabaseHas('data_terpilah', [
            'file_id' => $archive->id,
            'nomor_arsip' => '0211',
            'butuh_verifikasi' => true,
        ]);
    }

    public function test_review_page_does_not_show_an_editable_form_until_ai_processing_succeeds(): void
    {
        $archive = $this->createArchive(status: 'pending');

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->assertSee('Arsip sedang diproses')
            ->assertDontSee('Submit Data');

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->call('submit')
            ->assertNotified('Hasil pemindaian belum siap ditinjau');

        $this->assertDatabaseCount('data_terpilah', 0);
    }

    public function test_owner_can_queue_manual_ai_reprocessing_for_an_unsubmitted_pdf(): void
    {
        Queue::fake();
        $archive = $this->createArchive();
        $archive->update([
            'teks_mentah' => 'Teks PDF yang akan dirapikan oleh AI.',
        ]);

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->assertSet('canUseAi', true)
            ->assertSee('Rapikan dengan AI')
            ->call('reprocessWithAi')
            ->assertSet('scanStatus', 'pending')
            ->assertSet('canUseAi', false)
            ->assertRedirect(UploadArchive::getUrl())
            ->assertNotified('Pemrosesan ulang dengan AI dimulai');

        $this->assertSame('pending', $archive->fresh()->scan_status);
        Queue::assertPushed(ProcessArchiveExtraction::class, fn (ProcessArchiveExtraction $job): bool => $job->archiveId === $archive->id
            && $job->forceAi);
    }

    public function test_reopening_an_archive_with_saved_rows_cannot_insert_duplicates(): void
    {
        $archive = $this->createArchive();
        $archive->dataTerpilah()->create([
            'uploader_id' => $archive->uploader_id,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
        ]);

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->assertSet('alreadySubmitted', true)
            ->call('submit')
            ->assertNotified('Hasil arsip ini sudah pernah dikirim');

        $this->assertDatabaseCount('data_terpilah', 1);
    }

    public function test_matching_rows_from_other_archives_require_duplicate_confirmation(): void
    {
        $existingArchive = $this->createArchive();
        $existingArchive->dataTerpilah()->create([
            'uploader_id' => $existingArchive->uploader_id,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
        ]);
        $archive = $this->createArchive();

        $review = Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->set('data.records', [
                [
                    'nomor_arsip' => '0211',
                    'kode_arsip' => ' bksda dki/2026 ',
                    'raw_json' => ['nomor_arsip' => '0211'],
                ],
            ])
            ->call('submit')
            ->assertSet('duplicateWarnings', [1])
            ->assertSet('showDuplicateConfirmation', true)
            ->assertSee('Kemungkinan data duplikat ditemukan.')
            ->assertNotified('Kemungkinan data duplikat ditemukan');

        $this->assertDatabaseCount('data_terpilah', 1);

        $review->call('confirmDuplicateSubmission')
            ->assertRedirect(UploadArchive::getUrl());

        $this->assertDatabaseCount('data_terpilah', 2);
    }

    public function test_duplicate_rows_in_the_same_submission_require_confirmation(): void
    {
        $archive = $this->createArchive();
        $duplicateRow = [
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
            'raw_json' => null,
        ];

        $review = Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->set('data.records', [$duplicateRow, $duplicateRow])
            ->call('submit')
            ->assertSet('duplicateWarnings', [2])
            ->assertSet('showDuplicateConfirmation', true);

        $this->assertDatabaseCount('data_terpilah', 0);

        $review->call('confirmDuplicateSubmission')
            ->assertRedirect(UploadArchive::getUrl());

        $this->assertDatabaseCount('data_terpilah', 2);
    }

    public function test_different_archive_numbers_do_not_trigger_duplicate_confirmation(): void
    {
        $existingArchive = $this->createArchive();
        $existingArchive->dataTerpilah()->create([
            'uploader_id' => $existingArchive->uploader_id,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
        ]);
        $archive = $this->createArchive();

        Livewire::actingAs($archive->uploader)
            ->test(ReviewArchive::class, ['archive' => $archive->id])
            ->set('data.records', [
                [
                    'nomor_arsip' => '0212',
                    'kode_arsip' => 'BKSDA DKI/2026',
                    'raw_json' => ['nomor_arsip' => '0212'],
                ],
            ])
            ->call('submit')
            ->assertSet('showDuplicateConfirmation', false)
            ->assertRedirect(UploadArchive::getUrl());

        $this->assertDatabaseCount('data_terpilah', 2);
    }

    public function test_upload_page_links_only_the_owner_to_ready_review_results(): void
    {
        $archive = $this->createArchive();
        $otherUser = User::factory()->create();

        $this->actingAs($archive->uploader)
            ->get(UploadArchive::getUrl())
            ->assertOk()
            ->assertSee('Tinjau hasil')
            ->assertSee(ReviewArchive::getUrl(['archive' => $archive]));

        $this->actingAs($otherUser)
            ->get(UploadArchive::getUrl())
            ->assertOk()
            ->assertSee('Hasil siap ditinjau pemilik arsip')
            ->assertDontSee('Tinjau hasil');
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $preview
     */
    private function createArchive(
        ?array $preview = null,
        string $status = 'success',
    ): ArsipAsli {
        $user = User::factory()->create();

        return ArsipAsli::create([
            'uploader_id' => $user->id,
            'file_name_original' => 'arsip-uji.pdf',
            'file_path' => 'arsip/arsip-uji.pdf',
            'mime_type' => 'application/pdf',
            'file_size_kb' => 10,
            'scan_status' => $status,
            'hasil_pemindaian' => $preview ?? [
                [
                    'no_urut' => null,
                    'nomor_arsip' => 'Hasil awal',
                    'kode_arsip' => null,
                    'indeks' => null,
                    'jenis_series_arsip' => null,
                    'tingkat_perkembangan' => null,
                    'kurun_waktu' => null,
                    'jumlah' => null,
                    'satuan' => null,
                    'kondisi' => null,
                    'box' => null,
                    'keterangan_nasib_akhir' => null,
                    'raw_json' => ['sumber' => 'AI'],
                ],
            ],
        ]);
    }
}
