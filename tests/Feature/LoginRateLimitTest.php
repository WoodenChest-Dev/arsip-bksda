<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Pages\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Filament\Notifications\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_log_in_with_valid_credentials(): void
    {
        $ip = request()->ip();
        $key = 'livewire-rate-limiter:' . sha1(Login::class . '|authenticate|' . $ip);

        RateLimiter::clear($key);

        $user = User::factory()->create([
            'email' => 'employee@example.com',
            'password' => 'correct-password',
        ]);

        Livewire::test(Login::class)
            ->set('data.email', 'employee@example.com')
            ->set('data.password', 'correct-password')
            ->call('authenticate')
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_throttled_after_five_attempts_from_the_same_ip(): void
    {
        $this->travelTo(now());

        $ip = request()->ip();
        $key = 'livewire-rate-limiter:' . sha1(Login::class . '|authenticate|' . $ip);

        RateLimiter::clear($key);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            Livewire::test(Login::class)
                ->set('data.email', 'missing@example.com')
                ->set('data.password', 'incorrect-password')
                ->call('authenticate')
                ->assertHasErrors(['data.email']);
        }

        $this->assertSame(5, RateLimiter::attempts($key));

        Livewire::test(Login::class)
            ->set('data.email', 'missing@example.com')
            ->set('data.password', 'incorrect-password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertSame(5, RateLimiter::attempts($key));
        Notification::assertNotified();
    }
}
