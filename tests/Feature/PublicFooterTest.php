<?php

namespace Tests\Feature;

use App\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicFooterTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('hours')]
    public function test_jam_operasional_dihitung_dalam_menit(?string $opens, ?string $closes, ?array $expected): void
    {
        $branch = new Branch(['opens_at' => $opens, 'closes_at' => $closes]);

        $this->assertSame($expected, $branch->operatingMinutes());
    }

    public static function hours(): array
    {
        return [
            'jam biasa' => ['09:00', '22:00', [540, 1320]],
            'tengah malam disimpan 23:59' => ['07:00', '23:59', [420, 1440]],
            'tengah malam disimpan 23:59:59' => ['07:00:00', '23:59:59', [420, 1440]],
            'tengah malam disimpan 00:00' => ['07:00', '00:00', [420, 1440]],
            'lewat tengah malam' => ['16:00', '02:00', [960, 1560]],
            'jam belum diisi' => [null, '22:00', null],
        ];
    }

    #[DataProvider('moments')]
    public function test_footer_menampilkan_status_buka_cabang(string $time, string $summary, string $sky): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Pagi', 'opens_at' => '07:00', 'closes_at' => '23:59']);
        Branch::factory()->create(['name' => 'Nabe Coffee Larut', 'opens_at' => '16:00', 'closes_at' => '02:00']);
        $this->travelTo(Carbon::parse("2026-12-23 {$time}", config('app.timezone')));

        $this->get('/status')
            ->assertOk()
            ->assertSee($summary)
            ->assertSee('data-sky="'.$sky.'"', false)
            ->assertSee(str_replace(':', '.', $time));
    }

    public static function moments(): array
    {
        return [
            'hanya cabang larut, setelah tengah malam' => ['01:30', '1 cabang buka.', 'malam'],
            'tepat saat cabang larut tutup' => ['02:00', 'Semua cabang tutup.', 'malam'],
            'tepat saat cabang pagi buka' => ['07:00', '1 cabang buka.', 'pagi'],
            'keduanya buka' => ['17:00', 'Semua cabang buka.', 'sore'],
        ];
    }

    public function test_footer_tetap_tampil_tanpa_data_cabang(): void
    {
        $this->get('/status')->assertOk()->assertSee('HUBUNGI KAMI')->assertDontSee('Semua cabang');
    }
}
