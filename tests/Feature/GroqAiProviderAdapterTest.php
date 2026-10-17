<?php

namespace Tests\Feature;

use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\Exceptions\Ai\AiProviderRequestException;
use App\Services\Ai\AiProviderAdapterRegistry;
use App\Services\Ai\GroqAiProviderAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use UnexpectedValueException;

class GroqAiProviderAdapterTest extends TestCase
{
    public function test_it_requests_structured_json_and_normalizes_the_groq_response(): void
    {
        $record = [
            'no_urut' => '1',
            'nomor_arsip' => ' 0211 ',
            'kode_arsip' => ' BKSDA DKI/2026 ',
            'indeks' => 'Perencanaan',
            'jenis_series_arsip' => 'Laporan',
            'tingkat_perkembangan' => 'Asli',
            'kurun_waktu' => '2021',
            'jumlah' => '1',
            'satuan' => 'Berkas',
            'kondisi' => 'Baik',
            'box' => 'Box A',
            'keterangan_nasib_akhir' => 'MUSNAH',
        ];

        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode(['records' => [$record]], JSON_THROW_ON_ERROR),
                    ],
                ]],
            ]),
        ]);

        $result = app(GroqAiProviderAdapter::class)->extract(
            new AiExtractionRequest('Isi dokumen uji'),
            'groq-test-key',
        );

        $this->assertSame('0211', $result->records[0]['nomor_arsip']);
        $this->assertSame('BKSDA DKI/2026', $result->records[0]['kode_arsip']);
        $this->assertSame($record, $result->records[0]['raw_json']);

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('Authorization', 'Bearer groq-test-key')
                && $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
                && $request['model'] === 'openai/gpt-oss-120b'
                && $request['response_format']['type'] === 'json_schema'
                && $request['response_format']['json_schema']['strict'] === true
                && str_contains($request['messages'][1]['content'], 'Isi dokumen uji')
                && ! str_contains(json_encode($request->data()), 'groq-test-key');
        });

        $registry = app(AiProviderAdapterRegistry::class);
        $this->assertSame($registry->forProvider('Groq'), $registry->forProvider('groq 1'));
    }

    public function test_it_surfaces_provider_http_status_without_exposing_response_body_or_key(): void
    {
        Http::fake([
            'api.groq.com/*' => Http::response(
                ['error' => ['message' => 'sensitive provider response']],
                429,
            ),
        ]);

        try {
            app(GroqAiProviderAdapter::class)->extract(
                new AiExtractionRequest('Isi dokumen uji'),
                'groq-test-key',
            );
            $this->fail('Adapter seharusnya meneruskan status HTTP provider.');
        } catch (AiProviderRequestException $exception) {
            $this->assertSame(429, $exception->statusCode);
            $this->assertStringNotContainsString('sensitive provider response', $exception->getMessage());
            $this->assertStringNotContainsString('groq-test-key', $exception->getMessage());
        }
    }

    public function test_it_rejects_malformed_structured_output(): void
    {
        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"records":[{"nomor_arsip":"0211"}]}'],
                ]],
            ]),
        ]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('format yang tidak valid');

        app(GroqAiProviderAdapter::class)->extract(
            new AiExtractionRequest('Isi dokumen uji'),
            'groq-test-key',
        );
    }
}
