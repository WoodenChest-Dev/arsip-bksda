<?php

namespace Tests\Feature;

use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Models\User;
use App\Services\Archives\SelectedArchiveDataExporter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class SelectedArchiveDataExporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_xlsx_export_contains_expected_columns_and_keeps_user_values_as_text(): void
    {
        $user = User::factory()->create(['name' => 'Pengunggah Uji']);
        $archive = ArsipAsli::create([
            'uploader_id' => $user->id,
            'file_name_original' => 'arsip-uji.pdf',
            'file_path' => 'arsip/arsip-uji.pdf',
            'mime_type' => 'application/pdf',
            'file_size_kb' => 10,
        ]);
        $record = DataTerpilah::create([
            'file_id' => $archive->id,
            'uploader_id' => $user->id,
            'no_urut' => 1,
            'nomor_arsip' => '0211',
            'kode_arsip' => 'BKSDA DKI/2026',
            'indeks' => '=1+1',
            'jenis_series_arsip' => 'Laporan',
            'tingkat_perkembangan' => 'Asli',
            'kurun_waktu' => '2021',
            'jumlah' => '1',
            'satuan' => 'Berkas',
            'kondisi' => 'Baik',
            'box' => 'Box A',
            'keterangan_nasib_akhir' => 'MUSNAH',
        ]);
        $response = app(SelectedArchiveDataExporter::class)
            ->downloadExcel(new Collection([$record]));
        $path = $response->getFile()->getPathname();

        try {
            $spreadsheet = IOFactory::load($path);

            try {
                $sheet = $spreadsheet->getActiveSheet();

                $this->assertSame('NO URUT', $sheet->getCell('A1')->getValue());
                $this->assertSame('NOMOR ARSIP', $sheet->getCell('B1')->getValue());
                $this->assertSame('KODE', $sheet->getCell('C1')->getValue());
                $this->assertSame('JUMLAH', $sheet->getCell('H1')->getValue());
                $this->assertSame('SATUAN', $sheet->getCell('I1')->getValue());
                $this->assertSame('KETERANGAN NASIB AKHIR', $sheet->getCell('L1')->getValue());
                $this->assertSame('Berkas sumber', $sheet->getCell('M1')->getValue());
                $this->assertSame('Pengunggah', $sheet->getCell('N1')->getValue());
                $this->assertSame('1', $sheet->getCell('A2')->getValue());
                $this->assertSame('0211', $sheet->getCell('B2')->getValue());
                $this->assertSame('BKSDA DKI/2026', $sheet->getCell('C2')->getValue());
                $this->assertSame('=1+1', $sheet->getCell('D2')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
                $this->assertSame('1', $sheet->getCell('H2')->getValue());
                $this->assertSame('Berkas', $sheet->getCell('I2')->getValue());
                $this->assertSame('MUSNAH', $sheet->getCell('L2')->getValue());
                $this->assertSame('arsip-uji.pdf', $sheet->getCell('M2')->getValue());
                $this->assertSame('Pengunggah Uji', $sheet->getCell('N2')->getValue());
            } finally {
                $spreadsheet->disconnectWorksheets();
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
