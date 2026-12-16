<?php

namespace App\Services\Ai;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Skor risiko no-show reservasi lewat service AI FastAPI (tugas 6.3).
 *
 * Fitur yang dikirim sepenuhnya anonim (hitungan dan angka saja): jumlah
 * tamu, rombongan besar, jarak waktu booking, jam slot, hitungan riwayat
 * pelanggan, dan status DP dari tabel `payments`. Nama, telepon, dan email
 * pelanggan TIDAK pernah dikirim.
 */
class NoShowScoreService
{
    public const CACHE_TTL_SECONDS = 300;

    public const TRAINING_ROW_LIMIT = 300;

    public function __construct(private readonly AiServiceClient $client) {}

    /**
     * @param  array<int, array<string, mixed>>|null  $training
     * @param  array<int, array{completed: int, canceled: int}>|null  $customerHistoryMap
     * @return array{score: float, risk_label: string, model: string, trained_rows: int}|null
     */
    public function scoreForReservation(
        Reservation $reservation,
        ?array $training = null,
        ?array $customerHistoryMap = null,
    ): ?array {
        $trainingRows = $training ?? $this->trainingRowsForBranch($reservation->branch_id);
        $cacheKey = $this->cacheKey($reservation, count($trainingRows));

        if (! app()->runningUnitTests()) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $response = $this->client->post('/no-show-score', [
            'features' => $this->featuresForReservation($reservation, $customerHistoryMap),
            'training' => $trainingRows,
        ]);

        if (! is_array($response)) {
            return null;
        }

        $normalized = $this->normalizeResponse($response);
        if ($normalized === null) {
            return null;
        }

        Cache::put($cacheKey, $normalized, self::CACHE_TTL_SECONDS);

        return $normalized;
    }

    /**
     * Nilai banyak reservasi sekaligus dalam 1 panggilan POST /no-show-score/batch
     * (menghemat HTTP round-trip & 1x fit LogisticRegression di EC2 1 GiB RAM).
     * Bila endpoint batch belum tersedia, fallback ke penilaian per-item dengan circuit breaker.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @param  array<int, array<string, mixed>>|null  $training
     * @param  array<int, array{completed: int, canceled: int}>|null  $customerHistoryMap
     * @return array{available: bool, scores: array<int, array{score: float, risk_label: string, model: string, trained_rows: int}>}
     */
    public function scoreBatch(
        Collection $reservations,
        ?array $training = null,
        ?array $customerHistoryMap = null,
    ): array {
        if ($reservations->isEmpty()) {
            return ['available' => true, 'scores' => []];
        }

        $first = $reservations->first();
        $trainingRows = $training ?? $this->trainingRowsForBranch($first instanceof Reservation ? $first->branch_id : null);
        $historyMap = $customerHistoryMap ?? $this->buildCustomerHistoryMap($reservations->pluck('customer_id'));

        $scores = [];
        $uncached = [];

        foreach ($reservations as $reservation) {
            $cacheKey = $this->cacheKey($reservation, count($trainingRows));
            if (! app()->runningUnitTests()) {
                $cached = Cache::get($cacheKey);
                if (is_array($cached)) {
                    $scores[$reservation->id] = $cached;

                    continue;
                }
            }
            $uncached[] = ['reservation' => $reservation, 'cache_key' => $cacheKey];
        }

        if ($uncached === []) {
            return ['available' => true, 'scores' => $scores];
        }

        if (count($uncached) > 1) {
            $batchPayload = [
                'items' => array_map(
                    fn (array $entry): array => $this->featuresForReservation($entry['reservation'], $historyMap),
                    $uncached
                ),
                'training' => $trainingRows,
            ];

            $batchResponse = $this->client->post('/no-show-score/batch', $batchPayload);

            if (
                is_array($batchResponse)
                && isset($batchResponse['results'])
                && is_array($batchResponse['results'])
                && count($batchResponse['results']) === count($uncached)
            ) {
                foreach ($uncached as $index => $entry) {
                    $item = $batchResponse['results'][$index] ?? null;
                    $normalized = is_array($item) ? $this->normalizeResponse($item) : null;
                    if ($normalized !== null) {
                        Cache::put($entry['cache_key'], $normalized, self::CACHE_TTL_SECONDS);
                        $scores[$entry['reservation']->id] = $normalized;
                    }
                }

                return ['available' => true, 'scores' => $scores];
            }
        }

        // Fallback per-item (untuk 1 kandidat atau endpoint legacy tanpa /batch) dengan circuit breaker.
        $available = true;
        foreach ($uncached as $index => $entry) {
            $result = $this->scoreForReservation($entry['reservation'], $trainingRows, $historyMap);
            if ($result === null) {
                if ($index === 0 && $scores === []) {
                    $available = false;
                }
                break;
            }
            $scores[$entry['reservation']->id] = $result;
        }

        return ['available' => $available, 'scores' => $scores];
    }

