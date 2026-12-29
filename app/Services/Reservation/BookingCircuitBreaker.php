<?php

namespace App\Services\Reservation;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Services\WhatsApp\Bot\BotText;
use App\Services\WhatsApp\WhatsAppBotSettingsService;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Pemutus sirkuit adaptif untuk menahan serangan penyedotan kuota dan banjir
 * notifikasi bot WhatsApp saat terjadi lonjakan reservasi abnormal.
 *
 * Aktif otomatis selama TTL (default 60 menit) bila salah satu terpenuhi:
 * 1) >= 6 reservasi online baru lintas semua cabang dalam 10 menit terakhir, ATAU
 * 2) Reservasi online bayar di outlet (>= 2 transaksi) pada satu cabang & tanggal
 *    menghabiskan > 50% total kapasitas efektif cabang tersebut pada hari itu.
 *
 * Selama aktif:
 * - Auto-confirm dinonaktifkan sementara (reservasi baru masuk sebagai Pending).
 * - Notifikasi grup WhatsApp per reservasi diringkas menjadi tepat 1 peringatan
 *   ringkas selama jendela TTL agar nomor bot Baileys tidak terkena blokir WA.
 */
class BookingCircuitBreaker
{
    private const GLOBAL_KEY = 'booking-circuit-breaker:global';

    private const WA_ALERT_KEY = 'booking-circuit-breaker:wa-alert';

    public function isGlobalActive(): bool
    {
        return Cache::has(self::GLOBAL_KEY);
    }

    public function isBranchDateActive(int $branchId, string $date): bool
    {
        return Cache::has($this->branchDateKey($branchId, $date));
    }

    public function isActive(int $branchId, string $date): bool
    {
        return $this->isGlobalActive() || $this->isBranchDateActive($branchId, $date);
    }

    /**
     * Evaluasi kondisi lonjakan untuk reservasi online yang sedang masuk.
     *
     * @return array{active: bool, reason: ?string}
     */
    public function evaluateForIncoming(int $branchId, string $date, int $guests, string $paymentScheme): array
    {
        if ($this->isGlobalActive()) {
            return ['active' => true, 'reason' => (string) Cache::get(self::GLOBAL_KEY, 'lonjakan global')];
        }

        if ($this->isBranchDateActive($branchId, $date)) {
            return ['active' => true, 'reason' => (string) Cache::get($this->branchDateKey($branchId, $date), 'kapasitas outlet tinggi')];
        }

        $windowMinutes = max(1, (int) config('services.booking_protection.circuit_breaker_window_minutes', 10));
        $threshold = max(2, (int) config('services.booking_protection.circuit_breaker_threshold', 6));
        $ttlMinutes = max(5, (int) config('services.booking_protection.circuit_breaker_ttl_minutes', 60));

        // 1) Lonjakan volume reservasi online lintas cabang dalam jendela singkat.
        $recentCount = Reservation::query()
            ->whereNull('inquiry_id')
            ->where('created_at', '>=', now()->subMinutes($windowMinutes))
            ->count();

        if (($recentCount + 1) >= $threshold) {
            $reason = "Lonjakan {$threshold}+ reservasi online dalam {$windowMinutes} menit terakhir.";
            Cache::put(self::GLOBAL_KEY, $reason, now()->addMinutes($ttlMinutes));

            return ['active' => true, 'reason' => $reason];
        }

        // 2) Dominasi booking online tanpa DP/transfer pada satu cabang & tanggal.
        if ($paymentScheme === 'outlet') {
            $unpaidRatio = (float) config('services.booking_protection.circuit_breaker_unpaid_ratio', 0.5);

            if ($unpaidRatio > 0 && $unpaidRatio < 1) {
                $totalCapacity = CapacitySlot::query()
                    ->where('branch_id', $branchId)
                    ->whereDate('date', $date)
                    ->get(['max_quota', 'estimated_walk_in'])
                    ->sum(fn (CapacitySlot $slot): int => max(0, (int) $slot->max_quota - (int) $slot->estimated_walk_in));

                if ($totalCapacity > 0) {
                    $existingUnpaid = Reservation::query()
                        ->where('branch_id', $branchId)
                        ->whereDate('reservation_date', $date)
                        ->whereNull('inquiry_id')
                        ->whereIn('status', ReservationStatus::active())
                        ->whereHas('payment', fn ($query) => $query->where('status', PaymentStatus::NotRequired->value))
                        ->get(['guest_count']);

                    $projectedCount = $existingUnpaid->count() + 1;
                    $projectedGuests = (int) $existingUnpaid->sum('guest_count') + $guests;

                    if ($projectedCount >= 2 && ($projectedGuests / $totalCapacity) > $unpaidRatio) {
                        $pct = (int) round(($projectedGuests / $totalCapacity) * 100);
                        $reason = "Reservasi tanpa DP pada cabang & tanggal {$date} mencapai {$pct}% kapasitas.";
                        Cache::put($this->branchDateKey($branchId, $date), $reason, now()->addMinutes($ttlMinutes));

                        return ['active' => true, 'reason' => $reason];
                    }
                }
            }
        }

        return ['active' => false, 'reason' => null];
    }

    /**
     * Kirim tepat satu ringkasan peringatan ke grup WA admin selama masa aktif
     * pemutus sirkuit agar bot tidak terkena spam/ban WhatsApp.
     */
    public function sendSummaryAlertIfNeeded(Reservation $reservation, ?string $reason = null): bool
    {
        if (! (bool) config('services.whatsapp.enabled', false)) {
            return false;
        }

        $groupJid = app(WhatsAppBotSettingsService::class)->adminGroupJid();
        if ($groupJid === '') {
            return false;
        }

        $ttlMinutes = max(5, (int) config('services.booking_protection.circuit_breaker_ttl_minutes', 60));
        if (! Cache::add(self::WA_ALERT_KEY, true, now()->addMinutes($ttlMinutes))) {
            return false;
        }

        $branchName = BotText::branch($reservation->branch?->name);
        $message = implode("\n\n", [
            BotText::header('MODE PENGAMAN RESERVASI', "Aktif {$ttlMinutes} menit", '🛡️'),
            BotText::tree([
                'Pemicu: '.($reason ?: 'Lonjakan reservasi online terdeteksi'),
                'Cabang terbaru: '.$branchName.' ('.$reservation->reservation_code.')',
                'Dampak: Auto-confirm ditahan sementara (masuk Pending) dan notifikasi WA per reservasi diringkas.',
            ]),
            BotText::hint('Buka panel Admin Reservasi untuk meninjau atau membatalkan massal bila ini serangan spam.'),
        ]);

        try {
            $result = app(WhatsAppGateway::class)->send($groupJid, $message);

            return $result->ok;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function branchDateKey(int $branchId, string $date): string
    {
        return "booking-circuit-breaker:branch:{$branchId}:{$date}";
    }
}
