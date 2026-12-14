<?php

namespace App\Services\Archives;

use App\Models\DataTerpilah;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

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
            $sheet->setTitle('Usul Musnah');

            $sheet->mergeCells('B1:N1');
            $sheet->mergeCells('B2:N2');
            $sheet->mergeCells('C3:E3');
            $sheet->mergeCells('K3:L3');
            $sheet->mergeCells('C4:E4');
            $sheet->mergeCells('K4:L4');
            $this->setStringCell($sheet, 'B1', 'DAFTAR ARSIP INAKTIF USUL MUSNAH TH 2026 ');
            $this->setStringCell($sheet, 'B2', 'BALAI KSDA JAKARTA');

            foreach ([
                'B3' => 'NO URUT',
                'C3' => 'NOMOR ARSIP ',
                'F3' => 'KODE KLASIFIKASI',
                'G3' => 'INDEX',
                'H3' => 'JENIS / SERIES ARSIP',
                'I3' => 'TK PERKEMBANGAN ',
                'J3' => 'KURUN WAKTU ',
                'K3' => 'JUMLAH',
                'M3' => 'KONDISI ',
                'N3' => 'BOX',
                'O3' => 'KETERANGAN NASIB AKHIR ',
            ] as $cell => $header) {
                $this->setStringCell($sheet, $cell, $header);
            }

            foreach ([
                'B4' => 1,
                'C4' => 2,
                'F4' => 3,
                'G4' => 4,
                'H4' => 5,
                'I4' => 6,
                'J4' => 7,
                'K4' => 8,
                'M4' => 9,
                'N4' => 10,
                'O4' => 11,
            ] as $cell => $number) {
                $sheet->setCellValue($cell, $number);
            }

            foreach ($records->values() as $row => $record) {
                $excelRow = $row + 5;

                if ($record->no_urut === null) {
                    $this->setStringCell($sheet, "B{$excelRow}", null);
                } else {
                    $sheet->setCellValueExplicit("B{$excelRow}", $record->no_urut, DataType::TYPE_NUMERIC);
                }

                $this->setStringCell($sheet, "C{$excelRow}", $record->nomor_berkas);
                $this->setStringCell($sheet, "E{$excelRow}", $record->nomor_arsip);
                $this->setStringCell($sheet, "F{$excelRow}", $record->kode_klasifikasi ?? $record->kode_arsip);
                $this->setStringCell($sheet, "G{$excelRow}", $record->indeks ?? $record->judul_arsip);
                $this->setStringCell($sheet, "H{$excelRow}", $record->jenis_series_arsip ?? $record->uraian_informasi);
                $this->setStringCell($sheet, "I{$excelRow}", $record->tingkat_perkembangan);
                $this->setStringCell($sheet, "J{$excelRow}", $record->kurun_waktu
                    ?? ($record->tahun === null ? null : (string) $record->tahun));
                $this->setStringCell($sheet, "K{$excelRow}", $record->jumlah ?? $record->jumlah_fisik);
                $this->setStringCell($sheet, "L{$excelRow}", $record->satuan);
                $this->setStringCell($sheet, "M{$excelRow}", $record->kondisi ?? $record->keadaan);
                $this->setStringCell($sheet, "N{$excelRow}", $record->box ?? $record->no_boks);
                $this->setStringCell($sheet, "O{$excelRow}", $record->keterangan_nasib_akhir);
            }

            $lastRow = $records->count() + 4;
            $sheet->getStyle('B1:N2')->getFont()->setName('Tahoma')->setSize(16)->setBold(true);
            $sheet->getStyle('B1:N2')->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
            $sheet->getStyle('B1:N2')->getBorders()->getRight()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle('B3:O4')->getFont()->setName('Tahoma')->setSize(11)->setBold(true);
            $sheet->getStyle('B3:O4')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()
                ->setARGB('FFFFCC00');
            $sheet->getStyle("B3:O{$lastRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
            $sheet->getStyle("B3:O{$lastRow}")
                ->getBorders()
                ->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN);

            if ($lastRow >= 5) {
                $sheet->getStyle("B5:O{$lastRow}")->getFont()->setName('Tahoma')->setSize(11);
                $sheet->getStyle("H5:H{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

                for ($row = 5; $row <= $lastRow; $row++) {
                    $sheet->getRowDimension($row)->setRowHeight(-1);
                }
            }

            $sheet->getRowDimension(1)->setRowHeight(28.5);
            $sheet->getRowDimension(2)->setRowHeight(27);
            $sheet->getRowDimension(3)->setRowHeight(48.75);
            $sheet->getRowDimension(4)->setRowHeight(21);

            foreach ([
                'A' => 9.5,
                'B' => 6.875,
                'C' => 6.625,
                'D' => 4.25,
                'E' => 15.75,
                'F' => 16.75,
                'G' => 35.125,
                'H' => 95.75,
                'I' => 21.125,
                'J' => 9.875,
                'K' => 5.75,
                'L' => 9.375,
                'M' => 11,
                'N' => 35.375,
                'O' => 15.125,
            ] as $column => $width) {
                $sheet->getColumnDimension($column)->setWidth($width);
            }

            $sheet->getPageSetup()
                ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                ->setPaperSize(PageSetup::PAPERSIZE_A4)
                ->setFitToWidth(1)
                ->setFitToHeight(0)
                ->setRowsToRepeatAtTopByStartAndEnd(3, 3);
            $sheet->getPageMargins()
                ->setTop(0.5905511811023623)
                ->setBottom(0.28)
                ->setLeft(0.31496062992125984)
                ->setRight(0);
            $sheet->getPageSetup()->setPrintArea("B1:O{$lastRow}");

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

    private function setStringCell(Worksheet $sheet, string $cell, int|string|null $value): void
    {
        $sheet->setCellValueExplicit($cell, $value === null ? '' : (string) $value, DataType::TYPE_STRING);
    }
}
