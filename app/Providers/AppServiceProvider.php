<?php

namespace App\Providers;

use App\Services\Ai\AiProviderAdapterRegistry;
use App\Services\Ai\GeminiAiProviderAdapter;
use App\Services\Ai\GroqAiProviderAdapter;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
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
        FilamentAsset::register([
            Css::make('arsip-bksda-ui', Vite::asset('resources/css/app.css')),
        ]);

        // Cek kalau request datang dari tunnel HTTPS (seperti Cloudflare/Ngrok)
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }
    }
}
