<?php

namespace App\Services\Archives;

use App\DataTransferObjects\Archives\ArchiveTextExtractionResult;
use App\Models\ArsipAsli;
use DateTimeInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Stringable;
use UnexpectedValueException;

class ArchiveTextExtractor
{
    public function extract(ArsipAsli $archive): string
    {
        return $this->extractForProcessing($archive)->text;
    }

    public function extractForProcessing(ArsipAsli $archive): ArchiveTextExtractionResult
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($archive->file_path)) {
            throw new \RuntimeException('Berkas arsip tidak ditemukan pada penyimpanan privat.');
        }

        $path = $disk->path($archive->file_path);
        $extension = mb_strtolower(pathinfo($archive->file_name_original, PATHINFO_EXTENSION));

        $extraction = match ($extension) {
            'pdf' => $this->extractPdf($archive, $path),
            'xls', 'xlsx' => new ArchiveTextExtractionResult(
                $this->extractSpreadsheet($archive, $path, $extension),
            ),
            default => throw new UnexpectedValueException('Format arsip tidak didukung untuk ekstraksi teks.'),
        };

        $text = trim($extraction->text);

        if ($text === '') {
            throw new \RuntimeException('Tidak ditemukan teks yang dapat diekstrak dari arsip.');
        }

        return new ArchiveTextExtractionResult($text, $extraction->usedOcr);
    }

    private function extractPdf(ArsipAsli $archive, string $path): ArchiveTextExtractionResult
    {
        if ($archive->mime_type !== 'application/pdf') {
            throw new UnexpectedValueException('Tipe MIME berkas tidak sesuai dengan ekstensi PDF.');
        }

        $config = new Config;
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);

        $text = (new Parser([], $config))
            ->parseFile($path)
            ->getText();

        $minimumCharacters = max(0, (int) config('services.archive_ocr.minimum_text_chars', 30));

        if (trim($text) !== '' && mb_strlen(trim($text)) >= $minimumCharacters) {
            return new ArchiveTextExtractionResult(trim($text));
        }

        return new ArchiveTextExtractionResult($this->extractPdfWithOcr($path), true);
    }

    private function extractPdfWithOcr(string $path): string
    {
        $temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'arsip-ocr-'.Str::uuid();

        if (! File::makeDirectory($temporaryDirectory, 0700)) {
            throw new \RuntimeException('Direktori sementara untuk OCR tidak dapat dibuat.');
        }

        try {
            $outputPrefix = $temporaryDirectory.DIRECTORY_SEPARATOR.'page';
            $renderResult = Process::timeout((int) config('services.archive_ocr.process_timeout', 120))
                ->run([
                    (string) config('services.archive_ocr.pdftoppm_binary', 'pdftoppm'),
                    '-png',
                    '-r',
                    '300',
                    $path,
                    $outputPrefix,
                ]);

            if ($renderResult->failed()) {
                throw new \RuntimeException('Poppler gagal merender halaman PDF untuk OCR: '.trim($renderResult->errorOutput()));
            }

            $images = glob($outputPrefix.'-*.png') ?: [];
            natsort($images);

            if ($images === []) {
                throw new \RuntimeException('Poppler tidak menghasilkan gambar halaman PDF untuk OCR.');
            }

            $recognizedPages = [];

            foreach ($images as $index => $imagePath) {
                $command = [
                    (string) config('services.archive_ocr.tesseract_binary', 'tesseract'),
                    $imagePath,
                    'stdout',
                    '-l',
                    (string) config('services.archive_ocr.language', 'ind'),
                    '--psm',
                    '6',
                ];
                $tessdataDirectory = config('services.archive_ocr.tessdata_dir');

                if (\is_string($tessdataDirectory) && trim($tessdataDirectory) !== '') {
                    $command[] = '--tessdata-dir';
                    $command[] = $tessdataDirectory;
                }

                $command[] = 'tsv';

                $ocrResult = Process::timeout((int) config('services.archive_ocr.process_timeout', 120))
                    ->run($command);

                if ($ocrResult->failed()) {
                    throw new \RuntimeException('Tesseract gagal membaca halaman PDF: '.trim($ocrResult->errorOutput()));
                }

                $pageText = $this->formatTesseractOutput($ocrResult->output());

                if ($pageText !== '') {
                    $recognizedPages[] = 'Halaman '.($index + 1)."\n".$pageText;
                }
            }

            return trim(implode("\n\n", $recognizedPages));
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }

    private function formatTesseractOutput(string $output): string
    {
        $output = trim($output);

        if ($output === '') {
            return '';
        }

        $rows = preg_split('/\R/u', $output) ?: [];
        $header = str_getcsv(array_shift($rows), "\t", '"', '\\');
        $positions = array_flip($header);
        $requiredColumns = ['level', 'page_num', 'left', 'top', 'width', 'height', 'text'];

        foreach ($requiredColumns as $column) {
            if (! isset($positions[$column])) {
                return trim($output);
            }
        }

        $wordsByPage = [];

        foreach ($rows as $row) {
            $cells = str_getcsv($row, "\t", '"', '\\');
            $text = trim((string) ($cells[$positions['text']] ?? ''));

            if ($text === '' || ($cells[$positions['level']] ?? null) !== '5') {
                continue;
            }

            $wordsByPage[(int) ($cells[$positions['page_num']] ?? 0)][] = [
                'left' => (int) ($cells[$positions['left']] ?? 0),
                'top' => (int) ($cells[$positions['top']] ?? 0),
                'width' => (int) ($cells[$positions['width']] ?? 0),
                'height' => (int) ($cells[$positions['height']] ?? 0),
                'text' => $text,
            ];
        }

        if ($wordsByPage === []) {
            return '';
        }

        $formattedLines = [];

        ksort($wordsByPage);

        foreach ($wordsByPage as $words) {
            usort($words, static fn (array $first, array $second): int => [$first['top'], $first['left']] <=> [$second['top'], $second['left']]);
            $visualLines = [];

            foreach ($words as $word) {
                $currentIndex = array_key_last($visualLines);
                $currentLine = $currentIndex === null ? null : $visualLines[$currentIndex];
                $rowTolerance = max(3, (int) round($word['height'] * 0.5));

                if ($currentLine === null || abs($word['top'] - $currentLine['top']) > max($rowTolerance, $currentLine['tolerance'])) {
                    $visualLines[] = [
                        'top' => $word['top'],
                        'tolerance' => $rowTolerance,
                        'words' => [$word],
                    ];

                    continue;
                }

                $visualLines[$currentIndex]['tolerance'] = max($currentLine['tolerance'], $rowTolerance);
                $visualLines[$currentIndex]['words'][] = $word;
            }

            foreach ($visualLines as $line) {
                $lineWords = $line['words'];
                usort($lineWords, static fn (array $first, array $second): int => $first['left'] <=> $second['left']);

                $heights = array_column($lineWords, 'height');
                sort($heights);
                $medianHeight = $heights[intdiv(count($heights), 2)] ?? 1;
                $columnGap = max(8, (int) round($medianHeight * 1.5));
                $formattedLine = '';
                $previousRight = null;

                foreach ($lineWords as $word) {
                    if ($previousRight !== null) {
                        $formattedLine .= $columnGap < $word['left'] - $previousRight ? "\t" : ' ';
                    }

                    $formattedLine .= $word['text'];
                    $previousRight = $word['left'] + $word['width'];
                }

                $formattedLines[] = $formattedLine;
            }
        }

        return implode("\n", $formattedLines);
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
