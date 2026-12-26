<?php

namespace App\Http\Middleware;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Klik ganda pada "Konfirmasi Reservasi" mengirim formulir yang sama dua kali.
 * Kiriman pertama menyimpan reservasi, lalu kiriman kedua ditolak oleh kuota atau
 * nomor yang baru saja terpakai, sehingga pelanggan mengira pesanannya gagal.
 *
 * Kiriman yang isinya sama dari pengunjung yang sama menunggu kiriman pertama
 * selesai, lalu diarahkan ke tiket yang sudah terbit.
 */
class PreventDuplicateReservation
{
    private const REMEMBER_MINUTES = 10;

    private const LOCK_SECONDS = 30;

    private const WAIT_SECONDS = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'reservation-submit:'.$this->fingerprint($request);
        $lock = Cache::lock($key.':lock', self::LOCK_SECONDS);

        try {
            $lock->block(self::WAIT_SECONDS);
        } catch (LockTimeoutException) {
            // Kuota dan nomor ganda tetap dijaga di dalam transaksi penyimpanan.
            return $next($request);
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
        $input = $request->except('_token');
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
