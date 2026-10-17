<?php

namespace App\Services\Archives;

use App\Models\ArsipAsli;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ArchiveRegisterSpreadsheetReader
{
    private const REQUIRED_HEADERS = [
        'NO URUT' => 'no_urut',
        'NOMOR ARSIP' => 'nomor_arsip',
        'INDEX' => 'indeks',
        'JENIS / SERIES ARSIP' => 'jenis_series_arsip',
        'TK PERKEMBANGAN' => 'tingkat_perkembangan',
        'KURUN WAKTU' => 'kurun_waktu',
        'JUMLAH' => 'jumlah',
        'KONDISI' => 'kondisi',
        'BOX' => 'box',
        'KETERANGAN NASIB AKHIR' => 'keterangan_nasib_akhir',
    ];

    /**
     * Return null when the spreadsheet does not use the archive-register layout.
     *
     * @return list<array{
     *     no_urut: int|null,
     *     nomor_arsip: string|null,
     *     kode_arsip: string|null,
     *     indeks: string|null,
     *     jenis_series_arsip: string|null,
     *     tingkat_perkembangan: string|null,
     *     kurun_waktu: string|null,
     *     jumlah: string|null,
     *     satuan: string|null,
     *     kondisi: string|null,
     *     box: string|null,
     *     keterangan_nasib_akhir: string|null
     * }>|null
     */
    public function read(ArsipAsli $archive): ?array
    {
        $extension = mb_strtolower(pathinfo($archive->file_name_original, PATHINFO_EXTENSION));

        if (! \in_array($extension, ['xls', 'xlsx'], true)) {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($archive->file_path)) {
            throw new \RuntimeException('Berkas arsip tidak ditemukan pada penyimpanan privat.');
        }

        $path = $disk->path($archive->file_path);
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $spreadsheet = $reader->load($path);

        try {
            foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
                $header = $this->findHeader($worksheet);

                if ($header === null) {
                    continue;
                }

                return $this->readRows($worksheet, $header['row'], $header['columns']);
            }

            return null;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array{row: int, columns: array<string, int>}|null
     */
    private function findHeader(Worksheet $worksheet): ?array
    {
        $highestRow = min(10, $worksheet->getHighestDataRow());

        for ($row = 1; $row <= $highestRow; $row++) {
            $columns = [];
            $highestColumn = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn());

            for ($column = 1; $column <= $highestColumn; $column++) {
                $value = $worksheet->getCell([$column, $row])->getFormattedValue();

                if (! \is_string($value)) {
                    continue;
                }

                $normalized = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $value) ?? $value));

                if (isset(self::REQUIRED_HEADERS[$normalized])) {
                    $columns[self::REQUIRED_HEADERS[$normalized]] = $column;
                }
            }

            if (\count($columns) === \count(self::REQUIRED_HEADERS)) {
                return ['row' => $row, 'columns' => $columns];
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $columns
     * @return list<array{
     *     no_urut: int|null,
     *     nomor_arsip: string|null,
     *     kode_arsip: string|null,
     *     indeks: string|null,
     *     jenis_series_arsip: string|null,
     *     tingkat_perkembangan: string|null,
     *     kurun_waktu: string|null,
     *     jumlah: string|null,
     *     satuan: string|null,
     *     kondisi: string|null,
     *     box: string|null,
     *     keterangan_nasib_akhir: string|null
     * }>}
     */
    private function readRows(Worksheet $worksheet, int $headerRow, array $columns): array
    {
        $highestRow = $worksheet->getHighestDataRow();
        $records = [];
        $codeColumn = $columns['nomor_arsip'] + 2;
        $unitColumn = $columns['jumlah'] + 1;

        for ($row = $headerRow + 2; $row <= $highestRow; $row++) {
            $record = [];

            foreach ($columns as $field => $column) {
                $record[$field] = $this->cellValue($worksheet, $column, $row);
            }

            $record['kode_arsip'] = $this->cellValue($worksheet, $codeColumn, $row);
            $record['satuan'] = $this->cellValue($worksheet, $unitColumn, $row);

            if (\count(array_filter($record, static fn (?string $value): bool => $value !== null)) === 0) {
                continue;
            }

            $record['no_urut'] = $record['no_urut'] === null || ! is_numeric($record['no_urut'])
                ? null
                : (int) $record['no_urut'];

            $records[] = $record;
        }

        return $records;
    }

    private function cellValue(Worksheet $worksheet, int $column, int $row): ?string
    {
        $value = $worksheet->getCell([$column, $row])->getFormattedValue();

        if (! \is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
