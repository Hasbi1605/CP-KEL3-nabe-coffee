<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Http\Middleware\PreventDuplicateReservation;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReservationDuplicateSubmitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // Browser membawa cookie sesi yang sama di setiap kiriman.
        $this->withCookie(config('session.cookie'), str_repeat('a', 40));
    }

    /** @return array<string, mixed> */
    private function booking(int $quota = 20, int $guests = 15): array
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

    public function test_kiriman_kembar_yang_menghabiskan_kuota_tetap_berakhir_di_tiket_yang_sama(): void
    {
        // 15 dari 20 kursi: tanpa penjaga, kiriman kedua ditolak "slot penuh".
        $data = $this->booking();
        $ticketUrl = route('reservation.create', ['step' => 6]);

        $this->post(route('reservation.store'), $data)->assertRedirect($ticketUrl);
        $code = session('reservation_ticket.code');

        $this->post(route('reservation.store'), $data)
            ->assertRedirect($ticketUrl)
            ->assertSessionHasNoErrors();

        $this->assertSame($code, session('reservation_ticket.code'));
        $this->assertSame(1, Reservation::count());
        // Satu kabar untuk cabang dan satu tanda terima untuk pelanggan.
        Mail::assertSent(ReservationNotificationMail::class, 2);
    }

    public function test_kiriman_kembar_dengan_kuota_longgar_tidak_ditolak_karena_nomor_sama(): void
    {
        $data = $this->booking(quota: 100, guests: 2);

        $this->post(route('reservation.store'), $data);
        $this->post(route('reservation.store'), $data)
            ->assertRedirect(route('reservation.create', ['step' => 6]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Reservation::count());
    }

    public function test_isi_berbeda_tetap_diperiksa_seperti_biasa(): void
    {
        $data = $this->booking(quota: 100, guests: 2);

        $this->post(route('reservation.store'), $data);
        $this->post(route('reservation.store'), ['guests' => 3] + $data)
            ->assertSessionHasErrors('customer_phone');

        $this->assertSame(1, Reservation::count());
    }

    public function test_reservasi_yang_sudah_dibatalkan_bisa_dipesan_ulang(): void
    {
        $data = $this->booking();

        $this->post(route('reservation.store'), $data);
        Reservation::sole()->update(['status' => ReservationStatus::Canceled]);
        $this->post(route('reservation.store'), $data)
            ->assertRedirect(route('reservation.create', ['step' => 6]));

        $this->assertSame(2, Reservation::count());
        $this->assertSame(Reservation::latest('id')->first()->reservation_code, session('reservation_ticket.code'));
    }

    public function test_kiriman_yang_ditolak_tidak_menyimpan_data_dan_tidak_mengirim_kabar(): void
    {
        $data = $this->booking(quota: 10, guests: 15);

        foreach ([1, 2] as $attempt) {
            $this->post(route('reservation.store'), $data)->assertSessionHasErrors('reservation_time');
        }

        $this->assertSame(0, Reservation::count());
        $this->assertDatabaseEmpty('notification_logs');
        Mail::assertNothingSent();
    }

    public function test_kabar_dikirim_setelah_balasan_dan_tiket_tetap_ada_saat_dimuat_ulang(): void
    {
        $data = $this->booking();
        $this->app->instance(DeferredCallbackCollection::class, $deferred = new class extends DeferredCallbackCollection
        {
            public int $queued = 0;

            public function offsetSet(mixed $offset, mixed $value): void
            {
                Mail::assertNothingSent();
                $this->queued++;
                parent::offsetSet($offset, $value);
            }
        });

        $this->post(route('reservation.store'), $data)->assertHeader('Content-Length');

        $this->assertSame(1, $deferred->queued);
        Mail::assertSent(ReservationNotificationMail::class, 2);

        foreach ([1, 2] as $visit) {
            $this->get(route('reservation.create', ['step' => 6]))
                ->assertOk()
                ->assertSee(session('reservation_ticket.code'))
                ->assertSee('setiap perubahannya dikirim ke')
                ->assertSee('raditya@example.com');
        }
    }

    public function test_penjaga_terpasang_di_rute_penyimpanan(): void
    {
        $this->assertContains(
            PreventDuplicateReservation::class,
            app('router')->getRoutes()->getByName('reservation.store')->middleware(),
        );
    }

    public function test_kiriman_paralel_saat_kunci_aktif_ditolak_cepat_tanpa_menahan_worker(): void
    {
        $data = $this->booking();
        $this->get(route('reservation.create'));

        $input = $data;
        ksort($input);
        $key = 'reservation-submit:'.hash('sha256', session()->getId().'|'.json_encode($input));
        $lock = Cache::lock($key.':lock', 30);
        $this->assertTrue($lock->get());

        try {
            $started = microtime(true);
            $this->post(route('reservation.store'), $data)
                ->assertRedirect(route('reservation.create'))
                ->assertSessionHasErrors('reservation_time');
            $elapsed = microtime(true) - $started;

            $this->assertLessThan(2.0, $elapsed);
            $this->assertSame(0, Reservation::count());
        } finally {
            $lock->release();
        }
    }
}
