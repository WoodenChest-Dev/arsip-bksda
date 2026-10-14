<?php

namespace Tests\Feature;

use App\Filament\Resources\DataTerpilahResource\Pages\ListDataTerpilahs;
use App\Filament\Resources\OriginalArchiveResource\Pages\ListOriginalArchives;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ArchiveManagementResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_archive_management_resources(): void
    {
        $this->get('/admin/original-archives')
            ->assertRedirect('/admin/login');
        $this->get('/admin/data-terpilahs')
            ->assertRedirect('/admin/login');
    }

    public function test_authenticated_users_can_view_original_archives_and_download_private_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $archive = $this->createArchive($user);
        Storage::disk('local')->put($archive->file_path, 'private archive content');

        Livewire::actingAs($user)
            ->test(ListOriginalArchives::class)
            ->assertCanSeeTableRecords([$archive])
            ->assertTableActionExists('download', record: $archive)
            ->callTableAction('download', record: $archive)
            ->assertFileDownloaded('arsip-uji.pdf', 'private archive content', 'application/pdf');
    }

    public function test_data_terpilah_resource_shows_rows_and_exports_only_selected_rows_as_xlsx(): void
    {
        $user = User::factory()->create();
        $archive = $this->createArchive($user);
        $selected = $archive->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'no_urut' => 1,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
            'indeks' => '=HYPERLINK("https://example.invalid")',
            'jumlah' => '1',
            'satuan' => 'Berkas',
        ]);
        $notSelectedArchive = $this->createArchive($user, 'arsip-lain.pdf');
        $notSelectedArchive->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'no_urut' => 2,
            'nomor_arsip' => '0212',
            'kode_arsip' => 'BKSDA DKI/2026',
            'indeks' => 'Tidak diekspor',
            'jumlah' => '2',
            'satuan' => 'Jilid',
        ]);

        Livewire::actingAs($user)
            ->test(ListDataTerpilahs::class)
            ->assertCanSeeTableRecords([$selected])
            ->assertTableColumnExists('nomor_arsip')
            ->assertTableColumnExists('kode_arsip')
            ->assertTableColumnExists('jumlah')
            ->assertTableColumnExists('satuan')
            ->assertTableFilterExists('archive_register_search')
            ->assertTableFilterExists('uploader')
            ->assertTableBulkActionExists('exportExcel')
            ->mountTableBulkAction('exportExcel', [$selected->id])
            ->callMountedTableBulkAction()
            ->assertFileDownloaded(
                'data-terpilah.xlsx',
                contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            );
    }

    private function createArchive(User $uploader, string $name = 'arsip-uji.pdf'): ArsipAsli
    {
        return ArsipAsli::create([
            'uploader_id' => $uploader->id,
            'file_name_original' => $name,
            'file_path' => 'arsip/'.$name,
            'mime_type' => 'application/pdf',
            'file_size_kb' => 10,
        ]);
    }
}
