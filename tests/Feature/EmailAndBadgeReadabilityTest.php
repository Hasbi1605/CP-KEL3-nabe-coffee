<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use App\Notifications\EmailViewDataBuilder;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailAndBadgeReadabilityTest extends TestCase
{
    use RefreshDatabase;

    private function email(ReservationStatus $status, string $kind, ?string $mapsUrl = null): string
    {
        $branch = Branch::factory()->create([
            'name' => 'Nabe Coffee Kusumanegara',
            'address' => 'Jl. Kusumanegara No.11',
            'maps_url' => $mapsUrl,
            'admin_whatsapp' => '081234567890',
        ]);
        $slot = CapacitySlot::create([
            'branch_id' => $branch->id,
            'date' => today()->addDay()->toDateString(),
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 40,
            'estimated_walk_in' => 0,
        ]);
        $reservation = Reservation::create([
            'customer_id' => Customer::factory()->create()->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $slot->date,
            'guest_count' => 20,
            'status' => $status,
        ]);

        return view('emails.customer-reservation', EmailViewDataBuilder::forCustomerReservation($reservation, $kind))->render();
    }

    public function test_nama_cabang_di_tiket_ditautkan_sendiri_supaya_tidak_dibirukan_gmail(): void
    {
        $html = $this->email(ReservationStatus::Pending, WhatsAppNotificationService::KIND_RECEIVED);

        $this->assertMatchesRegularExpression(
            '~<a href="https://www\.google\.com/maps/search/[^"]+" target="_blank" style="color:#ffffff;text-decoration:none;">Nabe Coffee Kusumanegara</a>~',
            $html,
        );
        // Dipisah dari jumlah orang: "Kusumanegara, 20" dibaca Gmail sebagai alamat.
        $this->assertStringNotContainsString('Kusumanegara, 20', $html);
        $this->assertStringContainsString('u + .body .on-dark a', $html);
        $this->assertStringContainsString('bgcolor="#006d8b" style="padding:26px', $html);
    }

    public function test_tiket_batal_merah_dengan_satu_tombol_utama(): void
    {
        $html = $this->email(ReservationStatus::Canceled, WhatsAppNotificationService::KIND_REJECTED, 'https://maps.example.com/nabe');

        $this->assertStringContainsString('bgcolor="#942d25"', $html);
        $this->assertStringContainsString('background-color:#ffffff;color:#942d25;">Dibatalkan', $html);
        $this->assertStringContainsString('href="https://maps.example.com/nabe"', $html);
        // Hanya "Buat Reservasi Baru" yang berbentuk tombol.
        $this->assertSame(1, substr_count($html, 'display:block;padding:16px 24px;'));
        $this->assertMatchesRegularExpression('~display:block;padding:16px 24px;[^>]+>Buat Reservasi Baru</a>~', $html);
        $this->assertMatchesRegularExpression('~text-decoration:underline;">Cek Status Reservasi</a>~', $html);
    }

    public function test_warna_badge_status_berbeda_satu_sama_lain(): void
    {
        $classes = collect(ReservationStatus::cases())->map(
            fn (ReservationStatus $status): string => (string) $this->blade('<x-badge :variant="$v">x</x-badge>', ['v' => $status->value]),
        );

        $this->assertCount(count(ReservationStatus::cases()), $classes->unique());
        $this->blade('<x-badge variant="completed">Selesai</x-badge>')->assertSee('bg-primary text-white', false);
        $this->blade('<x-badge variant="canceled">Dibatalkan</x-badge>')->assertSee('bg-blush text-blush-ink', false);
        $this->blade('<x-badge variant="priority">Prioritas tinggi</x-badge>')->assertSee('ring-red', false)->assertSee('<svg', false);
    }
}
