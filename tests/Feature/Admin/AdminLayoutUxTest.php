<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLayoutUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ai.url' => null]);
    }

    private function actingAsVerifiedUser(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($user)->withSession(['two_factor.passed' => true]);
    }

    public function test_halaman_crud_owner_menampilkan_identitas_dan_inisial_akun_login_tanpa_teks_demo(): void
    {
        $owner = User::factory()->owner()->create([
            'name' => 'Darrel Radhitya',
        ]);
        $this->actingAsVerifiedUser($owner);

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $menu = Menu::factory()->create(['branch_id' => $branch->id]);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $promotion = Promotion::factory()->create(['branch_id' => $branch->id]);

        $routes = [
            route('admin.branches.index'),
            route('admin.menus.index'),
            route('admin.capacity-slots.index'),
            route('admin.promotions.index'),
            route('admin.homepage-content.edit'),
            route('admin.promotions.show', $promotion),
            route('admin.menus.show', $menu),
            route('admin.capacity-slots.show', $slot),
        ];

        foreach ($routes as $url) {
            $response = $this->get($url)->assertOk();

            $response->assertSee('Darrel Radhitya')
                ->assertSee('Semua cabang')
                ->assertSee('>DR<', false)
                ->assertDontSee('Owner Demo')
                ->assertDontSee('Admin Cabang Demo')
                ->assertDontSee('>OW<', false)
                ->assertDontSee('SEGERA HADIR')
                ->assertDontSee('Pelanggan')
                ->assertSee('Log Notifikasi');
        }
    }

    public function test_admin_cabang_melihat_identitas_cabangnya_dan_hanya_menu_sesuai_peran(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $admin = User::factory()->branchAdmin()->create([
            'name' => 'Budi Santoso',
            'branch_id' => $branch->id,
        ]);
        $reservation = Reservation::factory()->create(['branch_id' => $branch->id]);

        $this->actingAsVerifiedUser($admin);

        foreach ([route('admin.dashboard'), route('admin.reservations.index'), route('admin.reservations.show', $reservation)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Budi Santoso')
                ->assertSee('Nabe Coffee Demangan')
                ->assertSee('>BS<', false)
                ->assertSeeInOrder(['Menu admin', 'Dashboard', 'Reservasi', 'Proposal'])
                ->assertDontSee('Reservasi Hari Ini')
                ->assertDontSee('Owner Demo')
                ->assertDontSee('Admin Cabang Demo')
                ->assertDontSee('SEGERA HADIR')
                ->assertDontSee(route('admin.branches.index'), false)
                ->assertDontSee(route('admin.analytics'), false)
                ->assertDontSee(route('admin.payment-settings.edit'), false);
        }
    }

    public function test_setiap_halaman_admin_hanya_mempunyai_satu_heading_h1(): void
    {
        $owner = User::factory()->owner()->create(['name' => 'Hasbi Ash']);
        $this->actingAsVerifiedUser($owner);

        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $menu = Menu::factory()->create(['branch_id' => $branch->id]);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $promotion = Promotion::factory()->create(['branch_id' => $branch->id]);
        $reservation = Reservation::factory()->create(['branch_id' => $branch->id]);

        $urls = [
            route('admin.dashboard'),
            route('admin.branches.index'),
            route('admin.branches.create'),
            route('admin.branches.edit', $branch),
            route('admin.branches.show', $branch),
            route('admin.menus.index'),
            route('admin.menus.create'),
            route('admin.menus.edit', $menu),
            route('admin.menus.show', $menu),
            route('admin.capacity-slots.index'),
            route('admin.capacity-slots.create'),
            route('admin.capacity-slots.edit', $slot),
            route('admin.capacity-slots.show', $slot),
            route('admin.reservations.index'),
            route('admin.reservations.show', $reservation),
            route('admin.promotions.index'),
            route('admin.promotions.create'),
            route('admin.promotions.edit', $promotion),
            route('admin.promotions.show', $promotion),
            route('admin.homepage-content.edit'),
            route('admin.analytics'),
            route('admin.payment-settings.edit'),
        ];

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count((string) $html, '<h1'), "Jumlah tag <h1> tidak tunggal pada {$url}");
        }
    }

    public function test_validasi_promo_dan_cms_halaman_utama_hanya_menampilkan_satu_banner_error(): void
    {
        $owner = User::factory()->owner()->create(['name' => 'Darrel Radhitya']);
        $this->actingAsVerifiedUser($owner);

        $promoHtml = $this->from(route('admin.promotions.create'))
            ->followingRedirects()
            ->post(route('admin.promotions.store'), [
                'title' => '',
                'starts_at' => '',
                'ends_at' => '',
            ])
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count((string) $promoHtml, 'Terjadi kesalahan validasi:'));
        $this->assertSame(1, substr_count((string) $promoHtml, 'list-disc'));
        $this->assertStringNotContainsString('Data tidak valid:', (string) $promoHtml);

        $cmsHtml = $this->from(route('admin.homepage-content.edit'))
            ->followingRedirects()
            ->put(route('admin.homepage-content.update'), [
                'content' => [
                    'outlet_info_title' => str_repeat('a', 300),
                ],
            ])
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count((string) $cmsHtml, 'Terjadi kesalahan validasi:'));
        $this->assertSame(1, substr_count((string) $cmsHtml, 'list-disc'));
        $this->assertStringNotContainsString('Data tidak valid:', (string) $cmsHtml);

        $this->withSession(['error' => 'Cabang tidak dapat dihapus karena masih memiliki data turunan.'])
            ->get(route('admin.branches.index'))
            ->assertOk()
            ->assertSee('Cabang tidak dapat dihapus karena masih memiliki data turunan.')
            ->assertSee('role="alert"', false);
    }

    public function test_sidebar_tetap_aktif_pada_halaman_turunan_create_edit_dan_show(): void
    {
        $owner = User::factory()->owner()->create(['name' => 'Darrel Radhitya']);
        $this->actingAsVerifiedUser($owner);

        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create(['branch_id' => $branch->id]);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        $promotion = Promotion::factory()->create(['branch_id' => $branch->id]);
        $reservation = Reservation::factory()->create(['branch_id' => $branch->id]);

        $cases = [
            [route('admin.branches.create'), route('admin.branches.index')],
            [route('admin.branches.edit', $branch), route('admin.branches.index')],
            [route('admin.branches.show', $branch), route('admin.branches.index')],
            [route('admin.menus.create'), route('admin.menus.index')],
            [route('admin.menus.show', $menu), route('admin.menus.index')],
            [route('admin.capacity-slots.create'), route('admin.capacity-slots.index')],
            [route('admin.capacity-slots.edit', $slot), route('admin.capacity-slots.index')],
            [route('admin.promotions.create'), route('admin.promotions.index')],
            [route('admin.promotions.show', $promotion), route('admin.promotions.index')],
            [route('admin.homepage-content.edit'), route('admin.promotions.index')],
            [route('admin.reservations.show', $reservation), route('admin.reservations.index')],
        ];

        foreach ($cases as [$pageUrl, $expectedMenuHref]) {
            $html = $this->get($pageUrl)->assertOk()->getContent();
            $pattern = '#<a href="'.preg_quote($expectedMenuHref, '#').'"\s+aria-current="page"#';
            $this->assertMatchesRegularExpression($pattern, (string) $html, "Sidebar untuk {$expectedMenuHref} tidak aktif saat membuka {$pageUrl}");
        }
    }
}
