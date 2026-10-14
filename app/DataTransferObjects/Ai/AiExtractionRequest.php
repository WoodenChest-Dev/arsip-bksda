<?php

namespace App\DataTransferObjects\Ai;

use InvalidArgumentException;

final readonly class AiExtractionRequest
{
    /**
     * @param list<array{
     *     hasil_ai: array<string, mixed>,
     *     hasil_review: array{
     *         no_urut: string|null,
     *         nomor_arsip: string|null,
     *         kode_arsip: string|null,
     *         indeks: string|null,
     *         jenis_series_arsip: string|null,
     *         tingkat_perkembangan: string|null,
     *         kurun_waktu: string|null,
     *         jumlah: string|null,
     *         satuan: string|null,
     *         kondisi: string|null,
     *         box: string|null,
     *         keterangan_nasib_akhir: string|null
     *     }
     * }> $examples
     */
    public function __construct(
        public string $text,
        public array $examples = [],
    ) {
        if (trim($this->text) === '') {
            throw new InvalidArgumentException('Teks yang akan diekstrak tidak boleh kosong.');
        }
    }
}
