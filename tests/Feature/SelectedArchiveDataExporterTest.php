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
            'nomor_arsip' => 'UM/KSDA DKI/2001',
            'tahun' => 2026,
            'kode_klasifikasi' => 'KSA 03.02',
            'indeks' => 'Rencana Kerja Tahunan CV. FALCON',
            'jenis_series_arsip' => 'Rencana kerja tahunan CV. Falcon tahun 2001',
            'tingkat_perkembangan' => 'Asli',
            'kurun_waktu' => '2001',
            'jumlah' => '1',
            'satuan' => 'Jilid',
            'kondisi' => 'Baik',
            'box' => 'Box 203/Ruang Arsip BKSDA Jakarta',
            'keterangan_nasib_akhir' => 'MUSNAH',
        ]);

        $html = view('exports.archive-data-pdf', [
            'records' => new Collection([$record]),
        ])->render();

        $this->assertStringContainsString('DAFTAR ARSIP INAKTIF USUL MUSNAH TH 2026', $html);
        $this->assertStringContainsString('NOMOR ARSIP', $html);
        $this->assertStringContainsString('JENIS / SERIES ARSIP', $html);
        $this->assertStringContainsString('UM/KSDA DKI/2001', $html);
        $this->assertStringContainsString('KSA 03.02', $html);
        $this->assertStringContainsString('Rencana Kerja Tahunan CV. FALCON', $html);
        $this->assertStringContainsString('Rencana kerja tahunan CV. Falcon tahun 2001', $html);
        $this->assertStringContainsString('MUSNAH', $html);
        $this->assertSame(14, substr_count($html, '<td'));
        $this->assertStringNotContainsString('Isi Ringkas', $html);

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
            'nomor_arsip' => 'UM/KSDA DKI/2001',
            'tahun' => 2026,
            'unit_kerja' => 'BKSDA Jakarta',
            'kode_klasifikasi' => 'KSA 03.02',
            'indeks' => '=1+1',
            'jenis_series_arsip' => 'Uraian series arsip untuk pengujian.',
            'tingkat_perkembangan' => 'Asli',
            'kurun_waktu' => '2001',
            'jumlah' => '1',
            'satuan' => 'Jilid',
            'kondisi' => 'Baik',
            'box' => 'Box 203/Ruang Arsip BKSDA Jakarta',
            'keterangan_nasib_akhir' => 'MUSNAH',
            'judul_arsip' => '=1+1',
            'isi_ringkas' => 'Kegiatan konservasi bernomor BKSDA DKI/2026',
            'tanggal_arsip' => 'Desember 2026',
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

                $this->assertSame('Usul Musnah', $sheet->getTitle());
                $this->assertSame('DAFTAR ARSIP INAKTIF USUL MUSNAH TH 2026 ', $sheet->getCell('B1')->getValue());
                $this->assertSame('BALAI KSDA JAKARTA', $sheet->getCell('B2')->getValue());
                $this->assertSame('NO URUT', $sheet->getCell('B3')->getValue());
                $this->assertSame('NOMOR ARSIP ', $sheet->getCell('C3')->getValue());
                $this->assertSame('KODE KLASIFIKASI', $sheet->getCell('F3')->getValue());
                $this->assertSame('INDEX', $sheet->getCell('G3')->getValue());
                $this->assertSame('JENIS / SERIES ARSIP', $sheet->getCell('H3')->getValue());
                $this->assertSame('JUMLAH', $sheet->getCell('K3')->getValue());
                $this->assertSame('KETERANGAN NASIB AKHIR ', $sheet->getCell('O3')->getValue());
                $this->assertSame(1, $sheet->getCell('B4')->getValue());
                $this->assertSame(2, $sheet->getCell('C4')->getValue());
                $this->assertSame(11, $sheet->getCell('O4')->getValue());
                $this->assertSame(1, $sheet->getCell('B5')->getValue());
                $this->assertSame('0211', $sheet->getCell('C5')->getValue());
                $this->assertSame('UM/KSDA DKI/2001', $sheet->getCell('E5')->getValue());
                $this->assertSame('KSA 03.02', $sheet->getCell('F5')->getValue());
                $this->assertSame('=1+1', $sheet->getCell('G5')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('G5')->getDataType());
                $this->assertSame('Uraian series arsip untuk pengujian.', $sheet->getCell('H5')->getValue());
                $this->assertSame('Asli', $sheet->getCell('I5')->getValue());
                $this->assertSame('2001', $sheet->getCell('J5')->getValue());
                $this->assertSame('1', $sheet->getCell('K5')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('K5')->getDataType());
                $this->assertSame('Jilid', $sheet->getCell('L5')->getValue());
                $this->assertSame('Baik', $sheet->getCell('M5')->getValue());
                $this->assertSame('Box 203/Ruang Arsip BKSDA Jakarta', $sheet->getCell('N5')->getValue());
                $this->assertSame('MUSNAH', $sheet->getCell('O5')->getValue());
                $this->assertContains('B1:N1', $sheet->getMergeCells());
                $this->assertContains('B2:N2', $sheet->getMergeCells());
                $this->assertContains('C3:E3', $sheet->getMergeCells());
                $this->assertContains('K3:L3', $sheet->getMergeCells());
                $this->assertContains('C4:E4', $sheet->getMergeCells());
                $this->assertContains('K4:L4', $sheet->getMergeCells());
                $this->assertNull($sheet->getFreezePane());
                $this->assertSame('O', $sheet->getHighestColumn());
                $this->assertSame('landscape', $sheet->getPageSetup()->getOrientation());
                $this->assertSame([3, 3], $sheet->getPageSetup()->getRowsToRepeatAtTop());
                $this->assertSame('thin', $sheet->getStyle('B5')->getBorders()->getTop()->getBorderStyle());
                $this->assertSame('FFFFCC00', $sheet->getStyle('B3')->getFill()->getStartColor()->getARGB());
                $this->assertTrue($sheet->getStyle('H5')->getAlignment()->getWrapText());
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
