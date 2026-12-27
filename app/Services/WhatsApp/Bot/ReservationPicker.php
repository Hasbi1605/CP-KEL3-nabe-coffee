<?php

namespace App\Services\WhatsApp\Bot;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Mencari reservasi yang dimaksud admin tanpa harus mengetik kode panjang:
 * dari pesan yang dibalas, nomor di daftar, empat angka terakhir kode, atau nama.
 */
class ReservationPicker
{
    private const LIST_HOURS = 2;

    /**
     * Kode di pesan yang dibalas. Hanya baris yang isinya kode saja yang dibaca,
     * jadi kode yang ditulis pelanggan di catatannya tidak ikut terpilih.
     *
     * @return array{single: string|null, list: array<int, string>}
     */
    public function fromQuote(?string $quoted): array
    {
        $list = [];
        $codes = [];
        $number = null;

        foreach (preg_split('/\R/u', (string) $quoted) ?: [] as $line) {
            if (preg_match('/^\s*\*?(\d{1,2})\.\*?\s/u', $line, $found) === 1) {
                $number = (int) $found[1];
            }

            if (preg_match('/^\s*(?:[├└│]\s*)?(?:Kode:\s*)?`?((?:NABE|JOB|PRO|PAR)-[A-Z0-9]+(?:-[A-Z0-9]+)*)`?\s*$/iu', $line, $found) === 1) {
                $codes[] = strtoupper($found[1]);
                if ($number !== null) {
                    $list[$number] = strtoupper($found[1]);
                    $number = null;
                }
            }
        }

        $codes = array_values(array_unique($codes));

        return ['single' => count($codes) === 1 ? $codes[0] : null, 'list' => $list];
    }

    /**
     * @param  array<int, string>  $codes  nomor => kode reservasi
     * @param  string  $sender  admin yang memintanya, kosong kalau dikirim otomatis
     */
    public function rememberList(string $group, array $codes, string $sender = ''): void
    {
        Cache::put($this->key($group), ['codes' => $codes, 'sender' => $sender], now()->addHours(self::LIST_HOURS));
    }

    /** @return array{codes: array<int, string>, sender: string} */
    public function lastList(string $group): array
    {
        return Cache::get($this->key($group)) ?? ['codes' => [], 'sender' => ''];
    }

    public function byCode(string $code): ?Reservation
    {
        return Reservation::query()
            ->whereRaw('UPPER(reservation_code) = ?', [strtoupper(trim($code, ' .,;:!?*_`'))])
            ->first();
    }

    /** @return Collection<int, Reservation> */
    public function byCodeEnding(string $digits): Collection
    {
        return $this->active()->where('reservation_code', 'like', '%-'.str_pad($digits, 4, '0', STR_PAD_LEFT))->get();
    }

    /** @return Collection<int, Reservation> */
    public function byName(string $name): Collection
    {
        $needle = mb_strtolower(trim($name));
        if (mb_strlen($needle) < 3) {
            return new Collection;
        }

        return $this->active()->with(['customer', 'inquiry'])->get()
            ->filter(fn (Reservation $reservation): bool => preg_match(
                '/(?<!\pL)'.preg_quote($needle, '/').'/u',
                mb_strtolower($reservation->contactName().' '.$reservation->inquiry?->organization),
            ) === 1)
            ->values();
    }

    private function active()
    {
        return Reservation::query()
            ->whereIn('status', ReservationStatus::active())
            ->whereDate('reservation_date', '>=', today())
            ->orderBy('reservation_date')
            ->orderBy('id');
    }

    private function key(string $group): string
    {
        return 'wa-bot:list:'.sha1($group);
    }
}
