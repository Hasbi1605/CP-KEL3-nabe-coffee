<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendReservationEticket;
use App\Jobs\SendReservationNotice;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Telegram\TelegramBotCommandHandler;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Kabar ke pelanggan, tidak datang, uang reservasi batal, dan pesanan dobel (5.2, 5.3). */
class ReservationClosingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
        Mail::fake();
        $this->branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'telegram_chat_id' => '777']);
    }

    private function slot(string $date, string $start = '18:00:00', string $end = '20:00:00'): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => $this->branch->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end,
            'max_quota' => 40, 'estimated_walk_in' => 0,
        ]);
    }

    private function reservation(string $status = 'pending', string $date = '2026-12-26', string $start = '18:00:00', ?int $paid = null): Reservation
    {
        $reservation = Reservation::factory()->create([
            'branch_id' => $this->branch->id,
            'capacity_slot_id' => $this->slot($date, $start, '23:00:00')->id,
            'customer_id' => Customer::factory()->create(['name' => 'Rina', 'phone' => '08123456789', 'email' => 'rina@example.com']),
            'reservation_date' => $date, 'guest_count' => 4, 'status' => $status,
        ]);
        Payment::create([
            'reservation_id' => $reservation->id, 'total_amount' => 100000, 'down_payment_amount' => 50000, 'paid_amount' => $paid,
            'status' => $paid === null ? PaymentStatus::AwaitingConfirmation : PaymentStatus::DownPaymentReceived,
        ]);

        return $reservation;
    }

    private function admin(?Branch $branch = null): User
    {
        return User::factory()->branchAdmin()->create([
            'branch_id' => ($branch ?? $this->branch)->id, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(),
        ]);
    }

    private function signIn(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin())->withSession(['two_factor.passed' => true]);
    }

    private function book(array $data = []): TestResponse
    {
        return $this->post(route('reservation.store'), $data + [
            'branch_id' => $this->branch->id, 'reservation_date' => '2026-12-26', 'reservation_time' => '18:00',
            'guests' => 2, 'preorder_pathway' => 'outlet', 'payment_scheme' => 'outlet',
            'customer_name' => 'Rina', 'customer_phone' => '08123456789', 'customer_email' => 'rina@example.com',
        ]);
    }

    private function verified(Reservation $reservation): static
    {
        return $this->withSession(['verified_reservation_id' => $reservation->id, 'verified_reservation_code' => $reservation->reservation_code]);
    }

    public function test_menolak_mengabari_pelanggan_beserta_alasannya(): void
    {
        $reservation = $this->reservation(paid: 50000);

        $this->signIn()->post(route('admin.reservations.reject', $reservation), ['reason' => 'Cabang tutup di hari itu'])->assertSessionHasNoErrors();

        $this->assertSame('Cabang tutup di hari itu', $reservation->refresh()->cancel_reason);
        $log = NotificationLog::query()->where('kind', WhatsAppNotificationService::KIND_REJECTED)->where('channel', 'email')->sole();
        $this->assertSame('rina@example.com', $log->recipient);
        $this->assertSame(NotificationStatus::Sent, $log->status);
        $this->assertStringContainsString('Alasan: Cabang tutup di hari itu', $log->message);
        $this->assertStringContainsString('uang yang sudah Anda bayarkan', $log->message);
        $this->assertDatabaseMissing('notification_logs', ['kind' => 'rejected', 'channel' => 'whatsapp']);

        $this->verified($reservation)->get(route('reservation.status'))->assertSee('Alasannya: Cabang tutup di hari itu');
        $this->signIn()->get(route('admin.reservations.show', $reservation))->assertSee('Cabang tutup di hari itu');
    }

    public function test_alasan_dibatasi_dan_boleh_kosong(): void
    {
        $reservation = $this->reservation();
        $this->signIn()->post(route('admin.reservations.reject', $reservation), ['reason' => str_repeat('a', 201)])->assertSessionHasErrors('reason');
        $this->post(route('admin.reservations.reject', $reservation))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Alasan', NotificationLog::query()->where('kind', 'rejected')->where('channel', 'email')->sole()->message);
    }

    public function test_jadwal_yang_dipindah_admin_dikabarkan_ke_pelanggan(): void
    {
        $reservation = $this->reservation('confirmed');
        $this->slot('2026-12-28', '13:00:00', '15:00:00');

        $this->signIn()->post(route('admin.reservations.reschedule', $reservation), ['reservation_date' => '2026-12-28', 'reservation_time' => '13:00'])->assertSessionHasNoErrors();

        $message = NotificationLog::query()->where('kind', WhatsAppNotificationService::KIND_MOVED)->where('channel', 'email')->sole()->message;
        $this->assertStringContainsString('28 Desember 2026', $message);
        $this->assertStringContainsString('13:00 WIB', $message);
    }

    public function test_kabar_tidak_dikirim_bila_jadwal_lewat_atau_status_sudah_berubah(): void
    {
        Queue::fake();
        $past = $this->reservation(date: '2026-12-20');
        $this->signIn()->post(route('admin.reservations.reject', $past))->assertSessionHasNoErrors();
        Queue::assertNotPushed(SendReservationNotice::class);

        $active = $this->reservation('confirmed');
        (new SendReservationNotice($active->id, 'rejected'))->handle(app(WhatsAppNotificationService::class));
        (new SendReservationEticket($this->reservation('confirmed', '2026-12-19')->id))->handle(app(WhatsAppNotificationService::class));
        $this->assertDatabaseMissing('notification_logs', ['kind' => 'rejected']);
        $this->assertDatabaseMissing('notification_logs', ['kind' => 'eticket']);
    }

    public function test_kirim_ulang_mengikuti_status_terbaru(): void
    {
        Queue::fake();
        $reservation = $this->reservation('canceled');
        $log = fn (string $kind): NotificationLog => NotificationLog::create([
            'reservation_id' => $reservation->id, 'kind' => $kind, 'channel' => 'email', 'recipient' => 'rina@example.com', 'status' => NotificationStatus::Failed, 'message' => 'x',
        ]);
        $this->signIn()->post(route('admin.notifications.retry', $log('rejected')))->assertSessionHas('success');
        Queue::assertPushed(SendReservationNotice::class, fn (SendReservationNotice $job): bool => $job->kind === 'rejected');
        $this->post(route('admin.notifications.retry', $log('eticket')))->assertSessionHas('error');
        Queue::assertNotPushed(SendReservationEticket::class);
    }

    public function test_tidak_datang_hanya_setelah_jam_mulai_dan_oleh_cabangnya(): void
    {
        $upcoming = $this->reservation('confirmed');
        $started = $this->reservation('confirmed', '2026-12-24', '11:00:00', 50000);

        $this->signIn()->post(route('admin.reservations.no-show', $upcoming))->assertSessionHasErrors('status');
        $this->signIn($this->admin(Branch::factory()->create()))->post(route('admin.reservations.no-show', $started))->assertForbidden();
        $this->signIn()->get(route('admin.reservations.show', $started))->assertSee('Tidak datang')->assertDontSee(route('admin.reservations.reject', $started));
        $this->post(route('admin.reservations.no-show', $started))->assertSessionHasNoErrors();

        $started->refresh();
        $this->assertSame(ReservationStatus::Canceled, $started->status);
        $this->assertSame('Tidak datang', $started->statusLabel());
        $this->assertSame(50000, $started->payment->paid_amount);
        $this->assertDatabaseMissing('notification_logs', ['kind' => 'rejected']);
        $this->verified($started)->get(route('reservation.status'))->assertSee('Tidak datang')->assertSee('Kami menunggumu');
    }

    public function test_uang_reservasi_batal_dicatat_dikembalikan_atau_hangus(): void
    {
        $reservation = $this->reservation(paid: 50000);
        $refund = route('admin.reservations.refund', $reservation);

        $this->signIn()->post($refund, ['refund_status' => 'refunded'])->assertSessionHasErrors('refund_status');
        $this->post(route('admin.reservations.reject', $reservation));
        $this->verified($reservation)->get(route('reservation.status'))->assertSee('Rp50.000 sudah kami terima');
        $this->signIn()->get(route('admin.reservations.index', ['tab' => 'unfinished']))->assertSee($reservation->reservation_code)->assertSee('Uang belum diurus');

        $this->post($refund, ['refund_status' => 'hilang'])->assertSessionHasErrors('refund_status');
        $this->signIn($this->admin(Branch::factory()->create()))->post($refund, ['refund_status' => 'refunded'])->assertForbidden();
        $this->signIn()->post($refund, ['refund_status' => 'refunded'])->assertSessionHasNoErrors();

        $this->assertSame(RefundStatus::Refunded, $reservation->payment->refresh()->refund_status);
        $this->get(route('admin.reservations.index', ['tab' => 'unfinished']))->assertDontSee($reservation->reservation_code);
        $this->verified($reservation)->get(route('reservation.status'))->assertSee('Rp50.000 sudah dikembalikan');
    }

    public function test_tab_belum_beres_memuat_yang_lewat_dan_terisolasi_cabang(): void
    {
        $past = $this->reservation(date: '2026-12-20');
        $upcoming = $this->reservation();
        $done = $this->reservation('completed', '2026-12-19');

        $this->signIn()->get(route('admin.reservations.index', ['tab' => 'unfinished']))
            ->assertSee($past->reservation_code)->assertDontSee($upcoming->reservation_code)->assertDontSee($done->reservation_code);
        $this->signIn($this->admin(Branch::factory()->create()))->get(route('admin.reservations.index', ['tab' => 'unfinished']))
            ->assertDontSee($past->reservation_code);
    }

    public function test_pelanggan_tidak_bisa_mengubah_reservasi_yang_sudah_lewat(): void
    {
        $reservation = $this->reservation('confirmed', '2026-12-24', '11:00:00');
        $target = $this->slot('2026-12-28');

        $this->verified($reservation)->get(route('reservation.status'))->assertDontSee('Ada perubahan rencana?');
        $this->post(route('reservation.status.cancel'))->assertSessionHas('status_error');
        $this->post(route('reservation.status.reschedule'), ['capacity_slot_id' => $target->id])->assertSessionHasErrors('capacity_slot_id');
        $this->assertSame(ReservationStatus::Confirmed, $reservation->refresh()->status);
    }

    public function test_nomor_yang_sama_tidak_bisa_memesan_dua_kali_di_jam_yang_sama(): void
    {
        $this->slot('2026-12-26');
        $this->slot('2026-12-26', '13:00:00', '15:00:00');

        $this->book()->assertSessionHasNoErrors();
        $this->book(['customer_phone' => '+62 812-3456-789'])->assertSessionHasErrors('customer_phone');
        $this->book(['reservation_time' => '13:00'])->assertSessionHasNoErrors();
        $this->book(['customer_phone' => '08999999999', 'customer_email' => 'tamu-lain@example.com'])->assertSessionHasNoErrors();
        $this->assertSame(3, Reservation::count());

        Reservation::query()->oldest('id')->first()->update(['status' => ReservationStatus::Canceled]);
        $this->book()->assertSessionHasNoErrors();
    }

    public function test_nama_dan_email_mengikuti_isian_tiap_reservasi(): void
    {
        $this->slot('2026-12-26');
        $this->slot('2026-12-26', '13:00:00', '15:00:00');
        $this->book();
        $this->book(['reservation_time' => '13:00', 'customer_name' => 'Bagas', 'customer_email' => 'bagas@example.com']);

        [$first, $second] = Reservation::query()->oldest('id')->get()->all();
        $this->assertSame($first->customer_id, $second->customer_id);
        $this->assertSame(['Rina', 'Bagas', 'bagas@example.com'], [$first->contactName(), $second->contactName(), $second->contactEmail()]);
        $this->signIn()->get(route('admin.reservations.index', ['date' => 'all', 'search' => 'Bagas']))
            ->assertSee($second->reservation_code)->assertDontSee($first->reservation_code);
    }

    public function test_admin_diberi_tahu_menu_pesanan_yang_habis(): void
    {
        $reservation = $this->reservation('confirmed');
        $menu = Menu::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Croffle', 'is_available' => false]);
        ReservationItem::create(['reservation_id' => $reservation->id, 'menu_id' => $menu->id, 'variant' => '', 'quantity' => 1, 'unit_price' => 25000, 'subtotal' => 25000]);

        $this->signIn()->get(route('admin.reservations.show', $reservation))->assertSee('Croffle sedang habis');
        $reservation->update(['status' => ReservationStatus::Completed]);
        $this->get(route('admin.reservations.show', $reservation))->assertDontSee('sedang habis');
    }

    public function test_bot_membatalkan_dengan_alasan(): void
    {
        $reservation = $this->reservation();
        app(TelegramBotCommandHandler::class)->handle('777', "/batal {$reservation->reservation_code} mesin kopi rusak");

        $this->assertSame('mesin kopi rusak', $reservation->refresh()->cancel_reason);
        $this->assertDatabaseHas('notification_logs', ['kind' => 'rejected', 'channel' => 'email', 'recipient' => 'rina@example.com']);
    }
}
