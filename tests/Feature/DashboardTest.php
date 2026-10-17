<?php

namespace Tests\Feature;

use App\Filament\Widgets\ArchiveStatsOverview;
use App\Filament\Widgets\RecentArchivesTable;
use App\Models\ArsipAsli;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_the_dashboard(): void
    {
        $this->get('/admin')
            ->assertRedirect('/admin/login');
    }

    public function test_authenticated_users_can_open_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Dashboard');
    }

    public function test_statistics_widget_shows_archive_counts(): void
    {
        $user = User::factory()->create();
        $this->createArchive($user, 'arsip-perlu-input.pdf');
        $archiveWithData = $this->createArchive($user, 'arsip-terbaru.pdf');
        $archiveWithData->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'indeks' => 'Data tersedia',
        ]);

        Livewire::actingAs($user)
            ->test(ArchiveStatsOverview::class)
            ->assertSee('Arsip Original')
            ->assertSee('Data Terpilah')
            ->assertSee('Perlu Input Manual')
            ->assertSee('Sedang Diproses');
    }

    public function test_recent_archives_widget_shows_activity_and_upload_action(): void
    {
        $user = User::factory()->create();
        $this->createArchive($user, 'arsip-perlu-input.pdf');
        $archiveWithData = $this->createArchive($user, 'arsip-terbaru.pdf');
        $archiveWithData->dataTerpilah()->create([
            'uploader_id' => $user->id,
            'indeks' => 'Data tersedia',
        ]);

        Livewire::actingAs($user)
            ->test(RecentArchivesTable::class)
            ->assertSee('hidden md:table-cell', false)
            ->assertSee('Aktivitas Arsip Terkini')
            ->assertSee('arsip-perlu-input.pdf')
            ->assertSee('arsip-terbaru.pdf')
            ->assertSee('Unggah arsip baru');
    }

    private function createArchive(User $uploader, string $name): ArsipAsli
    {
        return ArsipAsli::create([
            'uploader_id' => $uploader->id,
            'file_name_original' => $name,
            'file_path' => 'arsip/'.$name,
            'mime_type' => 'application/pdf',
            'file_size_kb' => 10,
            'scan_status' => 'success',
        ]);
    }
}
