<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Menu;
use App\Services\Ai\MenuForecastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiForecastTest extends TestCase
{
    use RefreshDatabase;

    private function forecastResponse(array $ranking, bool $coldStart = false): array
    {
        return [
            'branch_id' => 1,
            'cold_start' => $coldStart,
            'method' => 'moving_average+exponential_smoothing',
            'horizon_days' => 7,
            'ranking' => $ranking,
        ];
    }

    public function test_cold_start_fallback_when_ai_service_is_down(): void
    {
        $branch = Branch::factory()->create();
        $bestSeller = Menu::factory()->create([
            'branch_id' => $branch->id,
            'is_best_seller' => true,
            'is_available' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'is_best_seller' => false,
            'is_available' => true,
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:59999']);
        $result = app(MenuForecastService::class)->rankingForBranch($branch);

        $this->assertTrue($result['cold_start']);
        $this->assertSame('laravel_fallback', $result['source']);
        $this->assertSame('admin_best_seller', $result['method']);
        $this->assertSame($bestSeller->id, $result['ranking'][0]['menu_id']);
        $this->assertSame('Terlaris', $result['ranking'][0]['label']);
        $this->assertNull($result['ranking'][0]['score']);
    }

    public function test_uses_ai_service_response_when_available(): void
    {
        $branch = Branch::factory()->create();
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'is_best_seller' => false,
            'is_available' => true,
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/forecast' => Http::response($this->forecastResponse([
                [
                    'rank' => 1,
                    'menu_id' => $menu->id,
                    'score' => 12.5,
                    'forecast_next_period' => 87.5,
                    'is_best_seller' => false,
                    'label' => 'Terlaris',
                    'suggested_stock' => 97,
                ],
            ]), 200),
        ]);

        $result = app(MenuForecastService::class)->rankingForBranch($branch);

        $this->assertFalse($result['cold_start']);
        $this->assertSame('ai_service', $result['source']);
        $this->assertSame($menu->id, $result['ranking'][0]['menu_id']);
        $this->assertSame(12.5, $result['ranking'][0]['score']);
        $this->assertSame(97, $result['ranking'][0]['suggested_stock']);
    }

    public function test_payload_to_ai_service_contains_no_personal_data(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'is_best_seller' => true,
            'is_available' => true,
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/forecast' => Http::response($this->forecastResponse([], true), 200),
        ]);

        app(MenuForecastService::class)->rankingForBranch($branch);

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $payload['branch_id'] === 1
                && $payload['history'] === []
                && ! str_contains(json_encode($payload), '628')
                && ! isset($payload['name'], $payload['phone'], $payload['email']);
        });
    }

    public function test_empty_menus_return_empty_ranking_without_error(): void
    {
        $branch = Branch::factory()->create();

        config(['services.ai.url' => 'http://127.0.0.1:59999']);
        $result = app(MenuForecastService::class)->rankingForBranch($branch);

        $this->assertTrue($result['cold_start']);
        $this->assertSame([], $result['ranking']);
    }

    public function test_forecast_command_prints_ranking_json(): void
    {
        $branch = Branch::factory()->create();
        Menu::factory()->create([
            'branch_id' => $branch->id,
            'is_best_seller' => true,
            'is_available' => true,
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:59999']);

        // Artisan::call dipakai di sini (bukan $this->artisan) agar output JSON
        // utuh bisa dibaca dan di-decode — expectsOutputToContain hanya
        // mencocokkan satu pemanggilan doWrite per ekspektasi.
        $code = Artisan::call('ai:forecast', ['--branch' => $branch->id]);

        $this->assertSame(0, $code);

        $decoded = json_decode(Artisan::output(), true);

        $this->assertSame(1, $decoded[0]['branch_id']);
        $this->assertTrue($decoded[0]['cold_start']);
        $this->assertSame('laravel_fallback', $decoded[0]['source']);
        $this->assertSame('Terlaris', $decoded[0]['ranking'][0]['label']);
    }

    public function test_forecast_command_fails_for_unknown_branch(): void
    {
        $this->artisan('ai:forecast', ['--branch' => 999])
            ->assertFailed()
            ->expectsOutputToContain('Cabang tidak ditemukan.');
    }
}
