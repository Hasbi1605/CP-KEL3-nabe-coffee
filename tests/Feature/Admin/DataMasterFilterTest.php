<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DataMasterFilterTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function book(CapacitySlot $slot, int $guests, string $status): Reservation
    {
        return Reservation::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
            'branch_id' => $slot->branch_id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'guest_count' => $guests,
            'status' => $status,
        ]);
    }

    public function test_cabang_bisa_dicari_berdasarkan_nama(): void
    {
        Branch::factory()->create(['name' => 'Demangan']);
        Branch::factory()->create(['name' => 'Kusumanegara']);

        $this->actingAs($this->owner())
            ->get(route('admin.branches.index', ['search' => 'Demangan']))
            ->assertOk()
            ->assertSee('Demangan')
            ->assertDontSee('Kusumanegara');
    }

    public function test_menu_bisa_difilter_cabang_kategori_ketersediaan_dan_nama(): void
    {
        $a = Branch::factory()->create(['name' => 'Cabang A']);
        $b = Branch::factory()->create(['name' => 'Cabang B']);

        Menu::factory()->create(['branch_id' => $a->id, 'name' => 'Es Kopi A', 'category' => 'coffee', 'is_available' => true]);
        Menu::factory()->create(['branch_id' => $a->id, 'name' => 'Teh Melati', 'category' => 'non_coffee', 'is_available' => false]);
        Menu::factory()->create(['branch_id' => $b->id, 'name' => 'Es Kopi B', 'category' => 'coffee', 'is_available' => true]);

        $this->actingAs($this->owner());

        $this->get(route('admin.menus.index', ['branch_id' => $a->id]))
            ->assertOk()->assertSee('Es Kopi A')->assertSee('Teh Melati')->assertDontSee('Es Kopi B');

        $this->get(route('admin.menus.index', ['category' => 'non_coffee']))
            ->assertOk()->assertSee('Teh Melati')->assertDontSee('Es Kopi A');

        $this->get(route('admin.menus.index', ['is_available' => '0']))
            ->assertOk()->assertSee('Teh Melati')->assertDontSee('Es Kopi A');

        $this->get(route('admin.menus.index', ['search' => 'Kopi']))
            ->assertOk()->assertSee('Es Kopi A')->assertSee('Es Kopi B')->assertDontSee('Teh Melati');
    }

    public function test_filter_menu_bertahan_saat_pindah_halaman(): void
    {
        $a = Branch::factory()->create(['name' => 'Cabang A']);
        $b = Branch::factory()->create(['name' => 'Cabang B']);

        for ($i = 1; $i <= 16; $i++) {
            Menu::factory()->create(['branch_id' => $a->id, 'name' => sprintf('Menu A-%02d', $i)]);
        }
        Menu::factory()->create(['branch_id' => $b->id, 'name' => 'Menu B-01']);

        $this->actingAs($this->owner())
            ->get(route('admin.menus.index', ['branch_id' => $a->id, 'page' => 2]))
            ->assertOk()
            ->assertSee('Menu A-16')
            ->assertDontSee('Menu B-01');
    }

    public function test_kuota_bisa_difilter_cabang_dan_rentang_tanggal(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $a = Branch::factory()->create(['name' => 'Cabang A']);
        $b = Branch::factory()->create(['name' => 'Cabang B']);

        CapacitySlot::factory()->create(['branch_id' => $a->id, 'date' => '2026-12-10', 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
        CapacitySlot::factory()->create(['branch_id' => $a->id, 'date' => '2026-12-20', 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
        CapacitySlot::factory()->create(['branch_id' => $b->id, 'date' => '2026-12-15', 'start_time' => '09:00:00', 'end_time' => '10:00:00']);

        $this->actingAs($this->owner());

        // Jangan assert nama cabang: dropdown filter selalu menampilkan semua
        // cabang, jadi 'Cabang B' selalu ada di halaman. Assert tanggal slot-nya.
        $this->get(route('admin.capacity-slots.index', ['branch_id' => $a->id]))
            ->assertOk()
            ->assertSee('10-12-2026')
            ->assertSee('20-12-2026')
            ->assertDontSee('15-12-2026');

        $this->get(route('admin.capacity-slots.index', ['date_from' => '2026-12-15', 'date_to' => '2026-12-25']))
            ->assertOk()->assertSee('20-12-2026')->assertDontSee('10-12-2026');
    }

    public function test_daftar_kuota_menampilkan_terbooked_dan_sisa_kuota_yang_sama_dengan_quota_service(): void
    {
        $slot = CapacitySlot::factory()->create(['max_quota' => 10, 'estimated_walk_in' => 0]);
        $this->book($slot, 6, 'confirmed');
        $this->book($slot, 2, 'pending');
        $this->book($slot, 8, 'canceled'); // batal tidak mengurangi kuota

        $response = $this->actingAs($this->owner())
            ->get(route('admin.capacity-slots.index'));

        $response->assertOk()->assertSee('Sisa 2 / 10')->assertSee('Tersedia');

        $this->get(route('admin.capacity-slots.show', $slot))
            ->assertOk()->assertSee('Sisa 2 / 10');
    }

    public function test_promo_bisa_difilter_cabang_dan_status_waktu(): void
    {
        $a = Branch::factory()->create(['name' => 'Cabang A']);
        $b = Branch::factory()->create(['name' => 'Cabang B']);

        Promotion::factory()->create([
            'title' => 'Promo Aktif A', 'branch_id' => $a->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        Promotion::factory()->create([
            'title' => 'Promo Akan Datang', 'branch_id' => $a->id,
            'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2),
        ]);
        Promotion::factory()->create([
            'title' => 'Promo Berakhir', 'branch_id' => $b->id,
            'starts_at' => now()->subDays(3), 'ends_at' => now()->subDay(),
        ]);
        Promotion::factory()->create([
            'title' => 'Promo Semua Cabang', 'branch_id' => null,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);

        $this->actingAs($this->owner());

        $this->get(route('admin.promotions.index', ['status' => 'active']))
            ->assertOk()->assertSee('Promo Aktif A')->assertSee('Promo Semua Cabang')
            ->assertDontSee('Promo Akan Datang')->assertDontSee('Promo Berakhir');

        $this->get(route('admin.promotions.index', ['status' => 'upcoming']))
            ->assertOk()->assertSee('Promo Akan Datang')->assertDontSee('Promo Aktif A');

        $this->get(route('admin.promotions.index', ['status' => 'ended']))
            ->assertOk()->assertSee('Promo Berakhir')->assertDontSee('Promo Aktif A');

        // Filter cabang tetap menampilkan promo semua-cabang.
        $this->get(route('admin.promotions.index', ['branch_id' => $b->id]))
            ->assertOk()->assertSee('Promo Berakhir')->assertSee('Promo Semua Cabang')
            ->assertDontSee('Promo Aktif A');
    }

    public function test_detail_cabang_menampilkan_ringkasan_relasi_yang_bisa_diklik(): void
    {
        $branch = Branch::factory()->create(['name' => 'Demangan']);
        Menu::factory()->count(2)->create(['branch_id' => $branch->id]);
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id]);
        Promotion::factory()->create([
            'branch_id' => $branch->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        $this->book($slot, 2, 'confirmed');
        User::factory()->branchAdmin()->create(['branch_id' => $branch->id]);

        $response = $this->actingAs($this->owner())
            ->get(route('admin.branches.show', $branch));

        $response->assertOk();
        $response->assertSee('Ringkasan relasi');
        $response->assertSee(route('admin.menus.index', ['branch_id' => $branch->id]), false);
        $response->assertSee(route('admin.capacity-slots.index', ['branch_id' => $branch->id]), false);
        $response->assertSee(route('admin.promotions.index', ['branch_id' => $branch->id]), false);
        $response->assertSee(route('admin.reservations.index', ['branch_id' => $branch->id]), false);
        $response->assertSee(route('admin.users.index', ['branch_id' => $branch->id]), false);

        // Angka tiap kartu harus sama dengan jumlah di database:
        // 2 menu, 1 slot kuota, 1 promo, 1 reservasi, 1 akun pengguna.
        $content = $response->getContent();

        $this->assertMatchesRegularExpression('/>2<\/span>\s*<span[^>]*>Menu<\/span>/', $content);
        $this->assertMatchesRegularExpression('/>1<\/span>\s*<span[^>]*>Slot Kuota<\/span>/', $content);
        $this->assertMatchesRegularExpression('/>1<\/span>\s*<span[^>]*>Promo<\/span>/', $content);
        $this->assertMatchesRegularExpression('/>1<\/span>\s*<span[^>]*>Reservasi<\/span>/', $content);
        $this->assertMatchesRegularExpression('/>1<\/span>\s*<span[^>]*>Akun Pengguna<\/span>/', $content);
    }

    public function test_detail_menu_menautkan_ke_cabang_pemiliknya(): void
    {
        $menu = Menu::factory()->create();

        $this->actingAs($this->owner())
            ->get(route('admin.menus.show', $menu))
            ->assertOk()
            ->assertSee(route('admin.branches.show', $menu->branch), false);
    }

    public function test_daftar_pengguna_bisa_difilter_cabang_dan_dicari_nama_atau_email(): void
    {
        $a = Branch::factory()->create(['name' => 'Cabang A']);
        $b = Branch::factory()->create(['name' => 'Cabang B']);

        User::factory()->branchAdmin()->create(['branch_id' => $a->id, 'name' => 'Admin A', 'email' => 'admin-a@nabe.coffee']);
        User::factory()->branchAdmin()->create(['branch_id' => $b->id, 'name' => 'Admin B', 'email' => 'admin-b@nabe.coffee']);

        $this->actingAs($this->owner());

        // Filter cabang: hanya pengguna cabang A yang tampil.
        $this->get(route('admin.users.index', ['branch_id' => $a->id]))
            ->assertOk()->assertSee('Admin A')->assertDontSee('Admin B');

        // Pencarian cocok dengan nama atau email.
        $this->get(route('admin.users.index', ['search' => 'Admin B']))
            ->assertOk()->assertSee('Admin B')->assertDontSee('Admin A');

        $this->get(route('admin.users.index', ['search' => 'admin-a@nabe.coffee']))
            ->assertOk()->assertSee('Admin A')->assertDontSee('Admin B');

        // Parameter tidak valid diabaikan: semua pengguna tetap tampil.
        $this->get(route('admin.users.index', ['branch_id' => 'abc']))
            ->assertOk()->assertSee('Admin A')->assertSee('Admin B');

        // Admin cabang dan tamu tidak boleh membuka daftar pengguna.
        $this->actingAs(User::factory()->branchAdmin()->create())
            ->get(route('admin.users.index'))
            ->assertForbidden();

        Auth::logout();
        $this->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_parameter_filter_tidak_valid_diabaikan_dengan_aman(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        Menu::factory()->create(['name' => 'Es Kopi Nabe']);
        CapacitySlot::factory()->create(['date' => '2026-12-10']);

        $this->actingAs($this->owner());

        $this->get(route('admin.menus.index', ['branch_id' => 'abc', 'category' => 'tidak-ada', 'is_available' => 'ya']))
            ->assertOk()->assertSee('Es Kopi Nabe');

        $this->get(route('admin.capacity-slots.index', ['date_from' => 'bukan-tanggal', 'date_to' => '2026-13-40']))
            ->assertOk()->assertSee('10-12-2026');
    }

    public function test_pencarian_email_pengguna_tidak_menembus_filter_cabang_dan_peran(): void
    {
        $a = Branch::factory()->create(['name' => 'Cabang Uji A']);
        $b = Branch::factory()->create(['name' => 'Cabang Uji B']);
        User::factory()->branchAdmin()->create([
            'name' => 'Admin A Uji', 'email' => 'admin-a-uji@nabe.coffee', 'branch_id' => $a->id,
        ]);
        User::factory()->branchAdmin()->create([
            'name' => 'Admin B Uji', 'email' => 'admin-b-uji@nabe.coffee', 'branch_id' => $b->id,
        ]);

        $this->actingAs($this->owner());

        // Baris pengguna cabang B tidak boleh tampil saat cabang A dipilih.
        // (String email sengaja tidak di-assert mentah karena tergema
        // sebagai value pada input pencarian form.)
        $this->get(route('admin.users.index', ['branch_id' => $a->id, 'search' => 'admin-b-uji@nabe.coffee']))
            ->assertOk()
            ->assertDontSee('Admin B Uji');

        // Baris Owner tidak boleh tampil saat peran Admin Cabang dipilih.
        $this->get(route('admin.users.index', ['role' => 'branch_admin', 'search' => 'Tangkapan']))
            ->assertOk()
            ->assertDontSee('Admin B Uji');
    }
}
