<?php

namespace App\Providers;

use App\Services\Ai\AiProviderAdapterRegistry;
use App\Services\Ai\GeminiAiProviderAdapter;
use App\Services\Ai\GroqAiProviderAdapter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AiProviderAdapterRegistry::class, function (Application $app): AiProviderAdapterRegistry {
            $registry = new AiProviderAdapterRegistry;
            $geminiAdapter = $app->make(GeminiAiProviderAdapter::class);
            $groqAdapter = $app->make(GroqAiProviderAdapter::class);

            $registry->register('Gemini', $geminiAdapter);
            $registry->register('Gemini 1.5 Flash', $geminiAdapter);
            $registry->register('Groq', $groqAdapter);
            $registry->register('Groq 1', $groqAdapter);

            return $registry;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Cek kalau request datang dari tunnel HTTPS (seperti Cloudflare/Ngrok)
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }
    }
}
