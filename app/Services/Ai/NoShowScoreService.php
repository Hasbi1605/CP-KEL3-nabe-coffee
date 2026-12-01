<?php

namespace App\Services\Ai;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\Carbon;

/**
 * Skor risiko no-show satu reservasi lewat service AI FastAPI (tugas 6.3).
 *
 * Fitur yang dikirim sepenuhnya anonim (hitungan dan angka saja): jumlah
 * tamu, rombongan besar, jarak waktu booking, jam slot, hitungan riwayat
 * pelanggan, dan status DP. Nama, telepon, dan email pelanggan TIDAK pernah
 * dikirim. Bila service tidak tersedia, dikembalikan null (skor no-show
 * kosong, PRD §10 D7) — alur utama tidak boleh gagal karena AI mati.
 *
 * @return array{score: float, risk_label: string, model: string, trained_rows: int}|null
 */
class NoShowScoreService
{
    public function __construct(private readonly AiServiceClient $client) {}

    public function scoreForReservation(Reservation $reservation, array $training = []): ?array
    {
        $response = $this->client->post('/no-show-score', [
            'features' => $this->featuresForReservation($reservation),
            'training' => $training,
        ]);

        if (! is_array($response)) {
            return null;
        }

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
     * Susun fitur anonim dari satu reservasi.
     *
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
    public function featuresForReservation(Reservation $reservation): array
    {
        $reservation->loadMissing('capacitySlot');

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

        return [
            'guest_count' => (int) $reservation->guest_count,
            'is_large_group' => (bool) $reservation->is_large_group,
            'lead_days' => $leadDays,
            'hour' => $hour,
            'customer_completed_count' => $this->customerHistoryCount($reservation, ReservationStatus::Completed),
            'customer_canceled_count' => $this->customerHistoryCount($reservation, ReservationStatus::Canceled),
            // Belum ada tabel pembayaran (tugas 5.2): selalu false sampai 5.2 mendarat.
            'has_down_payment' => false,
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
