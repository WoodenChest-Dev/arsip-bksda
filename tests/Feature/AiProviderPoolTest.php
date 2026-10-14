<?php

namespace Tests\Feature;

use App\Contracts\Ai\AiProviderAdapter;
use App\DataTransferObjects\Ai\AiExtractionRequest;
use App\DataTransferObjects\Ai\AiExtractionResult;
use App\Exceptions\Ai\AiProviderAdapterNotRegisteredException;
use App\Exceptions\Ai\AiProviderPoolExhaustedException;
use App\Exceptions\Ai\AiProviderRequestException;
use App\Models\AiCredential;
use App\Services\Ai\AiProviderAdapterRegistry;
use App\Services\Ai\AiProviderPool;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiProviderPoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_marks_a_429_provider_exhausted_and_falls_back_in_priority_order(): void
    {
        $firstCredential = $this->createCredential('Provider Pertama', 'key-pertama', 1);
        $secondCredential = $this->createCredential('Provider Kedua', 'key-kedua', 2);
        $registry = new AiProviderAdapterRegistry;
        $attemptedProviders = [];

        $registry->register('provider pertama', new FakeAiProviderAdapter(
            function (AiExtractionRequest $request, string $apiKey) use (&$attemptedProviders): AiExtractionResult {
                $attemptedProviders[] = $apiKey.':'.$request->text;

                throw new AiProviderRequestException('Rate limit', 429);
            },
        ));
        $registry->register('Provider Kedua', new FakeAiProviderAdapter(
            function (AiExtractionRequest $request, string $apiKey) use (&$attemptedProviders): AiExtractionResult {
                $attemptedProviders[] = $apiKey.':'.$request->text;

                return $this->successfulResult();
            },
        ));

        $result = (new AiProviderPool($registry))->extract(new AiExtractionRequest('Teks uji'));

        $this->assertSame(['key-pertama:Teks uji', 'key-kedua:Teks uji'], $attemptedProviders);
        $this->assertSame('Hasil berhasil', $result->records[0]['indeks']);
        $this->assertSame('exhausted', $firstCredential->fresh()->status);
        $this->assertSame('active', $secondCredential->fresh()->status);
    }

    public function test_it_marks_403_credentials_exhausted_and_fails_explicitly_when_pool_is_empty(): void
    {
        $credential = $this->createCredential('Provider Terkunci', 'key-terkunci', 1);
        $registry = new AiProviderAdapterRegistry;
        $registry->register('Provider Terkunci', new FakeAiProviderAdapter(
            fn (): never => throw new AiProviderRequestException('Provider forbidden', 403),
        ));

        try {
            (new AiProviderPool($registry))->extract(new AiExtractionRequest('Teks uji'));
            $this->fail('Pool seharusnya melempar exception jika seluruh provider habis.');
        } catch (AiProviderPoolExhaustedException) {
            $this->assertSame('exhausted', $credential->fresh()->status);
        }
    }

    public function test_it_does_not_fallback_or_mark_credential_exhausted_for_other_http_errors(): void
    {
        $credential = $this->createCredential('Provider Error', 'key-error', 1);
        $registry = new AiProviderAdapterRegistry;
        $registry->register('Provider Error', new FakeAiProviderAdapter(
            fn (): never => throw new AiProviderRequestException('Server error', 500),
        ));

        try {
            (new AiProviderPool($registry))->extract(new AiExtractionRequest('Teks uji'));
            $this->fail('Error selain 403/429 seharusnya diteruskan.');
        } catch (AiProviderRequestException $exception) {
            $this->assertSame(500, $exception->statusCode);
            $this->assertSame('active', $credential->fresh()->status);
        }
    }

    public function test_it_reports_a_missing_adapter_instead_of_silently_skipping_a_credential(): void
    {
        $this->createCredential('Provider Belum Terdaftar', 'key-uji', 1);

        $this->expectException(AiProviderAdapterNotRegisteredException::class);

        (new AiProviderPool(new AiProviderAdapterRegistry))
            ->extract(new AiExtractionRequest('Teks uji'));
    }

    private function createCredential(string $providerName, string $apiKey, int $priority): AiCredential
    {
        return AiCredential::create([
            'provider_name' => $providerName,
            'api_key' => $apiKey,
            'priority' => $priority,
        ]);
    }

    private function successfulResult(): AiExtractionResult
    {
        return new AiExtractionResult([
            [
                'no_urut' => '1',
                'nomor_arsip' => '0211',
                'kode_arsip' => 'BKSDA DKI/2026',
                'indeks' => 'Hasil berhasil',
                'jenis_series_arsip' => null,
                'tingkat_perkembangan' => null,
                'kurun_waktu' => null,
                'jumlah' => null,
                'satuan' => null,
                'kondisi' => null,
                'box' => null,
                'keterangan_nasib_akhir' => null,
                'raw_json' => null,
            ],
        ]);
    }
}

final class FakeAiProviderAdapter implements AiProviderAdapter
{
    /**
     * @param  Closure(AiExtractionRequest, string): AiExtractionResult  $callback
     */
    public function __construct(
        private readonly Closure $callback,
    ) {}

    public function extract(AiExtractionRequest $request, string $apiKey): AiExtractionResult
    {
        return ($this->callback)($request, $apiKey);
    }
}
