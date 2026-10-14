<?php

namespace Tests\Unit;

use App\Contracts\Ai\AiProviderAdapter;
use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\DataTransferObjects\Ai\AiExtractionResult;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AiProviderAdapterContractTest extends TestCase
{
    public function test_request_rejects_empty_extraction_text(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AiExtractionRequest('  ');
    }

    public function test_adapter_contract_returns_normalized_extraction_records(): void
    {
        $adapter = new class implements AiProviderAdapter
        {
            public function extract(AiExtractionRequest $request, string $apiKey): AiExtractionResult
            {
                return new AiExtractionResult([
                    [
                        'no_urut' => '1',
                        'nomor_arsip' => '0211',
                        'kode_arsip' => 'BKSDA DKI/2026',
                        'indeks' => 'Laporan Bulanan',
                        'jenis_series_arsip' => 'Laporan Bulanan',
                        'tingkat_perkembangan' => 'Asli',
                        'kurun_waktu' => '2021',
                        'jumlah' => '1',
                        'satuan' => 'Berkas',
                        'kondisi' => 'Baik',
                        'box' => 'Ruang Arsip',
                        'keterangan_nasib_akhir' => 'MUSNAH',
                        'raw_json' => [
                            'kategori' => 'arsip',
                            'teks_sumber' => $request->text,
                            'api_key_diterima' => $apiKey,
                        ],
                    ],
                ]);
            }
        };

        $result = $adapter->extract(new AiExtractionRequest('Teks sumber arsip'), 'key-uji');

        $this->assertSame('0211', $result->records[0]['nomor_arsip']);
        $this->assertSame('BKSDA DKI/2026', $result->records[0]['kode_arsip']);
        $this->assertSame('1', $result->records[0]['jumlah']);
        $this->assertSame('Berkas', $result->records[0]['satuan']);
        $this->assertSame([
            'kategori' => 'arsip',
            'teks_sumber' => 'Teks sumber arsip',
            'api_key_diterima' => 'key-uji',
        ], $result->records[0]['raw_json']);
    }

    public function test_result_rejects_records_outside_the_normalized_schema(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AiExtractionResult([
            ['provider_specific_field' => 'value'],
        ]);
    }
}
