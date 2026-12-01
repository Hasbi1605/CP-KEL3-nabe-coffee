<?php

namespace App\Services\Ai;

use App\Models\Branch;
use App\Models\Menu;
use Illuminate\Support\Collection;

/**
 * Ranking menu terbaik per cabang lewat service AI FastAPI (tugas 6.3).
 *
 * Laravel mengirim menu cabang + histori agregat (anonim) ke POST /forecast
 * dan menormalisasi hasilnya untuk dashboard 6.4 / chatbot 6.2. Bila service
 * tidak tersedia, dipakai fallback cold start lokal: label Terlaris dari
 * input admin (menus.is_best_seller, PRD §6).
 *
 * @return array{
 *     branch_id: int,
 *     cold_start: bool,
 *     method: string,
 *     horizon_days: int,
 *     source: string,
 *     ranking: array<int, array{
 *         rank: int,
 *         menu_id: int,
 *         score: float|null,
 *         forecast_next_period: float|null,
 *         is_best_seller: bool,
 *         label: string|null,
 *         suggested_stock: int|null,
 *     }>
 * }
 */
class MenuForecastService
{
    public function __construct(private readonly AiServiceClient $client) {}

    public function rankingForBranch(Branch $branch, int $horizonDays = 7): array
    {
        $horizonDays = max(1, min(30, $horizonDays));

        $menus = Menu::query()
            ->where('branch_id', $branch->id)
            ->where('is_available', true)
            ->orderByDesc('is_best_seller')
            ->orderBy('id')
            ->get();

        $payload = [
            'branch_id' => $branch->id,
            'horizon_days' => $horizonDays,
            'menus' => $menus->map(fn (Menu $menu) => [
                'menu_id' => $menu->id,
                'is_best_seller' => (bool) $menu->is_best_seller,
            ])->values()->all(),
            'history' => $this->historyForBranch($branch),
        ];

        $response = $this->client->post('/forecast', $payload);

        if (is_array($response) && isset($response['ranking']) && is_array($response['ranking'])) {
            return $this->normalize($branch, $horizonDays, $response, 'ai_service');
        }

        return $this->coldStartFallback($branch, $horizonDays, $menus);
    }

    /**
     * Histori order harian per menu (untuk POST /forecast).
     *
     * Hari ini selalu kosong: tabel `reservation_items` (pre-order, tugas 5.1)
     * belum ada di `main`, jadi tidak ada histori order per menu yang bisa
     * diagregasi. Saat 5.1 mendarat, isi method ini dengan agregasi
     * SUM(quantity) per menu per tanggal dari reservation_items yang
     * terhubung ke reservasi cabang ini.
     *
     * @return array<int, array{menu_id: int, date: string, quantity: int}>
     */
    public function historyForBranch(Branch $branch): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  Collection<int, Menu>  $menus
     * @return array<string, mixed>
     */
    private function normalize(Branch $branch, int $horizonDays, array $response, string $source): array
    {
        $ranking = [];
        foreach (array_slice($response['ranking'], 0, 5) as $index => $item) {
            if (! is_array($item) || ! isset($item['menu_id'])) {
                continue;
            }
            $ranking[] = [
                'rank' => (int) ($item['rank'] ?? $index + 1),
                'menu_id' => (int) $item['menu_id'],
                'score' => isset($item['score']) && is_numeric($item['score']) ? (float) $item['score'] : null,
                'forecast_next_period' => isset($item['forecast_next_period']) && is_numeric($item['forecast_next_period'])
                    ? (float) $item['forecast_next_period']
                    : null,
                'is_best_seller' => (bool) ($item['is_best_seller'] ?? false),
                'label' => is_string($item['label'] ?? null) ? $item['label'] : null,
                'suggested_stock' => isset($item['suggested_stock']) && is_numeric($item['suggested_stock'])
                    ? (int) $item['suggested_stock']
                    : null,
            ];
        }

        return [
            'branch_id' => $branch->id,
            'cold_start' => (bool) ($response['cold_start'] ?? empty($ranking)),
            'method' => is_string($response['method'] ?? null) ? $response['method'] : 'moving_average+exponential_smoothing',
            'horizon_days' => $horizonDays,
            'source' => $source,
            'ranking' => $ranking,
        ];
    }

    /**
     * @param  Collection<int, Menu>  $menus
     * @return array<string, mixed>
     */
    private function coldStartFallback(Branch $branch, int $horizonDays, $menus): array
    {
        $ranking = [];
        foreach ($menus->take(5) as $index => $menu) {
            $ranking[] = [
                'rank' => $index + 1,
                'menu_id' => $menu->id,
                'score' => null,
                'forecast_next_period' => null,
                'is_best_seller' => (bool) $menu->is_best_seller,
                'label' => $menu->is_best_seller ? 'Terlaris' : null,
                'suggested_stock' => null,
            ];
        }

        return [
            'branch_id' => $branch->id,
            'cold_start' => true,
            'method' => 'admin_best_seller',
            'horizon_days' => $horizonDays,
            'source' => 'laravel_fallback',
            'ranking' => $ranking,
        ];
    }
}
