<?php

namespace App\Services\WhatsApp\Bot;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Mencari reservasi yang dimaksud admin tanpa harus mengetik kode panjang:
 * dari pesan yang dibalas, nomor di daftar, empat angka terakhir kode, atau nama.
 */
class ReservationPicker
{
    private const LIST_HOURS = 2;

    private const PAST_DAYS = 30;

    private const PAST_LIMIT = 10;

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
    public function byCodeEnding(string $suffix, bool $withPast = false): Collection
    {
        $clean = strtoupper(trim($suffix));
        $pattern = ctype_digit($clean)
            ? '%-'.str_pad($clean, 4, '0', STR_PAD_LEFT)
            : '%-'.$clean;

        $find = fn (Builder $query): Collection => $query
            ->whereRaw('UPPER(reservation_code) like ?', [$pattern])
            ->get();

        return $this->activeOrPast($find, $withPast);
    }

    /** @return Collection<int, Reservation> */
    public function byName(string $name, bool $withPast = false): Collection
    {
        $needle = mb_strtolower(trim($name));
        if (mb_strlen($needle) < 3) {
            return new Collection;
        }

        $find = fn (Builder $query): Collection => $query->with(['customer', 'inquiry'])->get()
            ->filter(fn (Reservation $reservation): bool => preg_match(
                '/(?<!\pL)'.preg_quote($needle, '/').'/u',
                mb_strtolower($reservation->contactName().' '.$reservation->inquiry?->organization),
            ) === 1)
            ->values();

        return $this->activeOrPast($find, $withPast);
    }

    /**
     * Yang akan datang didahulukan. Kalau tidak ada, dicari yang baru lewat atau sudah selesai.
     *
     * @param  callable(Builder): Collection  $find
     * @return Collection<int, Reservation>
     */
    private function activeOrPast(callable $find, bool $withPast): Collection
    {
        $active = $find($this->active());

        return $active->isNotEmpty() || ! $withPast ? $active : $find(Reservation::query()
            ->whereDate('reservation_date', '>=', today()->subDays(self::PAST_DAYS))
            ->orderByDesc('reservation_date')
            ->orderByDesc('id'))->take(self::PAST_LIMIT)->values();
    }

    private function active(): Builder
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
