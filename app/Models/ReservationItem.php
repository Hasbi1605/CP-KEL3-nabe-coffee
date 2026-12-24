<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReservationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'reservation_id',
        'menu_id',
        'variant',
        'quantity',
        'unit_price',
        'subtotal',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'integer',
        'subtotal' => 'integer',
    ];

    /** Nama menu beserta pilihannya, mis. "Cafe Mocha, Ice Large". */
    public function label(): string
    {
        return self::labelFor($this->menu?->name ?? 'Menu', (string) $this->variant);
    }

    public static function labelFor(string $name, string $variant): string
    {
        return $variant === '' ? $name : "{$name}, {$variant}";
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }
}
