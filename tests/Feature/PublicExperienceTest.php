<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_only_preselects_explicit_or_exclusive_branches(): void
    {
        $first = Branch::factory()->create(['name' => 'Kusumanegara']);
        $second = Branch::factory()->create(['name' => 'Soragan']);
        foreach ([$first, $second] as $branch) {
            Menu::factory()->create([
                'branch_id' => $branch->id, 'category' => 'coffee', 'name' => 'Affogato',
                'price' => $branch->is($first) ? 20000 : 25000,
                'tags' => $branch->is($first) ? ['Espresso'] : [],
            ]);
        }
        Menu::factory()->create(['branch_id' => $second->id, 'name' => 'Croffle']);

        foreach (['search=Affogato', 'search=Espresso', 'max_price=20000&category=coffee&search=Affogato'] as $filter) {
            $this->get('/menu?'.$filter)->assertOk()
                ->assertSee('data-branch-id=""', false)
                ->assertSee('data-branches="Kusumanegara · Soragan"', false)
                ->assertSee('aria-labelledby="menu-modal-name"', false);
        }
        $this->get('/menu?branch_id='.$first->id)->assertOk()
            ->assertSee('data-branch-id="'.$first->id.'"', false);

        $this->get('/menu?search=Croffle', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('data-branch-id="'.$second->id.'"', false)
            ->assertDontSee('Affogato')->assertDontSee('<header', false);
    }

    public function test_home_shows_only_available_signature_drinks_with_current_minimum_price(): void
    {
        $this->seed(BranchSeeder::class);
        $branches = Branch::orderBy('id')->get();
        foreach ([23500, 21200, 9900] as $index => $price) {
            Menu::factory()->create([
                'name' => 'Eskopsu Honey', 'category' => 'coffee', 'branch_id' => $branches[$index]->id,
                'price' => $price, 'is_available' => $index !== 2,
            ]);
        }
        $response = $this->get('/')->assertOk()
            ->assertSee('Mulai Rp21.200')->assertSee('id="signature"', false)
            ->assertSee('images/signature/eskopsu-honey.webp')
            ->assertDontSee('images/signature/eskopsu-nabe.webp')
            ->assertSee('id="gallery-viewer"', false)
            ->assertSee('images/branches/demangan-day.jpg')
            ->assertSee('data-day-switch', false);

        $this->assertSame(4, substr_count($response->getContent(), 'id="branch-panel-'));
        $this->assertSame(4, substr_count($response->getContent(), 'title="Peta Google Maps'));
        $this->assertSame(10, substr_count($response->getContent(), 'data-photo='));
    }

    public function test_hero_day_follows_the_operating_hours_of_the_photographed_branch(): void
    {
        // Tanpa cabang, beranda tetap tampil dengan jam bawaan.
        $this->get('/')->assertOk()->assertSee('data-opens="420" data-closes="1440"', false);

        $branch = Branch::factory()->create(['opens_at' => '07:00:00', 'closes_at' => '23:59:59']);
        $this->get('/')->assertSee('data-opens="420" data-closes="1440"', false);

        // Tutup lewat tengah malam tidak boleh membuat waktunya mundur.
        $branch->update(['opens_at' => '09:30:00', 'closes_at' => '01:00:00']);
        $this->get('/')->assertSee('data-opens="570" data-closes="1500"', false)->assertSee('09.30');
    }

    public function test_preorder_uses_full_size_touch_controls_and_catalog_variants(): void
    {
        $menu = Menu::factory()->create([
            'price' => 20000,
            'tags' => ['Varian: R 20000 / L 24000'],
            'photo' => 'images/menu-drive/affogato.jpg',
        ]);

        $response = $this->get(route('reservation.create', ['branch' => $menu->branch_id]))
            ->assertOk()
            ->assertSeeInOrder(['Regular', 'Rp20.000', 'Large', 'Rp24.000'])
            ->assertDontSee('Pilihan varian')
            ->assertSee('menu.price_options', false)
            ->assertSee('stepHeading', false);

        foreach (['minus', 'plus'] as $action) {
            $this->assertMatchesRegularExpression(
                '/data-qty-'.$action.'="'.$menu->id.':Large"[^>]+class="size-11 /',
                $response->getContent()
            );
        }
        $this->assertSame(2, substr_count($response->getContent(), 'bg-white object-contain p-1 shrink-0'));
    }

    public function test_promotion_controls_are_only_rendered_for_three_or_more_offers(): void
    {
        for ($count = 1; $count <= 3; $count++) {
            Promotion::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);
            $response = $this->get('/')->assertOk();
            $this->assertSame($count === 3 ? 2 : 0, substr_count($response->getContent(), 'data-promo-offset='));
            // Semua promo tampil, hanya yang pertama terbuka.
            $this->assertSame($count, substr_count($response->getContent(), 'data-promo class='));
            $this->assertSame(1, substr_count($response->getContent(), 'promo-panel is-open'));
        }
    }
}
