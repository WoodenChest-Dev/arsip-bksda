<?php

namespace Tests\Feature;

use App\Models\ArsipAsli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RefreshArchiveRetentionStatusesTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_recalculates_current_and_legacy_archive_years_in_chunks(): void
    {
        Carbon::setTestNow('2026-11-30');

        try {
            $user = User::factory()->create();
            $archive = ArsipAsli::query()->create([
                'uploader_id' => $user->id,
                'file_name_original' => 'arsip-lama.xlsx',
                'file_path' => 'arsip/arsip-lama.xlsx',
                'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'file_size_kb' => 1,
            ]);

            $records = [
                ['tahun' => 2020, 'status_arsip' => 'usul_musnah'],
                ['tahun' => 2019, 'status_arsip' => 'aktif'],
                ['tahun' => 2016, 'status_arsip' => 'inaktif'],
                ['kurun_waktu' => '2017', 'status_arsip' => 'aktif'],
                ['kurun_waktu' => '2020-2021', 'status_arsip' => 'inaktif'],
            ];

            foreach ($records as $record) {
                $archive->dataTerpilah()->create([
                    'uploader_id' => $user->id,
                    ...$record,
                ]);
            }

            $this->artisan('arsip:refresh-retention-statuses')
                ->expectsOutput('Jumlah arsip diperiksa: 5')
                ->expectsOutput('Jumlah status diperbarui: 4')
                ->assertExitCode(0);

            $this->assertDatabaseHas('data_terpilah', [
                'tahun' => 2020,
                'status_arsip' => 'aktif',
            ]);
            $this->assertDatabaseHas('data_terpilah', [
                'tahun' => 2019,
                'status_arsip' => 'inaktif',
            ]);
            $this->assertDatabaseHas('data_terpilah', [
                'tahun' => 2016,
                'status_arsip' => 'usul_musnah',
            ]);
            $this->assertDatabaseHas('data_terpilah', [
                'kurun_waktu' => '2017',
                'status_arsip' => 'inaktif',
            ]);
            $this->assertDatabaseHas('data_terpilah', [
                'kurun_waktu' => '2020-2021',
                'status_arsip' => 'inaktif',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }
}
