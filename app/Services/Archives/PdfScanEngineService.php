<?php

namespace App\Services\Archives;

use App\Models\ArsipAsli;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use UnexpectedValueException;

class PdfScanEngineService
{
    private const CODE_PATTERN = '~\b(?:S|ST)\.?\s*\d{1,6}(?:/[A-Z0-9][A-Z0-9.-]*){2,5}\b~iu';

    private const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function __construct(
        private readonly ArchiveRetentionService $retention,
    ) {}

    public function countPages(ArsipAsli $archive): int
    {
        $extension = mb_strtolower(pathinfo($archive->file_name_original, PATHINFO_EXTENSION));

        if ($extension !== 'pdf' || $archive->mime_type !== 'application/pdf') {
            throw new UnexpectedValueException('Berkas bukan PDF yang valid untuk dihitung halamannya.');
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($archive->file_path)) {
            throw new \RuntimeException('Berkas arsip tidak ditemukan pada penyimpanan privat.');
        }

        $config = new Config;
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);
        $document = (new Parser([], $config))->parseFile($disk->path($archive->file_path));
        $pageCount = count($document->getPages());

        if ($pageCount < 1) {
            throw new \RuntimeException('PDF tidak memiliki halaman yang dapat dihitung.');
        }

        return $pageCount;
    }

    /**
     * @return array<string, bool|int|string|null>
     */
    public function parseText(
        string $text,
        int $pageCount,
        string $extractionSource = 'Regex Lokal',
        bool $usedOcr = false,
    ): array {
        if ($pageCount < 1) {
            throw new InvalidArgumentException('Jumlah halaman PDF harus lebih dari nol.');
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $code = $this->findArchiveCode($text);
        $title = $code === null ? null : $this->findTitleNearCode($text, $code);
        $summary = $this->extractSummary($text);
        $date = $this->extractArchiveDate($text, $code);
        $year = $this->yearFromCode($code);
        $quantity = $pageCount <= 8 ? (string) $pageCount : '1';
        $unit = $pageCount <= 8 ? 'Lembar' : 'Jilid';
        $summaryWithCode = $summary === null
            ? null
            : $summary.($code === null ? '' : ' bernomor '.$code);

        return [
            'no_urut' => 1,
            'nomor_berkas' => $code,
            'tahun' => $year,
            'unit_kerja' => 'BKSDA Jakarta',
            'kode_klasifikasi' => null,
            'judul_arsip' => $title,
            'isi_ringkas' => $summaryWithCode,
            'tanggal_arsip' => $date['value'],
            'tingkat_perkembangan' => null,
            'keadaan' => 'Baik',
            'jumlah_fisik' => $pageCount <= 8 ? "{$pageCount} Lembar" : '1 Jilid',
            'no_boks' => null,
            'tempat_simpan' => 'Ruang Arsip BKSDA Jakarta',
            'rute_arsip' => null,
            'status_arsip' => $this->retention->statusForYear($year),
            'is_lengkap' => $code !== null && $summaryWithCode !== null,
            'butuh_verifikasi' => $usedOcr || $date['fallback'] || $date['value'] === null,
            'sumber_ekstraksi' => $extractionSource,
            'nomor_arsip' => $code,
            'kode_arsip' => $code,
            'indeks' => $title,
            'jenis_series_arsip' => $title,
            'kurun_waktu' => $year === null ? null : (string) $year,
            'jumlah' => $quantity,
            'satuan' => $unit,
            'kondisi' => 'Baik',
            'box' => null,
            'keterangan_nasib_akhir' => null,
            'raw_json' => [
                'sumber_ekstraksi' => $extractionSource,
                'jumlah_halaman' => $pageCount,
            ],
        ];
    }

    private function findArchiveCode(string $text): ?string
    {
        if (! preg_match(self::CODE_PATTERN, $text, $matches)) {
            return null;
        }

        return trim($matches[0]);
    }

    private function findTitleNearCode(string $text, string $code): ?string
    {
        $lines = preg_split('/\R/u', $text) ?: [];

        foreach ($lines as $index => $line) {
            if (! preg_match(self::CODE_PATTERN, $line) || ! str_contains($line, $code)) {
                continue;
            }

            for ($previous = $index - 1; $previous >= 0; $previous--) {
                $candidate = trim($lines[$previous]);

                if ($candidate === '') {
                    continue;
                }

                if (
                    preg_match('/\p{L}/u', $candidate)
                    && mb_strtoupper($candidate) === $candidate
                ) {
                    return $candidate;
                }

                return null;
            }
        }

        return null;
    }

    private function extractSummary(string $text): ?string
    {
        $patterns = [
            '~\bUntuk\s*:\s*(.+?)(?=\R\s*\R|\R\s*(?:Ditetapkan\s+di|Jakarta,|Kepala\s+Balai|Kepala\s+Seksi|Tembusan)\b|$)~isu',
            '~\b(bahwa\s+pegawai\b(?:(?!\R\s*\R).)*?\btelah\b[^\r\n]*)~isu',
            '~\b(?:Perihal|Hal)\s*:\s*([^\r\n]+)~iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $summary = preg_replace('/\s+/u', ' ', trim($matches[1])) ?? trim($matches[1]);
                $summary = trim($summary, " \t\n\r\0\x0B:;,-.");

                if ($summary !== '') {
                    return $summary;
                }
            }
        }

        return null;
    }

    /**
     * @return array{value: string|null, fallback: bool}
     */
    private function extractArchiveDate(string $text, ?string $code): array
    {
        $tailLength = max(1, (int) ceil(mb_strlen($text) * 0.35));
        $signatureArea = mb_substr($text, -$tailLength);

        if (preg_match('/(?:Ditetapkan\s+di|Jakarta,|Kepala\s+Balai|Kepala\s+Seksi)/iu', $signatureArea, $marker, PREG_OFFSET_CAPTURE)) {
            $signatureArea = substr($signatureArea, $marker[0][1]);
        }

        $signatureArea = $this->removeConsiderationSections($signatureArea);
        $date = $this->findDate($signatureArea);

        if ($date !== null) {
            return ['value' => $date, 'fallback' => false];
        }

        if (
            $code !== null
            && preg_match('~/(0?[1-9]|1[0-2])/((?:19|20)\d{2})$~', $code, $parts)
        ) {
            return [
                'value' => self::MONTHS[(int) $parts[1]].' '.$parts[2],
                'fallback' => true,
            ];
        }

        $year = $this->yearFromCode($code);

        if ($year !== null) {
            $date = $this->findDate($this->removeConsiderationSections($text), $year);

            if ($date !== null) {
                return ['value' => $date, 'fallback' => true];
            }
        }

        return ['value' => null, 'fallback' => false];
    }

    private function findDate(string $text, ?int $requiredYear = null): ?string
    {
        $months = implode('|', self::MONTHS);
        $pattern = '~\b(?:(?:\d{1,2})\s+)?(?:'.$months.')\s+(?<year>(?:19|20)\d{2})\b~iu';

        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($matches as $match) {
            if ($requiredYear === null || (int) $match['year'] === $requiredYear) {
                return trim($match[0]);
            }
        }

        return null;
    }

    private function removeConsiderationSections(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $filtered = [];
        $insideConsideration = false;

        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:Menimbang|Dasar)\s*:/iu', $line)) {
                $insideConsideration = true;
                continue;
            }

            if (
                $insideConsideration
                && preg_match('/^\s*(?:Memutuskan|Menetapkan|Pertama|Kesatu|Kedua|Ketiga)\b/iu', $line)
            ) {
                $insideConsideration = false;
            }

            if (! $insideConsideration) {
                $filtered[] = $line;
            }
        }

        return implode("\n", $filtered);
    }

    private function yearFromCode(?string $code): ?int
    {
        if ($code !== null && preg_match('~/(19|20)\d{2}$~', $code, $match)) {
            return (int) substr($match[0], 1);
        }

        return null;
    }
}
