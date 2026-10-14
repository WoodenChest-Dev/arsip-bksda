<?php

namespace App\DataTransferObjects\Ai;

use InvalidArgumentException;

final readonly class AiExtractionResult
{
    /**
     * @param list<array{
     *     no_urut: string|null,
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
     *     keterangan_nasib_akhir: string|null,
     *     raw_json: array<string, mixed>|null
     * }> $records
     */
    public function __construct(
        public array $records,
    ) {
        foreach ($this->records as $record) {
            if (
                ! \is_array($record)
                || ! \array_key_exists('raw_json', $record)
                || (! \is_null($record['raw_json']) && ! \is_array($record['raw_json']))
            ) {
                throw new InvalidArgumentException('Format hasil ekstraksi AI tidak sesuai standar.');
            }

            foreach ([
                'no_urut',
                'nomor_arsip',
                'kode_arsip',
                'indeks',
                'jenis_series_arsip',
                'tingkat_perkembangan',
                'kurun_waktu',
                'jumlah',
                'satuan',
                'kondisi',
                'box',
                'keterangan_nasib_akhir',
            ] as $field) {
                if (! \array_key_exists($field, $record) || (! \is_null($record[$field]) && ! \is_string($record[$field]))) {
                    throw new InvalidArgumentException('Format hasil ekstraksi AI tidak sesuai standar.');
                }
            }
        }
    }
}
