<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Notifications\ReservationPriorityDetector;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Reservation extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id', 'branch_id', 'capacity_slot_id',
        'reservation_code', 'guest_count', 'status',
        'is_large_group', 'reservation_date',
        'event_purpose', 'facilities', 'notes',
    ];

    protected $casts = [
        'status' => ReservationStatus::class,
        'is_large_group' => 'boolean',
        'reservation_date' => 'date',
        'facilities' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Reservation $reservation) {
            if (empty($reservation->reservation_code)) {
                $reservation->reservation_code = static::generateCode($reservation->reservation_date);
            }

            // Tandai prioritas tinggi otomatis (PRD BR-4: >=10 tamu, event, atau meeting room)
            // tanpa menimpa flag prioritas yang sudah bernilai true.
            $reservation->is_large_group = ReservationPriorityDetector::isHighPriority($reservation);
        });
    }

    public static function generateCode($date): string
    {
        $prefix = 'NABE-'.Carbon::parse($date)->format('Ymd').'-';

        // Cari nomor urut numerik tertinggi untuk tanggal ini agar kode alfanumerik/random
        // maupun penghapusan baris sebelumnya tidak merusak urutan atau memicu tabrakan.
        $prefixLength = strlen($prefix);
        $maxSeq = 0;

        foreach (static::query()->where('reservation_code', 'like', $prefix.'%')->pluck('reservation_code') as $existingCode) {
            if (! is_string($existingCode)) {
                continue;
            }

            $suffix = substr($existingCode, $prefixLength);
            if (ctype_digit($suffix)) {
                $maxSeq = max($maxSeq, (int) $suffix);
            }
        }

        $nextSeq = $maxSeq + 1;

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = $prefix.str_pad((string) ($nextSeq + $attempt), 4, '0', STR_PAD_LEFT);

            if (! static::where('reservation_code', $code)->exists()) {
                return $code;
            }
        }

        // Fallback tahan tabrakan: 6 karakter acak alfanumerik.
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = $prefix.strtoupper(Str::random(6));
            if (! static::where('reservation_code', $code)->exists()) {
                return $code;
            }
        }

        return $prefix.strtoupper(Str::random(8));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /** Masih perlu keputusan admin: baru masuk atau baru dijadwal ulang, dan tanggalnya belum lewat. */
    public function scopeNeedsAction(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [ReservationStatus::Pending->value, ReservationStatus::Rescheduled->value])
            ->whereDate($query->qualifyColumn('reservation_date'), '>=', today());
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
