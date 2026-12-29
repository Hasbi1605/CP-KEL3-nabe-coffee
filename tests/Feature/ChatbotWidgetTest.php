<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\JobOpening;
use App\Models\Menu;
use App\Models\Promotion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ChatbotWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ai.url' => null]);
    }

    public function test_public_pages_render_chatbot_widget_with_branches_from_database(): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);

        $homeResponse = $this->get('/');
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('data-chatbot-widget', false);
        $homeResponse->assertSee('id="nabe-chatbot-launcher"', false);
        $homeResponse->assertSee('id="nabe-chatbot-panel"', false);
        $homeResponse->assertSee('Hai, Nabe di sini!');
        $homeResponse->assertSee('Nabe Buddy');
        $homeResponse->assertSee('Rekomendasi menu');
        $homeResponse->assertSee('Promo hari ini');
        $homeResponse->assertSee('Nabe Coffee Kusumanegara');
        $homeResponse->assertSee('Nabe Coffee Demangan');
        $homeResponse->assertSee('Nabe Buddy sedang menyiapkan jawaban');
        $homeResponse->assertDontSee('6281234567890');

        $menuResponse = $this->get('/menu');
        $menuResponse->assertStatus(200);
        $menuResponse->assertSee('data-chatbot-widget', false);
        $menuResponse->assertSee('Hai, Nabe di sini!');
    }

    public function test_login_page_does_not_render_public_chatbot_widget(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertDontSee('data-chatbot-widget', false);
    }

    public function test_chatbot_endpoint_validates_message_and_branch_id(): void
    {
        $response = $this->postJson('/chatbot/message', [
            'message' => '',
            'branch_id' => 9999,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['message', 'branch_id']);
    }

    public function test_chatbot_returns_at_most_three_best_menus_from_database(): void
    {
        $kusuma = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);
        $demangan = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);

        Menu::factory()->create([
            'branch_id' => $kusuma->id,
            'name' => 'Eskopsu Lait',
            'category' => 'coffee',
            'price' => 18000,
            'is_best_seller' => true,
            'is_available' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $kusuma->id,
            'name' => 'Matcha Latte',
            'category' => 'non_coffee',
            'price' => 24000,
            'is_best_seller' => true,
            'is_available' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $kusuma->id,
            'name' => 'Butter Croissant',
            'category' => 'snack',
            'price' => 22000,
            'is_best_seller' => false,
            'is_available' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $kusuma->id,
            'name' => 'Nasi Goreng Nabe',
            'category' => 'heavy_meal',
            'price' => 32000,
            'is_best_seller' => false,
            'is_available' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $demangan->id,
            'name' => 'Cold Brew Demangan',
            'category' => 'coffee',
            'price' => 23000,
            'is_best_seller' => true,
            'is_available' => true,
        ]);

        Promotion::factory()->create([
            'branch_id' => $kusuma->id,
            'title' => 'Pagi Hemat Kusuma',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        $response = $this->postJson('/chatbot/message', [
            'message' => 'Rekomendasi menu',
            'branch_id' => $kusuma->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('intent', 'rekomendasi_menu')
            ->assertJsonPath('empty', false)
            ->assertJsonCount(3, 'items');

        $titles = collect($response->json('items'))->pluck('title')->all();
        $this->assertContains('Eskopsu Lait', $titles);
        $this->assertContains('Matcha Latte', $titles);
        $this->assertNotContains('Cold Brew Demangan', $titles);
    }

    public function test_chatbot_returns_empty_state_in_indonesian_when_no_menus_or_promos_exist(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);

        $menuResponse = $this->postJson('/chatbot/message', [
            'message' => 'Rekomendasi menu',
            'branch_id' => $branch->id,
        ]);

        $menuResponse->assertStatus(200)
            ->assertJsonPath('intent', 'rekomendasi_menu')
            ->assertJsonPath('empty', true)
            ->assertJsonCount(0, 'items');

        $promoResponse = $this->postJson('/chatbot/message', [
            'message' => 'Promo hari ini',
            'branch_id' => $branch->id,
        ]);

        $promoResponse->assertStatus(200)
            ->assertJsonPath('intent', 'tanya_promo')
            ->assertJsonPath('empty', true)
            ->assertJsonCount(0, 'items');
    }

    public function test_menu_recommendations_only_label_menus_in_the_promotion(): void
    {
        [$soragan, $demangan] = Branch::factory()->count(2)->create();
        foreach (['Eskopsu Nabe' => 'coffee', 'Croffle' => 'snack', 'Matcha' => 'non_coffee'] as $name => $category) {
            Menu::factory()->create(['branch_id' => $soragan->id, 'name' => $name, 'category' => $category, 'is_available' => true]);
        }
        Menu::factory()->create(['branch_id' => $demangan->id, 'name' => 'Croffle', 'category' => 'snack', 'is_available' => true]);
        $period = ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()];
        $bundle = Promotion::factory()->create([
            ...$period,
            'kind' => 'bundle',
            'branch_id' => $soragan->id,
            'price' => 38000,
            'items' => [
                ['name' => 'Eskopsu Nabe', 'variant' => 'Regular', 'quantity' => 1],
                ['name' => 'Croffle', 'variant' => '', 'quantity' => 1],
            ],
        ]);
        // Pengumuman tidak menunjuk menu tertentu.
        Promotion::factory()->create([...$period, 'branch_id' => null]);

        $labelled = fn (Branch $branch): array => collect($this->postJson('/chatbot/message', [
            'message' => 'Rekomendasi menu',
            'branch_id' => $branch->id,
        ])->assertOk()->json('items'))
            ->filter(fn (array $item): bool => in_array('Promo', $item['badges'], true))
            ->pluck('title')->sort()->values()->all();

        $this->assertSame(['Croffle', 'Eskopsu Nabe'], $labelled($soragan));
        $this->assertSame([], $labelled($demangan));

        $bundle->update(['kind' => 'discount', 'branch_id' => null, 'discount_type' => 'percent', 'discount_value' => 10, 'applies_to' => 'snack', 'items' => null]);
        $this->assertSame(['Croffle'], $labelled($soragan));
        $this->assertSame(['Croffle'], $labelled($demangan));
    }

    public function test_chatbot_shows_branch_promotions_when_all_branches_selected(): void
    {
        [$soragan, $demangan] = Branch::factory()->count(2)->create();
        Promotion::factory()->create([
            'title' => 'Paket Soragan',
            'branch_id' => $soragan->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        $ask = fn (?int $branchId) => $this->postJson('/chatbot/message', ['message' => 'Promo hari ini', 'branch_id' => $branchId])->assertOk();

        $ask(null)->assertJsonPath('empty', false)
            ->assertJsonPath('items.0.title', 'Paket Soragan')
            ->assertJsonPath('items.0.meta', fn (string $meta): bool => str_starts_with($meta, $soragan->name));
        $ask($soragan->id)->assertJsonPath('items.0.title', 'Paket Soragan');
        $ask($demangan->id)->assertJsonPath('empty', true);
    }

    public function test_chatbot_returns_active_promotions_branch_hours_and_guides(): void
    {
        $branch = Branch::factory()->create([
            'name' => 'Nabe Coffee Batikan (THE PADEL)',
            'address' => 'Jl. Batikan No.9, Yogyakarta',
            'opens_at' => '09:00:00',
            'closes_at' => '22:00:00',
        ]);

        Promotion::factory()->create([
            'branch_id' => $branch->id,
            'title' => 'Padel Coffee Bundle',
            'terms' => 'Berlaku pukul 09.00–12.00 WIB',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(2),
        ]);

        $this->postJson('/chatbot/message', [
            'message' => 'Promo hari ini',
            'branch_id' => $branch->id,
        ])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'tanya_promo')
            ->assertJsonPath('empty', false)
            ->assertJsonPath('items.0.title', 'Padel Coffee Bundle');

        $this->postJson('/chatbot/message', [
            'message' => 'Jam & lokasi',
            'branch_id' => $branch->id,
        ])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'tanya_lokasi')
            ->assertJsonPath('items.0.title', 'Nabe Coffee Batikan (THE PADEL)')
            ->assertSee('09.00', false);

        $this->postJson('/chatbot/message', ['message' => 'Cara reservasi'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'reservasi_baru');

        $this->postJson('/chatbot/message', ['message' => 'Cek status'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'cek_reservasi');

        $this->postJson('/chatbot/message', ['message' => 'Pertanyaan acak tidak dikenal'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'fallback')
            ->assertJsonPath('source', 'fallback');
    }

    public function test_chatbot_integrates_with_fastapi_infer_contract_and_falls_back_when_unavailable(): void
    {
        $demangan = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        Menu::factory()->create([
            'branch_id' => $demangan->id,
            'name' => 'Americano Demangan',
            'category' => 'coffee',
            'price' => 20000,
            'is_best_seller' => true,
            'is_available' => true,
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:5000']);

        Http::fake([
            'http://127.0.0.1:5000/infer' => Http::sequence()
                ->push([
                    'intent' => 'rekomendasi_menu',
                    'confidence' => 0.87,
                    'is_fallback' => false,
                    'entities' => [
                        'cabang' => 'demangan',
                        'tanggal' => null,
                        'jam' => null,
                        'jumlah_orang' => null,
                    ],
                ], 200)
                ->push([
                    'intent' => 'fallback',
                    'confidence' => 0.14,
                    'is_fallback' => true,
                    'entities' => [
                        'cabang' => null,
                        'tanggal' => null,
                        'jam' => null,
                        'jumlah_orang' => null,
                    ],
                ], 200)
                ->push([], 500),
        ]);

        $this->postJson('/chatbot/message', [
            'message' => 'Boleh minta saran kopi enak di Demangan?',
        ])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'rekomendasi_menu')
            ->assertJsonPath('source', 'ai_service')
            ->assertJsonPath('ai_ready', true)
            ->assertJsonPath('items.0.title', 'Americano Demangan');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:5000/infer'
            && $request['text'] === 'Boleh minta saran kopi enak di Demangan?'
        );

        $this->postJson('/chatbot/message', [
            'message' => 'Kalimat yang tidak dipahami AI',
        ])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'fallback')
            ->assertJsonPath('source', 'ai_service')
            ->assertJsonPath('ai_ready', true);

        $this->postJson('/chatbot/message', [
            'message' => 'Rekomendasi menu dong',
            'branch_id' => $demangan->id,
        ])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'rekomendasi_menu')
            ->assertJsonPath('source', 'laravel_fallback')
            ->assertJsonPath('ai_ready', false)
            ->assertJsonPath('items.0.title', 'Americano Demangan');
    }

    public function test_laravel_fallback_understands_short_everyday_menu_words(): void
    {
        foreach (['minum', 'mau makan', 'ngopi yuk', 'eskopsu', 'lagi laper'] as $message) {
            $this->postJson('/chatbot/message', ['message' => $message])
                ->assertStatus(200)
                ->assertJsonPath('intent', 'tanya_menu')
                ->assertJsonPath('source', 'laravel_fallback');
        }

        // Kata kunci reservasi tetap didahulukan walau kalimatnya memuat "makan".
        $this->postJson('/chatbot/message', ['message' => 'reservasi buat makan malam besok'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'reservasi_baru');
    }

    public function test_chatbot_links_to_singular_reservation_routes_when_registered(): void
    {
        Route::get('/reservasi', fn () => 'ok')->name('reservation.create');
        Route::get('/status', fn () => 'ok')->name('reservation.status');
        app('router')->getRoutes()->refreshNameLookups();

        $this->postJson('/chatbot/message', ['message' => 'Cara reservasi'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'reservasi_baru')
            ->assertJsonPath('actions.0.url', route('reservation.create'));

        $this->postJson('/chatbot/message', ['message' => 'Cek status'])
            ->assertStatus(200)
            ->assertJsonPath('intent', 'cek_reservasi')
            ->assertJsonPath('actions.0.url', route('reservation.status'));
    }

    public function test_chatbot_fixes_reschedule_intent_dedupes_menus_uses_branch_param_and_formats_midnight(): void
    {
        $b1 = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara', 'opens_at' => '07:00:00', 'closes_at' => '23:59:59']);
        $b2 = Branch::factory()->create(['name' => 'Nabe Coffee Demangan', 'opens_at' => '07:00:00', 'closes_at' => '23:59:59']);
        $b3 = Branch::factory()->create(['name' => 'Nabe Coffee Batikan', 'opens_at' => '09:00:00', 'closes_at' => '22:00:00']);
        $b4 = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'opens_at' => '07:00:00', 'closes_at' => '23:59:59']);

        // Nama menu sama di 4 cabang -> rekomendasi tidak boleh menduplikasi nama menu sama 3x.
        foreach ([$b1, $b2, $b3, $b4] as $branch) {
            Menu::factory()->create(['branch_id' => $branch->id, 'name' => 'Aci Agemono', 'category' => 'snack', 'is_best_seller' => true]);
            Menu::factory()->create(['branch_id' => $branch->id, 'name' => 'Matcha Latte', 'category' => 'non_coffee', 'is_best_seller' => false]);
            Menu::factory()->create(['branch_id' => $branch->id, 'name' => 'Ramu', 'category' => 'coffee', 'is_best_seller' => false]);
        }

        // 1. Rekomendasi semua cabang -> 3 menu unik, tidak duplikat.
        $rec = $this->postJson('/chatbot/message', ['message' => 'Rekomendasi menu'])->assertOk();
        $titles = collect($rec->json('items'))->pluck('title')->all();
        $this->assertCount(3, array_unique($titles));

        // 2. Jam & lokasi mengembalikan semua 4 cabang termasuk Soragan & format 00.00 WIB.
        $loc = $this->postJson('/chatbot/message', ['message' => 'Jam & lokasi'])->assertOk();
        $loc->assertJsonCount(4, 'items');
        $this->assertStringContainsString('Soragan', json_encode($loc->json('items')));
        $this->assertStringContainsString('00.00 WIB', json_encode($loc->json('items')));
        $this->assertStringNotContainsString('23.59', json_encode($loc->json('items')));

        // 3. Intent ubah jadwal / batal / kode NABE- diarahkan ke cek status, bukan reservasi_baru.
        $this->postJson('/chatbot/message', ['message' => 'Mau ubah jadwal reservasi saya'])
            ->assertOk()
            ->assertJsonPath('intent', 'cek_reservasi');
        $this->postJson('/chatbot/message', ['message' => 'Mau ganti tanggal reservasi saya'])
            ->assertOk()
            ->assertJsonPath('intent', 'cek_reservasi');
        $this->postJson('/chatbot/message', ['message' => 'Tolong batalkan reservasi saya'])
            ->assertOk()
            ->assertJsonPath('intent', 'cek_reservasi');
        $this->postJson('/chatbot/message', ['message' => 'NABE-20261208-0001'])
            ->assertOk()
            ->assertJsonPath('intent', 'cek_reservasi');

        // 4. Reservasi baru memakai parameter ?branch= bukan ?branch_id=.
        $res = $this->postJson('/chatbot/message', [
            'message' => 'Mau booking meja',
            'branch_id' => $b2->id,
        ])->assertOk();
        $this->assertStringContainsString('branch='.$b2->id, (string) $res->json('actions.0.url'));
        $this->assertStringNotContainsString('branch_id=', (string) $res->json('actions.0.url'));

        // 5. Tanya menu menghitung jumlah menu unik (3, bukan 12).
        $overview = $this->postJson('/chatbot/message', ['message' => 'Ada menu apa saja?'])->assertOk();
        $this->assertStringContainsString('3 menu aktif unik', (string) $overview->json('reply'));
    }

    public function test_chatbot_answers_careers_proposals_and_cheapest_menus(): void
    {
        $batikan = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        Menu::factory()->create(['branch_id' => $batikan->id, 'name' => 'Teh Tawar', 'price' => 8000, 'is_available' => true]);
        Menu::factory()->create(['branch_id' => Branch::factory()->create()->id, 'name' => 'Air Putih', 'price' => 5000, 'is_available' => true]);
        JobOpening::factory()->create(['title' => 'Barista Pagi']);
        $ask = fn (string $message) => $this->postJson('/chatbot/message', ['message' => $message])->assertOk();

        $ask('lowongan kerja ada?')->assertJsonPath('intent', 'tanya_karier')->assertJsonPath('items.0.title', 'Barista Pagi');
        $ask('mau ajukan proposal acara kampus')->assertJsonPath('intent', 'tanya_kerja_sama')->assertJsonPath('actions.0.url', route('proposal.create'));
        $ask('menu termurah')->assertJsonPath('items.0.title', 'Air Putih');
        $ask('menu termurah di batikan')->assertJsonPath('items.0.title', 'Teh Tawar');
        $ask('cek status lamaran')->assertJsonPath('intent', 'cek_reservasi');
    }
}
