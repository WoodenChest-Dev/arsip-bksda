<?php

namespace Tests\Feature;

use App\Services\Archives\PdfScanEngineService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PdfScanEngineServiceTest extends TestCase
{
    public function test_it_uses_the_archive_code_date_when_the_signature_date_is_unavailable(): void
    {
        $record = app(PdfScanEngineService::class)->parseText(
            implode("\n", [
                'SURAT TUGAS',
                'S. 1009/K.13/SKW-II/12/2019',
                '',
                'Untuk : Melaksanakan patroli kawasan konservasi',
            ]),
            3,
        );

        $this->assertSame('Desember 2019', $record['tanggal_arsip']);
        $this->assertTrue($record['butuh_verifikasi']);
        $this->assertSame('3 Lembar', $record['jumlah_fisik']);
    }

    public function test_it_uses_a_body_date_matching_the_archive_year_as_the_last_fallback(): void
    {
        $text = implode("\n", [
            'SURAT TUGAS',
            'S. 1009/K.13/SKW-II/2019',
            '',
            'Untuk : Melaksanakan patroli kawasan konservasi',
            '',
            'Menimbang: surat tanggal 15 Maret 2019',
            'MEMUTUSKAN:',
            'Kegiatan dilaksanakan pada 20 April 2019',
            str_repeat('Isi surat tanpa tanggal. ', 30),
        ]);

        $record = app(PdfScanEngineService::class)->parseText($text, 9);

        $this->assertSame('20 April 2019', $record['tanggal_arsip']);
        $this->assertTrue($record['butuh_verifikasi']);
        $this->assertSame('1 Jilid', $record['jumlah_fisik']);
    }

    public function test_it_prefers_the_signature_date_over_dates_in_the_body_and_archive_code(): void
    {
        $text = implode("\n", [
            'SURAT TUGAS',
            'S. 1009/K.13/SKW-II/12/2019',
            '',
            'Untuk : Melaksanakan patroli kawasan konservasi',
            '',
            'Menimbang: surat tanggal 15 Maret 2019',
            'MEMUTUSKAN:',
            'Ditetapkan di Jakarta',
            '02 Juli 2020',
            'Kepala Balai',
        ]);

        $record = app(PdfScanEngineService::class)->parseText($text, 8);

        $this->assertSame('02 Juli 2020', $record['tanggal_arsip']);
        $this->assertFalse($record['butuh_verifikasi']);
        $this->assertSame('8 Lembar', $record['jumlah_fisik']);
    }

    public function test_it_calculates_retention_status_from_the_archive_year(): void
    {
        Carbon::setTestNow('2026-11-30');

        try {
            $record = app(PdfScanEngineService::class)->parseText(
                implode("\n", [
                    'SURAT TUGAS',
                    'S. 1009/K.13/SKW-II/12/2020',
                    'Untuk : Melaksanakan patroli kawasan konservasi',
                ]),
                1,
            );

            $this->assertSame('aktif', $record['status_arsip']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
