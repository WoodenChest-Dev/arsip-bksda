<?php

namespace App\Services\Archives;

use App\Models\ArsipAsli;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ArchiveRegisterSpreadsheetReader
{
    public function __construct(
        private readonly ArchiveRetentionService $retention,
    ) {}

    private const BKSDA_REQUIRED_HEADERS = [
        'NO URUT' => 'no_urut',
        'NO. URUT' => 'no_urut',
        'NO.' => 'nomor_berkas',
        'NO' => 'nomor_berkas',
        'NOMOR BERKAS' => 'nomor_berkas',
        'TAHUN' => 'tahun',
        'UNIT KERJA' => 'unit_kerja',
        'KODE KLASIFIKASI' => 'kode_klasifikasi',
        'INDEKS' => 'judul_arsip',
        'ISI RINGKAS' => 'isi_ringkas',
        'TGL' => 'tanggal_arsip',
        'TK. PERKEMBANGAN' => 'tingkat_perkembangan',
        'TK PERKEMBANGAN' => 'tingkat_perkembangan',
        'KEADAAN' => 'keadaan',
        'JUMLAH' => 'jumlah_fisik',
        'NO. BOKS' => 'no_boks',
        'NO BOKS' => 'no_boks',
        'TEMPAT SIMPAN' => 'tempat_simpan',
    ];

    private const BKSDA_OPTIONAL_HEADERS = [
        'RUTE ARSIP' => 'rute_arsip',
    ];

    private const REQUIRED_HEADERS = [
        'NO URUT' => 'no_urut',
        'NOMOR ARSIP' => 'nomor_arsip',
        'KODE KLASIFIKASI' => 'kode_klasifikasi',
        'INDEX' => 'indeks',
        'JENIS / SERIES ARSIP' => 'jenis_series_arsip',
        'TK PERKEMBANGAN' => 'tingkat_perkembangan',
        'TK. PERKEMBANGAN' => 'tingkat_perkembangan',
        'KURUN WAKTU' => 'kurun_waktu',
        'JUMLAH' => 'jumlah',
        'KONDISI' => 'kondisi',
        'BOX' => 'box',
        'KETERANGAN NASIB AKHIR' => 'keterangan_nasib_akhir',
    ];

    /**
     * Return null when the spreadsheet does not use a supported archive-register layout.
     *
     * @return list<array<string, bool|int|string|null>>|null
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
                $header = $this->findBksdaHeader($worksheet);

                if ($header !== null) {
                    return $this->readBksdaRows($worksheet, $header['row'], $header['columns']);
                }

                $header = $this->findLegacyHeader($worksheet);

                if ($header !== null) {
                    return $this->readLegacyRows($worksheet, $header['row'], $header['columns']);
                }
            }

            return null;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array{row: int, columns: array<string, int>}|null
     */
    private function findBksdaHeader(Worksheet $worksheet): ?array
    {
        $highestRow = min(10, $worksheet->getHighestDataRow());
        $requiredHeaders = array_fill_keys(array_values(self::BKSDA_REQUIRED_HEADERS), true);

        for ($row = 1; $row <= $highestRow; $row++) {
            $columns = [];
            $highestColumn = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn());

            for ($column = 1; $column <= $highestColumn; $column++) {
                $value = $worksheet->getCell([$column, $row])->getFormattedValue();

                if (! \is_string($value)) {
                    continue;
                }

                $normalized = $this->normalizeHeader($value);
                $field = self::BKSDA_REQUIRED_HEADERS[$normalized]
                    ?? self::BKSDA_OPTIONAL_HEADERS[$normalized]
                    ?? null;

                if ($field !== null) {
                    $columns[$field] = $column;
                }
            }

            if (count(array_intersect_key($requiredHeaders, $columns)) === count($requiredHeaders)) {
                return ['row' => $row, 'columns' => $columns];
            }
        }

        return null;
    }

    /**
     * @return array{row: int, columns: array<string, int>}|null
     */
    private function findLegacyHeader(Worksheet $worksheet): ?array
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

                $normalized = $this->normalizeHeader($value);

                if (isset(self::REQUIRED_HEADERS[$normalized])) {
                    $columns[self::REQUIRED_HEADERS[$normalized]] = $column;
                }
            }

            $requiredLayoutHeaders = [
                'no_urut',
                'nomor_arsip',
                'indeks',
                'jenis_series_arsip',
            ];

            if (count(array_intersect_key(array_fill_keys($requiredLayoutHeaders, true), $columns)) === count($requiredLayoutHeaders)) {
                return ['row' => $row, 'columns' => $columns];
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $columns
     * @return list<array<string, bool|int|string|null>>
     */
    private function readBksdaRows(Worksheet $worksheet, int $headerRow, array $columns): array
    {
        $records = [];

        for ($row = $headerRow + 1; $row <= $worksheet->getHighestDataRow(); $row++) {
            $record = [];

            foreach ($columns as $field => $column) {
                $record[$field] = $this->cellValue($worksheet, $column, $row);
            }

            $meaningfulFields = [
                'tahun',
                'nomor_berkas',
                'kode_klasifikasi',
                'judul_arsip',
                'isi_ringkas',
                'tanggal_arsip',
                'jumlah_fisik',
                'no_boks',
                'rute_arsip',
            ];
            $hasArchiveData = array_filter(
                $meaningfulFields,
                static fn (string $field): bool => ($record[$field] ?? null) !== null,
            ) !== [];

            if (! $hasArchiveData) {
                continue;
            }

            $year = $this->integerValue($record['tahun'] ?? null);
            $sequence = $this->integerValue($record['no_urut'] ?? null);
            $classification = $this->normalizeClassification($record['kode_klasifikasi'] ?? null);
            $title = $record['judul_arsip'] ?? null;
            $summary = $record['isi_ringkas'] ?? null;
            $date = $record['tanggal_arsip'] ?? null;

            $number = $record['nomor_berkas'] ?? null;
            $development = $this->normalizeDevelopmentLevel($record['tingkat_perkembangan'] ?? null);
            $condition = filled($record['keadaan'] ?? null) ? $record['keadaan'] : 'Baik';
            $quantity = $record['jumlah_fisik'] ?? null;
            $box = $record['no_boks'] ?? null;

            $records[] = [
                'no_urut' => $sequence,
                'nomor_berkas' => $number,
                'tahun' => $year,
                'unit_kerja' => $this->normalizeUnit($record['unit_kerja'] ?? null),
                'kode_klasifikasi' => $classification,
                'judul_arsip' => $title,
                'isi_ringkas' => $summary,
                'tanggal_arsip' => $date,
                'tingkat_perkembangan' => $development,
                'keadaan' => $condition,
                'jumlah_fisik' => $quantity,
                'no_boks' => $box,
                'tempat_simpan' => filled($record['tempat_simpan'] ?? null)
                    ? $record['tempat_simpan']
                    : 'Ruang Arsip BKSDA Jakarta',
                'rute_arsip' => $record['rute_arsip'] ?? null,
                'status_arsip' => $this->retention->statusForYear($year),
                'is_lengkap' => filled($summary),
                'butuh_verifikasi' => false,
                'sumber_ekstraksi' => 'Excel Import',
                'nomor_arsip' => $number,
                'kode_arsip' => $classification,
                'indeks' => $title,
                'kurun_waktu' => $year === null ? null : (string) $year,
                'jumlah' => $quantity,
                'kondisi' => $condition,
                'box' => $box,
            ];
        }

        return $records;
    }

    /**
     * @param  array<string, int>  $columns
     * @return list<array<string, bool|int|string|null>>
     */
    private function readLegacyRows(Worksheet $worksheet, int $headerRow, array $columns): array
    {
        $highestRow = $worksheet->getHighestDataRow();
        $records = [];
        $codeColumn = $columns['kode_klasifikasi'] ?? ($columns['nomor_arsip'] + 2);
        $unitColumn = isset($columns['jumlah']) ? $columns['jumlah'] + 1 : null;

        for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
            $record = [];

            foreach ($columns as $field => $column) {
                $record[$field] = $this->cellValue($worksheet, $column, $row);
            }

            $record['kode_arsip'] = $this->cellValue($worksheet, $codeColumn, $row);
            $record['satuan'] = $unitColumn === null
                ? null
                : $this->cellValue($worksheet, $unitColumn, $row);

            $nomorArsipColumn = $columns['nomor_arsip'];
            $nomorArsip = $record['nomor_arsip'];

            if (isset($columns['kode_klasifikasi'])) {
                $record['nomor_berkas'] = $record['nomor_arsip'];
                $nomorArsip = $this->cellValue($worksheet, $codeColumn - 1, $row);
            } elseif ($nomorArsip === null) {
                $nomorArsip = $this->cellValue($worksheet, $nomorArsipColumn + 1, $row);
            }

            $record['nomor_arsip'] = $nomorArsip;
            $record['kode_klasifikasi'] = $record['kode_arsip'];
            $record['uraian_informasi'] = $record['jenis_series_arsip'];
            $record['isi_ringkas'] = $record['jenis_series_arsip'];
            $record['judul_arsip'] = $record['indeks'];
            $record['sumber_ekstraksi'] = 'Excel Import';

            if ($this->isColumnNumberingRow($record, $columns)) {
                continue;
            }

            if (! filled($record['no_urut']) && ! filled($record['nomor_arsip'])) {
                continue;
            }

            if (
                ! filled($record['no_urut'])
                || ! filled($record['nomor_arsip'])
                || ! filled($record['indeks'])
                || ! filled($record['jenis_series_arsip'])
                || ! filled($record['keterangan_nasib_akhir'])
            ) {
                continue;
            }

            $record['no_urut'] = $this->integerValue($record['no_urut']);

            if ($record['no_urut'] === null) {
                continue;
            }

            $year = $this->integerValue($record['kurun_waktu'] ?? null);
            $record['status_arsip'] = $this->retention->statusForYear($year);

            $records[] = $record;
        }

        return $records;
    }

    /**
     * @param  array<string, bool|int|string|null>  $record
     * @param  array<string, int>  $columns
     */
    private function isColumnNumberingRow(array $record, array $columns): bool
    {
        $columnNumbers = [
            'no_urut' => 1,
            'nomor_arsip' => 2,
            'kode_klasifikasi' => 3,
            'indeks' => 4,
            'jenis_series_arsip' => 5,
            'tingkat_perkembangan' => 6,
            'kurun_waktu' => 7,
            'jumlah' => 8,
            'kondisi' => 9,
            'box' => 10,
            'keterangan_nasib_akhir' => 11,
        ];
        $matchedColumns = 0;

        foreach ($columnNumbers as $field => $expectedNumber) {
            if (! isset($columns[$field])) {
                continue;
            }

            if ($this->integerValue(is_scalar($record[$field] ?? null) ? (string) $record[$field] : null) !== $expectedNumber) {
                return false;
            }

            $matchedColumns++;
        }

        return $matchedColumns >= 6;
    }

    private function normalizeHeader(string $value): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $value) ?? $value));
    }

    private function integerValue(?string $value): ?int
    {
        return $value !== null && is_numeric($value) ? (int) $value : null;
    }

    private function normalizeUnit(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return 'BKSDA Jakarta';
        }

        return preg_replace('/^BKSDA\s+JAKARTA$/iu', 'BKSDA Jakarta', $value) ?? $value;
    }

    private function normalizeClassification(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return preg_replace('/\bOTL\s*2\s*,\s*5\b/iu', 'OTL. 2.5', $value) ?? $value;
    }

    private function normalizeDevelopmentLevel(?string $value): ?string
    {
        if ($value !== null && mb_strtolower($value) === 'copy') {
            return 'Copy';
        }

        return $value;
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
