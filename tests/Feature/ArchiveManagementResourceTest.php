<?php

namespace Tests\Feature;

use App\Filament\Resources\DataTerpilahResource\Pages\ListDataTerpilahs;
use App\Filament\Resources\OriginalArchiveResource\Pages\ListOriginalArchives;
use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Models\User;
use Illuminate\Contracts\View\View;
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
            ->assertSee('md:hidden', false)
            ->assertSee('hidden md:block', false)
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
            ->assertSee('md:hidden', false)
            ->assertSee('hidden md:block', false)
            ->assertSee('fi-ta-data-terpilah-column-headers', false)
            ->assertSeeText('No.: 0211')
            ->assertSeeText('No. urut: 1')
            ->assertSeeText('Kode klasifikasi: BKSDA DKI/2026')
            ->assertSeeText('Indeks: =HYPERLINK("https://example.invalid")')
            ->assertCanSeeTableRecords([$selected])
            ->assertTableColumnExists('nomor_berkas')
            ->assertTableColumnExists('kode_klasifikasi')
            ->assertTableColumnExists('judul_arsip')
            ->assertTableColumnExists('isi_ringkas')
            ->assertTableColumnExists('tahun')
            ->assertTableColumnExists('tanggal_arsip')
            ->assertTableColumnExists('jumlah_fisik')
            ->assertTableColumnExists('status_arsip')
            ->assertTableFilterExists('archive_register_search')
            ->assertTableFilterExists('tahun')
            ->assertTableFilterExists('no_boks')
            ->assertTableFilterExists('kode_klasifikasi')
            ->assertTableFilterExists('status_arsip')
            ->assertTableFilterExists('uploader')
            ->assertTableBulkActionExists('exportExcel')
            ->assertTableBulkActionExists('exportPdf')
            ->mountTableBulkAction('exportExcel', [$selected->id])
            ->callMountedTableBulkAction()
            ->assertFileDownloaded(
                'data-terpilah.xlsx',
                contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            );
    }

    public function test_data_terpilah_quick_tabs_and_advanced_filters_limit_visible_rows(): void
    {
        $user = User::factory()->create();
        $archive = $this->createArchive($user);

        $complete = $archive->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'no_urut' => 1,
            'tahun' => 2025,
            'no_boks' => 'BOKS 1',
            'kode_klasifikasi' => 'OTL. 2.5',
            'status_arsip' => 'aktif',
            'is_lengkap' => true,
            'butuh_verifikasi' => false,
            'indeks' => 'Arsip Lengkap',
        ]);
        $verificationNeeded = $archive->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'no_urut' => 2,
            'tahun' => 2024,
            'no_boks' => 'BOKS 2',
            'kode_klasifikasi' => 'KSA',
            'status_arsip' => 'inaktif',
            'is_lengkap' => false,
            'butuh_verifikasi' => true,
            'indeks' => 'Arsip Perlu Verifikasi',
        ]);

        Livewire::actingAs($user)
            ->test(ListDataTerpilahs::class)
            ->set('activeTab', 'lengkap')
            ->assertCanSeeTableRecords([$complete])
            ->assertCanNotSeeTableRecords([$verificationNeeded])
            ->set('activeTab', 'perlu-verifikasi')
            ->assertCanSeeTableRecords([$verificationNeeded])
            ->assertCanNotSeeTableRecords([$complete])
            ->set('activeTab', 'semua')
            ->filterTable('tahun', 2025)
            ->assertCanSeeTableRecords([$complete])
            ->assertCanNotSeeTableRecords([$verificationNeeded])
            ->resetTableFilters()
            ->filterTable('status_arsip', 'aktif')
            ->assertCanSeeTableRecords([$complete])
            ->assertCanNotSeeTableRecords([$verificationNeeded]);
    }

    public function test_data_terpilah_table_defaults_to_core_columns_and_keeps_detail_columns_toggleable(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(ListDataTerpilahs::class)
            ->assertTableColumnExists('judul_arsip')
            ->assertTableColumnExists('unit_kerja')
            ->assertTableColumnExists('jumlah_fisik');

        $component
            ->assertTableColumnHidden('unit_kerja')
            ->assertTableColumnHidden('jumlah_fisik');

        $header = $component->instance()->getTable()->getHeader();
        $this->assertInstanceOf(View::class, $header);
        $headerHtml = $header->render();

        $this->assertStringContainsString('No.', $headerHtml);
        $this->assertStringContainsString('Tahun', $headerHtml);
        $this->assertStringContainsString('Kode klasifikasi', $headerHtml);
        $this->assertStringNotContainsString('Unit kerja', $headerHtml);

        $component->set('toggledTableColumns.unit_kerja', true)
            ->assertTableColumnVisible('unit_kerja');

        $header = $component->instance()->getTable()->getHeader();
        $this->assertInstanceOf(View::class, $header);
        $this->assertStringContainsString('Unit kerja', $header->render());

        $table = $component->instance()->getTable();

        $this->assertFalse($table->getColumn('judul_arsip')->isToggledHiddenByDefault());
        $this->assertTrue($table->getColumn('unit_kerja')->isToggledHiddenByDefault());
        $this->assertTrue($table->getColumn('jumlah_fisik')->isToggledHiddenByDefault());
        $this->assertTrue($table->isStriped());
    }

    public function test_data_terpilah_mobile_layout_shows_each_archive_field_in_its_own_column(): void
    {
        $user = User::factory()->create();
        $archive = $this->createArchive($user);
        $record = $archive->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'no_urut' => 7,
            'nomor_berkas' => 'DOC-7',
            'tahun' => 2020,
            'tanggal_arsip' => '14 Juli 2020',
            'kurun_waktu' => '2020-2021',
            'kode_klasifikasi' => 'KODE-7',
            'judul_arsip' => 'Indeks 7',
            'isi_ringkas' => 'Ringkasan 7',
            'jumlah_fisik' => '3',
            'jumlah' => '3',
            'satuan' => 'Berkas',
            'status_arsip' => 'aktif',
            'no_boks' => 'BOKS-7',
            'keadaan' => 'Baik',
            'tempat_simpan' => 'Rak-7',
        ]);

        $component = Livewire::actingAs($user)
            ->test(ListDataTerpilahs::class)
            ->assertCanSeeTableRecords([$record])
            ->assertTableColumnExists('mobile_no_urut')
            ->assertTableColumnExists('mobile_nomor_berkas')
            ->assertTableColumnExists('mobile_tahun')
            ->assertTableColumnExists('mobile_tanggal_arsip')
            ->assertTableColumnExists('mobile_kurun_waktu')
            ->assertTableColumnExists('mobile_kode_klasifikasi')
            ->assertTableColumnExists('mobile_judul_arsip')
            ->assertTableColumnExists('mobile_isi_ringkas')
            ->assertTableColumnExists('mobile_jumlah_fisik')
            ->assertTableColumnExists('mobile_satuan')
            ->assertTableColumnExists('mobile_status_arsip')
            ->assertTableColumnExists('mobile_no_boks')
            ->assertTableColumnExists('mobile_keadaan')
            ->assertTableColumnExists('mobile_tempat_simpan')
            ->assertTableColumnExists('mobile_arsip_sumber')
            ->assertTableColumnExists('mobile_pengunggah')
            ->assertSeeText('No. urut: 7')
            ->assertSeeText('No.: DOC-7')
            ->assertSeeText('Tahun: 2020')
            ->assertSeeText('Tanggal: 14 Juli 2020')
            ->assertSeeText('Kurun waktu: 2020-2021')
            ->assertSeeText('Kode klasifikasi: KODE-7')
            ->assertSeeText('Indeks: Indeks 7')
            ->assertSeeText('Isi ringkas: Ringkasan 7')
            ->assertSeeText('Jumlah: 3')
            ->assertSeeText('Satuan: Berkas')
            ->assertSeeText('Status JRA: Aktif')
            ->assertSeeText('No. Boks: BOKS-7')
            ->assertSeeText('Keadaan: Baik')
            ->assertSeeText('Tempat simpan: Rak-7')
            ->assertSeeText('Berkas sumber: arsip-uji.pdf')
            ->assertSeeText('Pengunggah: '.$user->name);

        $table = $component->instance()->getTable();
        $this->assertNull($table->getColumn('mobile_archive_identifier'));
        $this->assertNull($table->getColumn('mobile_archive_description'));
        $this->assertNull($table->getColumn('mobile_archive_period'));
        $this->assertNull($table->getColumn('mobile_archive_condition'));
        $this->assertNull($table->getColumn('mobile_archive_source'));
    }

    public function test_users_can_manually_add_a_data_row_to_their_own_archive(): void
    {
        $user = User::factory()->create();
        $archive = $this->createArchive($user, 'scan-belum-rapi.pdf');

        Livewire::actingAs($user)
            ->test(ListDataTerpilahs::class)
            ->assertTableActionExists('createManual')
            ->callTableAction('createManual', data: [
                'file_id' => $archive->id,
                'no_urut' => '7',
                'nomor_berkas' => '0211',
                'tahun' => '2021',
                'unit_kerja' => 'BKSDA Jakarta',
                'kode_klasifikasi' => 'BKSDA DKI/2026',
                'judul_arsip' => 'Catatan hasil penulisan manual',
                'isi_ringkas' => 'Catatan manual untuk uji',
                'tanggal_arsip' => '15 Maret 2021',
                'tingkat_perkembangan' => 'Asli',
                'keadaan' => 'Baik',
                'jumlah_fisik' => '2 Berkas',
                'no_boks' => 'BOKS 1',
                'tempat_simpan' => 'Ruang Arsip BKSDA Jakarta',
                'rute_arsip' => 'OTL. 2.5',
                'keterangan_nasib_akhir' => 'TETAP',
            ])
            ->assertHasNoTableActionErrors();

        $record = DataTerpilah::query()->sole();

        $this->assertSame($archive->id, $record->file_id);
        $this->assertSame($user->id, $record->uploader_id);
        $this->assertSame(7, $record->no_urut);
        $this->assertSame('0211', $record->nomor_berkas);
        $this->assertSame(2021, $record->tahun);
        $this->assertSame('BKSDA DKI/2026', $record->kode_klasifikasi);
        $this->assertSame('Catatan manual untuk uji', $record->isi_ringkas);
        $this->assertSame('2 Berkas', $record->jumlah_fisik);
        $this->assertTrue($record->is_lengkap);
        $this->assertSame('Catatan hasil penulisan manual', $record->indeks);
        $this->assertSame('2 Berkas', $record->jumlah);
        $this->assertNull($record->raw_json);
    }

    public function test_manual_data_action_cannot_select_another_users_archive(): void
    {
        $user = User::factory()->create();
        $otherUserArchive = $this->createArchive(User::factory()->create(), 'arsip-milik-orang-lain.pdf');

        Livewire::actingAs($user)
            ->test(ListDataTerpilahs::class)
            ->mountTableAction('createManual')
            ->setTableActionData([
                'file_id' => $otherUserArchive->id,
                'indeks' => 'Percobaan data manual',
            ])
            ->callMountedTableAction()
            ->assertHasTableActionErrors();

        $this->assertDatabaseCount('data_terpilah', 0);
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
