<?php

namespace Tests\Feature\Admin;

use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class AdminOperationalUxTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedOwner(): User
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)->withSession(['two_factor.passed' => true]);

        return $owner;
    }

    private function verifiedBranchAdmin(Branch $branch): User
    {
        $admin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($admin)->withSession(['two_factor.passed' => true]);

        return $admin;
    }

    public function test_daftar_pengguna_menampilkan_tombol_reset_2fa_dan_layout_merender_flash_status(): void
    {
        $branch = Branch::factory()->create();
        $branchAdmin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'name' => 'Admin Cabang Aktif',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->verifiedOwner();

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Reset 2FA')
            ->assertSee(route('admin.users.reset-two-factor', $branchAdmin), false);

        // Flash session('status') tampil di layout admin (mis. setelah aktivasi/reset 2FA).
        $this->withSession(['two_factor.passed' => true, 'status' => '2FA berhasil diaktifkan.'])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('2FA berhasil diaktifkan.');
    }

    public function test_layar_log_notifikasi_terisolasi_per_cabang_dan_dapat_kirim_ulang_serta_tampil_fallback_wa(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Cabang A']);
        $branchB = Branch::factory()->create(['name' => 'Cabang B']);
        $resA = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branchA->id,
            'reservation_code' => 'NABE-20261208-0101',
        ]);
        $resB = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branchB->id,
            'reservation_code' => 'NABE-20261208-0202',
        ]);

        $logA = NotificationLog::create([
            'reservation_id' => $resA->id,
            'kind' => 'eticket',
            'recipient' => $resA->contactEmail(),
            'channel' => 'email',
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'SMTP tidak tersedia.',
            'message' => 'Halo e-tiket',
            'fallback_url' => 'https://wa.me/6281234567890?text=Halo',
        ]);
        $logB = NotificationLog::create([
            'reservation_id' => $resB->id,
            'kind' => 'eticket',
            'recipient' => $resB->contactEmail(),
            'channel' => 'email',
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'SMTP tidak tersedia.',
            'message' => 'Halo B',
            'fallback_url' => 'https://wa.me/6281234567899?text=Halo',
        ]);

        // Admin cabang A hanya melihat log cabang A dan ditolak 403 bila retry log cabang B.
        $this->verifiedBranchAdmin($branchA);

        $this->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('NABE-20261208-0101')
            ->assertSee('Kirim manual WA')
            ->assertSee('Coba kirim ulang')
            ->assertDontSee('NABE-20261208-0202');

        $this->post(route('admin.notifications.retry', $logB))
            ->assertForbidden();

        // Retry log email cabang A -> terkirim via email (tanpa menyentuh gateway WA).
        Mail::fake();
        $fake = new FakeWhatsAppGateway;
        $this->app->instance(WhatsAppGateway::class, $fake);
        config(['services.whatsapp.enabled' => true]);

        $this->post(route('admin.notifications.retry', $logA))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(NotificationStatus::Sent, $logA->fresh()->status);
        $this->assertCount(0, $fake->sent);

        // Panel riwayat notifikasi juga muncul di halaman detail reservasi.
        $this->get(route('admin.reservations.show', $resA))
            ->assertOk()
            ->assertSee('Riwayat Notifikasi');
    }

    public function test_pembatalan_reservasi_menyinkronkan_status_pembayaran_menjadi_canceled_dan_simpan_catatan_berhasil(): void
    {
        $branch = Branch::factory()->create();
        $reservation = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
        ]);
        $payment = Payment::create([
            'reservation_id' => $reservation->id,
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 100000,
            'down_payment_amount' => 30000,
        ]);

        $this->verifiedOwner();

        // Simpan catatan tanpa mengubah status pembayaran tidak lagi ditolak.
        $this->post(route('admin.reservations.payment', $reservation), [
            'payment_status' => PaymentStatus::AwaitingConfirmation->value,
            'payment_notes' => 'Menunggu transfer ulang pelanggan.',
        ])->assertRedirect(route('admin.reservations.show', $reservation));

        $this->assertSame('Menunggu transfer ulang pelanggan.', $payment->fresh()->notes);

        // Reject reservasi -> payment otomatis disinkronkan menjadi Canceled.
        $this->post(route('admin.reservations.reject', $reservation))
            ->assertRedirect();

        $this->assertSame(ReservationStatus::Canceled, $reservation->fresh()->status);
        $this->assertSame(PaymentStatus::Canceled, $payment->fresh()->status);
    }

    public function test_filter_status_dan_pencarian_pada_daftar_reservasi_berfungsi(): void
    {
        $branch = Branch::factory()->create();
        $today = today()->format('Y-m-d');
        $slot = CapacitySlot::factory()->create(['branch_id' => $branch->id, 'date' => $today]);

        Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $today,
            'customer_id' => Customer::factory()->create(['name' => 'Rina Pending'])->id,
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $today,
            'customer_id' => Customer::factory()->create(['name' => 'Dedi Confirmed'])->id,
        ]);

        $this->verifiedOwner();

        $this->get(route('admin.reservations.index', ['date' => $today, 'status' => 'confirmed']))
            ->assertOk()
            ->assertSee('Dedi Confirmed')
            ->assertDontSee('Rina Pending');

        $this->get(route('admin.reservations.index', ['date' => $today, 'search' => 'Rina']))
            ->assertOk()
            ->assertSee('Rina Pending')
            ->assertDontSee('Dedi Confirmed');
    }

    public function test_komponen_input_mengonversi_bracket_name_ke_dot_notation_untuk_error_cms(): void
    {
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag(['content.promo_title' => ['Judul promo wajib diisi.']]));

        $view = $this->withViewErrors(['content.promo_title' => 'Judul promo wajib diisi.'])
            ->blade('<x-input name="content[promo_title]" label="Judul Promo" />');

        $view->assertSee('Judul promo wajib diisi.')
            ->assertSee('border-red', false);
    }

    public function test_reset_2fa_aman_terhadap_tanda_kutip_retry_gagal_tidak_500_dan_dp_tanpa_preorder_diizinkan(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Cabang Satu']);
        $branchB = Branch::factory()->create(['name' => 'Cabang Dua']);

        // 1. Nama admin mengandung tanda kutip tunggal -> tidak boleh masuk ke inline onsubmit JS.
        User::factory()->branchAdmin()->create([
            'branch_id' => $branchA->id,
            'name' => "Ma'ruf O'Connor",
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->verifiedOwner();

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('data-confirm=', false)
            ->assertDontSee('onsubmit="return confirm(', false);

        // 2. Retry email pelanggan pada reservasi yang sudah dibatalkan ditolak rapi (tidak macet di Queued).
        $canceledRes = Reservation::factory()->forStatus(ReservationStatus::Canceled)->create([
            'branch_id' => $branchA->id,
        ]);
        $canceledLog = NotificationLog::create([
            'reservation_id' => $canceledRes->id,
            'kind' => 'eticket',
            'recipient' => $canceledRes->contactEmail(),
            'channel' => 'email',
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'SMTP mati.',
            'message' => 'Halo e-tiket',
        ]);

        $this->post(route('admin.notifications.retry', $canceledLog))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(NotificationStatus::Failed, $canceledLog->fresh()->status);

        // 3. Retry email ketika SMTP masih gagal pada sync queue tidak menghasilkan 500.
        $confirmedRes = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branchA->id,
        ]);
        $failedLog = NotificationLog::create([
            'reservation_id' => $confirmedRes->id,
            'kind' => 'eticket',
            'recipient' => $confirmedRes->contactEmail(),
            'channel' => 'email',
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'SMTP mati.',
            'message' => 'Halo e-tiket',
        ]);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP mati.'));

        $this->post(route('admin.notifications.retry', $failedLog))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(NotificationStatus::Failed, $failedLog->fresh()->status);

        // 4. Reservasi tanpa pre-order (total_amount = 0) tetap bisa ditandai DP Diterima (tidak deadlock).
        $tableBooking = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branchA->id,
        ]);
        $payment = Payment::create([
            'reservation_id' => $tableBooking->id,
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 0,
            'down_payment_amount' => 0,
        ]);

        $this->post(route('admin.reservations.payment', $tableBooking), [
            'payment_status' => PaymentStatus::DownPaymentReceived->value,
            'paid_amount' => 50000,
            'payment_notes' => 'DP meja meeting room via WA.',
        ])->assertRedirect(route('admin.reservations.show', $tableBooking));

        $this->assertSame(PaymentStatus::DownPaymentReceived, $payment->fresh()->status);
        $this->assertSame(50000, (int) $payment->fresh()->paid_amount);

        // 5. Mode "Semua cabang" pada /admin/analytics menggabungkan menu lintas cabang & menyamakan ambang okupansi.
        Menu::factory()->create([
            'branch_id' => $branchA->id,
            'name' => 'Menu Cabang Satu',
            'is_available' => true,
            'is_best_seller' => true,
        ]);
        Menu::factory()->create([
            'branch_id' => $branchB->id,
            'name' => 'Menu Cabang Dua',
            'is_available' => true,
            'is_best_seller' => true,
        ]);

        config(['services.ai.url' => null]);

        $this->get(route('admin.analytics'))
            ->assertOk()
            ->assertSee('Proyeksi 7 hari — Semua cabang')
            ->assertSee('Menu Cabang Satu')
            ->assertSee('Menu Cabang Dua')
            ->assertSee('Ramai (>70%)');
    }
}
