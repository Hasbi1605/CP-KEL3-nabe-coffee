<?php

namespace Tests\Feature;

use App\Enums\PromotionKind;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Menu\MenuCatalogService;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Promo yang bisa dipesan lewat pre-order: paket dan diskon (3.4, 5.1). */
class PromotionOrderTest extends TestCase
{
    use RefreshDatabase;

    private Branch $soragan;

    private Branch $batikan;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->soragan, $this->batikan] = array_map(function (string $name): Branch {
            $branch = Branch::factory()->create(['name' => 'Nabe Coffee '.$name, 'admin_whatsapp' => '081234567890']);
            foreach ([1, 10] as $days) {
                CapacitySlot::create([
                    'branch_id' => $branch->id, 'date' => today()->addDays($days)->toDateString(),
                    'start_time' => '11:00:00', 'end_time' => '13:00:00', 'max_quota' => 30, 'estimated_walk_in' => 0,
                ]);
            }
            Menu::factory()->create([
                'branch_id' => $branch->id, 'name' => 'Eskopsu Nabe', 'category' => 'coffee', 'price' => 20000,
                'tags' => ['Varian: R 20000 / L 24000'], 'is_available' => true,
            ]);

            return $branch;
        }, ['Soragan', 'Batikan']);

        Menu::factory()->create([
            'branch_id' => $this->soragan->id, 'name' => 'Croffle', 'category' => 'snack', 'price' => 25000, 'tags' => [], 'is_available' => true,
        ]);
    }

    private function bundle(array $attributes = []): Promotion
    {
        return Promotion::factory()->create([
            'title' => 'Paket Ngopi', 'kind' => PromotionKind::Bundle, 'price' => 38000, 'branch_id' => null,
            'items' => [
                ['name' => 'Eskopsu Nabe', 'variant' => 'Regular', 'quantity' => 1],
                ['name' => 'Croffle', 'variant' => '', 'quantity' => 1],
            ],
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5), ...$attributes,
        ]);
    }

    private function discount(array $attributes = []): Promotion
    {
        return Promotion::factory()->create([
            'title' => 'Diskon Kopi', 'kind' => PromotionKind::Discount, 'discount_type' => 'percent', 'discount_value' => 20,
            'applies_to' => 'coffee', 'branch_id' => null, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5), ...$attributes,
        ]);
    }

    private int $orderRequestIndex = 0;

    private function order(array $items, ?Branch $branch = null, int $days = 1): TestResponse
    {
        $this->orderRequestIndex++;

        return $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.(($this->orderRequestIndex % 200) + 1)])
            ->from(route('reservation.create'))->post(route('reservation.store'), [
                'branch_id' => ($branch ?? $this->soragan)->id,
                'reservation_date' => today()->addDays($days)->toDateString(),
                'reservation_time' => '11:00',
                'guests' => 2,
                'preorder_pathway' => 'preorder',
                'preorder_items' => $items,
                'customer_name' => 'Pelanggan Uji',
                'customer_phone' => '081234567899',
                'customer_email' => 'uji@example.com',
                'payment_scheme' => 'full',
            ]);
    }

    private function menuId(string $name, ?Branch $branch = null): int
    {
        return Menu::query()->where('branch_id', ($branch ?? $this->soragan)->id)->where('name', $name)->value('id');
    }

    private function actingAsOwner(): static
    {
        return $this->actingAs(User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(),
        ]))->withSession(['two_factor.passed' => true]);
    }

    public function test_bundle_is_ordered_at_its_price_next_to_the_same_menu(): void
    {
        $bundle = $this->bundle();
        $eskopsu = $this->menuId('Eskopsu Nabe');

        $response = $this->order(["promo:{$bundle->id}" => 2, "{$eskopsu}:Regular" => 1])->assertSessionHasNoErrors();

        $reservation = Reservation::query()->sole();
        $this->assertSame(2 * 38000 + 20000, $reservation->payment->total_amount);
        $this->assertSame([
            [1, 'Eskopsu Nabe, Regular', null, 20000],
            [2, 'Paket Ngopi', 'Eskopsu Nabe, Regular + Croffle', 76000],
        ], array_map(fn (array $line): array => [$line['quantity'], $line['label'], $line['detail'], $line['subtotal']], $reservation->orderLines()));
        // Porsi tiap menu tetap terbaca untuk forecast.
        $this->assertSame(3, (int) ReservationItem::query()->where('menu_id', $eskopsu)->sum('quantity'));
        $reservation->items->each(fn (ReservationItem $item) => $this->assertSame($item->unit_price * $item->quantity - $item->discount, $item->subtotal));

        $this->followRedirects($response)->assertSee('Paket Ngopi')->assertSee('Rp96.000')->assertSee('3 item');
        $this->assertStringContainsString('Paket Ngopi [Eskopsu Nabe, Regular + Croffle] x2', rawurldecode((string) app(PaymentService::class)->whatsappUrl($reservation)));
        $this->actingAsOwner()->get(route('admin.reservations.show', $reservation))->assertSee('Paket Ngopi')->assertSee('Eskopsu Nabe, Regular + Croffle');
    }

    public function test_bundle_share_never_goes_negative_and_adds_up(): void
    {
        foreach ([1, 2, 12345, 44999, 45000, 60000] as $price) {
            $bundle = $this->bundle(['price' => $price, 'items' => [
                ['name' => 'Eskopsu Nabe', 'variant' => 'Large', 'quantity' => 3],
                ['name' => 'Croffle', 'variant' => '', 'quantity' => 1],
                ['name' => 'Eskopsu Nabe', 'variant' => 'Regular', 'quantity' => 1],
            ]]);
            $this->order(["promo:{$bundle->id}" => 3])->assertSessionHasNoErrors();

            $reservation = Reservation::query()->latest('id')->first();
            $items = $reservation->items;
            $reservation->update(['status' => 'canceled']);
            $this->assertSame(3 * $price, (int) $items->sum('subtotal'));
            $this->assertGreaterThanOrEqual(0, $items->min('subtotal'));
        }
    }

    public function test_bundle_is_refused_where_or_when_it_does_not_apply(): void
    {
        $bundle = $this->bundle();
        $key = "promo:{$bundle->id}";

        $this->order([$key => 1], $this->batikan)->assertSessionHasErrors('preorder_items'); // Croffle tidak dijual di Batikan
        $this->order([$key => 1], days: 10)->assertSessionHasErrors('preorder_items');       // kunjungan setelah promo berakhir
        $this->order(['promo:999' => 1])->assertSessionHasErrors('preorder_items');
        $this->order([$key => 101])->assertSessionHasErrors('preorder_items');
        $this->order([$key => ['menu_id' => 1]])->assertSessionHasErrors('preorder_items');

        $bundle->update(['branch_id' => $this->batikan->id]);
        $this->order([$key => 1])->assertSessionHasErrors('preorder_items');

        $bundle->update(['branch_id' => null, 'kind' => PromotionKind::Info]);
        $this->order([$key => 1])->assertSessionHasErrors('preorder_items');

        $bundle->update(['kind' => PromotionKind::Bundle]);
        Menu::query()->where('name', 'Croffle')->update(['is_available' => false]);
        $this->order([$key => 1])->assertSessionHasErrors('preorder_items');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_largest_discount_applies_to_matching_menus_within_the_period(): void
    {
        $this->discount();
        $this->discount(['title' => 'Potongan Lima Ribu', 'discount_type' => 'amount', 'discount_value' => 5000, 'applies_to' => 'menus', 'items' => [['name' => 'Eskopsu Nabe']]]);
        $items = [$this->menuId('Eskopsu Nabe').':Large' => 2, $this->menuId('Croffle') => 1];

        $this->order($items)->assertSessionHasNoErrors();
        $reservation = Reservation::query()->sole();
        $this->assertSame([[48000, 10000, 38000, 'Potongan Lima Ribu'], [25000, 0, 25000, null]], $reservation->items->map(
            fn (ReservationItem $item): array => [$item->unit_price * $item->quantity, $item->discount, $item->subtotal, $item->promotion_title],
        )->all());

        $this->order($items, days: 10)->assertSessionHasNoErrors();
        $this->assertSame(73000, Reservation::query()->latest('id')->first()->payment->total_amount);
    }

    public function test_history_keeps_the_promo_after_it_is_deleted(): void
    {
        $bundle = $this->bundle();
        $this->order(["promo:{$bundle->id}" => 1]);
        $bundle->delete();

        $line = Reservation::query()->sole()->orderLines()[0];
        $this->assertSame(['Paket Ngopi', 38000], [$line['label'], $line['subtotal']]);
    }

    public function test_admin_is_warned_when_the_visit_moves_past_the_promo(): void
    {
        $bundle = $this->bundle();
        $this->order(["promo:{$bundle->id}" => 1]);
        $reservation = Reservation::query()->sole();
        $url = route('admin.reservations.show', $reservation);

        $this->actingAsOwner()->get($url)->assertDontSee('di luar periode promo');
        $reservation->update([
            'reservation_date' => today()->addDays(10)->toDateString(),
            'capacity_slot_id' => CapacitySlot::query()->where('branch_id', $this->soragan->id)->whereDate('date', today()->addDays(10))->value('id'),
        ]);
        $this->get($url)->assertSee('Jadwal kunjungan di luar periode promo Paket Ngopi');
    }

    public function test_storefront_offers_the_promo_only_where_it_can_be_ordered(): void
    {
        $bundle = $this->bundle();
        $info = Promotion::factory()->create(['title' => 'Kabar Saja', 'branch_id' => null, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $this->get('/')->assertOk()
            ->assertSee(route('reservation.create', ['promo' => $bundle->id]), false)
            ->assertDontSee(route('reservation.create', ['promo' => $info->id]), false)
            ->assertSee('Nabe Coffee Soragan &middot;', false);

        $this->get(route('reservation.create', ['promo' => $bundle->id]))->assertOk()
            ->assertSee('bisa dipesan di Soragan')
            ->assertSee('name="preorder_items[promo:'.$bundle->id.']" value="1"', false);
        $this->get(route('reservation.create', ['branch' => $this->batikan->id]))->assertOk()->assertDontSee('name="preorder_items[promo:', false);
        $this->get(route('reservation.create', ['promo' => $info->id]))->assertOk()->assertDontSee('bisa dipesan di');

        Menu::query()->where('name', 'Croffle')->update(['is_available' => false]);
        $this->get('/')->assertDontSee('Pesan promo ini');
    }

    public function test_catalog_shows_the_sale_price_only_when_every_branch_has_it(): void
    {
        $this->discount(['branch_id' => $this->soragan->id]);
        $catalog = app(MenuCatalogService::class);

        $this->assertArrayNotHasKey('sale', $catalog->catalog([], true)->firstWhere('name', 'Eskopsu Nabe'));
        $this->assertSame([16000, 19200], array_column($catalog->catalog(['branch_id' => $this->soragan->id], true)->firstWhere('name', 'Eskopsu Nabe')['price_options'], 'sale'));
        $this->get(route('menu.index', ['branch_id' => $this->soragan->id]))->assertSee('Rp19.200');
    }

    public function test_owner_creates_and_switches_promo_kinds(): void
    {
        $base = ['title' => 'Paket Baru', 'starts_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->format('Y-m-d\TH:i')];
        $rows = [['menu' => 'Eskopsu Nabe, Large', 'quantity' => 1], ['menu' => 'Croffle', 'quantity' => 1], ['menu' => '', 'quantity' => 1], ['menu' => 'Croffle', 'quantity' => 1]];
        $this->actingAsOwner();

        $this->post(route('admin.promotions.store'), $base + ['kind' => 'bundle', 'price' => 60000, 'items' => $rows])->assertSessionHasNoErrors();
        $promotion = Promotion::query()->sole();
        $this->assertSame([['Eskopsu Nabe', 'Large', 1], ['Croffle', '', 2]], array_map(fn (array $item): array => [$item['name'], $item['variant'], $item['quantity']], $promotion->items));
        $this->get(route('admin.promotions.show', $promotion))->assertSee('Paket Rp60.000')->assertSee('Harga normal Rp74.000')->assertSee('Croffle tidak dijual atau sedang habis');

        Menu::query()->where('name', 'Croffle')->update(['name' => 'Croffle Baru']);
        $this->get(route('admin.promotions.edit', $promotion))->assertOk()->assertSee('Croffle (tidak dijual lagi)');

        $this->put(route('admin.promotions.update', $promotion), $base + ['kind' => 'discount', 'discount_type' => 'amount', 'discount_value' => 3000, 'applies_to' => 'menus', 'menus' => ['Croffle Baru'], 'price' => 5, 'items' => $rows])->assertSessionHasNoErrors();
        $promotion->refresh();
        $this->assertSame([null, 3000, [['name' => 'Croffle Baru']]], [$promotion->price, $promotion->discount_value, $promotion->items]);
        $this->get(route('admin.promotions.show', $promotion))->assertSee('Diskon Rp3.000, Croffle Baru');

        $this->put(route('admin.promotions.update', $promotion), $base)->assertSessionHasNoErrors();
        $this->assertSame([PromotionKind::Info, null, null], [$promotion->refresh()->kind, $promotion->discount_value, $promotion->items]);
    }

    public function test_promo_form_rejects_offers_that_make_no_sense(): void
    {
        $base = ['title' => 'Salah', 'starts_at' => now()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->format('Y-m-d\TH:i')];
        $row = ['menu' => 'Croffle', 'quantity' => 1];
        $this->actingAsOwner();

        foreach ([
            'price' => ['kind' => 'bundle', 'price' => 25000, 'items' => [$row]],
            'items' => ['kind' => 'bundle', 'price' => 1000, 'items' => [['menu' => '']]],
            'items.0.menu' => ['kind' => 'bundle', 'price' => 1000, 'items' => [['menu' => 'Tidak Ada', 'quantity' => 1]]],
            'discount_value' => ['kind' => 'discount', 'discount_type' => 'percent', 'discount_value' => 101, 'applies_to' => 'all'],
            'menus' => ['kind' => 'discount', 'discount_type' => 'percent', 'discount_value' => 10, 'applies_to' => 'menus'],
            'applies_to' => ['kind' => 'discount', 'discount_type' => 'percent', 'discount_value' => 10, 'applies_to' => 'lainnya'],
            'kind' => ['kind' => 'gratis'],
        ] as $field => $input) {
            $this->post(route('admin.promotions.store'), $base + $input)->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('promotions', 0);
    }

    public function test_availability_is_reported_per_branch(): void
    {
        $rows = app(PromotionService::class)->availability($this->bundle());

        $this->assertSame([[true, 45000, []], [false, null, ['Croffle']]], array_map(fn (array $row): array => [$row['available'], $row['normal'], $row['missing']], $rows));
    }

    private function rename(string $from, string $to, Branch $branch): TestResponse
    {
        Storage::fake('local');
        $menu = Menu::query()->findOrFail($this->menuId($from, $branch));

        return $this->put(route('admin.menus.update', $menu), [
            'branch_id' => $branch->id, 'name' => $to, 'category' => $menu->category, 'price' => $menu->price,
            'tags' => implode(',', $menu->tags), 'is_available' => '1',
        ])->assertSessionHasNoErrors();
    }

    public function test_promos_follow_a_renamed_menu(): void
    {
        $discount = $this->discount(['applies_to' => 'menus', 'items' => [['name' => 'Eskopsu Nabe']]]);
        $bundle = $this->bundle();
        $elsewhere = $this->bundle(['title' => 'Paket Batikan', 'branch_id' => $this->batikan->id]);
        $names = fn (Promotion $promotion): array => array_column($promotion->refresh()->items, 'name');
        $this->actingAsOwner();

        // Batikan masih memakai nama lama: diskon mencakup keduanya, paket menunggu dan Owner diberi tahu.
        $this->rename('Eskopsu Nabe', 'Eskopsu Baru', $this->soragan)->assertSessionHas('error', fn (string $text): bool => str_contains($text, 'Paket Ngopi') && ! str_contains($text, 'Paket Batikan'));
        $this->assertSame(['Eskopsu Nabe', 'Eskopsu Baru'], $names($discount));
        $this->assertSame(['Eskopsu Nabe', 'Croffle'], $names($bundle));
        $this->assertSame(['Eskopsu Nabe', 'Croffle'], $names($elsewhere));

        $this->rename('Eskopsu Nabe', 'Eskopsu Baru', $this->batikan)->assertSessionMissing('error');
        $this->assertSame(['Eskopsu Baru'], $names($discount));
        $this->assertSame(['Eskopsu Baru', 'Croffle'], $names($bundle));
        $this->assertSame(['Eskopsu Baru', 'Croffle'], $names($elsewhere));
        $this->order(['promo:'.$bundle->id => 1])->assertSessionHasNoErrors();
    }

    public function test_upcoming_promo_applies_to_visits_inside_its_period_only(): void
    {
        $period = ['starts_at' => today()->addDays(8), 'ends_at' => today()->addDays(12)];
        $this->discount($period);
        $bundle = $this->bundle($period);
        $coffee = $this->menuId('Eskopsu Nabe').':Regular';

        $this->order([$coffee => 1])->assertSessionHasNoErrors();
        $this->order(['promo:'.$bundle->id => 1])->assertSessionHasErrors('preorder_items');
        $this->order([$coffee => 1, 'promo:'.$bundle->id => 1], days: 10)->assertSessionHasNoErrors();
        $this->assertSame([20000, 16000 + 38000], Reservation::query()->orderBy('id')->get()->map(fn (Reservation $reservation): int => (int) $reservation->items->sum('subtotal'))->all());

        // Katalog dan beranda belum menampilkannya.
        $this->assertSame(20000, app(MenuCatalogService::class)->catalog(['branch_id' => $this->batikan->id])->first()['sale']);
        $this->get(route('home'))->assertDontSee('Diskon Kopi');
    }

    public function test_bundle_price_is_compared_with_the_branch_it_is_sold_in(): void
    {
        Menu::factory()->create(['branch_id' => $this->batikan->id, 'name' => 'Croffle', 'category' => 'snack', 'price' => 15000, 'tags' => [], 'is_available' => true]);
        $input = ['title' => 'Paket Croffle', 'kind' => 'bundle', 'price' => 20000, 'items' => [['menu' => 'Croffle', 'quantity' => 1]],
            'starts_at' => now()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->format('Y-m-d\TH:i')];
        $this->actingAsOwner();

        $this->post(route('admin.promotions.store'), $input + ['branch_id' => $this->soragan->id])->assertSessionHasNoErrors();
        $this->post(route('admin.promotions.store'), $input + ['branch_id' => $this->batikan->id])->assertSessionHasErrors('price');
        $this->post(route('admin.promotions.store'), $input)->assertSessionHasErrors('price');
    }

    public function test_a_branch_cannot_have_two_menus_with_the_same_name(): void
    {
        $input = ['name' => 'croffle', 'category' => 'snack', 'price' => 1000];
        $this->actingAsOwner();

        $this->post(route('admin.menus.store'), $input + ['branch_id' => $this->soragan->id])->assertSessionHasErrors('name');
        $this->post(route('admin.menus.store'), $input + ['branch_id' => $this->batikan->id])->assertSessionHasNoErrors();
        $this->rename('Croffle', 'CROFFLE', $this->soragan);
    }
}
