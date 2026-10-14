<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AiCredentialTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_key_is_encrypted_in_storage_and_decrypted_by_the_model(): void
    {
        $credential = AiCredential::create([
            'provider_name' => 'Gemini 1.5 Flash',
            'api_key' => 'test-api-key',
            'priority' => 1,
        ]);

        $storedApiKey = DB::table('kredensial_ai')
            ->where('id', $credential->id)
            ->value('api_key');

        $this->assertNotSame('test-api-key', $storedApiKey);
        $this->assertSame('test-api-key', Crypt::decryptString($storedApiKey));
        $this->assertSame('test-api-key', $credential->api_key);
        $this->assertSame('active', $credential->fresh()->status);
        $this->assertArrayNotHasKey('api_key', $credential->toArray());
    }

    public function test_api_key_remains_encrypted_after_retrieving_the_model(): void
    {
        $credential = AiCredential::create([
            'provider_name' => 'Groq Llama 3',
            'api_key' => 'another-test-api-key',
            'priority' => 2,
        ]);

        $retrievedCredential = AiCredential::findOrFail($credential->id);

        $this->assertSame('another-test-api-key', $retrievedCredential->api_key);
    }
}
