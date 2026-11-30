<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuidePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_can_open_the_guide_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/panduan')
            ->assertOk()
            ->assertSee('Unggah arsip')
            ->assertSee('Data Terpilah')
            ->assertSee('Arsip Original')
            ->assertSee('Kredensial AI')
            ->assertSee('API tidak diperlukan untuk mengimpor spreadsheet.');
    }

    public function test_guests_cannot_open_the_guide_page(): void
    {
        $this->get('/admin/panduan')
            ->assertRedirect('/admin/login');
    }
}
