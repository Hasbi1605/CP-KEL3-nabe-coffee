<?php

namespace App\Http\Middleware;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Klik ganda pada "Konfirmasi Reservasi" mengirim formulir yang sama dua kali.
 * Kiriman pertama menyimpan reservasi, lalu kiriman kedua ditolak oleh kuota atau
 * nomor yang baru saja terpakai, sehingga pelanggan mengira pesanannya gagal.
 *
 * Kiriman identik yang tiba setelah kiriman pertama selesai langsung diarahkan ke
 * tiket yang sudah terbit. Kiriman paralel yang datang saat kiriman pertama masih
 * berjalan ditolak cepat tanpa menahan worker HTTP (mencegah worker exhaustion).
 */
class PreventDuplicateReservation
{
    private const REMEMBER_MINUTES = 10;

    private const LOCK_SECONDS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'reservation-submit:'.$this->fingerprint($request);
        $ticket = Cache::get($key);

        if (is_array($ticket) && $this->isStillActive($ticket)) {
            $request->session()->put('reservation_ticket', $ticket);

            return redirect()->route('reservation.create', ['step' => 6]);
        }

        $lock = Cache::lock($key.':lock', self::LOCK_SECONDS);

        if (! $lock->get()) {
            return redirect()
                ->route('reservation.create')
                ->withInput($request->except(['_token', 'cf-turnstile-response', 'website']))
                ->withErrors(['reservation_time' => 'Permintaan reservasi Anda sedang diproses. Tunggu beberapa detik, lalu tekan Konfirmasi lagi.']);
        }

        try {
            $ticket = Cache::get($key);

            if (is_array($ticket) && $this->isStillActive($ticket)) {
                $request->session()->put('reservation_ticket', $ticket);

                return redirect()->route('reservation.create', ['step' => 6]);
            }

            $request->session()->forget('reservation_ticket');
            $response = $next($request);
            $ticket = $request->session()->get('reservation_ticket');

            if (is_array($ticket)) {
                Cache::put($key, $ticket, now()->addMinutes(self::REMEMBER_MINUTES));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function fingerprint(Request $request): string
    {
        // Keluarkan token sekali pakai (CSRF, Turnstile) & honeypot agar kirim ulang
        // yang sah tetap cocok ke tiket yang baru terbit.
        $input = $request->except(['_token', 'cf-turnstile-response', 'website']);
        $this->sortRecursive($input);

        return hash('sha256', $request->session()->getId().'|'.json_encode($input));
    }

    /** @param  array<array-key, mixed>  $values */
    private function sortRecursive(array &$values): void
    {
        ksort($values);

        foreach ($values as &$value) {
            if (is_array($value)) {
                $this->sortRecursive($value);
            }
        }
    }

    /** Reservasi yang sudah dibatalkan boleh dipesan lagi dengan isi yang sama. */
    private function isStillActive(array $ticket): bool
    {
        return Reservation::query()
            ->whereKey($ticket['reservation_id'] ?? null)
            ->whereIn('status', ReservationStatus::active())
            ->exists();
    }
}
