<?php

namespace App\Services\Archives;

use Illuminate\Support\Facades\RateLimiter;

class ArchiveActionRateLimiter
{
    private const MAX_ATTEMPTS = 10;

    private const DECAY_SECONDS = 1;

    public function ensureAllowed(string $action): void
    {
        $userId = auth()->id();
        $identity = $userId === null ? 'ip:'.request()->ip() : 'user:'.$userId;
        $key = 'archive-action:'.$action.':'.sha1($identity);

        if (RateLimiter::attempt(
            $key,
            self::MAX_ATTEMPTS,
            static fn (): bool => true,
            self::DECAY_SECONDS,
        )) {
            return;
        }

        $actionLabel = match ($action) {
            'upload' => 'unggah arsip',
            'export' => 'ekspor data',
            default => 'aksi arsip',
        };

        abort(
            429,
            'Terlalu banyak permintaan untuk '.$actionLabel.'. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
        );
    }
}
