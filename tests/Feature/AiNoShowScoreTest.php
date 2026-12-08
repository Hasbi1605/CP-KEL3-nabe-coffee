<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Ai\NoShowScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiNoShowScoreTest extends TestCase
{
    use RefreshDatabase;

    private function makeReservation(array $overrides = []): Reservation
    {
        $customer = Customer::factory()->create();
        $branch = Branch::factory()->create();
        $slot = CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => now()->addDays(3)->format('Y-m-d'),
            'start_time' => '19:00:00',
        ]);

        return Reservation::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'guest_count' => 4,
            'status' => ReservationStatus::Confirmed,
            'reservation_date' => now()->addDays(3)->format('Y-m-d'),
            'created_at' => now(),
        ], $overrides));
    }

    public function test_features_are_anonymous_and_include_customer_history(): void
    {
        $reservation = $this->makeReservation();
        $customerId = $reservation->customer_id;

        Reservation::factory()->create([
            'customer_id' => $customerId,
            'branch_id' => $reservation->branch_id,
            'capacity_slot_id' => $reservation->capacity_slot_id,
            'guest_count' => 2,
            'status' => ReservationStatus::Completed,
            'reservation_date' => now()->addDays(1)->format('Y-m-d'),
        ]);
        Reservation::factory()->create([
            'customer_id' => $customerId,
            'branch_id' => $reservation->branch_id,
            'capacity_slot_id' => $reservation->capacity_slot_id,
            'guest_count' => 2,
            'status' => ReservationStatus::Canceled,
            'reservation_date' => now()->addDays(1)->format('Y-m-d'),
        ]);

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => Http::response([
                'score' => 0.42,
                'risk_label' => 'sedang',
                'model' => 'prior',
                'trained_rows' => 0,
            ], 200),
        ]);

        $result = app(NoShowScoreService::class)->scoreForReservation($reservation);

        $this->assertSame(0.42, $result['score']);
        $this->assertSame('sedang', $result['risk_label']);

        Http::assertSent(function ($request) use ($reservation) {
            $features = $request->data()['features'] ?? [];

            return $features['guest_count'] === 4
                && $features['customer_completed_count'] === 1
                && $features['customer_canceled_count'] === 1
                && $features['hour'] === 19
                && $features['has_down_payment'] === false
                && ! isset($features['name'], $features['phone'], $features['email'])
                && ! str_contains(json_encode($request->data()), (string) $reservation->customer->phone);
        });
    }

    public function test_returns_score_from_ai_service(): void
    {
        $reservation = $this->makeReservation();

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => Http::response([
                'score' => 0.81,
                'risk_label' => 'tinggi',
                'model' => 'logistic_regression',
                'trained_rows' => 40,
            ], 200),
        ]);

        $result = app(NoShowScoreService::class)->scoreForReservation($reservation);

        $this->assertSame(0.81, $result['score']);
        $this->assertSame('tinggi', $result['risk_label']);
        $this->assertSame('logistic_regression', $result['model']);
        $this->assertSame(40, $result['trained_rows']);
    }

    public function test_service_down_returns_null_instead_of_error(): void
    {
        $reservation = $this->makeReservation();

        config(['services.ai.url' => 'http://127.0.0.1:59999']);

        $this->assertNull(app(NoShowScoreService::class)->scoreForReservation($reservation));
    }

    public function test_server_error_returns_null(): void
    {
        $reservation = $this->makeReservation();

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => Http::response([], 500),
        ]);

        $this->assertNull(app(NoShowScoreService::class)->scoreForReservation($reservation));
    }

    public function test_invalid_score_from_service_is_rejected(): void
    {
        $reservation = $this->makeReservation();

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/no-show-score' => Http::response([
                'score' => 1.5,
                'risk_label' => 'tinggi',
                'model' => 'prior',
                'trained_rows' => 0,
            ], 200),
        ]);

        $this->assertNull(app(NoShowScoreService::class)->scoreForReservation($reservation));
    }

    public function test_lead_days_and_large_group_features(): void
    {
        $reservation = $this->makeReservation([
            'guest_count' => 12,
            'created_at' => now()->subDays(20),
            'reservation_date' => now()->addDays(3)->format('Y-m-d'),
        ]);

        $this->assertTrue($reservation->is_large_group);

        $features = app(NoShowScoreService::class)->featuresForReservation($reservation);

        $this->assertSame(12, $features['guest_count']);
        $this->assertTrue($features['is_large_group']);
        $this->assertSame(23, $features['lead_days']);
    }

    public function test_has_down_payment_and_training_rows_read_from_payments_and_history(): void
    {
        $reservation = $this->makeReservation();
        Payment::create([
            'reservation_id' => $reservation->id,
            'scheme' => 'dp',
            'status' => PaymentStatus::DownPaymentReceived,
            'total_amount' => 100000,
            'down_payment_amount' => 30000,
            'paid_amount' => 30000,
        ]);

        $completed = $this->makeReservation([
            'branch_id' => $reservation->branch_id,
            'status' => ReservationStatus::Completed,
        ]);
        $canceled = $this->makeReservation([
            'branch_id' => $reservation->branch_id,
            'status' => ReservationStatus::Canceled,
        ]);

        $service = app(NoShowScoreService::class);
        $features = $service->featuresForReservation($reservation->fresh());
        $this->assertTrue($features['has_down_payment']);

        $training = $service->trainingRowsForBranch($reservation->branch_id);
        $this->assertCount(2, $training);
        $labels = array_column($training, 'label');
        $this->assertContains(0, $labels);
        $this->assertContains(1, $labels);
        $this->assertNotSame($completed->id, $canceled->id);
    }

    public function test_score_batch_mengirim_satu_request_http_untuk_banyak_reservasi(): void
    {
        $res1 = $this->makeReservation(['guest_count' => 2]);
        $res2 = $this->makeReservation(['branch_id' => $res1->branch_id, 'guest_count' => 12]);

        config(['services.ai.url' => 'http://127.0.0.1:5000']);
        Http::fake([
            'http://127.0.0.1:5000/no-show-score/batch' => Http::response([
                'results' => [
                    ['score' => 0.15, 'risk_label' => 'rendah', 'model' => 'prior', 'trained_rows' => 0],
                    ['score' => 0.70, 'risk_label' => 'tinggi', 'model' => 'prior', 'trained_rows' => 0],
                ],
            ], 200),
        ]);

        $batch = app(NoShowScoreService::class)->scoreBatch(collect([$res1, $res2]), []);

        $this->assertTrue($batch['available']);
        $this->assertSame(0.15, $batch['scores'][$res1->id]['score']);
        $this->assertSame('tinggi', $batch['scores'][$res2->id]['risk_label']);
        Http::assertSentCount(1);
    }
}
