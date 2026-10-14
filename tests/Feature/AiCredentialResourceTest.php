<?php

namespace Tests\Feature;

use App\Filament\Resources\AiCredentialResource;
use App\Filament\Resources\AiCredentialResource\Pages\CreateAiCredential;
use App\Filament\Resources\AiCredentialResource\Pages\EditAiCredential;
use App\Filament\Resources\AiCredentialResource\Pages\ListAiCredentials;
use App\Models\AiCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AiCredentialResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_can_create_credentials_with_encrypted_keys(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateAiCredential::class)
            ->fillForm([
                'provider_name' => 'Gemini',
                'api_key' => 'create-secret-key',
                'priority' => 1,
                'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $credential = AiCredential::query()->firstOrFail();
        $storedApiKey = DB::table('kredensial_ai')
            ->where('id', $credential->id)
            ->value('api_key');

        $this->assertSame('create-secret-key', $credential->api_key);
        $this->assertSame('create-secret-key', Crypt::decryptString($storedApiKey));
        $this->assertNotSame('create-secret-key', $storedApiKey);
    }

    public function test_edit_form_never_hydrates_the_saved_api_key_and_blank_keeps_it_unchanged(): void
    {
        $this->actingAs(User::factory()->create());
        $credential = $this->createCredential('existing-secret-key');
        $storedApiKey = DB::table('kredensial_ai')
            ->where('id', $credential->id)
            ->value('api_key');

        Livewire::test(EditAiCredential::class, ['record' => $credential->getRouteKey()])
            ->assertFormSet([
                'provider_name' => 'Provider Uji',
                'api_key' => null,
                'priority' => 1,
                'status' => 'active',
            ])
            ->fillForm([
                'provider_name' => 'Provider Uji',
                'api_key' => null,
                'priority' => 1,
                'status' => 'active',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            $storedApiKey,
            DB::table('kredensial_ai')->where('id', $credential->id)->value('api_key'),
        );
    }

    public function test_users_can_replace_or_delete_a_credential_without_exposing_its_key(): void
    {
        $this->actingAs(User::factory()->create());
        $credential = $this->createCredential('original-secret-key');

        Livewire::test(EditAiCredential::class, ['record' => $credential->getRouteKey()])
            ->fillForm([
                'provider_name' => 'Provider Uji',
                'api_key' => 'replacement-secret-key',
                'priority' => 2,
                'status' => 'exhausted',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('replacement-secret-key', $credential->fresh()->api_key);
        $this->assertNotSame(
            'replacement-secret-key',
            DB::table('kredensial_ai')->where('id', $credential->id)->value('api_key'),
        );

        Livewire::test(ListAiCredentials::class)
            ->assertCanSeeTableRecords([$credential])
            ->assertDontSee('replacement-secret-key')
            ->callTableAction('delete', $credential);

        $this->assertDatabaseMissing('kredensial_ai', ['id' => $credential->id]);
    }

    public function test_guests_cannot_access_the_credentials_resource(): void
    {
        $this->get(AiCredentialResource::getUrl('index'))
            ->assertRedirect('/admin/login');
    }

    private function createCredential(string $apiKey): AiCredential
    {
        return AiCredential::create([
            'provider_name' => 'Provider Uji',
            'api_key' => $apiKey,
            'priority' => 1,
        ]);
    }
}
