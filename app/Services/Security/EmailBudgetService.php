<?php

namespace App\Services\Security;

use App\Support\ClientIp;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaman jatah email harian agar kuota penyedia email (mis. Resend) tidak habis
 * oleh lonjakan bot dan alamat korban tidak dibombardir email otomatis.
 *
 * - Email otomatis hasil aksi publik (tanda terima pending, e-tiket auto-confirm,
 *   tanda terima lamaran/pengajuan) dibatasi:
 *   1) Maksimal per penerima per hari (default 3) dengan kanonisasi Gmail.
 *   2) Batas lunak harian seluruh sistem (default 80).
 * - Email perubahan status oleh admin tetap diprioritaskan di atas batas lunak
 *   global sehingga keputusan operasional tetap sampai ke pelanggan.
 */
class EmailBudgetService
{
    private const TTL_HOURS = 36;

    /**
     * @return array{allowed: bool, reason: ?string}
     */
    public function checkAutoCustomerEmail(string $email): array
    {
        $perRecipientLimit = $this->perRecipientDailyLimit();
        if ($perRecipientLimit > 0 && $this->recipientSentToday($email) >= $perRecipientLimit) {
            return [
                'allowed' => false,
                'reason' => 'Batas pengiriman email otomatis harian untuk alamat ini sudah tercapai. E-tiket dan status tetap tersedia di halaman Cek Status.',
            ];
        }

        $dailySoftLimit = $this->dailySoftLimit();
        if ($dailySoftLimit > 0 && $this->globalSentToday() >= $dailySoftLimit) {
            return [
                'allowed' => false,
                'reason' => 'Jatah email otomatis harian sistem sudah tercapai; pengiriman ditunda sementara. E-tiket tetap tersedia di halaman Cek Status.',
            ];
        }

        return ['allowed' => true, 'reason' => null];
    }

    /**
     * Cek jatah untuk email internal cabang (reservasi baru, prioritas tinggi, eskalasi).
     * Bila batas lunak global tercapai atau lonjakan sedang aktif (di luar 1 email ringkas
     * pertama per cabang+pemicu), email per reservasi ditunda agar kuota Resend tidak habis.
     *
     * @return array{allowed: bool, reason: ?string, circuit_slot_key: ?string}
     */
    public function checkInternalBranchEmail(
        string $kind,
        int $branchId,
        bool $circuitBreakerActive = false,
        ?string $circuitScope = null,
    ): array {
        if (! in_array($kind, ['new_reservation', 'high_priority', 'escalation'], true)) {
            return ['allowed' => true, 'reason' => null, 'circuit_slot_key' => null];
        }

        $dailySoftLimit = $this->dailySoftLimit();
        if ($dailySoftLimit > 0 && $this->globalSentToday() >= $dailySoftLimit) {
            return [
                'allowed' => false,
                'reason' => 'Jatah email harian sistem sudah tercapai; notifikasi internal diringkas di dashboard admin.',
                'circuit_slot_key' => null,
            ];
        }

        if ($circuitBreakerActive) {
            $ttlMinutes = max(5, (int) config('services.booking_protection.circuit_breaker_ttl_minutes', 60));
            $slotKey = 'email-budget:cb-branch-email:'.$branchId.':'.($circuitScope ?: 'global');

            if (! Cache::add($slotKey, true, now()->addMinutes($ttlMinutes))) {
                return [
                    'allowed' => false,
                    'reason' => 'Mode pengaman lonjakan aktif; email internal per reservasi diringkas agar kuota email tetap aman.',
                    'circuit_slot_key' => null,
                ];
            }

            return ['allowed' => true, 'reason' => null, 'circuit_slot_key' => $slotKey];
        }

        return ['allowed' => true, 'reason' => null, 'circuit_slot_key' => null];
    }

    public function releaseSlot(?string $slotKey): void
    {
        if (is_string($slotKey) && $slotKey !== '') {
            Cache::forget($slotKey);
        }
    }

    public function recordSent(string $email, bool $countForRecipient = true): void
    {
        $globalKey = $this->globalKey();
        Cache::add($globalKey, 0, now()->addHours(self::TTL_HOURS));
        Cache::increment($globalKey);

        if ($countForRecipient) {
            $canonical = ClientIp::canonicalEmail($email);
            if ($canonical !== '') {
                $recipientKey = $this->recipientKey($canonical);
                Cache::add($recipientKey, 0, now()->addHours(self::TTL_HOURS));
                Cache::increment($recipientKey);
            }
        }
    }

    public function globalSentToday(): int
    {
        return (int) Cache::get($this->globalKey(), 0);
    }

    public function recipientSentToday(string $email): int
    {
        $canonical = ClientIp::canonicalEmail($email);

        if ($canonical === '') {
            return 0;
        }

        return (int) Cache::get($this->recipientKey($canonical), 0);
    }

    public function dailySoftLimit(): int
    {
        return max(0, (int) config('services.email_budget.daily_soft_limit', 80));
    }

    public function perRecipientDailyLimit(): int
    {
        return max(0, (int) config('services.email_budget.per_recipient_daily', 3));
    }

    private function todayKey(): string
    {
        return now('Asia/Jakarta')->toDateString();
    }

    private function globalKey(): string
    {
        return 'email-budget:global:'.$this->todayKey();
    }

    private function recipientKey(string $canonicalEmail): string
    {
        return 'email-budget:recipient:'.$this->todayKey().':'.hash('sha256', $canonicalEmail);
    }
}
