<?php

namespace Tests\Feature;

use App\Models\ArsipAsli;
use App\Models\DataTerpilah;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArchiveOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_can_view_and_create_archive_records(): void
    {
        $user = User::factory()->create();
        $arsipAsli = $this->createArsipAsli($user);
        $dataTerpilah = $this->createDataTerpilah($user, $arsipAsli);

        $this->assertTrue($user->can('viewAny', ArsipAsli::class));
        $this->assertTrue($user->can('view', $arsipAsli));
        $this->assertTrue($user->can('create', ArsipAsli::class));
        $this->assertTrue($user->can('viewAny', DataTerpilah::class));
        $this->assertTrue($user->can('view', $dataTerpilah));
        $this->assertTrue($user->can('create', DataTerpilah::class));
    }

    public function test_only_the_uploader_can_update_or_delete_owned_records(): void
    {
        $uploader = User::factory()->create();
        $otherUser = User::factory()->create();
        $arsipAsli = $this->createArsipAsli($uploader);
        $dataTerpilah = $this->createDataTerpilah($uploader, $arsipAsli);

        $this->assertTrue($uploader->can('update', $arsipAsli));
        $this->assertTrue($uploader->can('delete', $arsipAsli));
        $this->assertTrue($uploader->can('update', $dataTerpilah));
        $this->assertTrue($uploader->can('delete', $dataTerpilah));

        $this->assertFalse($otherUser->can('update', $arsipAsli));
        $this->assertFalse($otherUser->can('delete', $arsipAsli));
        $this->assertFalse($otherUser->can('update', $dataTerpilah));
        $this->assertFalse($otherUser->can('delete', $dataTerpilah));
    }

    public function test_models_expose_the_expected_relationships_and_cascade_extracted_rows(): void
    {
        $user = User::factory()->create();
        $arsipAsli = $this->createArsipAsli($user);
        $dataTerpilah = $this->createDataTerpilah($user, $arsipAsli);

        $this->assertTrue($arsipAsli->uploader->is($user));
        $this->assertTrue($arsipAsli->dataTerpilah->first()->is($dataTerpilah));
        $this->assertTrue($dataTerpilah->uploader->is($user));
        $this->assertTrue($dataTerpilah->arsipAsli->is($arsipAsli));
        $this->assertTrue($user->arsipAsli->first()->is($arsipAsli));
        $this->assertTrue($user->dataTerpilah->first()->is($dataTerpilah));

        $arsipAsli->delete();

        $this->assertDatabaseMissing('data_terpilah', ['id' => $dataTerpilah->id]);
    }

    public function test_extracted_rows_cannot_claim_a_different_uploader_than_their_archive(): void
    {
        $archiveOwner = User::factory()->create();
        $claimedUploader = User::factory()->create();
        $arsipAsli = $this->createArsipAsli($archiveOwner);

        $this->expectException(QueryException::class);

        $this->createDataTerpilah($claimedUploader, $arsipAsli);
    }

    private function createArsipAsli(User $uploader): ArsipAsli
    {
        return ArsipAsli::create([
            'uploader_id' => $uploader->id,
            'file_name_original' => 'arsip.pdf',
            'file_path' => 'arsip/arsip.pdf',
            'mime_type' => 'application/pdf',
            'file_size_kb' => 256,
        ]);
    }

    private function createDataTerpilah(User $uploader, ArsipAsli $arsipAsli): DataTerpilah
    {
        return DataTerpilah::create([
            'file_id' => $arsipAsli->id,
            'uploader_id' => $uploader->id,
            'nama' => 'Laporan',
            'tanggal' => '2026-10-13',
            'wilayah' => 'Jakarta',
            'raw_json' => ['sumber' => 'uji'],
        ]);
    }
}