    private function cacheKey(Reservation $reservation, int $trainingCount): string
    {
        $payment = $reservation->relationLoaded('payment') ? $reservation->payment : $reservation->payment()->first();
        $paymentStatus = $payment?->status instanceof PaymentStatus
            ? $payment->status->value
            : (string) ($payment?->status ?? 'none');
        $paymentUpdated = (string) ($payment?->updated_at?->timestamp ?? 0);

        return sprintf(
            'ai:no_show:%d:%s:%s:%s:%d',
            $reservation->id,
            (string) ($reservation->updated_at?->timestamp ?? 0),
            $paymentStatus,
            $paymentUpdated,
            $trainingCount
        );
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{score: float, risk_label: string, model: string, trained_rows: int}|null
     */
    private function normalizeResponse(array $response): ?array
    {
        $score = $response['score'] ?? null;
        $riskLabel = $response['risk_label'] ?? null;
        $model = $response['model'] ?? null;

        if (! is_numeric($score) || (float) $score < 0.0 || (float) $score > 1.0) {
            return null;
        }
        if (! in_array($riskLabel, ['rendah', 'sedang', 'tinggi'], true)) {
            return null;
        }
        if (! in_array($model, ['logistic_regression', 'prior'], true)) {
            return null;
        }

        return [
            'score' => (float) $score,
            'risk_label' => $riskLabel,
            'model' => $model,
            'trained_rows' => (int) ($response['trained_rows'] ?? 0),
        ];
    }

    /**
     * Susun baris latih anonim dari reservasi selesai (`completed`=0) dan batal (`canceled`=1).
     *
     * @return list<array<string, mixed>>
     */
    public function trainingRowsForBranch(?int $branchId = null, int $limit = self::TRAINING_ROW_LIMIT): array
    {
        $historyReservations = Reservation::query()
            ->with(['capacitySlot', 'payment'])
            ->whereIn('status', [
                ReservationStatus::Completed->value,
                ReservationStatus::Canceled->value,
            ])
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('reservation_date')
            ->limit($limit)
            ->get();

        if ($historyReservations->isEmpty()) {
            return [];
        }

        $historyMap = $this->buildCustomerHistoryMap($historyReservations->pluck('customer_id')->unique());

        $rows = [];
        foreach ($historyReservations as $item) {
            $features = $this->featuresForReservation($item, $historyMap, excludeSelfFromMap: true);
            $features['label'] = $item->status === ReservationStatus::Canceled ? 1 : 0;
            $rows[] = $features;
        }

        return $rows;
    }

    /**
     * Hitung agregat riwayat completed & canceled per `customer_id` dalam satu query
     * agar pemindaian banyak reservasi di dashboard tidak memicu N+1 query.
     *
     * @param  Collection<int, int|null>  $customerIds
     * @return array<int, array{completed: int, canceled: int}>
     */
    public function buildCustomerHistoryMap(Collection $customerIds): array
    {
        $ids = $customerIds->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        $rows = Reservation::query()
            ->whereIn('customer_id', $ids)
            ->whereIn('status', [
                ReservationStatus::Completed->value,
                ReservationStatus::Canceled->value,
            ])
            ->select(['customer_id', 'status', DB::raw('COUNT(*) as total')])
            ->groupBy('customer_id', 'status')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $cid = (int) $row->customer_id;
            $map[$cid] ??= ['completed' => 0, 'canceled' => 0];
            $statusValue = $row->status instanceof ReservationStatus ? $row->status->value : (string) $row->status;

            if ($statusValue === ReservationStatus::Completed->value) {
                $map[$cid]['completed'] = (int) $row->total;
            } elseif ($statusValue === ReservationStatus::Canceled->value) {
                $map[$cid]['canceled'] = (int) $row->total;
            }
        }

        return $map;
    }

    /**
     * Susun fitur anonim dari satu reservasi.
     *
     * @param  array<int, array{completed: int, canceled: int}>|null  $customerHistoryMap
     * @return array{
     *     guest_count: int,
     *     is_large_group: bool,
     *     lead_days: int,
     *     hour: int|null,
     *     customer_completed_count: int,
     *     customer_canceled_count: int,
     *     has_down_payment: bool,
     * }
     */
    public function featuresForReservation(
        Reservation $reservation,
        ?array $customerHistoryMap = null,
        bool $excludeSelfFromMap = false,
    ): array {
        $reservation->loadMissing(['capacitySlot', 'payment']);

        $leadDays = 0;
        if ($reservation->reservation_date !== null && $reservation->created_at !== null) {
            $leadDays = (int) max(0, Carbon::parse($reservation->created_at)->startOfDay()
                ->diffInDays(Carbon::parse($reservation->reservation_date)->startOfDay(), false));
        }

        $hour = null;
        $startTime = $reservation->capacitySlot?->start_time;
        if (is_string($startTime) && strlen($startTime) >= 2) {
            $hour = (int) substr($startTime, 0, 2);
        }

        if ($customerHistoryMap !== null) {
            $counts = $customerHistoryMap[(int) $reservation->customer_id] ?? ['completed' => 0, 'canceled' => 0];
            $completed = $counts['completed'];
            $canceled = $counts['canceled'];

            if ($excludeSelfFromMap) {
                if ($reservation->status === ReservationStatus::Completed) {
                    $completed = max(0, $completed - 1);
                } elseif ($reservation->status === ReservationStatus::Canceled) {
                    $canceled = max(0, $canceled - 1);
                }
            }
        } else {
            $completed = $this->customerHistoryCount($reservation, ReservationStatus::Completed);
            $canceled = $this->customerHistoryCount($reservation, ReservationStatus::Canceled);
        }

        $hasDownPayment = $reservation->payment !== null
            && in_array($reservation->payment->status, [
                PaymentStatus::DownPaymentReceived,
                PaymentStatus::PaidInFull,
            ], true);

        return [
            'guest_count' => (int) $reservation->guest_count,
            'is_large_group' => (bool) $reservation->is_large_group,
            'lead_days' => $leadDays,
            'hour' => $hour,
            'customer_completed_count' => $completed,
            'customer_canceled_count' => $canceled,
            'has_down_payment' => $hasDownPayment,
        ];
    }

    private function customerHistoryCount(Reservation $reservation, ReservationStatus $status): int
    {
        return Reservation::query()
            ->where('customer_id', $reservation->customer_id)
            ->where('id', '!=', $reservation->id)
            ->where('status', $status->value)
            ->count();
    }
}
