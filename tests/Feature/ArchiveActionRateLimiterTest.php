<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Archives\ArchiveActionRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ArchiveActionRateLimiterTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_actions_allow_ten_requests_per_second_and_reject_the_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $key = 'archive-action:upload:'.sha1('user:'.$user->id);
        RateLimiter::clear($key);
        $limiter = app(ArchiveActionRateLimiter::class);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $limiter->ensureAllowed('upload');
        }

        $this->assertSame(10, RateLimiter::attempts($key));
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Terlalu banyak permintaan untuk unggah arsip');

        $limiter->ensureAllowed('upload');
    }

    public function test_limits_are_isolated_by_action_and_authenticated_user(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $firstUserKey = 'archive-action:upload:'.sha1('user:'.$firstUser->id);
        $secondUserKey = 'archive-action:upload:'.sha1('user:'.$secondUser->id);
        $exportKey = 'archive-action:export:'.sha1('user:'.$firstUser->id);
        RateLimiter::clear($firstUserKey);
        RateLimiter::clear($secondUserKey);
        RateLimiter::clear($exportKey);

        $limiter = app(ArchiveActionRateLimiter::class);

        $this->actingAs($firstUser);
        $limiter->ensureAllowed('upload');
        $limiter->ensureAllowed('export');

        $this->actingAs($secondUser);
        $limiter->ensureAllowed('upload');

        $this->assertSame(1, RateLimiter::attempts($firstUserKey));
        $this->assertSame(1, RateLimiter::attempts($secondUserKey));
        $this->assertSame(1, RateLimiter::attempts($exportKey));
    }

    public function test_unauthenticated_requests_are_limited_by_ip_address(): void
    {
        $key = 'archive-action:upload:'.sha1('ip:'.request()->ip());
        RateLimiter::clear($key);

        app(ArchiveActionRateLimiter::class)->ensureAllowed('upload');

        $this->assertSame(1, RateLimiter::attempts($key));
    }
}
