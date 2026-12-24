<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationPreorderTest extends TestCase
{
    use RefreshDatabase;

    private function createBranchAndSlot(string $name = 'Nabe Coffee Kusumanegara'): array
    {
        $branch = Branch::create([
            'name' => $name,
            'address' => 'Jl. Kusumanegara No.11, Yogyakarta',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
            'admin_whatsapp' => '081234567890',
        ]);

        $date = now()->addDay()->toDateString();

        $slot = CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '13:00:00',
            'max_quota' => 25,
            'estimated_walk_in' => 2,
        ]);

        return [$branch, $slot, $date];
    }

    public function test_menus_are_grouped_by_category_and_branch_promo_is_mentioned_once(): void
    {
        [$branch] = $this->createBranchAndSlot();
        foreach (['Aci Agemono' => 'snack', 'Black Tea' => 'non_coffee', 'Chicken Salad' => 'heavy_meal', 'Zeta Latte' => 'coffee'] as $name => $category) {
            Menu::factory()->create(['branch_id' => $branch->id, 'name' => $name, 'category' => $category, 'is_best_seller' => $category === 'snack']);
        }

        $url = route('reservation.create', ['branch' => $branch->id]);
        $this->get($url)->assertOk()
            ->assertSeeInOrder([
                'data-preorder-group="Kopi"', 'data-menu-name="Zeta Latte"',
                'data-preorder-group="Non-Kopi"', 'data-menu-name="Black Tea"',
                'data-preorder-group="Makanan Berat"', 'data-menu-name="Chicken Salad"',
                'data-preorder-group="Camilan"', 'data-menu-name="Aci Agemono"',
            ], false)
            ->assertSee('id="preorder-promo-note" class="text-[14px] text-blush-ink hidden"', false);

        Promotion::factory()->create(['branch_id' => $branch->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $html = $this->get($url)->assertOk()->assertDontSee('id="preorder-promo-note" class="text-[14px] text-blush-ink hidden"', false)->getContent();
        $this->assertSame(1, substr_count($html, 'Cabang ini sedang ada promo.'));
    }

    public function test_reservation_form_displays_only_available_menus_from_selected_branch(): void
    {
        [$branchA] = $this->createBranchAndSlot('Nabe Coffee Kusumanegara');
        [$branchB] = $this->createBranchAndSlot('Nabe Coffee Demangan');

        $availableBranchA = Menu::factory()->create([
            'branch_id' => $branchA->id,
            'name' => 'Es Kopi Susu Nabe A',
            'price' => 22000,
            'is_available' => true,
        ]);

        $unavailableBranchA = Menu::factory()->create([
            'branch_id' => $branchA->id,
            'name' => 'Matcha Habis A',
            'price' => 25000,
            'is_available' => false,
        ]);

        $menuBranchB = Menu::factory()->create([
            'branch_id' => $branchB->id,
            'name' => 'Kopi Khusus Cabang B',
            'price' => 28000,
            'is_available' => true,
        ]);

        $response = $this->get(route('reservation.create', ['branch' => $branchA->id]));

        $response->assertOk();
        $response->assertSee($availableBranchA->name);
        $response->assertSee('name="preorder_items['.$availableBranchA->id.']"', false);
        $response->assertDontSee('name="preorder_items['.$unavailableBranchA->id.']"', false);
        $response->assertDontSee('name="preorder_items['.$menuBranchB->id.']"', false);
    }

    public function test_store_calculates_subtotals_and_total_in_backend_and_persists_preorder_items(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();

        $coffee = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Nabe Signature Latte',
            'price' => 24000,
            'is_available' => true,
        ]);

        $meal = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Nasi Goreng Nabe',
            'price' => 35000,
            'is_available' => true,
        ]);

        $unused = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Kentang Goreng',
            'price' => 18000,
            'is_available' => true,
        ]);

        $response = $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 4,
            'preorder_pathway' => 'preorder',
            'preorder_items' => [
                $coffee->id => 2,
                $meal->id => 3,
                $unused->id => 0,
            ],
            // Nilai harga palsu dari client harus diabaikan oleh backend
            'preorder_total' => 1000,
            'customer_name' => 'Ariq Fairuza',
            'customer_phone' => '081234567890',
            'customer_email' => 'ariq@example.com',
            'payment_scheme' => 'dp',
        ]);

        $response->assertRedirect(route('reservation.create', ['step' => 6]));
        $response->assertSessionHas('reservation_ticket');

        $reservation = Reservation::query()->with('items.menu')->firstOrFail();
        $this->assertSame(ReservationStatus::Pending, $reservation->status);
        $this->assertCount(2, $reservation->items);

        $this->assertDatabaseHas('reservation_items', [
            'reservation_id' => $reservation->id,
            'menu_id' => $coffee->id,
            'quantity' => 2,
            'unit_price' => 24000,
            'subtotal' => 48000,
        ]);

        $this->assertDatabaseHas('reservation_items', [
            'reservation_id' => $reservation->id,
            'menu_id' => $meal->id,
            'quantity' => 3,
            'unit_price' => 35000,
            'subtotal' => 105000,
        ]);

        $this->assertDatabaseMissing('reservation_items', [
            'reservation_id' => $reservation->id,
            'menu_id' => $unused->id,
        ]);

        // Total = (2 * 24000) + (3 * 35000) = 153000
        $this->assertSame(153000, $reservation->preorderTotal());
        $this->assertTrue($coffee->reservationItems()->where('reservation_id', $reservation->id)->exists());

        $ticket = session('reservation_ticket');
        $this->assertSame(153000, $ticket['preorder_total']);
        $this->assertSame(5, $ticket['preorder_item_count']);
        $this->assertCount(2, $ticket['preorder_items']);

        $ticketPage = $this->get(route('reservation.create', ['step' => 6]));
        $ticketPage->assertOk();
        $ticketPage->assertSee('Ringkasan Pre-Order Menu');
        $ticketPage->assertSee('Nabe Signature Latte');
        $ticketPage->assertSee('Rp48.000');
        $ticketPage->assertSee('Nasi Goreng Nabe');
        $ticketPage->assertSee('Rp105.000');
        $ticketPage->assertSee('Total Pre-Order');
        $ticketPage->assertSee('Rp153.000');
        $ticketPage->assertSee('Hubungi Admin via WhatsApp');
        $ticketPage->assertSee('https://wa.me/6281234567890?text=', false);
        $ticketPage->assertSee(rawurlencode('Total pre-order: Rp153.000'), false);
    }

    /** @return array<string, mixed> */
    private function sizedPayload(Branch $branch, string $date, array $items): array
    {
        return [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 2,
            'preorder_pathway' => 'preorder',
            'preorder_items' => $items,
            'customer_name' => 'Pelanggan Uji',
            'customer_phone' => '081234567899',
            'customer_email' => 'uji@example.com',
            'payment_scheme' => 'dp',
        ];
    }

    public function test_customer_can_order_several_sizes_of_one_menu_at_their_own_price(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();
        $mocha = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Cafe Mocha',
            // Harga menu sudah dinaikkan admin, tag variannya belum: pilihan pertama ikut harga menu.
            'price' => 25000,
            'tags' => ['Varian: Hot/Ice R 24000 / 26000; Ice L 32000'],
        ]);

        $response = $this->post(route('reservation.store'), $this->sizedPayload($branch, $date, [
            "{$mocha->id}:Hot" => 1,
            "{$mocha->id}:Ice" => 0,
            "{$mocha->id}:Ice Large" => 2,
        ]))->assertSessionHasNoErrors();

        $reservation = Reservation::query()->with('items.menu')->sole();
        $this->assertSame(
            [['Hot', 1, 25000, 25000], ['Ice Large', 2, 32000, 64000]],
            $reservation->items->map(fn (ReservationItem $item): array => [$item->variant, $item->quantity, $item->unit_price, $item->subtotal])->all(),
        );
        $this->assertSame(89000, (int) $reservation->payment->total_amount);

        $this->followRedirects($response)->assertSee('Cafe Mocha, Ice Large');
        $message = app(PaymentService::class)->whatsappUrl($reservation);
        $this->assertStringContainsString('Cafe Mocha, Ice Large x2', rawurldecode((string) $message));

        $owner = User::factory()->owner()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->actingAs($owner)->withSession(['two_factor.passed' => true])->get(route('admin.reservations.show', $reservation))->assertSee('Cafe Mocha, Ice Large');
    }

    public function test_store_rejects_unknown_menu_size(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();
        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'price' => 20000, 'tags' => ['Varian: R 20000 / L 24000']]);

        $this->post(route('reservation.store'), $this->sizedPayload($branch, $date, ["{$menu->id}:Jumbo" => 1]))
            ->assertSessionHasErrors('preorder_items');
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_chosen_sizes_are_kept_when_the_form_returns_with_errors(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();
        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'price' => 20000, 'tags' => ['Varian: R 20000 / L 24000']]);
        $payload = $this->sizedPayload($branch, $date, ["{$menu->id}:Large" => 3]);
        $payload['customer_phone'] = 'salah';

        $url = route('reservation.create', ['branch' => $branch->id]);
        $this->from($url)->followingRedirects()->post(route('reservation.store'), $payload)
            ->assertSee('name="preorder_items['.$menu->id.':Large]" value="3"', false)
            ->assertSee('Rp72.000');
    }

    public function test_store_rejects_menu_from_different_branch(): void
    {
        [$branchA, , $date] = $this->createBranchAndSlot('Cabang A');
        [$branchB] = $this->createBranchAndSlot('Cabang B');

        $otherBranchMenu = Menu::factory()->create([
            'branch_id' => $branchB->id,
            'name' => 'Menu Cabang Sebelah',
            'price' => 25000,
            'is_available' => true,
        ]);

        $response = $this->from(route('reservation.create'))
            ->post(route('reservation.store'), [
                'branch_id' => $branchA->id,
                'reservation_date' => $date,
                'reservation_time' => '11:00',
                'guests' => 2,
                'preorder_pathway' => 'preorder',
                'preorder_items' => [
                    $otherBranchMenu->id => 2,
                ],
                'customer_name' => 'Ariq Fairuza',
                'customer_phone' => '081234567890',
                'customer_email' => 'ariq@example.com',
                'payment_scheme' => 'dp',
            ]);

        $response->assertRedirect(route('reservation.create'));
        $response->assertSessionHasErrors('preorder_items');

        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('reservation_items', 0);
    }

    public function test_store_rejects_unavailable_menu(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();

        $unavailableMenu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Croissant Habis',
            'price' => 27000,
            'is_available' => false,
        ]);

        $response = $this->from(route('reservation.create'))
            ->post(route('reservation.store'), [
                'branch_id' => $branch->id,
                'reservation_date' => $date,
                'reservation_time' => '11:00',
                'guests' => 2,
                'preorder_pathway' => 'preorder',
                'preorder_items' => [
                    $unavailableMenu->id => 1,
                ],
                'customer_name' => 'Ariq Fairuza',
                'customer_phone' => '081234567890',
                'customer_email' => 'ariq@example.com',
                'payment_scheme' => 'dp',
            ]);

        $response->assertRedirect(route('reservation.create'));
        $response->assertSessionHasErrors('preorder_items');

        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('reservation_items', 0);
    }

    public function test_store_rejects_invalid_preorder_quantity(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();

        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Americano',
            'price' => 20000,
            'is_available' => true,
        ]);

        $response = $this->from(route('reservation.create'))
            ->post(route('reservation.store'), [
                'branch_id' => $branch->id,
                'reservation_date' => $date,
                'reservation_time' => '11:00',
                'guests' => 2,
                'preorder_pathway' => 'preorder',
                'preorder_items' => [
                    $menu->id => -3,
                ],
                'customer_name' => 'Ariq Fairuza',
                'customer_phone' => '081234567890',
                'customer_email' => 'ariq@example.com',
                'payment_scheme' => 'dp',
            ]);

        $response->assertRedirect(route('reservation.create'));
        $response->assertSessionHasErrors('preorder_items');
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_outlet_pathway_does_not_persist_preorder_items(): void
    {
        [$branch, , $date] = $this->createBranchAndSlot();

        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Cappuccino',
            'price' => 25000,
            'is_available' => true,
        ]);

        $response = $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 2,
            'preorder_pathway' => 'outlet',
            'preorder_items' => [
                $menu->id => 2,
            ],
            'customer_name' => 'Ariq Fairuza',
            'customer_phone' => '081234567890',
            'customer_email' => 'ariq@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $response->assertRedirect(route('reservation.create', ['step' => 6]));
        $this->assertSame(0, ReservationItem::query()->count());
        $this->assertSame(0, session('reservation_ticket')['preorder_total']);
    }
}
