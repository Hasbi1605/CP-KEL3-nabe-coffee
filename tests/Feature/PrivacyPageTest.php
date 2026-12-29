<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\JobOpening;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_privasi_menjelaskan_data_yang_dikumpulkan(): void
    {
        Branch::factory()->create(['admin_whatsapp' => '081234567890']);

        $this->get(route('privacy'))->assertOk()
            ->assertSee('YOUR PRIVACY.')
            ->assertSee('Reservasi')
            ->assertSee('Lamaran kerja')
            ->assertSee('Partnership dan proposal')
            ->assertSee('tidak memproses pembayaran')
            ->assertSee('Konfirmasi, perubahan jadwal, dan pengingat dikirim ke emailmu.')
            ->assertSee('Grup WhatsApp internal admin semua cabang')
            ->assertDontSee('Telegram')
            ->assertSee('sampai kamu memintanya dihapus')
            ->assertSee('https://wa.me/6281234567890', false);
        $this->assertSame('/privasi', route('privacy', absolute: false));
    }

    public function test_halaman_privasi_tetap_tampil_tanpa_cabang(): void
    {
        $this->get('/privasi')->assertOk()->assertSee('Nomor WhatsApp belum tersedia.');
    }

    public function test_tautan_privasi_ada_di_footer_dan_setiap_formulir(): void
    {
        $branch = Branch::factory()->create();
        $opening = JobOpening::factory()->create(['branch_id' => $branch->id]);
        $link = 'href="'.route('privacy').'"';

        $this->get('/')->assertSee($link, false);

        foreach ([
            route('reservation.create'),
            route('career.show', $opening),
            route('partnership.create'),
            route('proposal.create'),
        ] as $url) {
            $this->get($url)->assertOk()->assertSee('Lihat cara datamu dipakai.')->assertSee($link, false);
        }
    }
}
