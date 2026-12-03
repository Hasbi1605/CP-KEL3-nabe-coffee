<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationStatusService;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchWhatsappFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_and_payment_flows_use_official_pm_whatsapp_per_branch(): void
    {
        $this->seed(BranchSeeder::class);
        $expected = [
            'Nabe Coffee Soragan' => '6282375534060',
            'Nabe Coffee Demangan' => '62895378125684',
            'Nabe Coffee Batikan' => '62895320865084',
            'Nabe Coffee Kusumanegara' => '62895320865084',
        ];

        foreach ($expected as $name => $phone) {
            $branch = Branch::where('name', $name)->firstOrFail();
            $reservation = Reservation::factory()->create([
                'branch_id' => $branch->id,
                'status' => ReservationStatus::Pending,
            ]);
            $reservation->setRelation('branch', $branch);

            // Halaman status reservasi memakai adminWhatsappUrl dari branch.
            $statusUrl = app(ReservationStatusService::class)->adminWhatsappUrl($reservation->fresh(['branch']));
            $this->assertNotNull($statusUrl);
            $this->assertStringStartsWith('https://wa.me/'.$phone.'?text=', $statusUrl);

            // Penyelesaian DP memakai PaymentService dari admin_whatsapp cabang yang sama.
            $paymentUrl = app(PaymentService::class)->whatsappUrl($reservation->fresh()->loadMissing(['branch', 'customer', 'items.menu']));
            $this->assertNotNull($paymentUrl);
            $this->assertStringStartsWith('https://wa.me/'.$phone.'?text=', $paymentUrl);
        }
    }
}
