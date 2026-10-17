<?php

namespace Tests\Feature;

use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\Exceptions\Ai\AiProviderRequestException;
use App\Services\Ai\AiProviderAdapterRegistry;
use App\Services\Ai\GeminiAiProviderAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use JsonException;
use Tests\TestCase;
use UnexpectedValueException;

class GeminiAiProviderAdapterTest extends TestCase
{
    public function test_it_requests_structured_json_and_normalizes_the_gemini_response(): void
    {
        $generatedJson = json_encode([
            'records' => [
                [
                    'no_urut' => '1',
                    'nomor_arsip' => ' 0211 ',
                    'kode_arsip' => ' BKSDA DKI/2026 ',
                    'indeks' => ' Perencanaan Kinerja Tahunan ',
                    'jenis_series_arsip' => ' Laporan ',
                    'tingkat_perkembangan' => 'Asli',
                    'kurun_waktu' => '2021',
                    'jumlah' => '1',
                    'satuan' => 'Berkas',
                    'kondisi' => 'Baik',
                    'box' => ' Box A ',
                    'keterangan_nasib_akhir' => 'MUSNAH',
                ],
                [
                    'no_urut' => '',
                    'nomor_arsip' => '',
                    'kode_arsip' => '',
                    'indeks' => '',
                    'jenis_series_arsip' => '',
                    'tingkat_perkembangan' => '',
                    'kurun_waktu' => '',
                    'jumlah' => '',
                    'satuan' => '',
                    'kondisi' => '',
                    'box' => '',
                    'keterangan_nasib_akhir' => '',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => $generatedJson]],
                    ],
                ]],
            ]),
        ]);

        $result = app(GeminiAiProviderAdapter::class)->extract(
            new AiExtractionRequest('Isi dokumen uji', [
                [
                    'hasil_ai' => ['nama' => 'Nama salah baca'],
                    'hasil_review' => [
                        'no_urut' => '1',
                        'nomor_arsip' => '0211',
                        'kode_arsip' => 'BKSDA DKI/2026',
                        'indeks' => 'Nama hasil koreksi',
                        'jenis_series_arsip' => 'Laporan',
                        'tingkat_perkembangan' => 'Asli',
                        'kurun_waktu' => '2021',
                        'jumlah' => '1',
                        'satuan' => 'Berkas',
                        'kondisi' => 'Baik',
                        'box' => 'Box A',
                        'keterangan_nasib_akhir' => 'MUSNAH',
                    ],
                ],
            ]),
            'gemini-test-key',
        );

        $this->assertSame([
            [
                'no_urut' => '1',
                'nomor_arsip' => '0211',
                'kode_arsip' => 'BKSDA DKI/2026',
                'indeks' => 'Perencanaan Kinerja Tahunan',
                'jenis_series_arsip' => 'Laporan',
                'tingkat_perkembangan' => 'Asli',
                'kurun_waktu' => '2021',
                'jumlah' => '1',
                'satuan' => 'Berkas',
                'kondisi' => 'Baik',
                'box' => 'Box A',
                'keterangan_nasib_akhir' => 'MUSNAH',
                'raw_json' => [
                    'no_urut' => '1',
                    'nomor_arsip' => ' 0211 ',
                    'kode_arsip' => ' BKSDA DKI/2026 ',
                    'indeks' => ' Perencanaan Kinerja Tahunan ',
                    'jenis_series_arsip' => ' Laporan ',
                    'tingkat_perkembangan' => 'Asli',
                    'kurun_waktu' => '2021',
                    'jumlah' => '1',
                    'satuan' => 'Berkas',
                    'kondisi' => 'Baik',
                    'box' => ' Box A ',
                    'keterangan_nasib_akhir' => 'MUSNAH',
                ],
            ],
            [
                'no_urut' => null,
                'nomor_arsip' => null,
                'kode_arsip' => null,
                'indeks' => null,
                'jenis_series_arsip' => null,
                'tingkat_perkembangan' => null,
                'kurun_waktu' => null,
                'jumlah' => null,
                'satuan' => null,
                'kondisi' => null,
                'box' => null,
                'keterangan_nasib_akhir' => null,
                'raw_json' => [
                    'no_urut' => '',
                    'nomor_arsip' => '',
                    'kode_arsip' => '',
                    'indeks' => '',
                    'jenis_series_arsip' => '',
                    'tingkat_perkembangan' => '',
                    'kurun_waktu' => '',
                    'jumlah' => '',
                    'satuan' => '',
                    'kondisi' => '',
                    'box' => '',
                    'keterangan_nasib_akhir' => '',
                ],
            ],
        ], $result->records);

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('x-goog-api-key', 'gemini-test-key')
                && $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && str_contains($request['contents'][0]['parts'][0]['text'], 'Nama hasil koreksi')
                && ! str_contains(json_encode($request->data()), 'gemini-test-key');
        });

        $registry = app(AiProviderAdapterRegistry::class);
        $this->assertSame($registry->forProvider('Gemini'), $registry->forProvider('Gemini 1.5 Flash'));
    }

    public function test_it_surfaces_provider_http_status_without_exposing_the_response_body(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(
                ['error' => ['message' => 'sensitive provider response']],
                429,
            ),
        ]);

        try {
            app(GeminiAiProviderAdapter::class)->extract(
                new AiExtractionRequest('Isi dokumen uji'),
                'gemini-test-key',
            );
            $this->fail('Adapter seharusnya meneruskan status HTTP provider.');
        } catch (AiProviderRequestException $exception) {
            $this->assertSame(429, $exception->statusCode);
            $this->assertStringNotContainsString('sensitive provider response', $exception->getMessage());
            $this->assertStringNotContainsString('gemini-test-key', $exception->getMessage());
        }
    }

    public function test_it_rejects_invalid_json(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{invalid json']]],
                ]],
            ]),
        ]);

        $this->expectException(JsonException::class);
        app(GeminiAiProviderAdapter::class)->extract(
            new AiExtractionRequest('Isi dokumen uji'),
            'gemini-test-key',
        );
    }

    public function test_it_rejects_records_that_do_not_match_the_required_schema(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => '{"records":[{"nama":"Data"}]}']],
                    ],
                ]],
            ]),
        ]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('format yang tidak valid');

        app(GeminiAiProviderAdapter::class)->extract(
            new AiExtractionRequest('Isi dokumen uji'),
            'gemini-test-key',
        );
    }

    public function test_it_rejects_non_string_values_in_structured_records(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => '{"records":[{"no_urut":"1","nomor_arsip":"0211","kode_arsip":"BKSDA DKI/2026","indeks":"Indeks","jenis_series_arsip":"Laporan","tingkat_perkembangan":"Asli","kurun_waktu":"2021","jumlah":1,"satuan":"Berkas","kondisi":"Baik","box":"Box A","keterangan_nasib_akhir":"MUSNAH"}]}',
                        ]],
                    ],
                ]],
            ]),
        ]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('format yang tidak valid');

        app(GeminiAiProviderAdapter::class)->extract(
            new AiExtractionRequest('Isi dokumen uji'),
            'gemini-test-key',
        );
    }
}
