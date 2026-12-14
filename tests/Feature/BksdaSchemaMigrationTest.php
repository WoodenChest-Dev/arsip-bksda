<?php

namespace Tests\Feature;

use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BksdaSchemaMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bksda_standard_columns_are_present_without_removing_existing_fields(): void
    {
        $columns = Schema::getColumnListing('data_terpilah');

        foreach ([
            'no_urut',
            'nomor_berkas',
            'tahun',
            'unit_kerja',
            'kode_klasifikasi',
            'judul_arsip',
            'isi_ringkas',
            'tanggal_arsip',
            'keadaan',
            'jumlah_fisik',
            'no_boks',
            'tempat_simpan',
            'rute_arsip',
            'status_arsip',
            'is_lengkap',
            'butuh_verifikasi',
            'sumber_ekstraksi',
            'file_id',
            'nomor_arsip',
            'kode_arsip',
            'indeks',
            'jenis_series_arsip',
            'uraian_informasi',
            'tingkat_perkembangan',
            'kurun_waktu',
            'jumlah',
            'satuan',
            'kondisi',
            'box',
            'keterangan_nasib_akhir',
        ] as $column) {
            $this->assertContains($column, $columns);
        }
    }

    public function test_new_archive_metadata_has_safe_defaults_and_typed_model_casts(): void
    {
        $user = User::factory()->create();
        $archive = ArsipAsli::query()->create([
            'uploader_id' => $user->id,
            'file_name_original' => 'arsip.pdf',
            'file_path' => 'arsip/arsip.pdf',
            'mime_type' => 'application/pdf',
            'file_size_kb' => 1,
            'scan_status' => 'success',
        ]);

        $record = DataTerpilah::query()->create([
            'file_id' => $archive->id,
            'uploader_id' => $user->id,
            'judul_arsip' => 'Surat Uji',
            'tahun' => '2025',
            'is_lengkap' => true,
            'butuh_verifikasi' => true,
        ])->refresh();

        $this->assertSame('BKSDA Jakarta', $record->unit_kerja);
        $this->assertSame('Baik', $record->keadaan);
        $this->assertSame('Ruang Arsip BKSDA Jakarta', $record->tempat_simpan);
        $this->assertSame('inaktif', $record->status_arsip);
        $this->assertTrue($record->is_lengkap);
        $this->assertTrue($record->butuh_verifikasi);
        $this->assertSame(2025, $record->tahun);
    }
}
