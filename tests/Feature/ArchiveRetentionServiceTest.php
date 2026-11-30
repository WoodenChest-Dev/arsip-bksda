<?php

namespace Tests\Feature;

use App\Services\Archives\ArchiveRetentionService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ArchiveRetentionServiceTest extends TestCase
{
    public function test_it_classifies_archives_at_each_retention_boundary(): void
    {
        Carbon::setTestNow('2026-11-30');

        try {
            $retention = app(ArchiveRetentionService::class);

            $this->assertSame('aktif', $retention->statusForYear(2026));
            $this->assertSame('aktif', $retention->statusForYear(2020));
            $this->assertSame('inaktif', $retention->statusForYear(2019));
            $this->assertSame('inaktif', $retention->statusForYear(2017));
            $this->assertSame('usul_musnah', $retention->statusForYear(2016));
            $this->assertSame('inaktif', $retention->statusForYear(null));
        } finally {
            Carbon::setTestNow();
        }
    }
}
