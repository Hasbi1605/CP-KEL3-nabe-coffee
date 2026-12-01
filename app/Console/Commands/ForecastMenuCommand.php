<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Services\Ai\MenuForecastService;
use Illuminate\Console\Command;

/**
 * Periksa ranking forecasting menu satu cabang (atau semua cabang) dari
 * terminal. Dipakai verifikasi manual dan nanti oleh dashboard 6.4.
 * Service AI yang mati tidak menggagalkan command: dipakai fallback
 * cold start lokal (label Terlaris dari input admin).
 */
class ForecastMenuCommand extends Command
{
    protected $signature = 'ai:forecast
        {--branch= : ID cabang (kosong = semua cabang)}
        {--horizon=7 : Jangka saran stok dalam hari}';

    protected $description = 'Tampilkan ranking forecasting menu per cabang (tugas 6.3)';

    public function handle(MenuForecastService $service): int
    {
        $horizon = max(1, min(30, (int) $this->option('horizon')));

        $branches = Branch::query()->orderBy('id');

        if ($this->option('branch') !== null) {
            $branches->where('id', (int) $this->option('branch'));
        }

        $found = $branches->get();

        if ($found->isEmpty()) {
            $this->error('Cabang tidak ditemukan.');

            return self::FAILURE;
        }

        $result = $found->map(fn (Branch $branch) => $service->rankingForBranch($branch, $horizon))->all();

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
