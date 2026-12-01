<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Reservation extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id', 'branch_id', 'capacity_slot_id',
        'reservation_code', 'guest_count', 'status',
        'is_large_group', 'reservation_date', 'notes',
    ];

    protected $casts = [
        'status' => ReservationStatus::class,
        'is_large_group' => 'boolean',
        'reservation_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (Reservation $reservation) {
            if (empty($reservation->reservation_code)) {
                $reservation->reservation_code = static::generateCode($reservation->reservation_date);
            }
            // Tandai rombongan besar otomatis
            $reservation->is_large_group = $reservation->guest_count >= 10;
        });
    }

    public static function generateCode($date): string
    {
        $prefix = 'NABE-'.Carbon::parse($date)->format('Ymd').'-';

        // Nomor urut hari itu (0001, 0002, ...) — retry kalau tabrakan
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $count = static::whereDate('reservation_date', $date)->count() + 1 + $attempt;
            $code = $prefix.str_pad((string) $count, 4, '0', STR_PAD_LEFT);

            if (! static::where('reservation_code', $code)->exists()) {
                return $code;
            }
        }

        // Fallback kalau masih tabrakan: tambah random
        return $prefix.strtoupper(Str::random(4));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function capacitySlot()
    {
        return $this->belongsTo(CapacitySlot::class);
    }

    public function items()
    {
        return $this->hasMany(ReservationItem::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function paymentStatusLabel(): string
    {
        return $this->payment?->status->label() ?? 'Menunggu konfirmasi admin';
    }

    public function preorderTotal(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('subtotal');
        }

        return (int) $this->items()->sum('subtotal');
    }

    /**
     * Riwayat pengiriman notifikasi untuk reservasi ini (e-tiket,
     * pengingat H-1). Dipakai untuk mencegah pengiriman ganda (7.3).
     */
    public function notificationLogs()
    {
        return $this->hasMany(NotificationLog::class);
    }
}
