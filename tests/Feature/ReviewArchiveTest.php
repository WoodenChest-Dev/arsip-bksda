<?php

namespace Tests\Feature;

use App\Filament\Pages\ReviewArchive;
use App\Filament\Pages\UploadArchive;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
            'jumlah' => '1',
            'satuan' => 'Berkas',
            'jenis_series_arsip' => 'Laporan',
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
