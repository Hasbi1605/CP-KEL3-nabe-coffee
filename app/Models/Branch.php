<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'address', 'opens_at', 'closes_at',
        'admin_whatsapp', 'telegram_chat_id', 'pic_email', 'maps_url',
    ];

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
