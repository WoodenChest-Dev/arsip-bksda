<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_the_profile_page(): void
    {
        $this->get('/admin/profile')
            ->assertRedirect('/admin/login');
    }

    public function test_authenticated_users_can_view_their_profile_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('Foto profil')
            ->assertSee('Kata sandi baru');
    }

    public function test_filament_avatar_url_uses_the_current_application_host(): void
    {
        $user = new User(['avatar_url' => 'avatars/profile.webp']);
        Route::get('/testing/avatar-url', fn (): string => $user->getFilamentAvatarUrl());

        $this->get('http://127.0.0.1:8000/testing/avatar-url')
            ->assertOk()
            ->assertSeeText('http://127.0.0.1:8000/storage/avatars/profile.webp');
    }

    public function test_profile_upload_preview_uses_the_current_host_instead_of_app_url(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/profile.jpg', 'image-content');
        $user = User::factory()->create(['avatar_url' => 'avatars/profile.jpg']);

        URL::forceRootUrl('http://127.0.0.1:8000');

        try {
            Livewire::actingAs($user)
                ->test(EditProfile::class)
                ->call('getFormUploadedFiles', 'data.avatar_url')
                ->assertReturned(static function (?array $files): bool {
                    if ($files === null || count($files) !== 1) {
                        return false;
                    }

                    $file = array_values($files)[0];

                    return \is_array($file)
                        && $file['url'] === 'http://127.0.0.1:8000/storage/avatars/profile.jpg';
                });
        } finally {
            URL::forceRootUrl(null);
        }
    }

    public function test_profile_upload_preview_does_not_reference_a_missing_stored_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_url' => 'avatars/missing.jpg']);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->call('getFormUploadedFiles', 'data.avatar_url')
            ->assertReturned(static function (?array $files): bool {
                return $files === null || array_filter($files) === [];
            });
    }
}
