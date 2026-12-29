<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'address', 'opens_at', 'closes_at',
        'admin_whatsapp', 'telegram_chat_id', 'pic_email', 'maps_url', 'image',
    ];

    /**
     * URL foto cabang yang aman ditampilkan, atau null bila cabang tidak
     * memiliki foto lokal yang benar-benar ada. Mengikuti pola
     * Menu::photoUrl() untuk path aset repo (images/...) dan unggahan
     * (storage/...), tetapi URL eksternal ditolak agar kartu cabang tidak
     * pernah jatuh ke foto stok/Unsplash atau foto cabang lain.
     */
    public static function resolveImageUrl(?string $image): ?string
    {
        if ($image === null || trim($image) === '') {
            return null;
        }

        $trimmed = ltrim(trim($image), '/');

        if (str_contains($trimmed, '..')
            || str_starts_with($trimmed, 'http://')
            || str_starts_with($trimmed, 'https://')) {
            return null;
        }

        if (str_starts_with($trimmed, 'images/')) {
            return file_exists(public_path($trimmed)) ? asset($trimmed) : null;
        }

        $storagePath = str_starts_with($trimmed, 'storage/')
            ? substr($trimmed, strlen('storage/'))
            : $trimmed;

        $exists = Storage::disk('public')->exists($storagePath)
            || file_exists(public_path('storage/'.$storagePath));

        return $exists ? asset('storage/'.$storagePath) : null;
    }

    public function imageUrl(): ?string
    {
        return self::resolveImageUrl($this->image);
    }

    public static function formatOperatingHours(?string $opensAt, ?string $closesAt): ?string
    {
        if (! $opensAt || ! $closesAt) {
            return null;
        }

        $open = str_replace(':', '.', substr($opensAt, 0, 5));
        $close = str_replace(':', '.', substr($closesAt, 0, 5));
        $close = $close === '23.59' ? '00.00' : $close;

        return "{$open}–{$close}";
    }

    public function operatingHoursLabel(): ?string
    {
        return self::formatOperatingHours($this->opens_at, $this->closes_at);
    }

    /**
     * Jam buka dan tutup dalam menit sejak 00.00. Tutup lewat tengah malam bernilai di atas 1440.
     *
     * @return array{0: int, 1: int}|null
     */
    public function operatingMinutes(): ?array
    {
        if (! $this->opens_at || ! $this->closes_at) {
            return null;
        }

        [$opens, $closes] = array_map(function (string $time): int {
            [$hour, $minute, $second] = array_map('intval', explode(':', $time.':0:0'));

            // 23:59:59 dibaca sebagai tengah malam.
            return (int) round(($hour * 3600 + $minute * 60 + $second) / 60);
        }, [(string) $this->opens_at, (string) $this->closes_at]);

        // Data lama menyimpan tengah malam sebagai 23:59.
        $closes = $closes === 1439 ? 1440 : $closes;

        return [$opens, $closes <= $opens ? $closes + 1440 : $closes];
    }

    /** Rentang jam itu seluruhnya di dalam jam operasional. Cabang tanpa jam dianggap selalu buka. */
    public function isOpenDuring(string $startTime, string $endTime): bool
    {
        $hours = $this->operatingMinutes();
        $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return $hours === null || ($minutes($startTime) >= $hours[0] && $minutes($endTime) <= $hours[1]);
    }

    public function menus()
    {
        return $this->hasMany(Menu::class);
    }

    public function capacitySlots()
    {
        return $this->hasMany(CapacitySlot::class);
    }

    public function promotions()
    {
        return $this->hasMany(Promotion::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function reservations()
    {
        return $this->hasMany(Reservation::class);
    }
}
