<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CapacitySlot extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id', 'date', 'start_time', 'end_time',
        'max_quota', 'estimated_walk_in',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public static function normalizeTime(mixed $time): mixed
    {
        if (is_string($time) && preg_match('/^\d{2}:\d{2}$/', $time) === 1) {
            return $time.':00';
        }

        return $time;
    }

    protected function startTime(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): mixed => self::normalizeTime($value),
        );
    }

    protected function endTime(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): mixed => self::normalizeTime($value),
        );
    }

    /** Sesi yang jamnya beririsan dengan rentang ini. Sesi yang bersambung (12.00 lalu 12.00) tidak termasuk. */
    public function scopeOverlapping($query, string $start, string $end)
    {
        return $query->whereRaw('TIME(start_time) < ?', [$end])->whereRaw('TIME(end_time) > ?', [$start]);
    }

    public function timeLabel(): string
    {
        return str_replace(':', '.', substr((string) $this->start_time, 0, 5).'–'.substr((string) $this->end_time, 0, 5));
    }

    public function isOutsideOpeningHours(): bool
    {
        return $this->branch?->isOpenDuring((string) $this->start_time, (string) $this->end_time) === false;
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function reservations()
    {
        return $this->hasMany(Reservation::class);
    }
}
