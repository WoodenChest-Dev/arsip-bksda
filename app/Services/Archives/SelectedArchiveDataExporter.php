<?php

namespace App\Services\Archives;

use App\Models\DataTerpilah;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use Barryvdh\DomPDF\Facade\Pdf;

class SelectedArchiveDataExporter
{
    /**
     * @param  Collection<int, DataTerpilah>  $records
     */
    public function downloadPdf(Collection $records): BinaryFileResponse|Response
    {
        if ($records->isEmpty()) {
            abort(422, 'Pilih setidaknya satu baris data untuk diekspor.');
        }

        $records->loadMissing(['arsipAsli', 'uploader']);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'bksda-pdf-');

        if (! \is_string($temporaryPath)) {
            throw new \RuntimeException('Berkas PDF sementara tidak dapat dibuat.');
        }

        try {
            Pdf::loadView('exports.archive-data-pdf', [
                'records' => $records,
                'exportedAt' => now()->format('d-m-Y H:i'),
            ])
                ->setPaper('a4', 'landscape')
                ->save($temporaryPath);

            return response()
                ->download($temporaryPath, 'data-terpilah-bksda.pdf', [
                    'Content-Type' => 'application/pdf',
                ])
                ->deleteFileAfterSend(true);
        } catch (Throwable $exception) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            throw $exception;
        }
    }

    /**
     * @param  Collection<int, DataTerpilah>  $records
     */
    public function downloadExcel(Collection $records): BinaryFileResponse|Response
    {
        if ($records->isEmpty()) {
            abort(422, 'Pilih setidaknya satu baris data untuk diekspor.');
        }

        $records->loadMissing(['arsipAsli', 'uploader']);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'parido-export-');

        if (! \is_string($temporaryPath)) {
            throw new \RuntimeException('Berkas sementara untuk ekspor tidak dapat dibuat.');
        }

        $spreadsheet = new Spreadsheet;

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Data Terpilah');

            $headers = [
                'NO URUT',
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
            ];

            $sheet->mergeCells('A1:M1');
            $sheet->setCellValueExplicit('A1', 'DAFTAR ARSIP BKSDA JAKARTA', DataType::TYPE_STRING);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A1')->getAlignment()->setHorizontal('center');

            $sheet->mergeCells('A2:M2');
            $sheet->setCellValueExplicit('A2', 'Tanggal ekspor: '.now()->format('d-m-Y'), DataType::TYPE_STRING);
            $sheet->getStyle('A2')->getAlignment()->setHorizontal('center');

            foreach ($headers as $column => $header) {
                $sheet->setCellValueExplicit([$column + 1, 4], $header, DataType::TYPE_STRING);
            }

            foreach ($records->values() as $row => $record) {
                $values = [
                    $record->no_urut === null ? '' : (string) $record->no_urut,
                    $record->nomor_berkas ?? $record->nomor_arsip ?? '',
                    $record->tahun === null ? ($record->kurun_waktu ?? '') : (string) $record->tahun,
                    $record->unit_kerja ?: 'BKSDA Jakarta',
                    $record->kode_klasifikasi ?? $record->kode_arsip ?? '',
                    $record->judul_arsip ?? $record->indeks ?? '',
                    $record->isi_ringkas ?? '',
                    $record->tanggal_arsip ?? '',
                    $record->tingkat_perkembangan ?? '',
                    $record->keadaan ?: 'Baik',
                    $record->jumlah_fisik ?? $record->jumlah ?? '',
                    $record->no_boks ?? $record->box ?? '',
                    $record->tempat_simpan ?: 'Ruang Arsip BKSDA Jakarta',
                ];

                foreach ($values as $column => $value) {
                    $sheet->setCellValueExplicit([$column + 1, $row + 5], $value, DataType::TYPE_STRING);
                }
            }

            $lastRow = $records->count() + 4;
            $sheet->getStyle('A4:M4')->getFont()->setBold(true);
            $sheet->getStyle('A4:M4')->getAlignment()->setHorizontal('center');
            $sheet->freezePane('A5');
            $sheet->setAutoFilter("A4:M{$lastRow}");

            foreach (range('A', 'M') as $column) {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }

            (new Xlsx($spreadsheet))->save($temporaryPath);

            return response()
                ->download($temporaryPath, 'data-terpilah.xlsx', [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->deleteFileAfterSend(true);
        } catch (Throwable $exception) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}
