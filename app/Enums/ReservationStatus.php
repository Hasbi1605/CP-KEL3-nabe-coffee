<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rescheduled = 'rescheduled';
    case Canceled = 'canceled';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Confirmed => 'Dikonfirmasi',
            self::Rescheduled => 'Dijadwal Ulang',
            self::Canceled => 'Dibatalkan',
            self::Completed => 'Selesai',
        };
    }

    /**
     * Status yang masih memakan kuota dan pelanggannya masih akan datang.
     *
     * @return list<string>
     */
    public static function active(): array
    {
        return [self::Pending->value, self::Confirmed->value, self::Rescheduled->value];
    }

    /**
     * Status yang boleh dituju dari status saat ini (state machine UC-11).
     * Status completed dan canceled bersifat terminal.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Rescheduled, self::Canceled],
            self::Confirmed => [self::Completed, self::Rescheduled, self::Canceled],
            self::Rescheduled => [self::Confirmed, self::Canceled],
            self::Completed, self::Canceled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Admin boleh memindahkan lagi reservasi yang belum dikonfirmasi ulang, misalnya karena salah pilih jadwal. */
    public function canBeMovedByAdmin(): bool
    {
        return $this === self::Rescheduled || $this->canTransitionTo(self::Rescheduled);
    }
}
