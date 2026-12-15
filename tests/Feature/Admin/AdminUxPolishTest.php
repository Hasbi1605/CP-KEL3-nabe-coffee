<?php

namespace Tests\Feature\Admin;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\PaymentSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminUxPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ai.url' => null]);
        Storage::fake('local');
    }

    private function actingAsVerifiedOwner(): User
    {
        $owner = User::factory()->owner()->create([
            'name' => 'Owner Nabe Coffee',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);

        return $owner;
    }

    public function test_aksi_reservasi_pada_daftar_punya_hirarki_visual_konsisten_dan_patuh_state_machine(): void
    {
        $this->actingAsVerifiedOwner();

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $today = today()->format('Y-m-d');
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => $today]);
        $customer = Customer::factory()->create();

        $pending = Reservation::factory()->create([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_code' => 'NABE-PEND-001',
            'status' => ReservationStatus::Pending,
            'reservation_date' => $today,
        ]);

        $htmlPending = (string) $this->get(route('admin.reservations.index', ['date' => $today]))
            ->assertOk()
            ->assertSee('NABE-PEND-001')
            ->assertSee('Lihat')
            ->assertSee('Terima')
            ->assertSee('Tolak')
            ->assertDontSee('Check-in')
            ->getContent();

        // Terima = primer, Tolak = ghost merah, form punya data-submit-guard
        $this->assertStringContainsString('bg-primary px-3 py-1.5 text-[12px] font-bold text-white', $htmlPending);
        $this->assertStringContainsString('border border-red/40 bg-blush px-3 py-1.5 text-[12px] font-bold text-blush-ink', $htmlPending);
        $this->assertStringContainsString('data-submit-guard', $htmlPending);

        // State machine tetap bekerja melalui submit yang sah
        $this->post(route('admin.reservations.accept', $pending))->assertRedirect();
        $this->assertSame(ReservationStatus::Confirmed, $pending->refresh()->status);

        $htmlConfirmed = (string) $this->get(route('admin.reservations.index', ['date' => $today]))
            ->assertOk()
            ->assertSee('Check-in')
            ->assertSee('Tolak')
            ->assertDontSee('Terima')
            ->getContent();

        $this->assertStringContainsString('bg-charcoal px-3 py-1.5 text-[12px] font-bold text-white', $htmlConfirmed);

        $this->post(route('admin.reservations.check-in', $pending))->assertRedirect();
        $this->assertSame(ReservationStatus::Completed, $pending->refresh()->status);

        $this->get(route('admin.reservations.index', ['date' => $today]))
            ->assertOk()
            ->assertSee('Lihat')
            ->assertDontSee(route('admin.reservations.accept', $pending), false)
            ->assertDontSee(route('admin.reservations.reject', $pending), false)
            ->assertDontSee(route('admin.reservations.check-in', $pending), false);
    }

    public function test_pengaturan_pembayaran_menampilkan_simulasi_dan_hanya_menerapkan_jenis_dp_terpilih(): void
    {
        $this->actingAsVerifiedOwner();

        // Default adalah percent: field fixed disembunyikan & disabled
        $page = $this->get(route('admin.payment-settings.edit'))
            ->assertOk()
            ->assertSee('Simulasi Acuan DP Berlaku')
            ->assertSee('data-payment-settings-form', false)
            ->assertSee('data-submit-guard', false);

        $html = (string) $page->getContent();
        $this->assertMatchesRegularExpression('/data-dp-field="fixed"[^>]*class="hidden"/', $html);
        $this->assertMatchesRegularExpression('/data-dp-fixed[^>]*disabled/', $html);

        // Simpan mode fixed tanpa mengirim field dp_percent (karena nonaktif di UI)
        $this->put(route('admin.payment-settings.update'), [
            'dp_required' => '1',
            'dp_type' => 'fixed',
            'dp_fixed_amount' => 60000,
        ])->assertRedirect(route('admin.payment-settings.edit'));

        $service = app(PaymentSettingsService::class);
        $this->assertSame('fixed', $service->all()['dp_type']);
        $this->assertSame(60000, $service->dpAmount(100000));

        // Sekarang field percent tersembunyi dan field fixed aktif menampilkan simulasi Rp60.000
        $updatedHtml = (string) $this->get(route('admin.payment-settings.edit'))
            ->assertOk()
            ->assertSee('Rp60.000')
            ->getContent();
        $this->assertMatchesRegularExpression('/data-dp-field="percent"[^>]*class="hidden"/', $updatedHtml);

        // Simpan mode percent tanpa mengirim dp_fixed_amount -> hanya percent diterapkan
        $this->put(route('admin.payment-settings.update'), [
            'dp_required' => '1',
            'dp_type' => 'percent',
            'dp_percent' => 25,
        ])->assertRedirect(route('admin.payment-settings.edit'));

        $this->assertSame('percent', $service->all()['dp_type']);
        $this->assertSame(25000, $service->dpAmount(100000));
    }

    public function test_kontrol_periode_analitik_tunggal_dan_menghasilkan_rentang_tren_sesuai(): void
    {
        $this->actingAsVerifiedOwner();
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $today = today()->format('Y-m-d');

        $response = $this->get(route('admin.analytics', [
            'branch_id' => $branch->id,
            'date' => $today,
            'period' => 30,
        ]));

        $response->assertOk()
            ->assertSee('Tren Reservasi 30 Hari Terakhir')
            ->assertSee('<input type="hidden" name="period" value="30">', false)
            ->assertDontSee('<select id="period"', false);

        $trend = $response->viewData('trend');
        $this->assertSame(30, $trend['days']);
        $this->assertCount(30, $trend['points']);
    }

    public function test_form_cms_dan_promo_punya_penghitung_karakter_thumbnail_dan_perlindungan_klik_ganda(): void
    {
        $this->actingAsVerifiedOwner();
        $branch = Branch::factory()->create();
        $promotion = Promotion::factory()->create([
            'branch_id' => $branch->id,
            'title' => 'Promo Resmi Uji',
            'banner' => 'promotions/test-banner.jpg',
        ]);

        $this->get(route('admin.homepage-content.edit'))
            ->assertOk()
            ->assertSee('data-submit-guard', false)
            ->assertSee('data-char-counter="outlet_info_title"', false)
            ->assertSee('data-char-counter="outlet_info_text"', false)
            ->assertSee('/ 255 karakter')
            ->assertSee('/ 2000 karakter');

        $this->get(route('admin.promotions.edit', $promotion))
            ->assertOk()
            ->assertSee('data-submit-guard', false)
            ->assertSee('data-char-counter="promo_title"', false)
            ->assertSee('data-char-counter="description"', false)
            ->assertSee('data-image-preview="promo-banner"', false)
            ->assertSee('promotions/test-banner.jpg');

        // Submit sah tetap berjalan dengan data-submit-guard terpasang
        $this->put(route('admin.homepage-content.update'), [
            'content' => [
                'outlet_info_title' => 'CABANG KAMI',
                'outlet_info_text' => 'Empat sudut Yogyakarta.',
                'promo_title' => 'PROMO KAMI',
                'promo_text' => 'Penawaran spesial.',
            ],
        ])->assertRedirect(route('admin.homepage-content.edit'));
    }

    public function test_paginasi_indonesia_judul_cms_tanpa_duplikasi_dan_daftar_pengguna_jelas(): void
    {
        $owner = $this->actingAsVerifiedOwner();
        $branch = Branch::factory()->create(['name' => 'Cabang Malioboro']);
        Menu::factory()->count(16)->create(['branch_id' => $branch->id]);

        $menuHtml = (string) $this->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('Menampilkan')
            ->assertSee('sampai')
            ->assertSee('dari')
            ->assertSee('hasil')
            ->assertSee('Berikutnya')
            ->assertDontSee('Showing')
            ->assertDontSee('results')
            ->getContent();

        $this->assertStringContainsString('Navigasi halaman', $menuHtml);

        $promotion = Promotion::factory()->create(['branch_id' => $branch->id]);

        foreach ([
            route('admin.promotions.index'),
            route('admin.promotions.create'),
            route('admin.promotions.edit', $promotion),
            route('admin.promotions.show', $promotion),
            route('admin.homepage-content.edit'),
        ] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('— Nabe Coffee');
        }

        $this->get(route('admin.promotions.index'))
            ->assertOk()
            ->assertSee('+ Tambah Promo')
            ->assertSee('Teks Halaman Utama');

        User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'name' => 'Admin Tanpa Dua FA',
            'email' => 'admin.malioboro.panjang@nabe-coffee.test',
            'two_factor_confirmed_at' => null,
        ]);

        $usersHtml = (string) $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Pantau daftar akun owner dan admin tiap cabang serta reset 2FA admin cabang bila diperlukan.')
            ->assertSee('Akun Owner')
            ->assertSee('2FA belum aktif')
            ->getContent();

        $this->assertStringNotContainsString('break-all', $usersHtml);
    }
}
