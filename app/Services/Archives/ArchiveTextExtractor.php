<?php

namespace App\Services\Archives;

use App\Models\ArsipAsli;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Stringable;
use UnexpectedValueException;

class ArchiveTextExtractor
{
    public function extract(ArsipAsli $archive): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($archive->file_path)) {
            throw new \RuntimeException('Berkas arsip tidak ditemukan pada penyimpanan privat.');
        }

        $path = $disk->path($archive->file_path);
        $extension = mb_strtolower(pathinfo($archive->file_name_original, PATHINFO_EXTENSION));

        $text = match ($extension) {
            'pdf' => $this->extractPdf($archive, $path),
            'xls', 'xlsx' => $this->extractSpreadsheet($archive, $path, $extension),
            default => throw new UnexpectedValueException('Format arsip tidak didukung untuk ekstraksi teks.'),
        };

        $text = trim($text);

        if ($text === '') {
            throw new \RuntimeException('Tidak ditemukan teks yang dapat diekstrak dari arsip.');
        }

        return $text;
    }

    private function extractPdf(ArsipAsli $archive, string $path): string
    {
        if ($archive->mime_type !== 'application/pdf') {
            throw new UnexpectedValueException('Tipe MIME berkas tidak sesuai dengan ekstensi PDF.');
        }

        $config = new Config;
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);

        return (new Parser([], $config))
            ->parseFile($path)
            ->getText();
    }

    private function extractSpreadsheet(ArsipAsli $archive, string $path, string $extension): string
    {
        $expectedMimeType = match ($extension) {
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };

        if ($archive->mime_type !== $expectedMimeType) {
            throw new UnexpectedValueException('Tipe MIME berkas tidak sesuai dengan ekstensi spreadsheet.');
        }

        $expectedReaderType = $extension === 'xls' ? 'Xls' : 'Xlsx';
        $readerType = IOFactory::identify($path);

        if ($readerType !== $expectedReaderType) {
            throw new UnexpectedValueException('Isi spreadsheet tidak sesuai dengan ekstensi berkas.');
        }

        $reader = IOFactory::createReader($readerType);
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);

        $spreadsheet = $reader->load($path);

        try {
            $sheets = [];

            foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
                $rows = [];

                foreach ($worksheet->getRowIterator() as $row) {
                    $cells = $row->getCellIterator();
                    $cells->setIterateOnlyExistingCells(true);
                    $values = [];

                    foreach ($cells as $cell) {
                        $value = $cell->getValue();

                        if ($value instanceof DateTimeInterface) {
                            $value = $value->format('Y-m-d H:i:s');
                        } elseif ($value instanceof Stringable) {
                            $value = (string) $value;
                        } elseif (! \is_scalar($value)) {
                            continue;
                        } elseif (\is_bool($value)) {
                            $value = $value ? 'TRUE' : 'FALSE';
                        }

                        $value = trim((string) $value);

                        if ($value !== '') {
                            $values[] = $cell->getCoordinate().': '.$value;
                        }
                    }

                    if ($values !== []) {
                        $rows[] = implode("\t", $values);
                    }
                }

                if ($rows !== []) {
                    $sheets[] = 'Lembar: '.$worksheet->getTitle()."\n".implode("\n", $rows);
                }
            }

            return implode("\n\n", $sheets);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}
