<?php

namespace App\Services\Archives;

class ArchiveRetentionService
{
    public function statusForYear(?int $year): string
    {
        if ($year === null) {
            return 'inaktif';
        }

        $currentYear = (int) now()->format('Y');
        $activeFrom = $currentYear - 6;
        $inactiveFrom = $currentYear - 9;

        if ($year >= $activeFrom) {
            return 'aktif';
        }

        if ($year >= $inactiveFrom) {
            return 'inaktif';
        }

        return 'usul_musnah';
    }
}
