<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Menu;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PaymentSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentWhatsappManualTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Konfigurasi DP disimpan sebagai file CMS lokal; jangan sampai
        // pengaturan dari pemeriksaan manual/run sebelumnya bocor ke test.
        Storage::fake('local');
    }

    private function branchAndSlot(?string $whatsapp = '081234567890'): array
    {
        $branch = Branch::create([
            'name' => 'Nabe Coffee Kusumanegara',
            'address' => 'Jl. Kusumanegara No.11, Yogyakarta',
            'opens_at' => '07:00:00',
            'closes_at' => '23:59:59',
            'admin_whatsapp' => $whatsapp,
        ]);

        $date = now()->addDay()->toDateString();

        CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '13:00:00',
            'max_quota' => 25,
            'estimated_walk_in' => 0,
        ]);

        return [$branch, $date];
    }

    private function storeReservation(Branch $branch, string $date, string $scheme, array $items): TestResponse
    {
        return $this->post(route('reservation.store'), [
            'branch_id' => $branch->id,
            'reservation_date' => $date,
            'reservation_time' => '11:00',
            'guests' => 4,
            'preorder_pathway' => $items === [] ? 'outlet' : 'preorder',
            'preorder_items' => $items,
            'customer_name' => 'Budi Santoso',
            'customer_phone' => '081298765432',
            'customer_email' => 'budi@example.com',
            'payment_scheme' => $scheme,
        ]);
    }

    public function test_pengaturan_dp_default_dan_update_valid(): void
    {
        $settings = app(PaymentSettingsService::class);

        $this->assertFalse($settings->all()['dp_required']);
        $this->assertSame(0, $settings->dpAmount(100000));

        $settings->update([
            'dp_required' => true,
            'dp_type' => 'percent',
            'dp_percent' => 30,
            'dp_fixed_amount' => 50000,
        ]);
        $this->assertSame(30000, $settings->dpAmount(100000));

        $settings->update([
            'dp_required' => true,
            'dp_type' => 'fixed',
            'dp_percent' => 30,
            'dp_fixed_amount' => 75000,
        ]);
        $this->assertSame(75000, $settings->dpAmount(100000));
        // Nominal tidak pernah melebihi total.
        $this->assertSame(40000, $settings->dpAmount(40000));

        try {
            $settings->update([
                'dp_required' => true,
                'dp_type' => 'percent',
                'dp_percent' => 150,
                'dp_fixed_amount' => 50000,
            ]);
            $this->fail('Persentase di atas 100 harus ditolak.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_reservasi_dp_membuat_catatan_pembayaran_dan_tautan_wa_cabang(): void
    {
        app(PaymentSettingsService::class)->update([
            'dp_required' => true,
            'dp_type' => 'percent',
            'dp_percent' => 30,
            'dp_fixed_amount' => 50000,
        ]);

        [$branch, $date] = $this->branchAndSlot();
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Nabe Signature Latte',
            'price' => 50000,
            'is_available' => true,
        ]);

        $response = $this->storeReservation($branch, $date, 'dp', [$menu->id => 2]);
        $response->assertRedirect(route('reservation.create', ['step' => 6]));

        $reservation = Reservation::query()->firstOrFail();
        // Membuat tautan tidak pernah mengonfirmasi reservasi.
        $this->assertSame(ReservationStatus::Pending, $reservation->status);

        $payment = Payment::query()->where('reservation_id', $reservation->id)->firstOrFail();
        $this->assertSame(PaymentStatus::AwaitingConfirmation, $payment->status);
        $this->assertSame(100000, (int) $payment->total_amount);
        $this->assertSame(30000, (int) $payment->down_payment_amount);
        $this->assertNull($payment->paid_amount);

        $ticket = session('reservation_ticket');
        $this->assertSame('awaiting_confirmation', $ticket['payment_status']);
        $this->assertSame(30000, $ticket['down_payment_amount']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', (string) $ticket['whatsapp_url']);

        $message = urldecode((string) $ticket['whatsapp_url']);
        $this->assertStringContainsString($reservation->reservation_code, $message);
        $this->assertStringContainsString('Nabe Coffee Kusumanegara', $message);
        $this->assertStringContainsString('Nabe Signature Latte x2', $message);
        $this->assertStringContainsString('Total pre-order: Rp100.000', $message);
        $this->assertStringContainsString('Acuan DP: Rp30.000', $message);
        // Pesan tidak membocorkan email/telepon pelanggan.
        $this->assertStringNotContainsString('budi@example.com', $message);
        $this->assertStringNotContainsString('081298765432', $message);

        $ticketPage = $this->get(route('reservation.create', ['step' => 6]));
        $ticketPage->assertOk()->assertSee('https://wa.me/6281234567890?text=', false);
    }

    public function test_cabang_tanpa_nomor_whatsapp_memberi_url_kosong_tanpa_mengarang(): void
    {
        [$branch, $date] = $this->branchAndSlot(null);

        $response = $this->storeReservation($branch, $date, 'full', []);
        $response->assertRedirect(route('reservation.create', ['step' => 6]));

        $ticket = session('reservation_ticket');
        $this->assertNull($ticket['whatsapp_url']);
        $this->assertSame(0, (int) $ticket['down_payment_amount']);

        $this->get(route('reservation.create', ['step' => 6]))
            ->assertOk()
            ->assertSee('Kontak WhatsApp cabang belum dikonfigurasi admin')
            ->assertDontSee('https://wa.me/', false);
    }

    public function test_jalur_outlet_menjadi_bayar_di_outlet(): void
    {
        [$branch, $date] = $this->branchAndSlot();

        $this->storeReservation($branch, $date, 'outlet', [])
            ->assertRedirect(route('reservation.create', ['step' => 6]));

        $payment = Payment::query()->firstOrFail();
        $this->assertSame(PaymentStatus::NotRequired, $payment->status);
        $this->assertSame(0, (int) $payment->down_payment_amount);
    }

    public function test_admin_menandai_dp_lalu_lunas_dan_transisi_ilegal_ditolak(): void
    {
        app(PaymentSettingsService::class)->update([
            'dp_required' => true,
            'dp_type' => 'percent',
            'dp_percent' => 30,
            'dp_fixed_amount' => 50000,
        ]);

        [$branch, $date] = $this->branchAndSlot();
        $this->storeReservation($branch, $date, 'dp', [])
            ->assertRedirect(route('reservation.create', ['step' => 6]));

        $reservation = Reservation::query()->firstOrFail();
        // Beri total lewat item agar nominal DP/lunas bermakna.
        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'price' => 100000, 'is_available' => true]);
        $reservation->items()->create([
            'menu_id' => $menu->id,
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $reservation->payment->update(['total_amount' => 100000, 'down_payment_amount' => 30000]);

        $service = app(PaymentService::class);
        $owner = User::factory()->owner()->create();

        $dp = $service->mark($reservation, $owner, PaymentStatus::DownPaymentReceived);
        $this->assertSame(30000, (int) $dp->paid_amount);
        $this->assertSame($owner->id, (int) $dp->marked_by);
        $this->assertNotNull($dp->marked_at);

        $lunas = $service->mark($reservation, $owner, PaymentStatus::PaidInFull);
        $this->assertSame(100000, (int) $lunas->paid_amount);

        try {
            $service->mark($reservation, $owner, PaymentStatus::DownPaymentReceived);
            $this->fail('Status lunas adalah terminal dan tidak boleh dibuka kembali.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_owner_mengatur_konfigurasi_dan_admin_cabang_ditolak(): void
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $branch = Branch::factory()->create();
        $branchAdmin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($owner)->withSession(['two_factor.passed' => true])
            ->get(route('admin.payment-settings.edit'))
            ->assertOk()
            ->assertSee('Acuan DP WhatsApp');

        $this->actingAs($owner)->withSession(['two_factor.passed' => true])
            ->put(route('admin.payment-settings.update'), [
                'dp_required' => '1',
                'dp_type' => 'percent',
                'dp_percent' => 40,
                'dp_fixed_amount' => 50000,
            ])
            ->assertRedirect(route('admin.payment-settings.edit'));

        $this->assertSame(40, app(PaymentSettingsService::class)->all()['dp_percent']);

        $this->actingAs($branchAdmin)->withSession(['two_factor.passed' => true])
            ->get(route('admin.payment-settings.edit'))
            ->assertForbidden();
    }

    public function test_penandaan_admin_cabang_lain_ditolak(): void
    {
        [$branch, $date] = $this->branchAndSlot();
        $this->storeReservation($branch, $date, 'dp', [])
            ->assertRedirect(route('reservation.create', ['step' => 6]));
        $reservation = Reservation::query()->firstOrFail();
        $initialStatus = $reservation->status;

        $otherBranch = Branch::factory()->create();
        $otherAdmin = User::factory()->branchAdmin()->create([
            'branch_id' => $otherBranch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $ownAdmin = User::factory()->branchAdmin()->create([
            'branch_id' => $branch->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($otherAdmin)->withSession(['two_factor.passed' => true])
            ->post(route('admin.reservations.payment', $reservation), [
                'payment_status' => PaymentStatus::PaidInFull->value,
            ])
            ->assertForbidden();

        $this->actingAs($ownAdmin)->withSession(['two_factor.passed' => true])
            ->post(route('admin.reservations.payment', $reservation), [
                'payment_status' => PaymentStatus::Canceled->value,
                'payment_notes' => 'Pelanggan tidak melanjutkan di WhatsApp.',
            ])
            ->assertRedirect(route('admin.reservations.show', $reservation));

        $this->assertSame(PaymentStatus::Canceled, $reservation->payment->refresh()->status);
        // Penandaan pembayaran tidak mengubah status reservasi.
        $this->assertSame($initialStatus, $reservation->refresh()->status);
    }
}
