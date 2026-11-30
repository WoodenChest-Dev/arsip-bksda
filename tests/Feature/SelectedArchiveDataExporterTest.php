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

    public function test_pdf_export_downloads_a_landscape_pdf_for_selected_records(): void
    {
        $user = User::factory()->create();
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
            'nomor_berkas' => '0211',
            'tahun' => 2026,
            'judul_arsip' => 'Surat Tugas',
            'isi_ringkas' => 'Pelaksanaan kegiatan bernomor 0211',
        ]);

        $response = app(SelectedArchiveDataExporter::class)
            ->downloadPdf(new Collection([$record]));
        $path = $response->getFile()->getPathname();

        try {
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', file_get_contents($path, false, null, 0, 1024));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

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
            'nomor_berkas' => '0211',
            'tahun' => 2026,
            'unit_kerja' => 'BKSDA Jakarta',
            'kode_klasifikasi' => 'BKSDA DKI/2026',
            'judul_arsip' => '=1+1',
            'isi_ringkas' => 'Kegiatan konservasi bernomor BKSDA DKI/2026',
            'tanggal_arsip' => 'Desember 2026',
            'tingkat_perkembangan' => 'Asli',
            'keadaan' => 'Baik',
            'jumlah_fisik' => '1 Jilid',
            'no_boks' => 'BOKS 1',
            'tempat_simpan' => 'Ruang Arsip BKSDA Jakarta',
        ]);
        $response = app(SelectedArchiveDataExporter::class)
            ->downloadExcel(new Collection([$record]));
        $path = $response->getFile()->getPathname();

        try {
            $spreadsheet = IOFactory::load($path);

            try {
                $sheet = $spreadsheet->getActiveSheet();

                $this->assertSame('DAFTAR ARSIP BKSDA JAKARTA', $sheet->getCell('A1')->getValue());
                $this->assertSame('NO URUT', $sheet->getCell('A4')->getValue());
                $this->assertSame('NO.', $sheet->getCell('B4')->getValue());
                $this->assertSame('TAHUN', $sheet->getCell('C4')->getValue());
                $this->assertSame('TEMPAT SIMPAN', $sheet->getCell('M4')->getValue());
                $this->assertSame('1', $sheet->getCell('A5')->getValue());
                $this->assertSame('0211', $sheet->getCell('B5')->getValue());
                $this->assertSame('2026', $sheet->getCell('C5')->getValue());
                $this->assertSame('BKSDA DKI/2026', $sheet->getCell('E5')->getValue());
                $this->assertSame('=1+1', $sheet->getCell('F5')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('F5')->getDataType());
                $this->assertSame('Desember 2026', $sheet->getCell('H5')->getValue());
                $this->assertSame('1 Jilid', $sheet->getCell('K5')->getValue());
                $this->assertSame('BOKS 1', $sheet->getCell('L5')->getValue());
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
