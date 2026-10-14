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

class SelectedArchiveDataExporter
{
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
                'NOMOR ARSIP',
                'KODE',
                'INDEX',
                'JENIS / SERIES ARSIP',
                'TK PERKEMBANGAN',
                'KURUN WAKTU',
                'JUMLAH',
                'SATUAN',
                'KONDISI',
                'BOX',
                'KETERANGAN NASIB AKHIR',
                'Berkas sumber',
                'Pengunggah',
            ];

            foreach ($headers as $column => $header) {
                $sheet->setCellValueExplicit([$column + 1, 1], $header, DataType::TYPE_STRING);
            }

            foreach ($records->values() as $row => $record) {
                $values = [
                    $record->no_urut === null ? '' : (string) $record->no_urut,
                    $record->nomor_arsip ?? '',
                    $record->kode_arsip ?? '',
                    $record->indeks ?? '',
                    $record->jenis_series_arsip ?? '',
                    $record->tingkat_perkembangan ?? '',
                    $record->kurun_waktu ?? '',
                    $record->jumlah ?? '',
                    $record->satuan ?? '',
                    $record->kondisi ?? '',
                    $record->box ?? '',
                    $record->keterangan_nasib_akhir ?? '',
                    $record->arsipAsli?->file_name_original ?? '',
                    $record->uploader?->name ?? '',
                ];

                foreach ($values as $column => $value) {
                    $sheet->setCellValueExplicit([$column + 1, $row + 2], $value, DataType::TYPE_STRING);
                }
            }

            $lastRow = $records->count() + 1;
            $sheet->getStyle('A1:N1')->getFont()->setBold(true);
            $sheet->freezePane('A2');
            $sheet->setAutoFilter("A1:N{$lastRow}");

            foreach (range('A', 'N') as $column) {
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
