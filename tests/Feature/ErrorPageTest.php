<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_galat_berbahasa_indonesia_dan_punya_jalan_kembali(): void
    {
        foreach ([404 => 'Halaman tidak ditemukan', 413 => 'Berkas terlalu besar', 419 => 'Halaman kedaluwarsa', 429 => 'Terlalu banyak percobaan', 500 => 'Ada gangguan', 503 => 'Sedang diperbarui'] as $status => $heading) {
            Route::get("/uji-galat-{$status}", fn () => abort($status));
            $this->get("/uji-galat-{$status}")->assertStatus($status)->assertSee($heading)->assertSee('Ke beranda');
        }
    }

    public function test_tautan_kembali_hanya_ke_situs_sendiri(): void
    {
        Route::get('/uji-galat', fn () => abort(413));

        $this->get('/uji-galat', ['referer' => url('/proposal')])->assertSee(url('/proposal'));
        $this->get('/uji-galat', ['referer' => 'https://contoh.com/proposal'])->assertDontSee('contoh.com');
    }

    public function test_admin_diarahkan_ke_dashboard(): void
    {
        $this->actingAs(User::factory()->branchAdmin()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]))
            ->withSession(['two_factor.passed' => true])
            ->get(route('admin.users.index'))->assertForbidden()->assertSee('Tidak punya akses')->assertSee('Ke dashboard');
    }
}
