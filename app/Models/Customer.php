<?php

namespace App\Models;

use App\Services\WhatsApp\WaMeLink;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'phone', 'email'];

    /**
     * Pelanggan dengan nomor ini, dibuat bila belum ada. Pencocokan lintas format
     * (08.. / 628.. / +628..) mencegah satu orang tercatat dua kali.
     */
    public static function forPhone(string $phone, string $name, ?string $email): self
    {
        $normalized = WaMeLink::normalizePhone($phone);
        $local = str_starts_with($normalized, '62') ? '0'.substr($normalized, 2) : $phone;
        $candidates = array_unique(array_filter([$phone, $normalized, $local, $normalized !== '' ? '+'.$normalized : null]));

        return static::query()->whereIn('phone', $candidates)->first()
            ?? static::create(['phone' => $local !== '' ? $local : $phone, 'name' => $name, 'email' => $email]);
    }

    public function reservations()
    {
        return $this->hasMany(Reservation::class);
    }
}
