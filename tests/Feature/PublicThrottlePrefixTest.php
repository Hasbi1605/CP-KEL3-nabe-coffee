<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Inquiry;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Batas permintaan rute publik harus dihitung per aksi (#198).
 *
 * Tanpa prefix, throttle Laravel menghitung per domain + IP untuk
 * pengunjung yang tidak login, sehingga cek kuota ikut menghabiskan
 * jatah kirim reservasi/proposal dan pelanggan ditolak 429.
 */
class PublicThrottlePrefixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        // Browser membawa cookie sesi yang sama di setiap permintaan.
        $this->withCookie(config('session.cookie'), str_repeat('a', 40));
    }

    public function test_semua_rute_publik_memakai_prefix_throttle_unik(): void
    {
        $expected = [
            'career.store' => 'throttle:10,1,career-store',
            'partnership.store' => 'throttle:10,1,inquiry-store',
            'proposal.store' => 'throttle:10,1,inquiry-store',
            'reservation.status.lookup' => 'throttle:20,1,status-lookup',
            'reservation.status.reschedule' => 'throttle:20,1,status-reschedule',
            'reservation.status.cancel' => 'throttle:20,1,status-cancel',
            'telegram.webhook' => 'throttle:60,1,telegram-webhook',
            'whatsapp.webhook' => 'throttle:120,1,whatsapp-webhook',
            'chatbot.message' => 'throttle:30,1,chatbot-message',
            'reservation.slots' => 'throttle:60,1,reservation-slots',
            'reservation.store' => 'throttle:20,1,reservation-store',
        ];

        foreach ($expected as $name => $middleware) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Rute {$name} tidak ditemukan.");
            $this->assertContains(
                $middleware,
                $route->gatherMiddleware(),
                "Rute {$name} harus memakai {$middleware}.",
            );
        }
    }

    public function test_reservasi_tetap_diproses_setelah_20_kali_cek_kuota(): void
    {
        [$branch, $date] = $this->branchWithSlot();

        // Mengganti-ganti pilihan di form memanggil cek kuota berkali-kali;
        // 20 kali adalah batas kirim reservasi, jadi dulu kiriman ditolak 429.
        $this->checkSlots($branch, $date, 20);

        $this->post(route('reservation.store'), $this->booking($branch, $date))
            ->assertRedirect(route('reservation.create', ['step' => 6]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Reservation::count());
    }

    public function test_proposal_tetap_diproses_setelah_10_kali_cek_kuota(): void
    {
        [$branch, $date] = $this->branchWithSlot();

        // 10 kali cek kuota dulu menghabiskan jatah kirim proposal (batas 10).
        $this->checkSlots($branch, $date, 10);

        $this->post(route('proposal.store'), [
            'name' => 'Sinta Ayu',
            'organization' => 'Roti Pagi',
            'whatsapp' => '0812-3456-7890',
            'email' => 'sinta@example.com',
            'category' => 'Acara komunitas',
            'message' => 'Kami ingin menawarkan roti segar setiap pagi.',
            'event_name' => 'Malam Puisi',
            'event_date' => now()->addWeek()->toDateString(),
            'guests' => 40,
            'branch_id' => $branch->id,
            'facilities' => [Inquiry::FACILITIES[0]],
        ])->assertSessionHasNoErrors();

        $inquiry = Inquiry::sole();
        $this->assertStringStartsWith('PRO-', $inquiry->code);
    }

    public function test_batas_kirim_reservasi_tetap_berlaku_pada_kiriman_ke_21(): void
    {
        [$branch, $date] = $this->branchWithSlot(quota: 100);
        $data = $this->booking($branch, $date, guests: 2);

        // 20 kiriman pertama dalam satu menit tidak ditolak throttle
        // (kiriman kembar diarahkan ke tiket yang sama).
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('reservation.store'), $data)
                ->assertRedirect(route('reservation.create', ['step' => 6]));
        }

        // Kiriman ke-21 tetap ditolak 429: batas per rute tidak dilonggarkan.
        $this->post(route('reservation.store'), $data)->assertStatus(429);
    }

    /** @return array{0: Branch, 1: string} */
    private function branchWithSlot(int $quota = 20): array
    {
        $branch = Branch::factory()->create(['pic_email' => 'pic@example.com']);
        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => $quota,
            'estimated_walk_in' => 0,
        ]);

        return [$branch, $date];
    }

    private function checkSlots(Branch $branch, string $date, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->getJson(route('reservation.slots', [
                'branch_id' => $branch->id,
                'date' => $date,
                'guests' => 2,
                'selected_time' => '09:00',
            ]))->assertOk();
        }
    }

    /** @return array<string, mixed> */
    private function booking(Branch $branch, string $date, int $guests = 2): array
    {
        return [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '09:00',
            'guests' => $guests,
            'preorder_pathway' => 'outlet',
            'event_purpose' => 'Acara komunitas',
            'facilities' => ['Terminal charger'],
            'customer_name' => 'Raditya',
            'customer_phone' => '081234567890',
            'customer_email' => 'raditya@example.com',
            'payment_scheme' => 'outlet',
        ];
    }
}
